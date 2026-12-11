<?php
$r=$donnees['reservation']; $f=$donnees['frais']; $m=$donnees['montants'];
$date = static fn(string $d): string => (new DateTimeImmutable($d))->format('d/m/Y H:i');
?>
<!doctype html><html lang="fr"><head><meta charset="utf-8"><title>Récapitulatif de location</title>
<style>
@page{margin:32px 38px}body{font-family:"DejaVu Sans",sans-serif;font-size:11px;color:#25272a;line-height:1.5;margin:0}
h1{font-size:23px;margin:5px 0 6px}h2{font-size:14px;margin:20px 0 8px;color:#795c2c}.marque{font-size:16px;font-weight:bold;letter-spacing:2px;color:#795c2c}
.discret{color:#666;font-size:10px}.entete{border-bottom:2px solid #b18b50;padding-bottom:14px}.resume{background:#f6f2eb;padding:12px;margin-top:16px;overflow-wrap:anywhere}
table{width:100%;border-collapse:collapse;table-layout:fixed}th,td{text-align:left;padding:8px;border-bottom:1px solid #e5dfd5;vertical-align:top;overflow-wrap:anywhere}th{background:#f6f2eb}.nombre{text-align:right;width:28%}.total{font-weight:bold;font-size:13px;background:#f6f2eb}
.note{border-top:1px solid #ddd;margin-top:20px;padding-top:12px}.bloc{page-break-inside:avoid}
</style></head><body>
<div class="entete"><div class="marque">PLATINIUM AUTO</div><h1>Récapitulatif de fin de location</h1>
    <div class="discret">Référence REC-<?= (int)$r['id'] ?> · Édité le <?= recapE($dateGeneration) ?></div></div>
<div class="resume">
    <strong>Client :</strong> <?= recapE($r['prenom'].' '.$r['nom']) ?><br>
    <strong>Véhicule :</strong> <?= recapE($r['marque'].' '.$r['modele']) ?> - <?= recapE($r['immatriculation']) ?><br>
    <strong>Période prévue :</strong> <?= recapE($date($r['date_debut'])) ?> au <?= recapE($date($r['date_fin'])) ?><br>
    <strong>Durée facturée :</strong> <?= (int)$r['duree_facturee_heures'] ?> h · Location terminée
</div>
<div class="bloc"><h2>Départ et retour constatés</h2>
<table><thead><tr><th>Constat</th><th>Date et heure</th><th>Compteur</th><th>Carburant</th></tr></thead><tbody>
<?php foreach (['depart'=>'Départ','retour'=>'Retour'] as $cle=>$libelle): ?><tr>
    <td><?= $libelle ?></td><td><?= recapE($date($donnees[$cle]['date_constat'])) ?></td>
    <td><?= number_format((int)$donnees[$cle]['kilometrage'],0,',',' ') ?> km</td><td><?= (int)$donnees[$cle]['carburant_pourcentage'] ?> %</td>
</tr><?php endforeach; ?></tbody></table></div>
<div class="bloc"><h2>Montants enregistrés</h2><table><thead><tr><th>Poste</th><th class="nombre">Montant</th></tr></thead><tbody>
<tr><td>Location convenue</td><td class="nombre"><?= retourMontant($m['location']) ?></td></tr>
<tr><td>Retard : <?= (int)$f['heures_retard_facturees'] ?> h × <?= recapE((string)$f['taux_retard_pourcentage']) ?> % du tarif journalier de <?= retourMontant(retourDecimal((string)$f['tarif_journalier_applique'],'Tarif',8)) ?></td><td class="nombre"><?= retourMontant($m['retard']) ?></td></tr>
<tr><td>Carburant : <?= recapE((string)$f['litres_manquants']) ?> L × <?= recapE((string)$f['prix_litre_applique']) ?> DH/L</td><td class="nombre"><?= retourMontant($m['carburant']) ?></td></tr>
<tr><td>Frais fixes de remise à niveau du carburant</td><td class="nombre"><?= retourMontant($m['fixes']) ?></td></tr>
<tr class="total"><td>Total de la location et des suppléments</td><td class="nombre"><?= retourMontant($m['total']) ?></td></tr>
</tbody></table></div>
<div class="bloc"><h2>Suivi des paiements</h2><table><tbody>
<tr><td>Location réglée</td><td class="nombre"><?= retourMontant($m['paye_location']) ?></td></tr>
<tr><td>Suppléments réglés</td><td class="nombre"><?= retourMontant($m['paye_supplements']) ?></td></tr>
<tr><td>Paiements réussis enregistrés</td><td class="nombre"><?= retourMontant($m['paye']) ?></td></tr>
<tr><td>Remboursements réussis enregistrés</td><td class="nombre"><?= retourMontant($m['rembourse']) ?></td></tr>
<tr class="total"><td>Reste à régler selon les enregistrements</td><td class="nombre"><?= retourMontant($m['reste']) ?></td></tr>
<?php if ($m['excedent']>0): ?><tr><td>Excédent enregistré à vérifier par l’agence</td><td class="nombre"><?= retourMontant($m['excedent']) ?></td></tr><?php endif; ?>
</tbody></table></div>
<p class="note discret">Document de démonstration généré depuis les données de la réservation.
Les paiements simulés ne constituent pas un transfert réel d’argent. Le règlement simulé des suppléments est enregistré séparément.
Ce récapitulatif ne remplace pas une facture fiscale. Il reflète les données disponibles à sa date d’édition.</p>
</body></html>
