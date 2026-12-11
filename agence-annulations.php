<?php
declare(strict_types=1);
require __DIR__ . '/app/espace-agence.php';
if ($_SERVER['REQUEST_METHOD'] !== 'GET') { http_response_code(405); header('Allow: GET'); exit('Méthode non autorisée.'); }
$page = min(1000000, max(1, identifiant($_GET, 'page') ?: 1));
$erreur = false; $demandes = [];
try {
    $requete = $pdo->prepare("SELECT d.id, d.reservation_id, d.date_demande, u.prenom, u.nom, v.marque, v.modele
        FROM demandes_annulation d INNER JOIN reservations r ON r.id = d.reservation_id
        INNER JOIN utilisateurs u ON u.id = r.client_id INNER JOIN vehicules v ON v.id = r.vehicule_id
        WHERE d.statut = 'en_attente' ORDER BY d.date_demande, d.id LIMIT 21 OFFSET :offset");
    $requete->bindValue('offset', ($page - 1) * 20, PDO::PARAM_INT);
    $requete->execute(); $demandes=$requete->fetchAll();
} catch (PDOException $exception) { http_response_code(503); $erreur=true; }
$suivante = count($demandes) > 20; $demandes=array_slice($demandes,0,20);
ouvrirPageAgence('Demandes d’annulation');
?>
<p class="text-secondary">Les demandes restent en attente jusqu’à une décision de l’agence. Les plus anciennes sont présentées en premier.</p>
<?php if ($erreur): ?><div class="alert alert-warning">Chargement temporairement indisponible.</div>
<?php elseif ($demandes === []): ?><div class="bloc">Aucune demande sur cette page.</div>
<?php else: ?><div class="bloc table-responsive"><table class="table align-middle">
    <caption>Annulations en attente — page <?= $page ?></caption>
    <thead><tr><th scope="col">Dossier</th><th scope="col">Client</th><th scope="col">Voiture</th><th scope="col">Demande envoyée</th><th scope="col">Action</th></tr></thead><tbody>
    <?php foreach ($demandes as $demande): ?><tr>
        <td>N° <?= (int) $demande['reservation_id'] ?></td><td><?= e($demande['prenom'] . ' ' . $demande['nom']) ?></td>
        <td><?= e($demande['marque'] . ' ' . $demande['modele']) ?></td>
        <td><?= e((new DateTimeImmutable($demande['date_demande']))->format('d/m/Y H:i')) ?></td>
        <td><a class="bouton-or" href="agence-annulation.php?id=<?= (int) $demande['reservation_id'] ?>">Traiter</a></td>
    </tr><?php endforeach; ?></tbody></table></div>
<?php endif; ?>
<nav class="d-flex gap-3 mt-4" aria-label="Pagination des demandes">
<?php if ($page > 1): ?><a class="text-dark" href="agence-annulations.php?page=<?= $page - 1 ?>">Page précédente</a><?php endif; ?>
<?php if ($suivante): ?><a class="text-dark" href="agence-annulations.php?page=<?= $page + 1 ?>">Page suivante</a><?php endif; ?>
</nav>
<?php fermerPage(); ?>
