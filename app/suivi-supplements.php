<?php
declare(strict_types=1);

function suiviSupplementsSql(): array
{
    // Même arrondi que le calcul PHP, en DECIMAL côté MySQL.
    $montant='(ROUND(f.heures_retard_facturees * f.tarif_journalier_applique * f.taux_retard_pourcentage / 100, 2)
        + ROUND(f.litres_manquants * f.prix_litre_applique, 2) + f.frais_remise_niveau)';
    $jointures=" FROM reservations r INNER JOIN frais_retour f ON f.reservation_id = r.id
        INNER JOIN utilisateurs u ON u.id = r.client_id INNER JOIN vehicules v ON v.id = r.vehicule_id
        LEFT JOIN paiements_supplements s ON s.reservation_id = r.id AND s.statut = 'reussi'";
    return ['montant'=>$montant,'jointures'=>$jointures];
}

function suiviSupplementsCondition(string $filtre, string $recherche): array
{
    if (!in_array($filtre,['a_regler','regles','a_verifier','tous'],true)
        || strlen($recherche)>400 || preg_match('/^.{0,100}$/usD',$recherche)!==1) {
        throw new RuntimeException('Filtre ou recherche invalide.');
    }
    $sql=suiviSupplementsSql();$m=$sql['montant'];
    $conditions=["r.statut = 'terminee'"];$params=[];
    if ($filtre==='a_regler') { $conditions[]="s.id IS NULL AND $m > 0"; }
    if ($filtre==='regles') { $conditions[]="s.id IS NOT NULL AND s.montant = $m"; }
    if ($filtre==='a_verifier') { $conditions[]="s.id IS NOT NULL AND s.montant <> $m"; }
    if ($recherche!=='') {
        $motif='%'.strtr($recherche,['!'=>'!!','%'=>'!%','_'=>'!_']).'%';$alternatives=[];
        foreach (["CONCAT(u.prenom, ' ', u.nom)","CONCAT(u.nom, ' ', u.prenom)",'u.email',"CONCAT(v.marque, ' ', v.modele)",'v.immatriculation'] as $i=>$champ) {
            $cle='q'.$i;$alternatives[]=$champ.' LIKE :'.$cle." ESCAPE '!'";$params[$cle]=$motif;
        }
        $numero=ltrim($recherche,'#');
        if(preg_match('/^[1-9][0-9]{0,9}$/D',$numero)===1 && (float)$numero<=4294967295){$alternatives[]='r.id = :numero';$params['numero']=(int)$numero;}
        $conditions[]='('.implode(' OR ',$alternatives).')';
    }
    return ['sql'=>' WHERE '.implode(' AND ',$conditions),'params'=>$params];
}

function historiqueCondition(string $entite, string $action): array
{
    if (($entite!=='' && preg_match('/^[a-z_]{1,50}$/D',$entite)!==1)
        || strlen($action)>400 || preg_match('/^.{0,100}$/usD',$action)!==1) {
        throw new RuntimeException('Filtre d’historique invalide.');
    }
    $conditions=[];$params=[];
    if($entite!==''){$conditions[]='h.entite = :entite';$params['entite']=$entite;}
    if($action!==''){$conditions[]="h.action LIKE :action ESCAPE '!'";$params['action']='%'.strtr($action,['!'=>'!!','%'=>'!%','_'=>'!_']).'%';}
    return ['sql'=>$conditions===[]?'':' WHERE '.implode(' AND ',$conditions),'params'=>$params];
}
