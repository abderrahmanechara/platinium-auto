<?php

declare(strict_types=1);
require __DIR__ . '/app/espace-client.php';
$id = identifiant($_GET, 'id');
if (!$id) { http_response_code(400); exit('Identifiant invalide.'); }
$estPost = $_SERVER['REQUEST_METHOD'] === 'POST';
if (!$estPost && $_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405); header('Allow: GET, POST'); exit('Méthode non autorisée.');
}
$estAgence = in_array($utilisateur['role'], ['employe', 'proprietaire'], true);
$erreurs = [];
$cheminCree = null;
$contrat = null;

try {
    $requete = $pdo->prepare('SELECT r.*, u.nom, u.prenom, u.email, u.telephone,
        v.marque, v.modele, v.immatriculation FROM reservations r
        INNER JOIN utilisateurs u ON u.id = r.client_id
        INNER JOIN vehicules v ON v.id = r.vehicule_id WHERE r.id = :id');
    $requete->execute(['id' => $id]);
    $reservation = $requete->fetch();
    if (!$reservation || (!$estAgence && ($utilisateur['role'] !== 'client'
        || (int) $reservation['client_id'] !== (int) $utilisateur['id']))) {
        http_response_code(404); exit('Dossier introuvable.');
    }

    if (!isset($_SESSION['csrf_contrat'])) {
        $_SESSION['csrf_contrat'] = bin2hex(random_bytes(32));
    }

    if ($estPost) {
        if (!$estAgence) { http_response_code(403); exit('Génération réservée à l’agence.'); }
        $jeton = $_POST['csrf'] ?? '';
        if (!is_string($jeton) || !hash_equals($_SESSION['csrf_contrat'], $jeton)) {
            $erreurs[] = 'Formulaire expiré. Actualise la page.';
        }
        if ($erreurs === []) {
            try {
                $pdo->beginTransaction();
                // Relecture du statut et des tarifs sous le verrou de réservation.
                $requete = $pdo->prepare('SELECT * FROM reservations WHERE id = :id FOR UPDATE');
                $requete->execute(['id' => $id]);
                $verrou = $requete->fetch();
                if (!$verrou || $verrou['statut'] !== 'acceptee') {
                    throw new RuntimeException('Le dossier doit être accepté avant de générer le contrat.');
                }

                $requete = $pdo->prepare("SELECT id FROM documents_location
                    WHERE reservation_id = :id AND type_document = 'contrat' ORDER BY id DESC LIMIT 1");
                $requete->execute(['id' => $id]);
                $existant = $requete->fetchColumn();
                if ($existant !== false) {
                    $pdo->commit();
                    header('Location: contrat.php?id=' . $id); exit;
                }

                $requete = $pdo->prepare("SELECT d.type_document, d.statut FROM documents_client d
                    INNER JOIN (SELECT MAX(id) dernier_id FROM documents_client
                    WHERE reservation_id = :id AND type_document IN ('permis', 'identite')
                    GROUP BY type_document) derniers ON derniers.dernier_id = d.id");
                $requete->execute(['id' => $id]);
                $documents = $requete->fetchAll(PDO::FETCH_KEY_PAIR);
                if (($documents['permis'] ?? '') !== 'valide' || ($documents['identite'] ?? '') !== 'valide') {
                    throw new RuntimeException('Les deux derniers documents doivent être validés.');
                }

                if (!is_file(__DIR__ . '/vendor/autoload.php')) {
                    throw new RuntimeException('Installe Dompdf avec Composer avant de générer le contrat.');
                }
                require_once __DIR__ . '/vendor/autoload.php';
                require_once __DIR__ . '/app/contrats.php';

                $stockage = require __DIR__ . '/config/stockage.php';
                $dossier = dirname($stockage['documents_clients']) . '/contrats';
                if (!is_dir($dossier) && !mkdir($dossier, 0770, true) && !is_dir($dossier)) {
                    throw new RuntimeException('Création du dossier privé des contrats impossible.');
                }
                if (!is_writable($dossier)) {
                    throw new RuntimeException('Le dossier privé des contrats n’est pas accessible en écriture.');
                }

                $date = (new DateTimeImmutable('now', new DateTimeZone('Africa/Casablanca')))->format('Y-m-d H:i:s');
                $reference = 'CONTRAT-' . substr($date, 0, 4) . '-' . str_pad((string) $id, 6, '0', STR_PAD_LEFT);
                $nomStocke = bin2hex(random_bytes(20)) . '.pdf';
                $donnees = array_merge($reservation, $verrou);
                $contenu = genererContratPdf($donnees, $reference, $date);
                $cheminCree = $dossier . '/' . $nomStocke;
                if (file_put_contents($cheminCree, $contenu, LOCK_EX) !== strlen($contenu)) {
                    throw new RuntimeException('Enregistrement du PDF impossible.');
                }

                $requete = $pdo->prepare("INSERT INTO documents_location
                    (reservation_id, genere_par, type_document, reference_document, chemin_fichier, nom_fichier)
                    VALUES (:reservation, :auteur, 'contrat', :reference, :chemin, :nom)");
                $requete->execute(['reservation' => $id, 'auteur' => $utilisateur['id'],
                    'reference' => $reference, 'chemin' => $nomStocke, 'nom' => $reference . '.pdf']);
                $documentId = (int) $pdo->lastInsertId();
                $requete = $pdo->prepare("INSERT INTO historique_actions
                    (utilisateur_id, action, entite, entite_id, description)
                    VALUES (:auteur, 'contrat_genere', 'document_location', :id, 'Contrat PDF de démonstration généré.')");
                $requete->execute(['auteur' => $utilisateur['id'], 'id' => $documentId]);
                $pdo->commit();
                $cheminCree = null;
                $_SESSION['csrf_contrat'] = bin2hex(random_bytes(32));
                header('Location: contrat.php?id=' . $id); exit;
            } catch (Throwable $erreur) {
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                if ($cheminCree !== null && is_file($cheminCree)) { unlink($cheminCree); }
                if ($erreur instanceof RuntimeException && !($erreur instanceof PDOException)) {
                    $erreurs[] = $erreur->getMessage();
                } else {
                    http_response_code(503);
                    $erreurs[] = 'La génération a échoué. Vérifie Dompdf et le dossier privé avant de réessayer.';
                }
            }
        }
    }

    $requete = $pdo->prepare("SELECT id, reference_document, date_creation FROM documents_location
        WHERE reservation_id = :id AND type_document = 'contrat' ORDER BY id DESC LIMIT 1");
    $requete->execute(['id' => $id]);
    $contrat = $requete->fetch();
} catch (PDOException $erreur) {
    http_response_code(503); exit('Chargement du contrat temporairement indisponible.');
}

ouvrirPage('Contrat du dossier n° ' . $id);
?>
<?php if ($erreurs !== []): ?><div class="alert alert-danger" role="alert"><ul class="mb-0">
<?php foreach ($erreurs as $message): ?><li><?= e($message) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<section class="bloc">
    <h2 class="h4"><?= e($reservation['marque'] . ' ' . $reservation['modele']) ?></h2>
    <p>Statut de la réservation : <?= e($reservation['statut']) ?></p>
    <?php if ($contrat): ?>
        <p>Référence : <strong><?= e($contrat['reference_document']) ?></strong></p>
        <a class="bouton-or" href="document-location.php?id=<?= (int) $contrat['id'] ?>">Télécharger le contrat PDF</a>
    <?php elseif ($estAgence && $reservation['statut'] === 'acceptee'): ?>
        <p>Les données et tarifs seront figés dans le PDF lors de sa génération.</p>
        <form method="post" action="contrat.php?id=<?= $id ?>">
            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf_contrat']) ?>">
            <button type="submit" class="bouton-or">Générer le contrat PDF</button>
        </form>
    <?php else: ?><p>Le contrat n’est pas encore disponible. L’agence doit d’abord accepter le dossier et générer le document.</p><?php endif; ?>
    <p class="small text-secondary mt-3 mb-0">Document de démonstration, non signé. Le PDF ne constitue pas une preuve de paiement.
        Le paiement sera ajouté à la prochaine étape.</p>
</section>
<p class="mt-4"><a class="text-dark" href="<?= $estAgence ? 'agence-dossier.php' : 'dossier.php' ?>?id=<?= $id ?>">Retour au dossier</a></p>
<?php fermerPage(); ?>
