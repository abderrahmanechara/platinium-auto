<?php
declare(strict_types=1);
require __DIR__ . '/app/espace-client.php';
exigerClient($utilisateur);
$configuration=require __DIR__ . '/config/paiement-demo.php';
if (($configuration['simulation_active']??false)!==true || !in_array($_SERVER['REMOTE_ADDR']??'',['127.0.0.1','::1'],true)) {
    http_response_code(403);exit('Le simulateur est réservé au développement local.');
}
require __DIR__ . '/app/supplements.php';
$id=identifiant($_GET,'id');if(!$id){http_response_code(400);exit('Identifiant invalide.');}
if(!in_array($_SERVER['REQUEST_METHOD'],['GET','POST'],true)){http_response_code(405);header('Allow: GET, POST');exit;}
if(!isset($_SESSION['csrf_supplements'])){$_SESSION['csrf_supplements']=bin2hex(random_bytes(32));}
$message=$_SESSION['supplements_messages'][$id]??null;unset($_SESSION['supplements_messages'][$id]);$erreurs=[];
try {
    $donnees=recapCharger($pdo,$id,$utilisateur);
    if($_SERVER['REQUEST_METHOD']==='POST'){
        $jeton=$_POST['csrf']??'';$action=$_POST['action']??'';
        if(!is_string($jeton)||!hash_equals($_SESSION['csrf_supplements'],$jeton)||!is_string($action)){
            $erreurs[]='Formulaire invalide. Actualise la page.';
        }else{
            try{
                $pdo->beginTransaction();
                $texte=traiterSupplement($pdo,$id,(int)$donnees['reservation']['vehicule_id'],(int)$utilisateur['id'],
                    $action,identifiant($_POST,'tentative_id'),(new DateTimeImmutable('now',new DateTimeZone('Africa/Casablanca')))->format('Y-m-d H:i:s'));
                $pdo->commit();$_SESSION['supplements_messages'][$id]=$texte;$_SESSION['csrf_supplements']=bin2hex(random_bytes(32));
                header('Location: paiement-supplements.php?id='.$id);exit;
            }catch(Throwable $e){
                if($pdo->inTransaction()){$pdo->rollBack();}
                if($e instanceof RuntimeException && !($e instanceof PDOException)){$erreurs[]=$e->getMessage();}
                else{http_response_code(503);$erreurs[]='Traitement temporairement indisponible.';}
            }
        }
    }
    $q=$pdo->prepare('SELECT * FROM paiements_supplements WHERE reservation_id = :id ORDER BY id DESC');
    $q->execute(['id'=>$id]);$tentatives=$q->fetchAll();$regle=false;$attente=null;
    foreach($tentatives as $t){if($t['statut']==='reussi'){$regle=true;}if($t['statut']==='en_attente' && $attente===null){$attente=$t;}}
}catch(PDOException $e){http_response_code(503);exit('Module indisponible. Vérifie l’installation du script SQL des suppléments.');}
catch(RuntimeException $e){http_response_code(404);exit(e($e->getMessage()));}
ouvrirPage('Règlement des suppléments — dossier n° '.$id);
?>
<?php if(is_string($message)):?><div class="alert alert-success" role="status"><?=e($message)?></div><?php endif;?>
<?php if($erreurs!==[]):?><div class="alert alert-danger" role="alert"><ul class="mb-0"><?php foreach($erreurs as $e):?><li><?=e($e)?></li><?php endforeach;?></ul></div><?php endif;?>
<section class="bloc mb-4"><h2 class="h4"><?=e($donnees['reservation']['marque'].' '.$donnees['reservation']['modele'])?></h2>
    <p>Frais de retard : <?=retourMontant($donnees['montants']['retard'])?><br>
    Carburant et frais fixes : <?=retourMontant($donnees['montants']['carburant']+$donnees['montants']['fixes'])?></p>
    <p class="h5">Total des suppléments : <?=retourMontant($donnees['montants']['supplements'])?></p>
    <p class="text-secondary">Simulation locale : aucun argent transféré, aucune donnée de carte demandée.</p>
    <?php if($regle):?><p class="text-success fw-bold">Suppléments réglés dans le simulateur.</p>
    <?php elseif($donnees['montants']['supplements']===0):?><p>Aucun supplément à régler.</p>
    <?php else:?>
        <form method="post" action="paiement-supplements.php?id=<?=$id?>" class="d-flex flex-wrap gap-2">
            <input type="hidden" name="csrf" value="<?=e($_SESSION['csrf_supplements'])?>">
            <button class="bouton-or" type="submit" name="action" value="demarrer"><?=$attente?'Vérifier la tentative en attente':'Démarrer le règlement simulé'?></button>
        </form>
        <?php if($attente):?><form method="post" action="paiement-supplements.php?id=<?=$id?>" class="d-flex flex-wrap gap-2 mt-3">
            <input type="hidden" name="csrf" value="<?=e($_SESSION['csrf_supplements'])?>">
            <input type="hidden" name="tentative_id" value="<?=(int)$attente['id']?>">
            <button class="bouton-or" type="submit" name="action" value="reussir">Simuler un paiement réussi</button>
            <button class="btn btn-outline-danger" type="submit" name="action" value="echouer">Simuler un échec</button>
        </form><?php endif;?>
    <?php endif;?>
</section>
<section class="bloc"><h2 class="h4">Historique des tentatives</h2>
<?php if($tentatives===[]):?><p>Aucune tentative.</p><?php else:?><div class="table-responsive"><table class="table">
<thead><tr><th>Référence</th><th>Montant</th><th>Statut</th></tr></thead><tbody>
<?php foreach($tentatives as $t):?><tr><td class="text-break"><?=e($t['reference_interne'])?></td><td><?=retourMontant(retourDecimal((string)$t['montant'],'Montant',10))?></td><td><?=e(['en_attente'=>'En attente','reussi'=>'Réussi','echoue'=>'Échoué','annule'=>'Annulé'][$t['statut']])?></td></tr><?php endforeach;?>
</tbody></table></div><?php endif;?></section>
<p class="mt-4"><a class="text-dark" href="recapitulatif.php?id=<?=$id?>">Récapitulatif et PDF mis à jour</a> — <a class="text-dark" href="dossier.php?id=<?=$id?>">Retour au dossier</a></p>
<?php fermerPage();?>
