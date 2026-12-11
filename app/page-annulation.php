<?php
declare(strict_types=1);
if (!isset($pdo, $utilisateur, $modeAgence)) { http_response_code(404); exit; }
require __DIR__ . '/annulations.php';
$id = identifiant($_GET, 'id');
if (!$id) { http_response_code(400); exit('Identifiant invalide.'); }
$estPost = $_SERVER['REQUEST_METHOD'] === 'POST';
if (!$estPost && $_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405); header('Allow: GET, POST'); exit('Méthode non autorisée.');
}
$pageAnnulation = $modeAgence ? 'agence-annulation.php' : 'annulation.php';
$cleMessage = $pageAnnulation . ':' . $id;
$message = $_SESSION['annulation_messages'][$cleMessage] ?? null;
unset($_SESSION['annulation_messages'][$cleMessage]);
if (!isset($_SESSION['csrf_annulation'])) { $_SESSION['csrf_annulation'] = bin2hex(random_bytes(32)); }
$erreurs = []; $motif = '';
try {
    $sql = 'SELECT r.*, v.marque, v.modele, u.prenom, u.nom FROM reservations r
        INNER JOIN vehicules v ON v.id = r.vehicule_id
        INNER JOIN utilisateurs u ON u.id = r.client_id WHERE r.id = :id';
    $parametres = ['id'=>$id];
    if (!$modeAgence) { $sql .= ' AND r.client_id = :client'; $parametres['client']=$utilisateur['id']; }
    $requete = $pdo->prepare($sql); $requete->execute($parametres); $reservation = $requete->fetch();
    if (!$reservation) { http_response_code(404); exit('Dossier introuvable.'); }
    if ($estPost) {
        $jeton = $_POST['csrf'] ?? '';
        $action = $_POST['action'] ?? '';
        $motif = $_POST['motif'] ?? '';
        if (!is_string($jeton) || !hash_equals($_SESSION['csrf_annulation'], $jeton)
            || !is_string($action) || !is_string($motif)
            || !in_array($action, $modeAgence ? ['accepter','refuser'] : ['demander'], true)) {
            $erreurs[] = 'Formulaire invalide. Actualise la page.'; $motif = '';
        } else {
            try {
                $simulation = false;
                if ($modeAgence) {
                    $configuration = require dirname(__DIR__) . '/config/paiement-demo.php';
                    $simulation = ($configuration['simulation_active'] ?? false) === true
                        && in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1','::1'], true);
                }
                $pdo->beginTransaction();
                $maintenant = (new DateTimeImmutable('now', new DateTimeZone('Africa/Casablanca')))->format('Y-m-d H:i:s');
                if ($modeAgence) {
                    $resultat = traiterAnnulation($pdo, $id, (int) $reservation['vehicule_id'],
                        identifiant($_POST, 'demande_id'), (int) $utilisateur['id'], $action, $motif, $maintenant, $simulation);
                } else {
                    $resultat = demanderAnnulation($pdo, $id, (int) $reservation['vehicule_id'],
                        (int) $utilisateur['id'], $motif, $maintenant);
                }
                $pdo->commit();
                $_SESSION['annulation_messages'][$cleMessage] = $resultat;
                $_SESSION['csrf_annulation'] = bin2hex(random_bytes(32));
                header('Location: ' . $pageAnnulation . '?id=' . $id); exit;
            } catch (Throwable $erreur) {
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                if ($erreur instanceof RuntimeException && !($erreur instanceof PDOException)) { $erreurs[]=$erreur->getMessage(); }
                else { http_response_code(503); $erreurs[]='Traitement temporairement indisponible.'; }
            }
        }
    }
    $requete = $pdo->prepare('SELECT d.*, rb.reference_interne AS reference_remboursement,
        rb.statut AS statut_remboursement, rb.montant AS montant_remboursement
        FROM demandes_annulation d LEFT JOIN remboursements rb ON rb.demande_annulation_id = d.id
        WHERE d.reservation_id = :id ORDER BY d.id DESC');
    $requete->execute(['id'=>$id]); $demandes=$requete->fetchAll();
} catch (PDOException $erreur) { http_response_code(503); exit('Annulations temporairement indisponibles.'); }
$enAttente = false;
foreach ($demandes as $demande) { if ($demande['statut'] === 'en_attente') { $enAttente=true; } }
$libelles = ['en_attente'=>'En attente', 'acceptee'=>'Acceptée', 'refusee'=>'Refusée'];
$titre = 'Annulation — dossier n° ' . $id;
if ($modeAgence) { ouvrirPageAgence($titre); } else { ouvrirPage($titre); }
?>
<?php if (is_string($message)): ?><div class="alert alert-success" role="status"><?= e($message) ?></div><?php endif; ?>
<?php if ($erreurs !== []): ?><div class="alert alert-danger" role="alert"><ul class="mb-0">
<?php foreach ($erreurs as $erreur): ?><li><?= e($erreur) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<section class="bloc mb-4"><h2 class="h4"><?= e($reservation['marque'] . ' ' . $reservation['modele']) ?></h2>
    <p>Client : <?= e($reservation['prenom'] . ' ' . $reservation['nom']) ?><br>
        Du <?= e((new DateTimeImmutable($reservation['date_debut']))->format('d/m/Y H:i')) ?>
        au <?= e((new DateTimeImmutable($reservation['date_fin']))->format('d/m/Y H:i')) ?><br>
        Statut de la réservation : <strong><?= e($reservation['statut']) ?></strong></p>
    <p>La date d’envoi de la demande détermine les frais : au moins 24 h avant le départ,
        le montant payé est intégralement remboursé ; moins de 24 h avant le départ ou en cas
        d’absence avant remise du véhicule, le premier jour est retenu. Sans paiement, aucun remboursement ni frais à prélever.</p>
    <p>Après remise du véhicule, l’annulation n’est plus disponible : le retour anticipé conserve le montant de location prévu.</p>
    <p class="small text-secondary mb-0">Les remboursements de ce projet sont simulés localement. Aucun argent n’est transféré.
        Pendant une demande en attente, le paiement et le départ sont suspendus jusqu’à sa décision.</p>
</section>
<?php if (!$modeAgence && !$enAttente && in_array($reservation['statut'], ['en_attente','acceptee','confirmee'], true)): ?>
    <section class="bloc mb-4"><h2 class="h4">Demander l’annulation</h2>
        <form method="post" action="annulation.php?id=<?= $id ?>">
            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf_annulation']) ?>">
            <input type="hidden" name="action" value="demander">
            <label class="form-label" for="motif">Motif de la demande</label>
            <textarea id="motif" name="motif" class="form-control mb-3" maxlength="1000" rows="3" required><?= e($motif) ?></textarea>
            <button type="submit" class="bouton-or">Envoyer la demande à l’agence</button>
        </form>
    </section>
<?php elseif (!$modeAgence && $enAttente): ?>
    <p class="alert alert-info">Ta demande attend la décision de l’agence. Elle ne crée pas un remboursement immédiat.</p>
<?php endif; ?>
<h2 class="h4">Historique des demandes</h2>
<?php if ($demandes === []): ?><div class="bloc">Aucune demande d’annulation.</div><?php endif; ?>
<?php foreach ($demandes as $demande): ?>
    <section class="bloc mb-3"><h3 class="h5">Demande n° <?= (int) $demande['id'] ?> — <?= e($libelles[$demande['statut']]) ?></h3>
        <p>Envoyée le <?= e((new DateTimeImmutable($demande['date_demande']))->format('d/m/Y H:i')) ?></p>
        <p class="text-break" style="white-space:pre-wrap"><?= e($demande['motif_demande']) ?></p>
        <?php if ($demande['date_traitement']): ?><p>Traitée le <?= e((new DateTimeImmutable($demande['date_traitement']))->format('d/m/Y H:i')) ?></p><?php endif; ?>
        <?php if ($demande['commentaire_traitement']): ?><p class="text-break" style="white-space:pre-wrap">Réponse de l’agence : <?= e($demande['commentaire_traitement']) ?></p><?php endif; ?>
        <?php if ($demande['statut'] === 'acceptee'): ?>
            <p>Frais retenus : <strong><?= e(str_replace('.', ',', (string) $demande['frais_annulation'])) ?> DH</strong><br>
                Montant à rembourser : <strong><?= e(str_replace('.', ',', (string) $demande['montant_a_rembourser'])) ?> DH</strong></p>
        <?php endif; ?>
        <?php if ($demande['reference_remboursement']): ?><p class="text-break">Remboursement simulé : <?= e($demande['statut_remboursement']) ?>
            — <?= e($demande['reference_remboursement']) ?> — <?= e(str_replace('.', ',', (string) $demande['montant_remboursement'])) ?> DH</p><?php endif; ?>
        <?php if ($modeAgence && $demande['statut'] === 'en_attente'): ?>
            <form method="post" action="agence-annulation.php?id=<?= $id ?>">
                <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf_annulation']) ?>">
                <input type="hidden" name="demande_id" value="<?= (int) $demande['id'] ?>">
                <label for="reponse-<?= (int) $demande['id'] ?>" class="form-label">Commentaire — obligatoire pour refuser</label>
                <textarea id="reponse-<?= (int) $demande['id'] ?>" name="motif" class="form-control mb-3" maxlength="1000" rows="2"><?= e($motif) ?></textarea>
                <div class="d-flex flex-wrap gap-2">
                    <button type="submit" name="action" value="accepter" class="bouton-or">Accepter et appliquer le remboursement simulé</button>
                    <button type="submit" name="action" value="refuser" class="btn btn-outline-danger">Refuser la demande</button>
                </div>
            </form>
        <?php endif; ?>
    </section>
<?php endforeach; ?>
<p class="mt-4"><a class="text-dark" href="<?= $modeAgence ? 'agence-dossier.php' : 'dossier.php' ?>?id=<?= $id ?>">Retour au dossier</a>
<?php if ($modeAgence): ?> — <a class="text-dark" href="agence-annulations.php">Demandes en attente</a><?php endif; ?></p>
<?php fermerPage(); ?>
