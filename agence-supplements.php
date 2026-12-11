<?php
declare(strict_types=1);
require __DIR__.'/app/espace-agence.php';
require __DIR__.'/app/suivi-supplements.php';
require __DIR__.'/app/retours.php';
if($_SERVER['REQUEST_METHOD']!=='GET'){http_response_code(405);header('Allow: GET');exit;}
$filtre=$_GET['filtre']??'a_regler';$recherche=$_GET['q']??'';
if(!is_string($filtre)||!is_string($recherche)){http_response_code(400);exit('Filtres invalides.');}
$recherche=trim($recherche);
try{$condition=suiviSupplementsCondition($filtre,$recherche);}catch(RuntimeException $e){http_response_code(400);exit(e($e->getMessage()));}
$page=min(1000000,max(1,identifiant($_GET,'page')?:1));$erreur=false;$lignes=[];$total=0;
try{
    $sql=suiviSupplementsSql();$q=$pdo->prepare('SELECT COUNT(*)'.$sql['jointures'].$condition['sql']);
    $q->execute($condition['params']);$total=(int)$q->fetchColumn();$page=min($page,max(1,(int)ceil($total/20)));
    $q=$pdo->prepare('SELECT r.id AS dossier_id, u.prenom, u.nom, v.marque, v.modele, f.*, s.id AS paiement_id,
        s.montant AS montant_regle, s.reference_interne, '.$sql['montant'].' AS montant_attendu,
        (SELECT ps.statut FROM paiements_supplements ps WHERE ps.reservation_id = r.id ORDER BY ps.id DESC LIMIT 1) AS derniere_tentative'
        .$sql['jointures'].$condition['sql'].' ORDER BY r.date_fin DESC, r.id DESC LIMIT :limite OFFSET :offset');
    foreach($condition['params'] as $k=>$v){$q->bindValue($k,$v,is_int($v)?PDO::PARAM_INT:PDO::PARAM_STR);}
    $q->bindValue('limite',20,PDO::PARAM_INT);$q->bindValue('offset',($page-1)*20,PDO::PARAM_INT);$q->execute();$lignes=$q->fetchAll();
}catch(PDOException $e){http_response_code(503);$erreur=true;}
$libelles=['a_regler'=>'À régler','regles'=>'Réglés','a_verifier'=>'À vérifier','tous'=>'Tous'];
ouvrirPageAgence('Suivi des suppléments');
?>
<p class="text-secondary">Suivi des locations terminées et de leurs règlements simulés. Les paiements initiaux de location sont conservés séparément.</p>
<form action="agence-supplements.php" method="get" class="bloc d-flex flex-wrap gap-3 align-items-end mb-4">
    <div><label class="form-label" for="filtre">État</label><select class="form-select" id="filtre" name="filtre">
        <?php foreach($libelles as $k=>$label):?><option value="<?=e($k)?>" <?=$filtre===$k?'selected':''?>><?=e($label)?></option><?php endforeach;?>
    </select></div>
    <div class="flex-grow-1" style="min-width:0"><label for="q" class="form-label">Dossier, client ou voiture</label><input type="search" id="q" name="q" class="form-control" maxlength="100" value="<?=e($recherche)?>"></div>
    <button class="bouton-or" type="submit">Rechercher</button><a class="text-dark" href="agence-supplements.php">Réinitialiser</a>
</form>
<?php if($erreur):?><div class="alert alert-warning">Chargement indisponible. Vérifie que le SQL du paquet est installé.</div>
<?php else:?><p><?=$total?> dossier(s)</p>
    <?php if($lignes===[]):?><div class="bloc">Aucun dossier pour ces filtres.</div>
    <?php else:?><div class="bloc table-responsive"><table class="table align-middle"><caption>Suppléments — page <?=$page?></caption>
    <thead><tr><th>Dossier / client</th><th>Voiture</th><th>Frais enregistrés</th><th>Règlement</th><th>Action</th></tr></thead><tbody>
    <?php foreach($lignes as $ligne):
        $attendu=retourDecimal((string)$ligne['montant_attendu'],'Frais',12);
        $regle=$ligne['paiement_id']!==null?retourDecimal((string)$ligne['montant_regle'],'Paiement',12):0;
        $etat=$ligne['paiement_id']!==null?($attendu===$regle?'Réglés':'À vérifier : frais modifiés'):
            ($attendu===0?'Aucun frais':match($ligne['derniere_tentative']){'en_attente'=>'Tentative en attente','echoue'=>'Dernière tentative échouée',default=>'À régler'});
    ?><tr><td>N° <?=(int)$ligne['dossier_id']?><br><?=e($ligne['prenom'].' '.$ligne['nom'])?></td>
        <td><?=e($ligne['marque'].' '.$ligne['modele'])?></td><td><?=retourMontant($attendu)?></td>
        <td><?=e($etat)?><br><?=retourMontant($regle)?><?php if($ligne['reference_interne']):?><br><small class="text-break"><?=e($ligne['reference_interne'])?></small><?php endif;?></td>
        <td><a class="bouton-or" href="recapitulatif.php?id=<?=(int)$ligne['dossier_id']?>">Récapitulatif</a></td></tr>
    <?php endforeach;?></tbody></table></div><?php endif;?>
    <nav class="d-flex gap-3 mt-4" aria-label="Pagination des suppléments">
    <?php if($page>1):?><a class="text-dark" href="<?=e('agence-supplements.php?'.http_build_query(['filtre'=>$filtre,'q'=>$recherche,'page'=>$page-1]))?>">Page précédente</a><?php endif;?>
    <?php if($page*20<$total):?><a class="text-dark" href="<?=e('agence-supplements.php?'.http_build_query(['filtre'=>$filtre,'q'=>$recherche,'page'=>$page+1]))?>">Page suivante</a><?php endif;?>
    </nav>
<?php endif;?>
<?php fermerPage();?>
