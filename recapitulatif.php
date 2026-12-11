<?php
declare(strict_types=1);
require __DIR__ . '/app/espace-client.php';
require __DIR__ . '/app/recapitulatif.php';
if ($_SERVER['REQUEST_METHOD'] !== 'GET') { http_response_code(405); header('Allow: GET'); exit('Méthode non autorisée.'); }
$id=identifiant($_GET,'id'); $format=$_GET['format'] ?? 'html';
if (!$id || !is_string($format) || !in_array($format,['html','pdf'],true)) {
    http_response_code(400); exit('Paramètres invalides.');
}
try { $donnees=recapCharger($pdo,$id,$utilisateur); }
catch (PDOException $erreur) { http_response_code(503); exit('Récapitulatif temporairement indisponible.'); }
catch (RuntimeException $erreur) { http_response_code(404); exit(e($erreur->getMessage())); }
$generation=(new DateTimeImmutable('now',new DateTimeZone('Africa/Casablanca')))->format('d/m/Y H:i');
if ($format==='pdf') {
    try {
        require __DIR__ . '/vendor/autoload.php';
        $pdf=recapPdf(recapHtml($donnees,$generation));
    } catch (Throwable $erreur) { http_response_code(503); exit('Création du PDF temporairement indisponible.'); }
    header('Content-Type: application/pdf'); header('X-Content-Type-Options: nosniff');
    header('Content-Disposition: attachment; filename="recapitulatif-'.$id.'.pdf"');
    header('Content-Length: '.strlen($pdf)); session_write_close(); echo $pdf; exit;
}
ouvrirPage('Récapitulatif de fin de location');
$retour=in_array($utilisateur['role'],['employe','proprietaire'],true) ? 'agence-dossier.php' : 'dossier.php';
$r=$donnees['reservation']; $m=$donnees['montants'];
?>
<section class="bloc"><h2 class="h4"><?= e($r['marque'].' '.$r['modele']) ?> — dossier n° <?= $id ?></h2>
    <p>Client : <?= e($r['prenom'].' '.$r['nom']) ?></p>
    <dl class="row">
    <?php foreach (['location'=>'Location convenue','retard'=>'Frais de retard','carburant'=>'Carburant manquant','fixes'=>'Frais fixes carburant',
        'total'=>'Total','paye_location'=>'Location réglée','paye_supplements'=>'Suppléments réglés','paye'=>'Total des paiements réussis','rembourse'=>'Remboursements enregistrés','reste'=>'Reste à régler'] as $cle=>$libelle): ?>
        <dt class="col-12 col-sm-8"><?= e($libelle) ?></dt><dd class="col-12 col-sm-4"><?= retourMontant($m[$cle]) ?></dd>
    <?php endforeach; ?></dl>
    <?php if ($m['excedent']>0): ?><p>Excédent enregistré à vérifier : <?= retourMontant($m['excedent']) ?></p><?php endif; ?>
    <p class="text-secondary">Les paiements sont ceux enregistrés dans le projet, y compris les simulations.
        Le règlement des suppléments passe par une simulation distincte.</p>
    <?php if ($utilisateur['role']==='client' && $m['supplements']>0 && $m['paye_supplements']===0): ?>
        <a class="bouton-or mb-2" href="paiement-supplements.php?id=<?= $id ?>">Régler les suppléments</a>
    <?php endif; ?>
    <a class="bouton-or" href="recapitulatif.php?id=<?= $id ?>&amp;format=pdf">Télécharger le récapitulatif PDF</a>
</section>
<p class="mt-4"><a class="text-dark" href="<?= $retour ?>?id=<?= $id ?>">Retour au dossier</a></p>
<?php fermerPage(); ?>
