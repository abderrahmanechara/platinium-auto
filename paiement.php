<?php

declare(strict_types=1);
require __DIR__ . '/app/espace-client.php';
exigerClient($utilisateur);
$configuration = require __DIR__ . '/config/paiement-demo.php';
if (($configuration['simulation_active'] ?? false) !== true
    || !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
    http_response_code(403);
    exit('Le simulateur est réservé au développement local.');
}
require __DIR__ . '/app/paiements-demo.php';
$id = identifiant($_GET, 'id');
if (!$id) { http_response_code(400); exit('Identifiant invalide.'); }
$estPost = $_SERVER['REQUEST_METHOD'] === 'POST';
if (!$estPost && $_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405); header('Allow: GET, POST'); exit('Méthode non autorisée.');
}
$erreurs = [];
$message = $_SESSION['paiement_demo_message'] ?? null;
unset($_SESSION['paiement_demo_message']);
if (!isset($_SESSION['csrf_paiement_demo'])) {
    $_SESSION['csrf_paiement_demo'] = bin2hex(random_bytes(32));
}

try {
    $requete = $pdo->prepare('SELECT r.*, v.marque, v.modele FROM reservations r
        INNER JOIN vehicules v ON v.id = r.vehicule_id WHERE r.id = :id AND r.client_id = :client');
    $requete->execute(['id' => $id, 'client' => $utilisateur['id']]);
    $reservation = $requete->fetch();
    if (!$reservation) { http_response_code(404); exit('Réservation introuvable.'); }

    if ($estPost) {
        $jeton = $_POST['csrf'] ?? '';
        $action = $_POST['action'] ?? '';
        if (!is_string($jeton) || !hash_equals($_SESSION['csrf_paiement_demo'], $jeton)
            || !is_string($action)) {
            $erreurs[] = 'Formulaire invalide. Actualise la page.';
        } else {
            try {
                $pdo->beginTransaction();
                $maintenant = (new DateTimeImmutable('now', new DateTimeZone('Africa/Casablanca')))->format('Y-m-d H:i:s');
                $resultat = traiterPaiementDemo($pdo, $id, (int) $utilisateur['id'],
                    (int) $reservation['vehicule_id'], $action, identifiant($_POST, 'paiement_id'), $maintenant);
                $pdo->commit();
                $_SESSION['paiement_demo_message'] = ['reservation' => $id, 'texte' => $resultat];
                header('Location: paiement.php?id=' . $id); exit;
            } catch (Throwable $erreur) {
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                if ($erreur instanceof RuntimeException && !($erreur instanceof PDOException)) {
                    $erreurs[] = $erreur->getMessage();
                } else {
                    http_response_code(503);
                    $erreurs[] = 'Traitement temporairement indisponible.';
                }
            }
        }
    }
    // Relire le dossier et la dernière tentative après toute action.
    $requete = $pdo->prepare('SELECT statut FROM reservations WHERE id = :id AND client_id = :client');
    $requete->execute(['id' => $id, 'client' => $utilisateur['id']]);
    $reservation['statut'] = $requete->fetchColumn();
    $requete = $pdo->prepare("SELECT p.id, p.statut, b.statut AS statut_blocage, b.date_expiration
        FROM paiements p INNER JOIN blocages_paiement b ON b.paiement_id = p.id
        WHERE p.reservation_id = :id AND p.prestataire = 'simulateur_local' AND p.mode_test = 1
        ORDER BY p.id DESC LIMIT 1");
    $requete->execute(['id' => $id]);
    $tentative = $requete->fetch();
    $maintenant = (new DateTimeImmutable('now', new DateTimeZone('Africa/Casablanca')))->format('Y-m-d H:i:s');
    $tentativeActive = $tentative && $tentative['statut'] === 'en_attente'
        && $tentative['statut_blocage'] === 'actif' && $tentative['date_expiration'] > $maintenant;
} catch (PDOException $erreur) {
    http_response_code(503); exit('Chargement du paiement temporairement indisponible.');
}

ouvrirPage('Paiement — simulation locale');
?>
<div class="alert alert-warning"><strong>SIMULATION LOCALE — AUCUN ARGENT DÉBITÉ.</strong><br>
    Aucun prestataire bancaire n’est connecté. Ne saisis aucune carte : les boutons simulent les résultats.</div>
<?php if (is_array($message) && ($message['reservation'] ?? null) === $id): ?>
    <div class="alert alert-info" role="status"><?= e($message['texte']) ?></div>
<?php endif; ?>
<?php if ($erreurs !== []): ?><div class="alert alert-danger" role="alert"><ul class="mb-0">
<?php foreach ($erreurs as $erreur): ?><li><?= e($erreur) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<section class="bloc">
    <h2 class="h4"><?= e($reservation['marque'] . ' ' . $reservation['modele']) ?></h2>
    <p>Dossier n° <?= $id ?> — Statut : <strong><?= e($reservation['statut']) ?></strong></p>
    <p>Montant de location : <strong class="texte-or"><?= e(str_replace('.', ',', $reservation['montant_location'])) ?> DH</strong></p>
    <p><a class="text-dark" href="contrat.php?id=<?= $id ?>">Consulter le contrat</a></p>

    <?php if ($reservation['statut'] === 'confirmee'): ?>
        <div class="alert alert-success mb-0">Réservation confirmée. Le paiement de démonstration est enregistré.</div>
    <?php elseif ($reservation['statut'] !== 'acceptee'): ?>
        <p>L’agence doit accepter ton dossier et générer le contrat avant paiement.</p>
    <?php elseif ($tentativeActive): ?>
        <p>Blocage actif jusqu’au <strong><?= e((new DateTimeImmutable($tentative['date_expiration']))->format('d/m/Y à H:i:s')) ?></strong>
            (heure de l’agence).</p>
        <form method="post" action="paiement.php?id=<?= $id ?>" class="d-flex flex-wrap gap-2">
            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf_paiement_demo']) ?>">
            <input type="hidden" name="paiement_id" value="<?= (int) $tentative['id'] ?>">
            <button class="bouton-or" name="action" value="reussir" type="submit">Simuler un paiement réussi</button>
            <button class="btn btn-outline-danger" name="action" value="echouer" type="submit">Simuler un refus</button>
            <button class="btn btn-outline-secondary" name="action" value="abandonner" type="submit">Abandonner</button>
        </form>
    <?php else: ?>
        <?php if ($tentative): ?><p class="small text-secondary">La dernière tentative est terminée ou son délai est écoulé.</p><?php endif; ?>
        <form method="post" action="paiement.php?id=<?= $id ?>">
            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf_paiement_demo']) ?>">
            <button class="bouton-or" name="action" value="demarrer" type="submit">Démarrer la simulation — blocage de 15 minutes</button>
        </form>
    <?php endif; ?>
</section>
<p class="mt-4"><a class="text-dark" href="dossier.php?id=<?= $id ?>">Retour au dossier</a></p>
<?php fermerPage(); ?>
