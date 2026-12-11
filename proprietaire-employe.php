<?php
declare(strict_types=1);
require __DIR__ . '/app/espace-proprietaire.php';
require __DIR__ . '/app/comptes-employes.php';
$id = isset($_GET['id']) ? identifiant($_GET, 'id') : null;
if ($id === 0) { http_response_code(400); exit('Identifiant invalide.'); }
$estPost = $_SERVER['REQUEST_METHOD'] === 'POST';
if (!$estPost && $_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405); header('Allow: GET, POST'); exit('Méthode non autorisée.');
}
$employe = null; $erreurs = [];
if (!isset($_SESSION['csrf_employe'])) { $_SESSION['csrf_employe'] = bin2hex(random_bytes(32)); }
if ($id !== null) {
    try {
        $requete = $pdo->prepare("SELECT id, nom, prenom, email, actif FROM utilisateurs WHERE id = :id AND role = 'employe'");
        $requete->execute(['id' => $id]); $employe = $requete->fetch();
        if (!$employe) { http_response_code(404); exit('Compte employé introuvable.'); }
    } catch (PDOException $erreur) { http_response_code(503); exit('Chargement temporairement indisponible.'); }
}
$saisie = $estPost ? $_POST : ($employe ?: ['nom' => '', 'prenom' => '', 'email' => '', 'actif' => '1']);
if ($estPost) {
    $jeton = $_POST['csrf'] ?? '';
    if (!is_string($jeton) || !hash_equals($_SESSION['csrf_employe'], $jeton)) {
        $erreurs[] = 'Formulaire expiré. Actualise la page.';
    } else {
        try {
            $donnees = employeInformations($saisie);
            $hash = null;
            if ($id === null) {
                $motDePasse = compteVerifierMotDePasse($_POST['mot_de_passe'] ?? null, $_POST['confirmation'] ?? null);
                $hash = password_hash($motDePasse, PASSWORD_BCRYPT);
            }
            $pdo->beginTransaction();
            if ($id !== null) {
                // Le rôle est contrôlé dans le serveur, jamais choisi par le formulaire.
                $requete = $pdo->prepare("SELECT id FROM utilisateurs WHERE id = :id AND role = 'employe' FOR UPDATE");
                $requete->execute(['id' => $id]);
                if ($requete->fetchColumn() === false) { throw new RuntimeException('Ce compte n’est plus un compte employé.'); }
                $donnees['id'] = $id;
                $requete = $pdo->prepare("UPDATE utilisateurs SET nom = :nom, prenom = :prenom,
                    email = :email, actif = :actif WHERE id = :id AND role = 'employe'");
                $requete->execute($donnees);
                $action = 'employe_modifie'; $message = 'Compte employé mis à jour. Son historique est conservé.';
            } else {
                $donnees['mot_de_passe'] = $hash;
                $requete = $pdo->prepare("INSERT INTO utilisateurs (nom, prenom, email, actif, mot_de_passe, role)
                    VALUES (:nom, :prenom, :email, :actif, :mot_de_passe, 'employe')");
                $requete->execute($donnees); $id = (int) $pdo->lastInsertId();
                $action = 'employe_cree'; $message = 'Compte employé créé. Aucun email automatique n’a été envoyé.';
            }
            $requete = $pdo->prepare('INSERT INTO historique_actions
                (utilisateur_id, action, entite, entite_id, description)
                VALUES (:auteur, :action, :entite, :id, :description)');
            $requete->execute(['auteur' => $utilisateur['id'], 'action' => $action,
                'entite' => 'utilisateur', 'id' => $id, 'description' => $message]);
            $pdo->commit();
            $_SESSION['csrf_employe'] = bin2hex(random_bytes(32));
            $_SESSION['employe_message'] = $message;
            header('Location: proprietaire-employes.php'); exit;
        } catch (Throwable $erreur) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            if ($erreur instanceof PDOException && (int) ($erreur->errorInfo[1] ?? 0) === 1062) {
                $erreurs[] = 'Cette adresse email est déjà utilisée par un compte.';
            } elseif ($erreur instanceof RuntimeException && !($erreur instanceof PDOException)) {
                $erreurs[] = $erreur->getMessage();
            } else { http_response_code(503); $erreurs[] = 'Enregistrement temporairement indisponible.'; }
        }
    }
}
$valeur = static function (string $champ) use ($saisie): string {
    $v = $saisie[$champ] ?? ''; return is_string($v) || is_int($v) ? (string) $v : '';
};
ouvrirPageAgence($employe ? 'Modifier un employé' : 'Créer un employé');
?>
<?php if ($erreurs !== []): ?><div class="alert alert-danger" role="alert"><ul class="mb-0">
<?php foreach ($erreurs as $message): ?><li><?= e($message) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<section class="bloc">
    <form action="proprietaire-employe.php<?= $employe ? '?id=' . (int) $employe['id'] : '' ?>" method="post">
        <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf_employe']) ?>">
        <div class="row g-3">
            <?php foreach (['prenom' => 'Prénom', 'nom' => 'Nom'] as $champ => $libelle): ?>
                <div class="col-12 col-md-6"><label class="form-label" for="<?= e($champ) ?>"><?= e($libelle) ?></label>
                    <input class="form-control" id="<?= e($champ) ?>" name="<?= e($champ) ?>" maxlength="100" value="<?= e($valeur($champ)) ?>" required></div>
            <?php endforeach; ?>
            <div class="col-12"><label class="form-label" for="email">Adresse email de connexion</label>
                <input class="form-control" id="email" name="email" type="email" maxlength="254" autocomplete="off" value="<?= e($valeur('email')) ?>" required></div>
            <?php if (!$employe): ?>
                <div class="col-12 col-md-6"><label class="form-label" for="mdp">Mot de passe initial</label>
                    <input class="form-control" type="password" id="mdp" name="mot_de_passe" autocomplete="new-password" minlength="12" maxlength="72" required></div>
                <div class="col-12 col-md-6"><label class="form-label" for="confirmation">Confirmer le mot de passe</label>
                    <input class="form-control" type="password" id="confirmation" name="confirmation" autocomplete="new-password" minlength="12" maxlength="72" required></div>
                <p class="small text-secondary">Au moins 12 caractères, 72 octets maximum. Le mot de passe initial n’est pas envoyé par email.
                    L’employé pourra le modifier depuis « Mon compte ». Le changement n’est pas imposé automatiquement dans cette version.</p>
            <?php endif; ?>
        </div>
        <div class="form-check my-3"><input id="actif" name="actif" value="1" type="checkbox" class="form-check-input" <?= $valeur('actif') === '1' ? 'checked' : '' ?>>
            <label class="form-check-label" for="actif">Compte actif</label></div>
        <p class="small text-secondary">Désactiver empêche la connexion et bloque les prochaines requêtes vers les pages privées.
            Le compte et ses anciennes actions ne sont pas supprimés.</p>
        <button type="submit" class="bouton-or">Enregistrer le compte employé</button>
    </form>
</section>
<p class="mt-4"><a class="text-dark" href="proprietaire-employes.php">Retour aux employés</a></p>
<?php fermerPage(); ?>
