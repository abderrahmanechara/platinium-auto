<?php
declare(strict_types=1);
require __DIR__ . '/app/espace-proprietaire.php';
require __DIR__ . '/app/parc.php';
require __DIR__ . '/app/galerie-vehicules.php';
$id = identifiant($_GET, 'id');
if (!$id) { http_response_code(400); exit('Identifiant invalide.'); }
$estPost = $_SERVER['REQUEST_METHOD'] === 'POST';
if (!$estPost && $_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405); header('Allow: GET, POST'); exit('Méthode non autorisée.');
}
if (!isset($_SESSION['csrf_galerie'])) { $_SESSION['csrf_galerie'] = bin2hex(random_bytes(32)); }
$erreurs = [];
$message = $_SESSION['galerie_message'] ?? null; unset($_SESSION['galerie_message']);
$nouveauxChemins = [];
try {
    $requete = $pdo->prepare('SELECT id, marque, modele, photo FROM vehicules WHERE id = :id');
    $requete->execute(['id' => $id]); $vehicule = $requete->fetch();
    if (!$vehicule) { http_response_code(404); exit('Véhicule introuvable.'); }
    if ($estPost) {
        $jeton = $_POST['csrf'] ?? '';
        $action = $_POST['action'] ?? '';
        if (!is_string($jeton) || !hash_equals($_SESSION['csrf_galerie'], $jeton)
            || !is_string($action) || !in_array($action, ['ajouter', 'principale', 'retirer'], true)) {
            $erreurs[] = 'Formulaire invalide. Actualise la page.';
        } else {
            try {
                $pdo->beginTransaction();
                $requete = $pdo->prepare('SELECT id, marque, modele, photo FROM vehicules WHERE id = :id FOR UPDATE');
                $requete->execute(['id' => $id]); $actuel = $requete->fetch();
                if (!$actuel) { throw new RuntimeException('Le véhicule n’existe plus.'); }
                $couverture = photoPubliqueVehicule($actuel['photo'], $id);
                // Préserver la couverture existante, y compris la première Mercedes.
                if ($couverture !== null) {
                    $requete = $pdo->prepare('SELECT id FROM photos_vehicules WHERE chemin = :chemin');
                    $requete->execute(['chemin' => $couverture]);
                    if ($requete->fetchColumn() === false) {
                        $requete = $pdo->prepare("INSERT INTO photos_vehicules (vehicule_id, chemin, legende, ordre)
                            VALUES (:vehicule, :chemin, 'Photo principale', 0)");
                        $requete->execute(['vehicule' => $id, 'chemin' => $couverture]);
                    }
                }

                if ($action === 'ajouter') {
                    $fichiers = $_FILES['photos'] ?? null;
                    if (!is_array($fichiers)) { throw new RuntimeException('Sélectionne les photos à envoyer.'); }
                    $fichiers = galerieFichiers($fichiers);
                    $requete = $pdo->prepare('SELECT COUNT(*) FROM photos_vehicules WHERE vehicule_id = :id');
                    $requete->execute(['id' => $id]);
                    if ((int) $requete->fetchColumn() + count($fichiers) > 12) {
                        throw new RuntimeException('La galerie est limitée à 12 photos par véhicule.');
                    }
                    foreach ($fichiers as $fichier) {
                        $chemin = parcPhoto($fichier, __DIR__);
                        if ($chemin === null) { throw new RuntimeException('Aucune photo transmise.'); }
                        $nouveauxChemins[] = $chemin;
                        $requete = $pdo->prepare('INSERT INTO photos_vehicules (vehicule_id, chemin, legende, ordre)
                            VALUES (:vehicule, :chemin, :legende, 1)');
                        $requete->execute(['vehicule' => $id, 'chemin' => $chemin,
                            'legende' => $actuel['marque'] . ' ' . $actuel['modele']]);
                    }
                    if ($couverture === null) {
                        $requete = $pdo->prepare('UPDATE vehicules SET photo = :photo WHERE id = :id');
                        $requete->execute(['photo' => $nouveauxChemins[0], 'id' => $id]);
                    }
                    $messageAction = count($nouveauxChemins) . ' photo(s) ajoutée(s).';
                } else {
                    $photoId = identifiant($_POST, 'photo_id');
                    $requete = $pdo->prepare('SELECT id, chemin FROM photos_vehicules WHERE id = :photo AND vehicule_id = :vehicule');
                    $requete->execute(['photo' => $photoId, 'vehicule' => $id]); $photo = $requete->fetch();
                    if (!$photo || !galerieCheminAutorise($photo['chemin'])) { throw new RuntimeException('Photo introuvable.'); }
                    if ($action === 'principale') {
                        if (!is_file(__DIR__ . '/' . $photo['chemin'])) { throw new RuntimeException('Le fichier photo est indisponible.'); }
                        $requete = $pdo->prepare('UPDATE vehicules SET photo = :photo WHERE id = :id');
                        $requete->execute(['photo' => $photo['chemin'], 'id' => $id]);
                        $messageAction = 'Photo principale modifiée.';
                    } else {
                        if ($photo['chemin'] === $couverture) {
                            throw new RuntimeException('Choisis d’abord une autre photo principale avant de retirer celle-ci.');
                        }
                        $requete = $pdo->prepare('DELETE FROM photos_vehicules WHERE id = :photo AND vehicule_id = :vehicule');
                        $requete->execute(['photo' => $photoId, 'vehicule' => $id]);
                        // Le fichier public reste conservé pour ne pas casser d’anciens liens.
                        $messageAction = 'Photo retirée de la galerie.';
                    }
                }
                $requete = $pdo->prepare('INSERT INTO historique_actions
                    (utilisateur_id, action, entite, entite_id, description)
                    VALUES (:auteur, :action, :entite, :id, :description)');
                $requete->execute(['auteur' => $utilisateur['id'], 'action' => 'galerie_' . $action,
                    'entite' => 'vehicule', 'id' => $id, 'description' => $messageAction]);
                $pdo->commit(); $nouveauxChemins = [];
                $_SESSION['galerie_message'] = $messageAction;
                $_SESSION['csrf_galerie'] = bin2hex(random_bytes(32));
                header('Location: proprietaire-photos.php?id=' . $id); exit;
            } catch (Throwable $erreur) {
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                foreach ($nouveauxChemins as $chemin) { if (is_file(__DIR__ . '/' . $chemin)) { unlink(__DIR__ . '/' . $chemin); } }
                if ($erreur instanceof RuntimeException && !($erreur instanceof PDOException)) { $erreurs[] = $erreur->getMessage(); }
                else { http_response_code(503); $erreurs[] = 'Traitement temporairement indisponible. Vérifie que la migration SQL de galerie a été exécutée.'; }
            }
        }
    }
    $photos = galeriePhotos($pdo, $vehicule);
    $couverture = photoPubliqueVehicule($vehicule['photo'], $id);
} catch (PDOException $erreur) {
    http_response_code(503); exit('Galerie indisponible. Exécute d’abord database/04_galerie_vehicules.sql dans Workbench.');
}
ouvrirPageAgence('Photos — ' . $vehicule['marque'] . ' ' . $vehicule['modele']);
?>
<?php if (is_string($message)): ?><div class="alert alert-success" role="status"><?= e($message) ?></div><?php endif; ?>
<?php if ($erreurs !== []): ?><div class="alert alert-danger" role="alert"><ul class="mb-0">
<?php foreach ($erreurs as $texte): ?><li><?= e($texte) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<section class="bloc mb-4"><h2 class="h4">Ajouter plusieurs photos</h2>
    <form action="proprietaire-photos.php?id=<?= $id ?>" method="post" enctype="multipart/form-data">
        <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf_galerie']) ?>"><input type="hidden" name="action" value="ajouter">
        <label for="photos" class="form-label">Sélectionne de 1 à 8 fichiers JPG ou PNG</label>
        <input type="file" id="photos" name="photos[]" class="form-control" accept=".jpg,.jpeg,.png" multiple required>
        <p class="small text-secondary mt-2">12 photos maximum par voiture. Chaque fichier : 5 Mo maximum,
            4 000 pixels par côté et 6 millions de pixels maximum. Les images sont réencodées en JPG.</p>
        <button type="submit" class="bouton-or">Ajouter à la galerie</button>
    </form>
</section>
<div class="row g-3">
<?php foreach ($photos as $photo): ?>
    <div class="col-12 col-md-6 col-lg-4"><section class="bloc h-100">
        <img src="<?= e($photo['chemin']) ?>" alt="<?= e($vehicule['marque'] . ' ' . $vehicule['modele']) ?>"
            class="img-fluid rounded mb-3" style="width:100%;aspect-ratio:3/2;object-fit:cover">
        <?php if ($photo['chemin'] === $couverture): ?><p class="texte-or fw-bold">Photo principale</p><?php endif; ?>
        <?php if ($photo['id'] !== null): ?>
            <form method="post" action="proprietaire-photos.php?id=<?= $id ?>" class="d-flex flex-wrap gap-2">
                <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf_galerie']) ?>">
                <input type="hidden" name="photo_id" value="<?= (int) $photo['id'] ?>">
                <?php if ($photo['chemin'] !== $couverture): ?>
                    <button class="bouton-or" name="action" value="principale" type="submit">Définir principale</button>
                    <button class="btn btn-outline-danger" name="action" value="retirer" type="submit">Retirer de la galerie</button>
                <?php endif; ?>
            </form>
        <?php else: ?><p class="small text-secondary">Photo historique conservée. Elle sera intégrée à la galerie au prochain ajout.</p><?php endif; ?>
    </section></div>
<?php endforeach; ?>
<?php if ($photos === []): ?><p>Aucune photo pour le moment.</p><?php endif; ?>
</div>
<p class="mt-4"><a class="text-dark" href="proprietaire-vehicule.php?id=<?= $id ?>">Modifier le véhicule</a>
    — <a class="text-dark" href="proprietaire-vehicules.php">Retour au parc</a></p>
<?php fermerPage(); ?>
