<?php

declare(strict_types=1);
require __DIR__ . '/app/espace-client.php';
exigerClient($utilisateur);
$stockage = require __DIR__ . '/config/stockage.php';

$id = identifiant($_GET, 'id');
if (!$id) {
    http_response_code(400);
    exit('Identifiant de réservation invalide.');
}

$estPost = $_SERVER['REQUEST_METHOD'] === 'POST';
if (!$estPost && $_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    header('Allow: GET, POST');
    exit('Méthode non autorisée.');
}

$erreurs = [];
$documents = [];
$reservation = null;
$succes = $_SESSION['document_envoye'] ?? null;
unset($_SESSION['document_envoye']);
if (!isset($_SESSION['csrf_documents'])) {
    $_SESSION['csrf_documents'] = bin2hex(random_bytes(32));
}

try {
    $requete = $pdo->prepare('SELECT r.*, v.marque, v.modele FROM reservations r
        INNER JOIN vehicules v ON v.id = r.vehicule_id
        WHERE r.id = :id AND r.client_id = :client');
    $requete->execute(['id' => $id, 'client' => $utilisateur['id']]);
    $reservation = $requete->fetch();
    if (!$reservation) {
        http_response_code(404);
        exit('Dossier introuvable.');
    }

    if ($estPost) {
        $jeton = $_POST['csrf'] ?? '';
        $type = $_POST['type_document'] ?? '';
        if (!is_string($jeton) || !hash_equals($_SESSION['csrf_documents'], $jeton)) {
            $erreurs[] = 'Formulaire expiré. Actualise la page.';
        }
        if (!is_string($type) || !in_array($type, ['permis', 'identite'], true)) {
            $erreurs[] = 'Choisis le permis ou la pièce d’identité.';
        }
        if ($reservation['statut'] !== 'en_attente') {
            $erreurs[] = 'Le dépôt de documents est fermé pour ce dossier.';
        }

        $fichier = $_FILES['document'] ?? null;
        if (!is_array($fichier) || !isset($fichier['error']) || !is_int($fichier['error'])
            || $fichier['error'] !== UPLOAD_ERR_OK) {
            $erreurs[] = 'Envoi impossible. Choisis un fichier JPG, PNG ou PDF de 5 Mo maximum.';
        } else {
            $temporaire = $fichier['tmp_name'] ?? null;
            if (!is_string($temporaire) || !is_uploaded_file($temporaire)) {
                $erreurs[] = 'Fichier transmis invalide.';
            } else {
                $taille = filesize($temporaire);
                $mime = (new finfo(FILEINFO_MIME_TYPE))->file($temporaire);
                $formats = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'application/pdf' => 'pdf'];
                if ($taille === false || $taille <= 0 || $taille > $stockage['taille_max_octets']) {
                    $erreurs[] = 'Le fichier doit être non vide et ne pas dépasser 5 Mo.';
                }
                if (!is_string($mime) || !isset($formats[$mime])) {
                    $erreurs[] = 'Seuls les fichiers JPG, PNG et PDF sont acceptés.';
                }
            }
        }

        $dossierStockage = $stockage['documents_clients'];
        if (!is_dir($dossierStockage) || !is_writable($dossierStockage)) {
            $erreurs[] = 'Le dossier privé de stockage n’est pas prêt. Vérifie son installation.';
        }

        if ($erreurs === []) {
            $cheminComplet = null;
            try {
                $pdo->beginTransaction();
                // Tous les futurs traitements de validation du dossier devront
                // verrouiller cette même réservation avant de modifier ses documents.
                $requete = $pdo->prepare('SELECT statut FROM reservations
                    WHERE id = :id AND client_id = :client FOR UPDATE');
                $requete->execute(['id' => $id, 'client' => $utilisateur['id']]);
                if ($requete->fetchColumn() !== 'en_attente') {
                    throw new RuntimeException('Le dépôt est fermé : le dossier a changé de statut.');
                }

                $requete = $pdo->prepare('SELECT statut FROM documents_client
                    WHERE reservation_id = :id AND type_document = :type ORDER BY id DESC LIMIT 1');
                $requete->execute(['id' => $id, 'type' => $type]);
                if ($requete->fetchColumn() === 'valide') {
                    throw new RuntimeException('Ce document est déjà validé. Contacte l’agence pour le modifier.');
                }

                $nomStocke = bin2hex(random_bytes(20)) . '.' . $formats[$mime];
                $cheminComplet = $dossierStockage . '/' . $nomStocke;
                if (!move_uploaded_file($temporaire, $cheminComplet)) {
                    throw new RuntimeException('Le fichier n’a pas pu être enregistré.');
                }

                // Le nom affiché est conservé, mais jamais utilisé comme chemin.
                $nomOriginal = $fichier['name'] ?? 'document';
                $nomOriginal = is_string($nomOriginal) ? basename(str_replace('\\', '/', $nomOriginal)) : 'document';
                if (strlen($nomOriginal) > 200 || !preg_match('//u', $nomOriginal)) {
                    $nomOriginal = 'document.' . $formats[$mime];
                }

                $requete = $pdo->prepare("INSERT INTO documents_client
                    (reservation_id, type_document, chemin_fichier, nom_original, type_mime, taille_octets, statut)
                    VALUES (:reservation, :type, :chemin, :nom, :mime, :taille, 'en_attente')");
                $requete->execute(['reservation' => $id, 'type' => $type, 'chemin' => $nomStocke,
                    'nom' => $nomOriginal, 'mime' => $mime, 'taille' => $taille]);
                $documentId = (int) $pdo->lastInsertId();

                $requete = $pdo->prepare("INSERT INTO historique_actions
                    (utilisateur_id, action, entite, entite_id, description)
                    VALUES (:utilisateur, 'document_transmis', 'document_client', :document,
                        'Nouveau document transmis pour vérification.')");
                $requete->execute(['utilisateur' => $utilisateur['id'], 'document' => $documentId]);

                $pdo->commit();
                $_SESSION['document_envoye'] = $id;
                $_SESSION['csrf_documents'] = bin2hex(random_bytes(32));
                header('Location: dossier.php?id=' . $id);
                exit;
            } catch (Throwable $erreur) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if ($cheminComplet !== null && is_file($cheminComplet)) {
                    unlink($cheminComplet);
                }
                if ($erreur instanceof RuntimeException && !($erreur instanceof PDOException)) {
                    $erreurs[] = $erreur->getMessage();
                } else {
                    http_response_code(503);
                    $erreurs[] = 'Enregistrement temporairement indisponible.';
                }
            }
        }
    }

    // Seul le dernier envoi de chaque type est utilisé pour le dossier actuel.
    $requete = $pdo->prepare("SELECT d.* FROM documents_client d
        INNER JOIN (
            SELECT MAX(id) AS dernier_id FROM documents_client
            WHERE reservation_id = :reservation AND type_document IN ('permis', 'identite')
            GROUP BY type_document
        ) derniers ON derniers.dernier_id = d.id");
    $requete->execute(['reservation' => $id]);
    foreach ($requete->fetchAll() as $document) {
        $documents[$document['type_document']] = $document;
    }
} catch (PDOException $erreur) {
    http_response_code(503);
    exit('Chargement du dossier temporairement indisponible.');
}

ouvrirPage('Mon dossier n° ' . $id);
if ($reservation['statut'] === 'terminee') {
    echo '<p><a class="bouton-or" href="recapitulatif.php?id=' . $id . '">Récapitulatif final et PDF</a></p>';
    echo '<p><a class="bouton-or" href="paiement-supplements.php?id=' . $id . '">Régler les suppléments</a></p>';
}

echo '<p><a class="bouton-or" href="annulation.php?id=' . $id . '">Annulation et remboursement</a></p>';
$libelles = ['permis' => 'Permis de conduire', 'identite' => 'Pièce d’identité'];
$statuts = ['en_attente' => 'À vérifier', 'valide' => 'Validé', 'refuse' => 'Refusé'];
?>
<div class="bloc mb-4">
    <h2 class="h4"><?= e($reservation['marque'] . ' ' . $reservation['modele']) ?></h2>
    <p class="mb-1">Statut du dossier : <?= e($reservation['statut']) ?></p>
    <p class="mb-0 text-secondary">Le permis et la pièce d’identité doivent être vérifiés par l’agence avant paiement.
        L’envoi des fichiers ne confirme pas la réservation.</p>
</div>
<?php if ($succes === $id): ?>
    <div class="alert alert-success" role="status">Document envoyé. Il attend la vérification de l’agence.</div>
<?php endif; ?>
<?php if ($erreurs !== []): ?>
    <div class="alert alert-danger" role="alert"><ul class="mb-0">
        <?php foreach ($erreurs as $message): ?><li><?= e($message) ?></li><?php endforeach; ?>
    </ul></div>
<?php endif; ?>
<?php if (in_array(
    $reservation['statut'],
    ['acceptee', 'confirmee', 'en_cours', 'terminee'],
    true
)): ?>
    <div class="bloc mb-4">
        <h2 class="h4">Mon contrat</h2>

        <p>
            Retrouvez le contrat mis à disposition par l’agence.
        </p>

        <a href="contrat.php?id=<?= $id ?>" class="bouton-or">
            Consulter mon contrat
        </a>
    </div>
<?php endif; ?>
<?php if ($reservation['statut'] === 'acceptee'): ?>
    <div class="bloc mb-4">
        <h2 class="h4">Paiement de démonstration</h2>

        <p>
            Testez le paiement après validation du dossier
            et génération du contrat.
        </p>

        <a href="paiement.php?id=<?= $id ?>" class="bouton-or">
            Accéder au paiement simulé
        </a>
    </div>
<?php endif; ?>
<div class="row g-4">
<?php foreach ($libelles as $type => $libelle): ?>
    <?php $document = $documents[$type] ?? null; ?>
    <div class="col-12 col-lg-6"><section class="bloc h-100" aria-labelledby="titre-<?= e($type) ?>">
        <h2 id="titre-<?= e($type) ?>" class="h4"><?= e($libelle) ?></h2>
        <?php if ($document): ?>
            <p>Statut : <strong><?= e($statuts[$document['statut']]) ?></strong></p>
            <p class="text-break"><?= e($document['nom_original']) ?></p>
            <p><a class="text-dark" href="document.php?id=<?= (int) $document['id'] ?>">Télécharger mon dernier envoi</a></p>
            <?php if ($document['statut'] === 'refuse'): ?>
                <p class="text-danger">Motif : <?= e((string) $document['motif_refus']) ?></p>
            <?php endif; ?>
        <?php else: ?>
            <p class="text-secondary">Aucun document transmis.</p>
        <?php endif; ?>
        <?php if ($reservation['statut'] === 'en_attente' && (!$document || $document['statut'] !== 'valide')): ?>
            <form action="dossier.php?id=<?= $id ?>" method="post" enctype="multipart/form-data">
                <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf_documents']) ?>">
                <input type="hidden" name="type_document" value="<?= e($type) ?>">
                <label for="fichier-<?= e($type) ?>" class="form-label">Fichier JPG, PNG ou PDF — 5 Mo maximum</label>
                <input type="file" class="form-control mb-3" id="fichier-<?= e($type) ?>" name="document"
                    accept=".jpg,.jpeg,.png,.pdf" required>
                <button type="submit" class="bouton-or"><?= $document ? 'Remplacer mon envoi' : 'Envoyer le document' ?></button>
            </form>
        <?php endif; ?>
    </section></div>
<?php endforeach; ?>
</div>
<p class="mt-4"><a class="text-dark" href="mes-reservations.php">Retour à mes réservations</a></p>
<?php fermerPage(); ?>
