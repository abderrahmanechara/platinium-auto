<?php
declare(strict_types=1);
require_once __DIR__ . '/recapitulatif.php';

function traiterSupplement(PDO $pdo, int $id, int $vehiculeId, int $client,
    string $action, int $tentativeId, string $maintenant): string
{
    if (!$pdo->inTransaction()) { throw new LogicException('Transaction obligatoire.'); }
    if (!in_array($action,['demarrer','reussir','echouer'],true)) { throw new RuntimeException('Action invalide.'); }
    $q=$pdo->prepare('SELECT id FROM vehicules WHERE id = :id FOR UPDATE');
    $q->execute(['id'=>$vehiculeId]);
    if ($q->fetchColumn()===false) { throw new RuntimeException('Véhicule introuvable.'); }
    $q=$pdo->prepare('SELECT * FROM reservations WHERE id = :id AND client_id = :client FOR UPDATE');
    $q->execute(['id'=>$id,'client'=>$client]); $r=$q->fetch(PDO::FETCH_ASSOC);
    if (!$r || (int)$r['vehicule_id']!==$vehiculeId || $r['statut']!=='terminee') {
        throw new RuntimeException('Le règlement exige une location terminée appartenant à ton compte.');
    }
    $q=$pdo->prepare('SELECT * FROM frais_retour WHERE reservation_id = :id FOR UPDATE');
    $q->execute(['id'=>$id]);
    if (!$q->fetch()) { throw new RuntimeException('Les frais de retour ne sont pas encore enregistrés.'); }
    $q=$pdo->prepare('SELECT * FROM paiements_supplements WHERE reservation_id = :id ORDER BY id DESC FOR UPDATE');
    $q->execute(['id'=>$id]); $tentatives=$q->fetchAll(PDO::FETCH_ASSOC); $selection=null; $enAttente=null;
    foreach($tentatives as $t) {
        if ((int)$t['id']===$tentativeId) { $selection=$t; }
        if ($t['statut']==='en_attente' && $enAttente===null) { $enAttente=$t; }
        if ($t['statut']==='reussi') {
            if ($action==='demarrer' || (int)$t['id']===$tentativeId) { return 'Les suppléments sont déjà réglés. Aucun nouveau paiement créé.'; }
            throw new RuntimeException('Les suppléments sont déjà réglés par une autre tentative.');
        }
    }
    $donnees=recapCharger($pdo,$id,['role'=>'client','id'=>$client]);
    $montant=$donnees['montants']['supplements'];
    if ($montant<=0) { throw new RuntimeException('Aucun supplément à régler pour cette location.'); }
    if ($montant>999999999999) { throw new RuntimeException('Le montant des suppléments nécessite une vérification manuelle.'); }
    // Les suppléments ne compensent pas un paiement de location manquant ou remboursé.
    $q=$pdo->prepare("SELECT COALESCE(SUM(montant),0) FROM paiements WHERE reservation_id = :id AND statut = 'reussi'");
    $q->execute(['id'=>$id]); $base=retourDecimal((string)$q->fetchColumn(),'Paiements',12);
    if ($base!==$donnees['montants']['location'] || $donnees['montants']['rembourse']!==0) {
        throw new RuntimeException('Le paiement initial ou un remboursement doit être vérifié par l’agence avant de régler les suppléments.');
    }
    $decimal=retourNombreDecimal($montant);
    if ($action==='demarrer') {
        if ($enAttente!==null) {
            if (retourDecimal((string)$enAttente['montant'],'Montant',10)===$montant) { return 'Une tentative attend déjà ta simulation de résultat.'; }
            $q=$pdo->prepare("UPDATE paiements_supplements SET statut = 'annule' WHERE reservation_id = :id AND statut = 'en_attente'");
            $q->execute(['id'=>$id]);
        }
        $q=$pdo->prepare("INSERT INTO paiements_supplements (reservation_id, reference_interne, montant, statut, mode_test)
            VALUES (:id, :reference, :montant, 'en_attente', 1)");
        $q->execute(['id'=>$id,'reference'=>'SIM-SUP-'.bin2hex(random_bytes(16)),'montant'=>$decimal]);
        $message='Tentative créée pour '.retourMontant($montant).'. Choisis le résultat simulé.';
    } else {
        if (!$selection || $selection['statut']!=='en_attente' || (int)$selection['mode_test']!==1) {
            throw new RuntimeException('Cette tentative n’est plus en attente. Actualise la page.');
        }
        if (retourDecimal((string)$selection['montant'],'Montant',10)!==$montant) {
            throw new RuntimeException('Les frais ont changé. Démarre une nouvelle tentative.');
        }
        $q=$pdo->prepare('UPDATE paiements_supplements SET statut = :statut, date_paiement = :date WHERE id = :id');
        $q->execute(['statut'=>$action==='reussir'?'reussi':'echoue','date'=>$action==='reussir'?$maintenant:null,'id'=>$tentativeId]);
        $message=$action==='reussir'?'Règlement simulé réussi. Le récapitulatif est mis à jour.':'Paiement simulé échoué. Tu peux réessayer.';
    }
    $q=$pdo->prepare("INSERT INTO historique_actions (utilisateur_id, action, entite, entite_id, description)
        VALUES (:client, :action, 'reservation', :id, :texte)");
    $q->execute(['client'=>$client,'action'=>'supplement_'.$action,'id'=>$id,'texte'=>$message]);
    return $message;
}
