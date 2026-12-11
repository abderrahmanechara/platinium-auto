<?php
declare(strict_types=1);
require __DIR__ . '/app/espace-proprietaire.php';
require __DIR__ . '/app/parc.php';
require __DIR__ . '/app/galerie-vehicules.php';
$id = isset($_GET['id']) ? identifiant($_GET, 'id') : null;
if ($id === 0) { http_response_code(400); exit('Identifiant invalide.'); }
$estPost = $_SERVER['REQUEST_METHOD'] === 'POST';
if (!$estPost && $_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405); header('Allow: GET, POST'); exit('Méthode non autorisée.');
}
$erreurs = []; $vehicule = null;
$initial = ['marque' => '', 'modele' => '', 'immatriculation' => '', 'categorie_id' => '',
    'transmission' => 'automatique', 'carburant' => 'essence', 'nombre_places' => '5',
    'kilometrage' => '0', 'prix_24h' => '', 'prix_12h' => '', 'description' => '', 'actif' => '1'];
if (!isset($_SESSION['csrf_parc'])) { $_SESSION['csrf_parc'] = bin2hex(random_bytes(32)); }
try {
    $categories = $pdo->query('SELECT id, nom FROM categories ORDER BY nom')->fetchAll();
    if ($id !== null) {
        $requete = $pdo->prepare('SELECT * FROM vehicules WHERE id = :id');
        $requete->execute(['id' => $id]); $vehicule = $requete->fetch();
        if (!$vehicule) { http_response_code(404); exit('Véhicule introuvable.'); }
        $initial = $vehicule;
    }
} catch (PDOException $erreur) { http_response_code(503); exit('Chargement temporairement indisponible.'); }
$saisie = $estPost ? $_POST : $initial;
$nouvellePhoto = null;
if ($estPost) {
    $jeton = $_POST['csrf'] ?? '';
    if (!is_string($jeton) || !hash_equals($_SESSION['csrf_parc'], $jeton)) {
        $erreurs[] = 'Formulaire expiré. Actualise la page.';
    } else {
        try {
            $donnees = parcValider($saisie);
            if (!in_array($donnees['categorie_id'], array_map('intval', array_column($categories, 'id')), true)) {
                throw new RuntimeException('La catégorie sélectionnée n’existe pas.');
            }
            if (isset($_FILES['photo']) && !is_array($_FILES['photo'])) {
                throw new RuntimeException('Photo invalide.');
            }
            $nouvellePhoto = parcPhoto($_FILES['photo'] ?? null, __DIR__);
            $pdo->beginTransaction();
            if ($id !== null) {
                $requete = $pdo->prepare('SELECT * FROM vehicules WHERE id = :id FOR UPDATE');
                $requete->execute(['id' => $id]); $actuel = $requete->fetch();
                if (!$actuel) { throw new RuntimeException('Le véhicule n’existe plus.'); }
                if ($donnees['kilometrage'] < (int) $actuel['kilometrage']) {
                    throw new RuntimeException('Le kilométrage ne peut pas diminuer.');
                }
                $requete = $pdo->prepare("SELECT statut FROM reservations WHERE vehicule_id = :id
                    AND statut IN ('acceptee', 'confirmee', 'en_cours')");
                $requete->execute(['id' => $id]); $statuts = $requete->fetchAll(PDO::FETCH_COLUMN);
                if ($statuts !== []) {
                    foreach (['categorie_id', 'marque', 'modele', 'immatriculation', 'transmission', 'carburant', 'nombre_places'] as $champ) {
                        if ((string) $donnees[$champ] !== (string) $actuel[$champ]) {
                            throw new RuntimeException('Un dossier accepté, confirmé ou en cours utilise ce véhicule : ses caractéristiques ne peuvent pas être changées pour le moment.');
                        }
                    }
                }
                if (in_array('en_cours', $statuts, true) && $donnees['kilometrage'] !== (int) $actuel['kilometrage']) {
                    throw new RuntimeException('Pendant une location, le compteur doit être actualisé via le départ ou le retour.');
                }
                if ($donnees['actif'] === 0) {
                    if (in_array('confirmee', $statuts, true) || in_array('en_cours', $statuts, true)) {
                        throw new RuntimeException('Le véhicule a une location confirmée ou en cours. Traite les dossiers avant de le retirer du catalogue. Pour une panne urgente, utilise une indisponibilité prioritaire.');
                    }
                    $requete = $pdo->prepare("SELECT b.id FROM blocages_paiement b INNER JOIN reservations r ON r.id = b.reservation_id
                        WHERE r.vehicule_id = :id AND r.statut = 'acceptee' AND b.statut = 'actif'
                        AND b.date_expiration > :date LIMIT 1");
                    $requete->execute(['id' => $id, 'date' => (new DateTimeImmutable('now', new DateTimeZone('Africa/Casablanca')))->format('Y-m-d H:i:s')]);
                    if ($requete->fetchColumn() !== false) { throw new RuntimeException('Un paiement bloque actuellement ce véhicule. Réessaie après son traitement ou son expiration.'); }
                }
                if ($nouvellePhoto !== null) {
                    $anciennePhoto = photoPubliqueVehicule($actuel['photo'], $id);
                    if ($anciennePhoto !== null) {
                        $sync = $pdo->prepare('INSERT INTO photos_vehicules (vehicule_id, chemin, legende, ordre)
                            SELECT :vehicule, :chemin, :legende, 0 WHERE NOT EXISTS
                            (SELECT 1 FROM photos_vehicules WHERE chemin = :controle)');
                        $sync->execute(['vehicule' => $id, 'chemin' => $anciennePhoto,
                            'legende' => 'Vue conservée', 'controle' => $anciennePhoto]);
                    }
                }
                $donnees['photo'] = $nouvellePhoto ?? $actuel['photo'];
                $donnees['id'] = $id;
                $requete = $pdo->prepare('UPDATE vehicules SET categorie_id = :categorie_id,
                    marque = :marque, modele = :modele, immatriculation = :immatriculation,
                    transmission = :transmission, carburant = :carburant, nombre_places = :nombre_places,
                    kilometrage = :kilometrage, prix_24h = :prix_24h, prix_12h = :prix_12h,
                    photo = :photo, description = :description, actif = :actif WHERE id = :id');
                $requete->execute($donnees);
                $message = 'Véhicule modifié. Les tarifs des réservations existantes restent inchangés.';
            } else {
                $donnees['photo'] = $nouvellePhoto;
                $requete = $pdo->prepare('INSERT INTO vehicules
                    (categorie_id, marque, modele, immatriculation, transmission, carburant,
                    nombre_places, kilometrage, prix_24h, prix_12h, photo, description, actif)
                    VALUES (:categorie_id, :marque, :modele, :immatriculation, :transmission, :carburant,
                    :nombre_places, :kilometrage, :prix_24h, :prix_12h, :photo, :description, :actif)');
                $requete->execute($donnees); $id = (int) $pdo->lastInsertId();
                $message = 'Véhicule ajouté au parc.';
            }
            if ($nouvellePhoto !== null) {
                $compter = $pdo->prepare('SELECT COUNT(*) FROM photos_vehicules WHERE vehicule_id = :id');
                $compter->execute(['id' => $id]);
                if ((int) $compter->fetchColumn() >= 12) {
                    throw new RuntimeException('La galerie contient déjà 12 photos. Retire une vue depuis le bouton Photos avant d’en ajouter une autre.');
                }
                $sync = $pdo->prepare('INSERT INTO photos_vehicules (vehicule_id, chemin, legende, ordre)
                    VALUES (:vehicule, :chemin, :legende, 1)');
                $sync->execute(['vehicule' => $id, 'chemin' => $nouvellePhoto,
                    'legende' => $donnees['marque'] . ' ' . $donnees['modele']]);
            }
            $requete = $pdo->prepare('INSERT INTO historique_actions
                (utilisateur_id, action, entite, entite_id, description)
                VALUES (:auteur, :action, :entite, :id, :description)');
            $requete->execute(['auteur' => $utilisateur['id'], 'action' => $vehicule ? 'vehicule_modifie' : 'vehicule_ajoute',
                'entite' => 'vehicule', 'id' => $id, 'description' => $message]);
            $pdo->commit(); $nouvellePhoto = null;
            $_SESSION['parc_message'] = $message;
            $_SESSION['csrf_parc'] = bin2hex(random_bytes(32));
            header('Location: proprietaire-vehicules.php'); exit;
        } catch (Throwable $erreur) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            if ($nouvellePhoto !== null && is_file(__DIR__ . '/' . $nouvellePhoto)) { unlink(__DIR__ . '/' . $nouvellePhoto); }
            if ($erreur instanceof PDOException && (int) ($erreur->errorInfo[1] ?? 0) === 1062) {
                $erreurs[] = 'Cette immatriculation est déjà utilisée.';
            } elseif ($erreur instanceof RuntimeException && !($erreur instanceof PDOException)) {
                $erreurs[] = $erreur->getMessage();
            } else { http_response_code(503); $erreurs[] = 'Enregistrement temporairement indisponible.'; }
        }
    }
}
$valeur = static function (string $nom) use ($saisie): string {
    $v = $saisie[$nom] ?? ''; return is_string($v) || is_int($v) ? (string) $v : '';
};
$photo = $vehicule ? photoPubliqueVehicule($vehicule['photo'], (int) $vehicule['id']) : null;
ouvrirPageAgence($vehicule ? 'Modifier le véhicule' : 'Ajouter un véhicule');
?>
<?php if ($erreurs !== []): ?><div class="alert alert-danger" role="alert"><ul class="mb-0">
<?php foreach ($erreurs as $message): ?><li><?= e($message) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<?php if ($vehicule): ?><p><a class="bouton-or" href="proprietaire-photos.php?id=<?= (int) $vehicule['id'] ?>">Gérer toutes les photos</a></p><?php endif; ?>
<section class="bloc">
    <p class="text-secondary">Les tarifs modifiés s’appliquent aux nouvelles demandes, sans changer le prix convenu des réservations existantes.</p>
    <form method="post" enctype="multipart/form-data" action="proprietaire-vehicule.php<?= $vehicule ? '?id=' . (int) $vehicule['id'] : '' ?>">
        <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf_parc']) ?>">
        <div class="row g-3">
            <?php foreach (['marque' => 'Marque', 'modele' => 'Modèle', 'immatriculation' => 'Immatriculation'] as $champ => $libelle): ?>
                <div class="col-12 col-md-4"><label class="form-label" for="<?= e($champ) ?>"><?= e($libelle) ?></label>
                    <input id="<?= e($champ) ?>" name="<?= e($champ) ?>" class="form-control" maxlength="<?= $champ === 'immatriculation' ? 30 : 100 ?>" value="<?= e($valeur($champ)) ?>" required></div>
            <?php endforeach; ?>
            <div class="col-12 col-md-4"><label for="categorie" class="form-label">Catégorie</label><select id="categorie" name="categorie_id" class="form-select" required>
                <option value="">Choisir</option><?php foreach ($categories as $c): ?><option value="<?= (int) $c['id'] ?>" <?= $valeur('categorie_id') === (string) $c['id'] ? 'selected' : '' ?>><?= e($c['nom']) ?></option><?php endforeach; ?></select></div>
            <div class="col-12 col-md-4"><label for="transmission" class="form-label">Transmission</label><select id="transmission" name="transmission" class="form-select">
                <?php foreach (['automatique' => 'Automatique', 'manuelle' => 'Manuelle'] as $cle => $libelle): ?><option value="<?= e($cle) ?>" <?= $valeur('transmission') === $cle ? 'selected' : '' ?>><?= e($libelle) ?></option><?php endforeach; ?></select></div>
            <div class="col-12 col-md-4"><label for="carburant" class="form-label">Motorisation</label><select id="carburant" name="carburant" class="form-select">
                <?php foreach (['essence' => 'Essence', 'diesel' => 'Diesel', 'hybride' => 'Hybride', 'electrique' => 'Électrique'] as $cle => $libelle): ?><option value="<?= e($cle) ?>" <?= $valeur('carburant') === $cle ? 'selected' : '' ?>><?= e($libelle) ?></option><?php endforeach; ?></select></div>
            <?php foreach (['nombre_places' => ['Places', 1, 9, '1'], 'kilometrage' => ['Kilométrage', 0, 4294967295, '1'], 'prix_24h' => ['Tarif 24 h (DH)', '0.01', '99999999.99', '0.01'], 'prix_12h' => ['Tarif 12 h supplémentaires (DH)', '0.01', '99999999.99', '0.01']] as $champ => $regles): ?>
                <div class="col-12 col-md-6 col-lg-3"><label class="form-label" for="<?= e($champ) ?>"><?= e($regles[0]) ?></label>
                    <input type="number" id="<?= e($champ) ?>" name="<?= e($champ) ?>" class="form-control"
                        min="<?= e((string) $regles[1]) ?>" max="<?= e((string) $regles[2]) ?>" step="<?= e($regles[3]) ?>" value="<?= e($valeur($champ)) ?>" required></div>
            <?php endforeach; ?>
            <div class="col-12"><label for="description" class="form-label">Description</label><textarea id="description" name="description" class="form-control" rows="4" maxlength="12000"><?= e($valeur('description')) ?></textarea></div>
            <div class="col-12"><label for="photo" class="form-label">Photo du véhicule — JPG ou PNG, 5 Mo maximum</label>
                <input id="photo" name="photo" type="file" class="form-control" accept=".jpg,.jpeg,.png">
                <p class="small text-secondary mt-2">Maximum 4 000 pixels par côté et 6 millions de pixels. La photo est réencodée en JPG et réduite à 1 600 pixels si nécessaire.
                    Lors d’une modification, laisse ce champ vide pour conserver la photo actuelle.</p>
                <?php if ($photo): ?><img src="<?= e($photo) ?>" alt="Photo actuelle" width="240" class="img-fluid rounded mb-3"><?php endif; ?></div>
        </div>
        <div class="form-check my-3"><input id="actif" name="actif" type="checkbox" value="1" class="form-check-input" <?= $valeur('actif') === '1' ? 'checked' : '' ?>>
            <label for="actif" class="form-check-label">Proposer ce véhicule au catalogue</label></div>
        <p class="small text-secondary">Une désactivation ne supprime aucune donnée. Elle est refusée si une location confirmée/en cours ou un paiement actif utilise le véhicule.</p>
        <button type="submit" class="bouton-or">Enregistrer le véhicule</button>
    </form>
</section>
<p class="mt-4"><a class="text-dark" href="proprietaire-vehicules.php">Retour au parc</a></p>
<?php fermerPage(); ?>
