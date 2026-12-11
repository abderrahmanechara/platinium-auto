<?php

declare(strict_types=1);
require __DIR__ . '/app/espace-agence.php';
require __DIR__ . '/app/recherche-dossiers.php';

$statuts = [
    'en_attente' => 'En attente', 'acceptee' => 'Acceptée — à payer',
    'confirmee' => 'Confirmée', 'en_cours' => 'En cours', 'terminee' => 'Terminée',
    'refusee' => 'Refusée', 'annulee' => 'Annulée',
];
$filtre = $_GET['statut'] ?? 'en_attente';
if (!is_string($filtre) || ($filtre !== '' && !isset($statuts[$filtre]))) {
    http_response_code(400);
    exit('Filtre invalide.');
}
$recherche = $_GET['q'] ?? '';
if (!is_string($recherche) || strlen($recherche) > 400 || preg_match('//u', $recherche) !== 1) {
    http_response_code(400); exit('Recherche invalide ou trop longue (100 caractères maximum).');
}
$recherche = trim(preg_replace('/\s+/u', ' ', $recherche));
if (preg_match('/^.{0,100}$/usD', $recherche) !== 1) {
    http_response_code(400); exit('Recherche trop longue (100 caractères maximum).');
}
$page = max(1, min(1000000, identifiant($_GET, 'page') ?: 1));
$limite = 20;
$offset = ($page - 1) * $limite;
$dossiers = [];
$total = 0;
$erreurChargement = false;

try {
    $configuration = rechercheDossiersCondition($filtre, $recherche);
    $condition = $configuration['sql'];
    $jointures = ' FROM reservations r INNER JOIN utilisateurs u ON u.id = r.client_id
        INNER JOIN vehicules v ON v.id = r.vehicule_id';
    $requete = $pdo->prepare('SELECT COUNT(*)' . $jointures . $condition);
    $requete->execute($configuration['parametres']);
    $total = (int) $requete->fetchColumn();
    $page = min($page, max(1, (int) ceil($total / $limite)));
    $offset = ($page - 1) * $limite;

    $requete = $pdo->prepare('SELECT r.id, r.statut, r.date_debut, r.date_fin,
        r.montant_location, u.nom, u.prenom, u.email, v.marque, v.modele, v.immatriculation'
        . $jointures . $condition . '
        ORDER BY r.date_creation DESC, r.id DESC LIMIT :limite OFFSET :offset');
    foreach ($configuration['parametres'] as $cle => $valeur) {
        $requete->bindValue($cle, $valeur, is_int($valeur) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $requete->bindValue('limite', $limite, PDO::PARAM_INT);
    $requete->bindValue('offset', $offset, PDO::PARAM_INT);
    $requete->execute();
    $dossiers = $requete->fetchAll();
} catch (PDOException $erreur) {
    http_response_code(503);
    $erreurChargement = true;
}

ouvrirPageAgence('Gestion des dossiers');
?>
<p class="text-secondary">Vérifie les derniers documents transmis avant d’accepter un dossier.
    L’acceptation ne bloque pas le véhicule : la confirmation interviendra après paiement.</p>
<form action="agence.php" method="get" class="bloc mb-4 d-flex flex-wrap align-items-end gap-3">
    <div class="flex-grow-1" style="min-width:0"><label for="recherche" class="form-label">Rechercher un dossier</label>
        <input type="search" id="recherche" name="q" class="form-control" maxlength="100"
            value="<?= e($recherche) ?>" placeholder="N° de dossier, client, email ou voiture"
            aria-describedby="aide-recherche">
        <p id="aide-recherche" class="small text-secondary mt-2 mb-0">Exemples : #12, nom complet, email, Mercedes Classe E ou immatriculation.
            Choisis « Tous les statuts » pour chercher dans tous les dossiers.</p>
    </div>
    <div><label for="statut" class="form-label">Statut</label>
        <select id="statut" name="statut" class="form-select">
            <option value="">Tous les statuts</option>
            <?php foreach ($statuts as $valeur => $libelle): ?>
                <option value="<?= e($valeur) ?>" <?= $filtre === $valeur ? 'selected' : '' ?>><?= e($libelle) ?></option>
            <?php endforeach; ?>
        </select>
    </div><button class="bouton-or" type="submit">Rechercher</button>
    <a href="agence.php" class="text-dark">Réinitialiser</a>
</form>
<?php if ($erreurChargement): ?>
    <div class="alert alert-warning" role="alert">Chargement temporairement indisponible.</div>
<?php else: ?>
    <p role="status"><?= $total ?> dossier(s) trouvé(s)<?php if ($recherche !== ''): ?> pour « <?= e($recherche) ?> »<?php endif; ?>.</p>
    <?php if ($dossiers === []): ?>
        <div class="bloc">Aucun dossier ne correspond à la recherche et au statut sélectionnés.</div>
    <?php else: ?>
        <div class="bloc table-responsive"><table class="table align-middle">
            <caption>Demandes de location — page <?= $page ?></caption>
            <thead><tr><th scope="col">Référence</th><th scope="col">Client</th>
                <th scope="col">Véhicule</th><th scope="col">Période</th>
                <th scope="col">Statut</th><th scope="col">Action</th></tr></thead><tbody>
            <?php foreach ($dossiers as $dossier): ?>
                <tr><td>N° <?= (int) $dossier['id'] ?></td>
                    <td><?= e($dossier['prenom'] . ' ' . $dossier['nom']) ?><br><small class="text-secondary"><?= e($dossier['email']) ?></small></td>
                    <td><?= e($dossier['marque'] . ' ' . $dossier['modele']) ?><br><small class="text-secondary"><?= e($dossier['immatriculation']) ?></small></td>
                    <td><?= e((new DateTimeImmutable($dossier['date_debut']))->format('d/m/Y H:i')) ?><br>
                        <?= e((new DateTimeImmutable($dossier['date_fin']))->format('d/m/Y H:i')) ?></td>
                    <td><?= e($statuts[$dossier['statut']]) ?></td>
                    <td><a class="bouton-or" href="agence-dossier.php?id=<?= (int) $dossier['id'] ?>">Ouvrir</a></td></tr>
            <?php endforeach; ?>
            </tbody></table></div>
    <?php endif; ?>
    <nav class="d-flex gap-3 mt-4" aria-label="Pagination des dossiers">
        <?php if ($page > 1): ?>
            <a class="text-dark" href="<?= e('agence.php?' . http_build_query(['statut' => $filtre, 'q' => $recherche, 'page' => $page - 1])) ?>">Page précédente</a>
        <?php endif; ?>
        <?php if ($offset + $limite < $total): ?>
            <a class="text-dark" href="<?= e('agence.php?' . http_build_query(['statut' => $filtre, 'q' => $recherche, 'page' => $page + 1])) ?>">Page suivante</a>
        <?php endif; ?>
    </nav>
<?php endif; ?>
<?php fermerPage(); ?>
