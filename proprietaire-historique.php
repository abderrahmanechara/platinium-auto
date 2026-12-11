<?php
declare(strict_types=1);
require __DIR__.'/app/espace-proprietaire.php';
require __DIR__.'/app/suivi-supplements.php';
if($_SERVER['REQUEST_METHOD']!=='GET'){http_response_code(405);header('Allow: GET');exit;}
$entite=$_GET['entite']??'';$action=$_GET['action']??'';
if(!is_string($entite)||!is_string($action)){http_response_code(400);exit('Filtres invalides.');}
$action=trim($action);
try{$condition=historiqueCondition($entite,$action);}catch(RuntimeException $e){http_response_code(400);exit(e($e->getMessage()));}
$page=min(1000000,max(1,identifiant($_GET,'page')?:1));$erreur=false;$lignes=[];$entites=[];$total=0;
try{
    $q=$pdo->query('SELECT DISTINCT entite FROM historique_actions ORDER BY entite');$entites=$q->fetchAll(PDO::FETCH_COLUMN);
    $q=$pdo->prepare('SELECT COUNT(*) FROM historique_actions h'.$condition['sql']);$q->execute($condition['params']);$total=(int)$q->fetchColumn();
    $page=min($page,max(1,(int)ceil($total/30)));
    $q=$pdo->prepare('SELECT h.*, u.prenom, u.nom FROM historique_actions h LEFT JOIN utilisateurs u ON u.id = h.utilisateur_id'
        .$condition['sql'].' ORDER BY h.id DESC LIMIT :limite OFFSET :offset');
    foreach($condition['params'] as $k=>$v){$q->bindValue($k,$v);}
    $q->bindValue('limite',30,PDO::PARAM_INT);$q->bindValue('offset',($page-1)*30,PDO::PARAM_INT);$q->execute();$lignes=$q->fetchAll();
}catch(PDOException $e){http_response_code(503);$erreur=true;}
ouvrirPageAgence('Historique des actions');
?>
<p class="text-secondary">Journal en lecture seule des actions déjà enregistrées par l’application, réservé au propriétaire.</p>
<form method="get" action="proprietaire-historique.php" class="bloc d-flex flex-wrap gap-3 align-items-end mb-4">
    <div><label class="form-label" for="entite">Élément concerné</label><select id="entite" name="entite" class="form-select">
        <option value="">Tous</option><?php foreach($entites as $valeur):?><option value="<?=e($valeur)?>" <?=$entite===$valeur?'selected':''?>><?=e($valeur)?></option><?php endforeach;?></select></div>
    <div class="flex-grow-1" style="min-width:0"><label class="form-label" for="action">Nom d’action, même partiel</label>
        <input class="form-control" id="action" name="action" maxlength="100" value="<?=e($action)?>" placeholder="annulation, supplement, vehicule…"></div>
    <button type="submit" class="bouton-or">Filtrer</button><a class="text-dark" href="proprietaire-historique.php">Réinitialiser</a>
</form>
<?php if($erreur):?><div class="alert alert-warning">Chargement temporairement indisponible.</div>
<?php else:?><p><?=$total?> action(s)</p>
<?php if($lignes===[]):?><div class="bloc">Aucune action pour ce filtre.</div>
<?php else:?><div class="bloc table-responsive"><table class="table align-middle"><caption>Actions enregistrées — page <?=$page?></caption>
<thead><tr><th>Date</th><th>Auteur</th><th>Action</th><th>Élément</th><th>Description</th></tr></thead><tbody>
<?php foreach($lignes as $ligne):?><tr>
    <td><?=e((new DateTimeImmutable($ligne['date_creation']))->format('d/m/Y H:i'))?></td>
    <td><?=e($ligne['prenom']!==null?$ligne['prenom'].' '.$ligne['nom']:'Système / compte indisponible')?></td>
    <td class="text-break"><?=e($ligne['action'])?></td><td><?=e($ligne['entite'])?> n° <?=(int)$ligne['entite_id']?></td>
    <td class="text-break"><?=e($ligne['description']??'')?></td></tr><?php endforeach;?></tbody></table></div><?php endif;?>
<nav class="d-flex gap-3 mt-4" aria-label="Pagination de l’historique">
<?php if($page>1):?><a class="text-dark" href="<?=e('proprietaire-historique.php?'.http_build_query(['entite'=>$entite,'action'=>$action,'page'=>$page-1]))?>">Page précédente</a><?php endif;?>
<?php if($page*30<$total):?><a class="text-dark" href="<?=e('proprietaire-historique.php?'.http_build_query(['entite'=>$entite,'action'=>$action,'page'=>$page+1]))?>">Page suivante</a><?php endif;?>
</nav><?php endif;?>
<?php fermerPage();?>
