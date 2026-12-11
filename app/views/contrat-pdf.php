<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<style>
@page { margin: 38px 42px 48px; }
body { font-family: "DejaVu Sans", sans-serif; font-size: 10px; color: #252628; line-height: 1.5; }
h1 { font-size: 25px; font-weight: normal; margin: 0 0 5px; }
h2 { font-size: 13px; margin: 16px 0 8px; }
h3 { font-size: 11px; margin: 14px 0 4px; }
p { margin: 5px 0; }
.marque { font-size: 19px; letter-spacing: 2px; }.or { color: #876326; }
.entete { border-bottom: 2px solid #b9924f; padding-bottom: 12px; margin-bottom: 16px; }
.mention { font-size: 8px; color: #646464; }.surtitre { font-size: 9px; letter-spacing: 1px; color: #876326; }
.bandeau { background: #f3ede2; border: 1px solid #e8e2d8; padding: 10px; margin: 12px 0; }
table { width: 100%; border-collapse: collapse; table-layout: fixed; }
td, th { padding: 5px 10px; text-align: left; vertical-align: top; overflow-wrap: break-word; }
.details td { border-bottom: 1px solid #e8e2d8; }.details .libelle { width: 35%; color: #626262; }
.prix th { background: #eee7db; }.prix td { border-bottom: 1px solid #e8e2d8; }
.total { background: #f3ede2; font-size: 12px; font-weight: bold; }
.signature { page-break-inside: avoid; }.signature td { height: 65px; border: 1px solid #e8e2d8; width: 50%; }
.page-suivante { page-break-before: always; }.note { color: #626262; font-size: 9px; }
</style>
</head>
<body>
<div class="entete">
    <div class="marque">PLATINIUM <span class="or">AUTO</span></div>
    <p class="mention">Agence fictive de location de voitures de luxe</p>
</div>
<p class="surtitre">DOCUMENT DE DÉMONSTRATION</p>
<h1>Contrat de location</h1>
<p>Référence : <strong><?= contratE($reference) ?></strong></p>
<p class="mention">Généré le <?= contratE((new DateTimeImmutable($dateGeneration))->format('d/m/Y à H:i')) ?>
    - Dossier n° <?= (int) $donnees['id'] ?></p>
<div class="bandeau">
    Dossier accepté après vérification documentaire. Ce PDF ne prouve ni le paiement,
    ni la signature du contrat, ni la confirmation définitive de la réservation.
</div>
<h2>01. Client et véhicule</h2>
<table class="details">
    <tr><td class="libelle">Client</td><td><?= contratE($donnees['prenom'] . ' ' . $donnees['nom']) ?></td></tr>
    <tr><td class="libelle">Email</td><td><?= contratE($donnees['email']) ?></td></tr>
    <tr><td class="libelle">Téléphone</td><td><?= contratE((string) $donnees['telephone']) ?></td></tr>
    <tr><td class="libelle">Véhicule</td><td><?= contratE($donnees['marque'] . ' ' . $donnees['modele']) ?></td></tr>
    <tr><td class="libelle">Immatriculation</td><td><?= contratE($donnees['immatriculation']) ?></td></tr>
</table>
<h2>02. Période et montant convenus</h2>
<table class="details">
    <tr><td class="libelle">Départ prévu</td><td><?= contratE((new DateTimeImmutable($donnees['date_debut']))->format('d/m/Y à H:i')) ?></td></tr>
    <tr><td class="libelle">Retour prévu</td><td><?= contratE((new DateTimeImmutable($donnees['date_fin']))->format('d/m/Y à H:i')) ?></td></tr>
    <tr><td class="libelle">Durée facturée</td><td><?= (int) $donnees['duree_facturee_heures'] ?> heures</td></tr>
</table>
<table class="prix" style="margin-top:12px">
    <tr><th>Tarification enregistrée</th><th style="width:32%">Montant</th></tr>
    <tr><td>Tarif de 24 heures</td><td><?= contratMontant($donnees['prix_24h_applique']) ?></td></tr>
    <tr><td>Tarif de 12 heures supplémentaires</td><td><?= contratMontant($donnees['prix_12h_applique']) ?></td></tr>
    <tr class="total"><td>Montant total de location prévu</td><td><?= contratMontant($donnees['montant_location']) ?></td></tr>
</table>
<p class="note">Montants en dirhams marocains (MAD). Les suppléments éventuels de retour sont distincts.
    L’heure contractuelle de retour reste celle indiquée ci-dessus, même si la durée facturée est arrondie.</p>
<h2>03. Signatures</h2>
<table class="signature"><tr><td>Le client<br><span class="mention">Date et signature</span></td>
    <td>Pour l’agence<br><span class="mention">Date et signature</span></td></tr></table>
<p class="mention">Document généré sans signature électronique. Les conditions du projet figurent en page 2.</p>

<div class="page-suivante">
<div class="entete"><div class="marque">PLATINIUM <span class="or">AUTO</span></div>
<p class="mention"><?= contratE($reference) ?> - Conditions du projet</p></div>
<h1>Conditions de location</h1>
<p class="note">Règles du projet pédagogique Platinium Auto. Cette version ne constitue pas
    un contrat commercial prêt à être utilisé par une agence réelle.</p>
<h3>1. Horaires et durée</h3>
<p>Les départs et retours prévus ont lieu entre 9 h et 18 h, selon l’heure locale de l’agence
    (Africa/Casablanca). La durée minimale est de 24 heures.</p>
<h3>2. Calcul du prix</h3>
<p>La facturation est réalisée par périodes de 24 heures, complétées si nécessaire par une tranche
    de 12 heures. Toute tranche supplémentaire commencée est due. Une location prévue de 25 heures
    est ainsi facturée 36 heures, sans reporter l’heure de retour prévue.</p>
<h3>3. Documents et confirmation</h3>
<p>Le dernier permis transmis et la dernière pièce d’identité doivent être validés par l’agence
    avant paiement. L’acceptation du dossier ne confirme pas la réservation. La disponibilité
    est revérifiée avant paiement ; un blocage temporaire de 15 minutes est alors prévu.</p>
<h3>4. Annulation avant départ</h3>
<p>Une demande faite au moins 24 heures avant le début prévu entraîne un remboursement intégral
    du montant de location déjà payé. Pour une demande faite moins de 24 heures avant le départ,
    ou une absence du client, le tarif du premier jour est retenu et le reste du montant payé est remboursé.
    La date de la demande détermine la règle applicable, et non sa date de traitement par l’employé.</p>
<h3>5. Retour anticipé et retard</h3>
<p>Après remise du véhicule, le montant total de la location prévue reste dû, même en cas de retour
    anticipé. Chaque heure de retard commencée est facturée à hauteur de 10 % du tarif journalier
    enregistré pour la réservation, à compter de l’heure contractuelle de retour.</p>
<h3>6. Carburant et kilométrage</h3>
<p>Le kilométrage est illimité. Le véhicule doit être rendu avec le même niveau de carburant qu’au
    départ. En cas de carburant manquant, les litres retenus sont facturés au prix du litre appliqué
    au retour, auquel s’ajoutent 100 DH de frais fixes de remise à niveau.
    Aucun de ces frais n’est appliqué si aucun carburant ne manque.</p>
<h3>7. Départ et retour</h3>
<p>L’employé enregistre les dates et heures réelles, le kilométrage, le niveau de carburant et les
    observations sur l’état du véhicule. Les suppléments éventuels font l’objet d’un décompte distinct.
    L’organisation d’un retour tardif hors horaires doit être précisée par l’agence.</p>
<div class="bandeau"><strong>Version de démonstration non signée.</strong><br>
    Les modalités d’assurance, de caution et de traitement des dommages ne sont pas définies dans
    cette version et devront être complétées avant toute utilisation commerciale.</div>
</div>
</body>
</html>
