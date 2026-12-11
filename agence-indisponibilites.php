<?php

declare(strict_types=1);
require __DIR__ . '/app/espace-agence.php';
require __DIR__ . '/app/indisponibilites.php';
$estPost = $_SERVER['REQUEST_METHOD'] === 'POST';
if (!$estPost && $_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405); header('Allow: GET, POST'); exit('Méthode non autorisée.');
}
$filtre = $_GET['filtre'] ?? 'a_traiter';
if (!is_string($filtre) || !in_array($filtre, ['a_traiter', 'validees', 'toutes'], true)) {
    http_response_code(400); exit('Filtre invalide.');
}
$erreurs = [];
$message = $_SESSION['indisponibilite_message'] ?? null;
unset($_SESSION['indisponibilite_message']);
if (!isset($_SESSION['csrf_indisponibilites'])) {
    $_SESSION['csrf_indisponibilites'] = bin2hex(random_bytes(32));
}
$maintenant = (new DateTimeImmutable('now', new DateTimeZone('Africa/Casablanca')))->format('Y-m-d H:i:s');
if ($estPost) {
    $jeton = $_POST['csrf'] ?? '';
    if (!is_string($jeton) || !hash_equals($_SESSION['csrf_indisponibilites'], $jeton)) {
        $erreurs[] = 'Formulaire expiré. Actualise la page.';
    } else {
        try {
            // Une lecture avant le verrou véhicule ne doit pas figer une ancienne vue
            // des conflits. READ COMMITTED s'applique uniquement à cette transaction.
            $pdo->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
            $pdo->beginTransaction();
            $resultat = traiterImmobilisation($pdo, (int) $utilisateur['id'], $_POST, $maintenant);
            $pdo->commit();
            $_SESSION['indisponibilite_message'] = $resultat;
            $_SESSION['csrf_indisponibilites'] = bin2hex(random_bytes(32));
            header('Location: agence-indisponibilites.php?filtre=' . urlencode($filtre)); exit;
        } catch (Throwable $erreur) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            if ($erreur instanceof RuntimeException && !($erreur instanceof PDOException)) {
                $erreurs[] = $erreur->getMessage();
            } else {
                http_response_code(503); $erreurs[] = 'Traitement temporairement indisponible.';
            }
        }
    }
}
try {
    $vehicules = $pdo->query('SELECT id, marque, modele, immatriculation FROM vehicules ORDER BY marque, modele')->fetchAll();
    $condition = match ($filtre) {
        'a_traiter' => ' WHERE i.date_validation_fin IS NULL',
        'validees' => ' WHERE i.date_validation_fin IS NOT NULL',
        default => '',
    };
    $lignes = $pdo->query('SELECT i.*, v.marque, v.modele, v.immatriculation,
        u.prenom AS prenom_validateur, u.nom AS nom_validateur
        FROM indisponibilites i INNER JOIN vehicules v ON v.id = i.vehicule_id
        LEFT JOIN utilisateurs u ON u.id = i.valide_par' . $condition . '
        ORDER BY i.date_debut DESC, i.id DESC LIMIT 100')->fetchAll();
} catch (PDOException $erreur) {
    http_response_code(503); exit('Chargement temporairement indisponible.');
}
$motifs = ['nettoyage_revision' => 'Nettoyage + révision', 'entretien' => 'Entretien', 'reparation' => 'Réparation', 'autre' => 'Autre'];
$valeur = static function (string $nom): string {
    $v = $_POST[$nom] ?? ''; return is_string($v) ? $v : '';
};
ouvrirPageAgence('Indisponibilités et remise en service');
?>
<p class="text-secondary">Une voiture n’est remise en service que lorsque ses contrôles sont validés et les délais écoulés.
    Ses réservations et autres immobilisations restent prises en compte. Les tarifs et fiches véhicules ne sont pas modifiés ici.</p>
<?php if (is_string($message)): ?><div class="alert alert-info" role="status"><?= e($message) ?></div><?php endif; ?>
<?php if ($erreurs !== []): ?><div class="alert alert-danger" role="alert"><ul class="mb-0">
<?php foreach ($erreurs as $erreur): ?><li><?= e($erreur) ?></li><?php endforeach; ?></ul></div><?php endif; ?>

<section class="bloc mb-4" aria-labelledby="titre-ajout"><h2 class="h4" id="titre-ajout">Ajouter une immobilisation</h2>
    <p class="small text-secondary">Le nettoyage/révision de 24 h est créé automatiquement au retour.
        Ce formulaire sert aux entretiens, réparations et autres motifs.</p>
    <form method="post" action="agence-indisponibilites.php?filtre=<?= e($filtre) ?>">
        <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf_indisponibilites']) ?>">
        <input type="hidden" name="action" value="creer">
        <div class="row g-3">
            <div class="col-12 col-lg-6"><label for="vehicule" class="form-label">Véhicule</label>
                <select id="vehicule" name="vehicule_id" class="form-select" required>
                    <option value="">Choisir un véhicule</option>
                    <?php foreach ($vehicules as $v): ?><option value="<?= (int) $v['id'] ?>" <?= $valeur('vehicule_id') === (string) $v['id'] ? 'selected' : '' ?>>
                        <?= e($v['marque'] . ' ' . $v['modele'] . ' — ' . $v['immatriculation']) ?></option><?php endforeach; ?>
                </select></div>
            <div class="col-12 col-lg-6"><label for="motif" class="form-label">Motif</label>
                <select id="motif" name="motif" class="form-select" required>
                    <?php foreach (['entretien', 'reparation', 'autre'] as $m): ?><option value="<?= e($m) ?>" <?= $valeur('motif') === $m ? 'selected' : '' ?>><?= e($motifs[$m]) ?></option><?php endforeach; ?>
                </select></div>
            <div class="col-12 col-md-6"><label for="debut" class="form-label">Début</label>
                <input type="datetime-local" id="debut" name="date_debut" class="form-control" value="<?= e($valeur('date_debut')) ?>" required></div>
            <div class="col-12 col-md-6"><label for="fin" class="form-label">Fin prévue</label>
                <input type="datetime-local" id="fin" name="date_fin" class="form-control" value="<?= e($valeur('date_fin')) ?>" required></div>
            <div class="col-12"><label for="description" class="form-label">Explication</label>
                <textarea id="description" name="description" class="form-control" rows="2" maxlength="1000" required><?= e($valeur('description')) ?></textarea></div>
        </div>
        <div class="form-check mt-3"><input type="checkbox" id="prioritaire" name="prioritaire" value="1" class="form-check-input">
            <label for="prioritaire" class="form-check-label">Immobilisation prioritaire : si des locations sont affectées, je prends en charge leur traitement.</label></div>
        <p class="small text-secondary">Sans cette confirmation, une période en conflit est refusée.
            Avec elle, les dossiers affectés sont signalés et restent à traiter par l’agence.</p>
        <button class="bouton-or" type="submit">Enregistrer l’immobilisation</button>
    </form>
</section>

<form action="agence-indisponibilites.php" method="get" class="d-flex flex-wrap align-items-end gap-3 mb-4">
    <div><label class="form-label" for="filtre">Afficher</label><select id="filtre" name="filtre" class="form-select">
        <?php foreach (['a_traiter' => 'Non validées', 'validees' => 'Validées', 'toutes' => 'Toutes'] as $cle => $libelle): ?>
            <option value="<?= e($cle) ?>" <?= $filtre === $cle ? 'selected' : '' ?>><?= e($libelle) ?></option>
        <?php endforeach; ?></select></div><button type="submit" class="bouton-or">Filtrer</button>
</form>
<p class="small text-secondary">Les 100 dernières périodes correspondant au filtre sont affichées.</p>
<?php if ($lignes === []): ?><div class="bloc">Aucune période pour ce filtre.</div><?php endif; ?>
<?php foreach ($lignes as $ligne): ?>
    <section class="bloc mb-3" aria-labelledby="intervention-<?= (int) $ligne['id'] ?>">
        <h2 class="h4" id="intervention-<?= (int) $ligne['id'] ?>"><?= e($ligne['marque'] . ' ' . $ligne['modele']) ?> — <?= e($motifs[$ligne['motif']]) ?></h2>
        <p class="mb-1">Immatriculation : <?= e($ligne['immatriculation']) ?> — Intervention n° <?= (int) $ligne['id'] ?></p>
        <p>Du <?= e((new DateTimeImmutable($ligne['date_debut']))->format('d/m/Y H:i')) ?>
            au <?= e((new DateTimeImmutable($ligne['date_fin_prevue']))->format('d/m/Y H:i')) ?></p>
        <p><?= nl2br(e($ligne['description'] ?? '')) ?></p>
        <?php if ($ligne['reservation_id'] !== null): ?><p><a class="text-dark" href="agence-dossier.php?id=<?= (int) $ligne['reservation_id'] ?>">Dossier de location associé</a></p><?php endif; ?>
        <?php if ($ligne['date_validation_fin'] !== null): ?>
            <p class="text-success mb-0">Contrôle terminé le <?= e((new DateTimeImmutable($ligne['date_validation_fin']))->format('d/m/Y à H:i')) ?>
                par <?= e(($ligne['prenom_validateur'] ?? '') . ' ' . ($ligne['nom_validateur'] ?? '')) ?>.</p>
        <?php else: ?>
            <?php $peutValider = immobilisationPeutValider($ligne, $maintenant); ?>
            <form method="post" action="agence-indisponibilites.php?filtre=<?= e($filtre) ?>">
                <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf_indisponibilites']) ?>">
                <input type="hidden" name="action" value="valider"><input type="hidden" name="id" value="<?= (int) $ligne['id'] ?>">
                <button class="bouton-or" type="submit" <?= $peutValider ? '' : 'disabled' ?>>Valider la fin du contrôle</button>
            </form>
            <p class="small text-secondary mt-2"><?= $peutValider
                ? 'Le délai est écoulé. Valide uniquement si le nettoyage et les contrôles sont réellement terminés.'
                : 'Le délai n’est pas écoulé. La fin du contrôle ne peut pas encore être validée.' ?></p>
            <details class="mt-3"><summary>Prolonger cette période</summary>
                <form method="post" class="mt-3" action="agence-indisponibilites.php?filtre=<?= e($filtre) ?>">
                    <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf_indisponibilites']) ?>">
                    <input type="hidden" name="action" value="prolonger"><input type="hidden" name="id" value="<?= (int) $ligne['id'] ?>">
                    <label class="form-label" for="fin-<?= (int) $ligne['id'] ?>">Nouvelle fin prévue</label>
                    <input id="fin-<?= (int) $ligne['id'] ?>" type="datetime-local" name="date_fin" class="form-control mb-2" required>
                    <label class="form-label" for="raison-<?= (int) $ligne['id'] ?>">Motif de prolongation</label>
                    <textarea id="raison-<?= (int) $ligne['id'] ?>" name="description" rows="2" class="form-control mb-2" maxlength="1000" required></textarea>
                    <div class="form-check mb-3"><input type="checkbox" id="priorite-<?= (int) $ligne['id'] ?>" name="prioritaire" value="1" class="form-check-input">
                        <label class="form-check-label" for="priorite-<?= (int) $ligne['id'] ?>">Prolongation prioritaire : je traiterai les dossiers affectés s’il y a un conflit.</label></div>
                    <button class="bouton-or" type="submit">Prolonger</button>
                </form>
            </details>
        <?php endif; ?>
    </section>
<?php endforeach; ?>
<?php fermerPage(); ?>
