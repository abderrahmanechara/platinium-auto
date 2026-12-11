<?php

declare(strict_types=1);
require __DIR__ . '/app/espace-agence.php';
$id = identifiant($_GET, 'id');
if (!$id) {
    http_response_code(400);
    exit('Identifiant invalide.');
}
$estPost = $_SERVER['REQUEST_METHOD'] === 'POST';
if (!$estPost && $_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    header('Allow: GET, POST');
    exit('Méthode non autorisée.');
}

function derniersDocuments(PDO $pdo, int $id): array
{
    $requete = $pdo->prepare("SELECT d.* FROM documents_client d INNER JOIN (
        SELECT MAX(id) AS dernier_id FROM documents_client
        WHERE reservation_id = :reservation AND type_document IN ('permis', 'identite')
        GROUP BY type_document
    ) derniers ON derniers.dernier_id = d.id");
    $requete->execute(['reservation' => $id]);
    $resultat = [];
    foreach ($requete->fetchAll() as $document) {
        $resultat[$document['type_document']] = $document;
    }
    return $resultat;
}

$erreurs = [];
$succes = $_SESSION['agence_succes'] ?? null;
unset($_SESSION['agence_succes']);
if (!isset($_SESSION['csrf_agence'])) {
    $_SESSION['csrf_agence'] = bin2hex(random_bytes(32));
}

