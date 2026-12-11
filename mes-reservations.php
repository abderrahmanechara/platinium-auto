<?php

declare(strict_types=1);
require __DIR__ . '/app/espace-client.php';
exigerClient($utilisateur);

$reservations = [];
$erreurChargement = false;
try {
    $requete = $pdo->prepare('SELECT r.id, r.date_debut, r.date_fin, r.statut,
        r.montant_location, r.duree_facturee_heures, v.marque, v.modele
        FROM reservations r INNER JOIN vehicules v ON v.id = r.vehicule_id
        WHERE r.client_id = :client ORDER BY r.date_creation DESC, r.id DESC');
    $requete->execute(['client' => $utilisateur['id']]);
    $reservations = $requete->fetchAll();
} catch (PDOException $erreur) {
    http_response_code(503);
    $erreurChargement = true;
}

$statuts = [
    'en_attente' => 'Dossier en attente', 'acceptee' => 'Acceptée — à payer',
    'confirmee' => 'Confirmée', 'en_cours' => 'En cours', 'terminee' => 'Terminée',
    'refusee' => 'Refusée', 'annulee' => 'Annulée',
];
ouvrirPage('Mes réservations');
?>
<p><a href="catalogue.php" class="bouton-or">Choisir un véhicule</a></p>
<?php if ($erreurChargement): ?>
    <div class="alert alert-warning" role="alert">Chargement temporairement indisponible.</div>
<?php elseif ($reservations === []): ?>
    <div class="bloc">Tu n’as pas encore de demande de réservation.</div>
<?php else: ?>
    <div class="row g-3">
    <?php foreach ($reservations as $reservation): ?>
        <div class="col-12"><article class="bloc">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
                <div>
                    <h2 class="h4"><?= e($reservation['marque'] . ' ' . $reservation['modele']) ?></h2>
                    <p class="mb-1">Demande n° <?= (int) $reservation['id'] ?>
                        — <?= e($statuts[$reservation['statut']] ?? $reservation['statut']) ?></p>
                    <p class="small text-secondary mb-1">
                        Du <?= e((new DateTimeImmutable($reservation['date_debut']))->format('d/m/Y à H:i')) ?>
                        au <?= e((new DateTimeImmutable($reservation['date_fin']))->format('d/m/Y à H:i')) ?>
                    </p>
                    <p class="mb-0"><?= (int) $reservation['duree_facturee_heures'] ?> h facturées
                        — <strong class="texte-or"><?= e(str_replace('.', ',', $reservation['montant_location'])) ?> DH</strong></p>
                </div>
                <div class="d-flex flex-wrap gap-2"><a href="dossier.php?id=<?= (int) $reservation['id'] ?>" class="bouton-or">Mon dossier et mes documents</a>
                <a href="annulation.php?id=<?= (int) $reservation['id'] ?>" class="btn btn-outline-secondary">Annulation et remboursement</a>
                <?php if ($reservation['statut'] === 'terminee'): ?>
                    <a href="recapitulatif.php?id=<?= (int) $reservation['id'] ?>" class="btn btn-outline-secondary">Récapitulatif final et PDF</a>
                <?php endif; ?>
</div>
            </div>
        </article></div>
    <?php endforeach; ?>
    </div>
<?php endif; ?>
<?php fermerPage(); ?>
