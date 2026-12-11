<?php
declare(strict_types=1);
require_once __DIR__ . '/retours.php';

function recapProduit(int $a, int $b): int
{
    if ($a < 0 || $b < 0 || ($b > 0 && $a > intdiv(PHP_INT_MAX - 10000, $b))) {
        throw new RuntimeException('Les montants enregistrés dépassent les limites du récapitulatif.');
    }
    return $a * $b;
}

function recapCalculer(array $reservation, array $frais, string $paiements, string $remboursements): array
{
    $location = retourDecimal((string) $reservation['montant_location'], 'Location', 10);
    $heures = filter_var($frais['heures_retard_facturees'], FILTER_VALIDATE_INT, ['options'=>['min_range'=>0]]);
    if ($heures === false) { throw new RuntimeException('Durée de retard enregistrée invalide.'); }
    $journalier = retourDecimal((string) $frais['tarif_journalier_applique'], 'Tarif', 8);
    $taux = retourDecimal((string) $frais['taux_retard_pourcentage'], 'Taux', 3);
    if ($taux > 10000) { throw new RuntimeException('Taux de retard enregistré invalide.'); }
    $retard = intdiv(recapProduit(recapProduit($heures, $journalier), $taux) + 5000, 10000);
    $litres = retourDecimal((string) $frais['litres_manquants'], 'Litres', 6);
    $prixLitre = retourDecimal((string) $frais['prix_litre_applique'], 'Prix du litre', 6);
    $carburant = intdiv(recapProduit($litres, $prixLitre) + 50, 100);
    $fixes = retourDecimal((string) $frais['frais_remise_niveau'], 'Frais fixes', 8);
    $paye = retourDecimal($paiements, 'Paiements', 12);
    $rembourse = retourDecimal($remboursements, 'Remboursements', 12);
    if ($rembourse > $paye) { throw new RuntimeException('Les remboursements dépassent les paiements enregistrés.'); }
    $total = $location + $retard + $carburant + $fixes;
    $net = $paye - $rembourse;
    return ['location'=>$location, 'retard'=>$retard, 'carburant'=>$carburant, 'fixes'=>$fixes,
        'supplements'=>$retard+$carburant+$fixes, 'total'=>$total, 'paye'=>$paye,
        'rembourse'=>$rembourse, 'net'=>$net, 'reste'=>max(0,$total-$net), 'excedent'=>max(0,$net-$total)];
}

function recapCharger(PDO $pdo, int $id, array $utilisateur): array
{
    if (!in_array($utilisateur['role'], ['client','employe','proprietaire'], true)) {
        throw new RuntimeException('Récapitulatif indisponible.');
    }
    $sql = 'SELECT r.*, u.prenom, u.nom, v.marque, v.modele, v.immatriculation
        FROM reservations r INNER JOIN utilisateurs u ON u.id = r.client_id
        INNER JOIN vehicules v ON v.id = r.vehicule_id WHERE r.id = :id';
    $params = ['id'=>$id];
    if ($utilisateur['role'] === 'client') { $sql .= ' AND r.client_id = :client'; $params['client']=$utilisateur['id']; }
    $requete=$pdo->prepare($sql); $requete->execute($params); $r=$requete->fetch(PDO::FETCH_ASSOC);
    if (!$r) { throw new RuntimeException('Récapitulatif introuvable.'); }
    if ($r['statut'] !== 'terminee') { throw new RuntimeException('Le récapitulatif final sera disponible après le retour enregistré par l’agence.'); }
    $requete=$pdo->prepare('SELECT * FROM frais_retour WHERE reservation_id = :id');
    $requete->execute(['id'=>$id]); $frais=$requete->fetch(PDO::FETCH_ASSOC);
    $requete=$pdo->prepare('SELECT * FROM etats_lieux WHERE reservation_id = :id ORDER BY id');
    $requete->execute(['id'=>$id]); $etats=[];
    foreach ($requete->fetchAll(PDO::FETCH_ASSOC) as $etat) { $etats[$etat['type_etat']]=$etat; }
    if (!$frais || !isset($etats['depart'],$etats['retour'])) { throw new RuntimeException('Les données de fin de location sont incomplètes. Contacte l’agence.'); }
    $requete=$pdo->prepare("SELECT COALESCE(SUM(montant),0) FROM paiements WHERE reservation_id = :id AND statut = 'reussi'");
    $requete->execute(['id'=>$id]); $paye=(string)$requete->fetchColumn();
    $requete=$pdo->prepare("SELECT COALESCE(SUM(rb.montant),0) FROM remboursements rb
        INNER JOIN paiements p ON p.id = rb.paiement_id WHERE p.reservation_id = :id AND rb.statut = 'reussi'");
    $requete->execute(['id'=>$id]); $rembourse=(string)$requete->fetchColumn();
    $requete=$pdo->prepare("SELECT COALESCE(SUM(montant),0) FROM paiements_supplements WHERE reservation_id = :id AND statut = 'reussi'");
    $requete->execute(['id'=>$id]); $supplements=(string)$requete->fetchColumn();
    $payeLocation=retourDecimal($paye,'Location payée',12);
    $payeSupplements=retourDecimal($supplements,'Suppléments payés',12);
    $montants=recapCalculer($r,$frais,retourNombreDecimal($payeLocation+$payeSupplements),$rembourse);
    $montants['paye_location']=$payeLocation;
    $montants['paye_supplements']=$payeSupplements;
    return ['reservation'=>$r,'frais'=>$frais,'depart'=>$etats['depart'],'retour'=>$etats['retour'], 'montants'=>$montants];
}

function recapE(string $texte): string { return htmlspecialchars($texte, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function recapHtml(array $donnees, string $dateGeneration): string
{
    ob_start();
    try { require __DIR__ . '/views/recapitulatif.php'; return ob_get_clean(); }
    catch (Throwable $erreur) { ob_end_clean(); throw $erreur; }
}

function recapPdf(string $html): string
{
    $options = new Dompdf\Options();
    $options->set('isRemoteEnabled', false);
    $options->set('isPhpEnabled', false);
    $options->set('defaultFont','DejaVu Sans');
    $pdf = new Dompdf\Dompdf($options); $pdf->loadHtml($html,'UTF-8');
    $pdf->setPaper('A4','portrait'); $pdf->render();
    return $pdf->output();
}
