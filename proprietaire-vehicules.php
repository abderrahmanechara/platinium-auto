<?php
declare(strict_types=1);
require __DIR__ . '/app/espace-proprietaire.php';
require __DIR__ . '/app/photos-vehicules.php';
$recherche = $_GET['recherche'] ?? '';
$recherche = is_string($recherche) ? trim($recherche) : '';
if (strlen($recherche) > 200) { http_response_code(400); exit('Recherche trop longue.'); }
$page = min(1000000, max(1, identifiant($_GET, 'page') ?: 1));
$limite = 20; $offset = ($page - 1) * $limite;
$message = $_SESSION['parc_message'] ?? null; unset($_SESSION['parc_message']);
try {
    $condition = $recherche !== '' ? ' WHERE CONCAT(v.marque, " ", v.modele, " ", v.immatriculation) LIKE :recherche' : '';
    $requete = $pdo->prepare('SELECT COUNT(*) FROM vehicules v' . $condition);
    $requete->execute($recherche !== '' ? ['recherche' => '%' . $recherche . '%'] : []);
    $total = (int) $requete->fetchColumn();
    $requete = $pdo->prepare('SELECT v.*, c.nom AS categorie FROM vehicules v
        INNER JOIN categories c ON c.id = v.categorie_id' . $condition . '
        ORDER BY v.id DESC LIMIT :limite OFFSET :offset');
    if ($recherche !== '') { $requete->bindValue('recherche', '%' . $recherche . '%'); }
    $requete->bindValue('limite', $limite, PDO::PARAM_INT);
    $requete->bindValue('offset', $offset, PDO::PARAM_INT);
    $requete->execute(); $vehicules = $requete->fetchAll();
} catch (PDOException $erreur) { http_response_code(503); exit('Chargement du parc temporairement indisponible.'); }
ouvrirPageAgence('Parc automobile — propriétaire');
?>
<?php if (is_string($message)): ?><div class="alert alert-success" role="status"><?= e($message) ?></div><?php endif; ?>
<div class="d-flex flex-wrap gap-3 justify-content-between mb-4">
    <a class="bouton-or" href="proprietaire-vehicule.php">Ajouter un véhicule</a>
    <form method="get" action="proprietaire-vehicules.php" class="d-flex gap-2">
        <label class="visually-hidden" for="recherche">Marque, modèle ou immatriculation</label>
        <input id="recherche" name="recherche" class="form-control" value="<?= e($recherche) ?>" placeholder="Marque, modèle, immatriculation">
        <button class="bouton-or" type="submit">Rechercher</button>
    </form>
</div>
<p><?= $total ?> véhicule(s). « Actif » signifie proposé au catalogue, pas disponible à toutes les dates.</p>
<div class="bloc table-responsive"><table class="table align-middle">
    <caption>Parc automobile — page <?= $page ?></caption>
    <thead><tr><th scope="col">Photo</th><th scope="col">Véhicule</th><th scope="col">Catégorie</th>
        <th scope="col">24 h / 12 h</th><th scope="col">Catalogue</th><th scope="col">Action</th></tr></thead><tbody>
    <?php foreach ($vehicules as $vehicule): ?>
        <?php $photo = photoPubliqueVehicule($vehicule['photo'], (int) $vehicule['id']); ?>
        <tr><td><?php if ($photo): ?><img src="<?= e($photo) ?>" alt="<?= e($vehicule['marque'] . ' ' . $vehicule['modele']) ?>" width="110" height="75" style="object-fit:cover;border-radius:5px"><?php else: ?>Sans photo<?php endif; ?></td>
            <td><?= e($vehicule['marque'] . ' ' . $vehicule['modele']) ?><br><span class="small text-secondary"><?= e($vehicule['immatriculation']) ?></span></td>
            <td><?= e($vehicule['categorie']) ?></td><td><?= e(str_replace('.', ',', $vehicule['prix_24h'])) ?> DH<br><?= e(str_replace('.', ',', $vehicule['prix_12h'])) ?> DH</td>
            <td><?= (int) $vehicule['actif'] === 1 ? 'Actif' : 'Désactivé' ?></td>
            <td><a class="bouton-or" href="proprietaire-vehicule.php?id=<?= (int) $vehicule['id'] ?>">Modifier</a> <a class="btn btn-outline-secondary" href="proprietaire-photos.php?id=<?= (int) $vehicule['id'] ?>">Photos</a></td></tr>
    <?php endforeach; ?>
    <?php if ($vehicules === []): ?><tr><td colspan="6">Aucun véhicule trouvé.</td></tr><?php endif; ?>
    </tbody></table></div>
<nav class="d-flex gap-3 mt-4" aria-label="Pagination du parc">
    <?php if ($page > 1): ?><a class="text-dark" href="<?= e('proprietaire-vehicules.php?' . http_build_query(['recherche' => $recherche, 'page' => $page - 1])) ?>">Page précédente</a><?php endif; ?>
    <?php if ($offset + $limite < $total): ?><a class="text-dark" href="<?= e('proprietaire-vehicules.php?' . http_build_query(['recherche' => $recherche, 'page' => $page + 1])) ?>">Page suivante</a><?php endif; ?>
</nav>
<?php fermerPage(); ?>
