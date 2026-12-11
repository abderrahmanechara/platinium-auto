<?php
declare(strict_types=1);
require __DIR__ . '/app/espace-agence.php';
require __DIR__ . '/app/tableau-de-bord.php';
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405); header('Allow: GET'); exit('Méthode non autorisée.');
}
$instant = new DateTimeImmutable('now', new DateTimeZone('Africa/Casablanca'));
$donnees = null;
try { $donnees = chargerTableauBord($pdo, $instant); }
catch (PDOException $erreur) { http_response_code(503); }
ouvrirPageAgence('Tableau de bord');
?>
<p class="text-secondary">Situation au <?= e($instant->format('d/m/Y à H:i')) ?> — heure du Maroc.
    <a href="tableau-de-bord.php" class="text-dark">Actualiser</a></p>
<?php if ($donnees === null): ?>
    <div class="alert alert-warning" role="alert">Le tableau de bord est temporairement indisponible. Réessaie plus tard.</div>
<?php else:
    $r = $donnees['reservations'];
    $cartes = [
        ['Dossiers en attente', $r['en_attente'], 'agence.php?statut=en_attente', 'Vérifier les demandes'],
        ['Acceptées, à payer', $r['acceptees'], 'agence.php?statut=acceptee', 'Voir les dossiers'],
        ['Locations en cours', $r['en_cours'], 'agence.php?statut=en_cours', 'Suivre les locations'],
        ['Départs aujourd’hui', $r['departs'], '#departs', 'Voir les départs'],
        ['Retours attendus aujourd’hui', $r['retours'], '#retours', 'Voir les retours'],
        ['Retours en retard', $r['retards'], '#retards', 'Voir les retards'],
        ['Annulations à traiter', $donnees['annulations']['total'], 'agence-annulations.php', 'Traiter les demandes'],
        ['Suppléments à régler', $donnees['supplements']['a_regler'], 'agence-supplements.php', 'Suivre les règlements'],
        ['Règlements à vérifier', $donnees['supplements']['a_verifier'], 'agence-supplements.php?filtre=a_verifier', 'Vérifier les écarts'],

    ];
?>
<div class="row g-3 mb-4">
<?php foreach ($cartes as [$titre, $nombre, $lien, $action]): ?>
    <div class="col-12 col-sm-6 col-lg-4"><section class="bloc h-100">
        <h2 class="h5"><?= e($titre) ?></h2><p class="display-6 texte-or fw-bold"><?= (int) $nombre ?></p>
        <a href="<?= e($lien) ?>" class="text-dark"><?= e($action) ?></a>
    </section></div>
<?php endforeach; ?>
</div>
<section class="bloc mb-4"><h2 class="h4">État du parc</h2>
    <p><strong><?= (int) $donnees['parc']['total'] ?></strong> véhicule(s) enregistrés,
        dont <strong><?= (int) $donnees['parc']['actifs'] ?></strong> proposés au catalogue.</p>
    <p><strong><?= (int) $donnees['interventions']['vehicules'] ?></strong> véhicule(s) avec une intervention commencée non clôturée.</p>
    <p class="small text-secondary">Un véhicule proposé au catalogue peut être réservé ou immobilisé.
        La disponibilité se vérifie pour les dates demandées dans le catalogue.</p>
    <a class="text-dark" href="agence-indisponibilites.php">Gérer le nettoyage, les révisions et les réparations</a>
</section>
<?php foreach ([
    ['departs', 'Départs confirmés aujourd’hui', 'date_debut', (int) $r['departs']],
    ['retours', 'Retours attendus aujourd’hui', 'date_fin', (int) $r['retours']],
    ['retards', 'Retours en retard', 'date_fin', (int) $r['retards']],
] as [$cle, $titre, $champDate, $total]): ?>
    <section id="<?= e($cle) ?>" class="bloc mb-4">
        <h2 class="h4"><?= e($titre) ?></h2>
        <?php if ($donnees[$cle] === []): ?><p class="mb-0">Aucun dossier à afficher.</p>
        <?php else: ?>
            <div class="table-responsive"><table class="table align-middle">
                <caption><?= min(10, $total) ?> dossier(s) affichés sur <?= $total ?>.
                    Les listes présentent les 10 premiers dossiers, du plus ancien au plus récent.</caption>
                <thead><tr><th scope="col">Dossier</th><th scope="col">Client</th><th scope="col">Véhicule</th>
                    <th scope="col">Date prévue</th><th scope="col">Action</th></tr></thead><tbody>
                <?php foreach ($donnees[$cle] as $dossier): ?>
                    <tr><td>N° <?= (int) $dossier['id'] ?></td>
                        <td><?= e($dossier['prenom'] . ' ' . $dossier['nom']) ?></td>
                        <td><?= e($dossier['marque'] . ' ' . $dossier['modele']) ?></td>
                        <td><?= e((new DateTimeImmutable($dossier[$champDate]))->format('d/m/Y H:i')) ?></td>
                        <td><a class="bouton-or" href="agence-dossier.php?id=<?= (int) $dossier['id'] ?>">Ouvrir</a></td></tr>
                <?php endforeach; ?>
                </tbody></table></div>
            <a class="text-dark" href="agence.php?statut=<?= $cle === 'departs' ? 'confirmee' : 'en_cours' ?>">Consulter tous les dossiers de ce statut</a>
        <?php endif; ?>
    </section>
<?php endforeach; ?>
<?php endif; ?>
<?php fermerPage(); ?>