if ($estPost) {
    $jeton = $_POST['csrf'] ?? '';
    $action = $_POST['action'] ?? '';
    $motif = $_POST['motif'] ?? '';
    $motif = is_string($motif) ? trim($motif) : '';
    if (!is_string($jeton) || !hash_equals($_SESSION['csrf_agence'], $jeton)) {
        $erreurs[] = 'Formulaire expiré. Actualise la page.';
    }
    if (!is_string($action) || !in_array($action,
        ['valider_document', 'refuser_document', 'accepter_dossier', 'refuser_dossier'], true)) {
        $erreurs[] = 'Action invalide.';
    }
    if (strlen($motif) > 4000) {
        $erreurs[] = 'Le motif est trop long.';
    }
    if (in_array($action, ['refuser_document', 'refuser_dossier'], true) && $motif === '') {
        $erreurs[] = 'Un motif est obligatoire pour un refus.';
    }

    if ($erreurs === []) {
        try {
            $pdo->beginTransaction();
            // Même verrou que celui utilisé par dossier.php lors d'un nouvel envoi.
            $requete = $pdo->prepare('SELECT id, statut, date_debut FROM reservations WHERE id = :id FOR UPDATE');
            $requete->execute(['id' => $id]);
            $reservationVerrouillee = $requete->fetch();
            if (!$reservationVerrouillee || $reservationVerrouillee['statut'] !== 'en_attente') {
                throw new RuntimeException('Ce dossier n’est plus en attente. Actualise la page.');
            }
            $documents = derniersDocuments($pdo, $id);
            $maintenant = (new DateTimeImmutable('now', new DateTimeZone('Africa/Casablanca')))->format('Y-m-d H:i:s');
            $entite = 'reservation';
            $entiteId = $id;
            $description = '';

            if (in_array($action, ['valider_document', 'refuser_document'], true)) {
                $type = $_POST['type_document'] ?? '';
                $documentId = identifiant($_POST, 'document_id');
                if (!is_string($type) || !isset($documents[$type])
                    || (int) $documents[$type]['id'] !== $documentId) {
                    throw new RuntimeException('Le document a changé. Actualise et consulte le dernier envoi.');
                }
                if ($documents[$type]['statut'] !== 'en_attente') {
                    throw new RuntimeException('Ce document a déjà été traité.');
                }
                $nouveauStatut = $action === 'valider_document' ? 'valide' : 'refuse';
                $requete = $pdo->prepare('UPDATE documents_client SET statut = :statut,
                    motif_refus = :motif, verifie_par = :employe, date_verification = :date
                    WHERE id = :id AND reservation_id = :reservation');
                $requete->execute(['statut' => $nouveauStatut,
                    'motif' => $nouveauStatut === 'refuse' ? $motif : null,
                    'employe' => $utilisateur['id'], 'date' => $maintenant,
                    'id' => $documentId, 'reservation' => $id]);
                $entite = 'document_client';
                $entiteId = $documentId;
                $description = 'Document ' . $type . ' : ' . $nouveauStatut . '.';
            } elseif ($action === 'accepter_dossier') {
                foreach (['permis', 'identite'] as $type) {
                    if (!isset($documents[$type]) || $documents[$type]['statut'] !== 'valide') {
                        throw new RuntimeException('Valide le dernier permis et la dernière pièce d’identité avant d’accepter le dossier.');
                    }
                }
                if ($reservationVerrouillee['date_debut'] <= $maintenant) {
                    throw new RuntimeException('Le départ prévu est déjà passé. Ce dossier ne peut plus être accepté.');
                }
                $requete = $pdo->prepare("UPDATE reservations SET statut = 'acceptee', motif_refus = NULL WHERE id = :id");
                $requete->execute(['id' => $id]);
                $description = 'Dossier accepté après validation des deux documents. Aucun paiement confirmé.';
            } else {
                $requete = $pdo->prepare("UPDATE reservations SET statut = 'refusee', motif_refus = :motif WHERE id = :id");
                $requete->execute(['id' => $id, 'motif' => $motif]);
                $description = 'Dossier refusé avant paiement.';
            }

            $requete = $pdo->prepare('INSERT INTO historique_actions
                (utilisateur_id, action, entite, entite_id, description)
                VALUES (:utilisateur, :action, :entite, :id, :description)');
            $requete->execute(['utilisateur' => $utilisateur['id'], 'action' => $action,
                'entite' => $entite, 'id' => $entiteId, 'description' => $description]);
            $pdo->commit();
            $_SESSION['agence_succes'] = $id;
            $_SESSION['csrf_agence'] = bin2hex(random_bytes(32));
            header('Location: agence-dossier.php?id=' . $id);
            exit;
        } catch (Throwable $erreur) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($erreur instanceof RuntimeException && !($erreur instanceof PDOException)) {
                $erreurs[] = $erreur->getMessage();
            } else {
                http_response_code(503);
                $erreurs[] = 'Traitement temporairement indisponible.';
            }
        }
    }
}

try {
    $requete = $pdo->prepare('SELECT r.*, u.prenom, u.nom, u.email, u.telephone,
        v.marque, v.modele FROM reservations r
        INNER JOIN utilisateurs u ON u.id = r.client_id
        INNER JOIN vehicules v ON v.id = r.vehicule_id WHERE r.id = :id');
    $requete->execute(['id' => $id]);
    $reservation = $requete->fetch();
    if (!$reservation) {
        http_response_code(404);
        exit('Dossier introuvable.');
    }
    $documents = derniersDocuments($pdo, $id);
} catch (PDOException $erreur) {
    http_response_code(503);
    exit('Chargement temporairement indisponible.');
}

$modifiable = $reservation['statut'] === 'en_attente';
$documentsValides = isset($documents['permis'], $documents['identite'])
    && $documents['permis']['statut'] === 'valide' && $documents['identite']['statut'] === 'valide';
$libelles = ['permis' => 'Permis de conduire', 'identite' => 'Pièce d’identité'];
$statutsDocuments = ['en_attente' => 'À vérifier', 'valide' => 'Validé', 'refuse' => 'Refusé'];
ouvrirPageAgence('Dossier n° ' . $id);
if ($reservation['statut'] === 'terminee') {
    echo '<p><a class="bouton-or" href="recapitulatif.php?id=' . $id . '">Récapitulatif final et PDF</a></p>';
}

?>
<?php if ($succes === $id): ?><div class="alert alert-success" role="status">Action enregistrée.</div><?php endif; ?>
<?php if ($erreurs !== []): ?><div class="alert alert-danger" role="alert"><ul class="mb-0">
    <?php foreach ($erreurs as $message): ?><li><?= e($message) ?></li><?php endforeach; ?>
</ul></div><?php endif; ?>
<section class="bloc mb-4" aria-labelledby="titre-resume">
    <h2 id="titre-resume" class="h4"><?= e($reservation['marque'] . ' ' . $reservation['modele']) ?></h2>
    <p class="mb-1">Client : <?= e($reservation['prenom'] . ' ' . $reservation['nom']) ?></p>
    <p class="mb-1">Email : <?= e($reservation['email']) ?> — Téléphone : <?= e((string) $reservation['telephone']) ?></p>
    <p class="mb-1">Du <?= e((new DateTimeImmutable($reservation['date_debut']))->format('d/m/Y H:i')) ?>
        au <?= e((new DateTimeImmutable($reservation['date_fin']))->format('d/m/Y H:i')) ?></p>
    <p class="mb-1">Montant convenu : <?= e(str_replace('.', ',', $reservation['montant_location'])) ?> DH</p>
    <p class="mb-0">Statut : <strong><?= e($reservation['statut']) ?></strong></p>
    <?php if ($reservation['motif_refus']): ?><p class="mt-2 mb-0 text-danger">Motif du refus : <?= e($reservation['motif_refus']) ?></p><?php endif; ?>
</section>
<?php if (in_array(
    $reservation['statut'],
    ['acceptee', 'confirmee', 'en_cours', 'terminee'],
    true
)): ?>
    <div class="bloc mb-4">
        <h2 class="h4">Contrat de location</h2>

        <a href="contrat.php?id=<?= $id ?>" class="bouton-or">
            Gérer le contrat PDF
        </a>
    </div>
<?php endif; ?>
<?php if (in_array(
    $reservation['statut'],
    ['confirmee', 'en_cours', 'terminee'],
    true
)): ?>
    <div class="bloc mb-4">
        <h2 class="h4">Départ du véhicule</h2>

        <a href="agence-depart.php?id=<?= $id ?>" class="bouton-or">
            <?= $reservation['statut'] === 'confirmee'
                ? 'Enregistrer le départ'
                : 'Consulter l’état de départ' ?>
        </a>
    </div>
<?php endif; ?>
<?php if (in_array(
    $reservation['statut'],
    ['en_cours', 'terminee'],
    true
)): ?>
    <div class="bloc mb-4">
        <h2 class="h4">Retour du véhicule</h2>

        <a href="agence-retour.php?id=<?= $id ?>" class="bouton-or">
            <?= $reservation['statut'] === 'en_cours'
                ? 'Enregistrer le retour'
                : 'Consulter le retour et les frais' ?>
        </a>
    </div>
<?php endif; ?>
<section class="bloc mb-4"><h2 class="h4">Annulations et remboursements</h2>
    <a class="bouton-or" href="agence-annulation.php?id=<?= $id ?>">Consulter ou traiter les demandes</a>
</section>
<div class="row g-4">
<?php foreach ($libelles as $type => $libelle): ?>
    <?php $document = $documents[$type] ?? null; ?>
    <div class="col-12 col-lg-6"><section class="bloc h-100" aria-labelledby="titre-<?= e($type) ?>">
        <h2 id="titre-<?= e($type) ?>" class="h4"><?= e($libelle) ?></h2>
        <?php if (!$document): ?><p>Aucun document transmis.</p>
        <?php else: ?>
            <p>Dernier envoi : <strong><?= e($statutsDocuments[$document['statut']]) ?></strong></p>
            <p class="text-break"><?= e($document['nom_original']) ?></p>
            <p><a class="text-dark" href="document.php?id=<?= (int) $document['id'] ?>">Télécharger pour vérifier</a></p>
            <?php if ($document['motif_refus']): ?><p class="text-danger"><?= e($document['motif_refus']) ?></p><?php endif; ?>
            <?php if ($modifiable && $document['statut'] === 'en_attente'): ?>
                <form method="post" action="agence-dossier.php?id=<?= $id ?>">
                    <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf_agence']) ?>">
                    <input type="hidden" name="type_document" value="<?= e($type) ?>">
                    <input type="hidden" name="document_id" value="<?= (int) $document['id'] ?>">
                    <label class="form-label" for="motif-<?= e($type) ?>">Motif obligatoire en cas de refus</label>
                    <textarea id="motif-<?= e($type) ?>" name="motif" class="form-control mb-3" maxlength="1000" rows="2"></textarea>
                    <div class="d-flex flex-wrap gap-2">
                        <button class="bouton-or" name="action" value="valider_document" type="submit">Valider le document</button>
                        <button class="btn btn-outline-danger" name="action" value="refuser_document" type="submit">Refuser le document</button>
                    </div>
                </form>
            <?php endif; ?>
        <?php endif; ?>
    </section></div>
<?php endforeach; ?>
</div>
<?php if ($modifiable): ?>
    <section class="bloc mt-4" aria-labelledby="titre-decision">
        <h2 id="titre-decision" class="h4">Décision sur le dossier</h2>
        <p class="text-secondary">Accepter signifie « dossier validé, en attente de paiement ».
            Le contrat et le paiement sont accessibles après acceptation du dossier.</p>
        <form method="post" action="agence-dossier.php?id=<?= $id ?>">
            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf_agence']) ?>">
            <label for="motif-dossier" class="form-label">Motif obligatoire pour refuser le dossier</label>
            <textarea id="motif-dossier" name="motif" class="form-control mb-3" maxlength="1000" rows="2"></textarea>
            <div class="d-flex flex-wrap gap-2">
                <button type="submit" name="action" value="accepter_dossier" class="bouton-or" <?= $documentsValides ? '' : 'disabled' ?>>Accepter le dossier</button>
                <button type="submit" name="action" value="refuser_dossier" class="btn btn-outline-danger">Refuser le dossier</button>
            </div>
            <?php if (!$documentsValides): ?><p class="small text-secondary mt-3 mb-0">Les deux derniers documents doivent être validés pour accepter.</p><?php endif; ?>
        </form>
    </section>
<?php endif; ?>
<p class="mt-4"><a class="text-dark" href="agence.php">Retour aux dossiers</a></p>
<?php fermerPage(); ?>
