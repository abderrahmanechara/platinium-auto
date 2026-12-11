<?php
declare(strict_types=1);
require __DIR__ . '/app/espace-client.php';
require __DIR__ . '/app/comptes-employes.php';
// Accessible aux trois rôles : ne pas appeler exigerClient() ici.
$estPost = $_SERVER['REQUEST_METHOD'] === 'POST';
if (!$estPost && $_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405); header('Allow: GET, POST'); exit('Méthode non autorisée.');
}
$erreurs = [];
if (!isset($_SESSION['csrf_mot_de_passe'])) { $_SESSION['csrf_mot_de_passe'] = bin2hex(random_bytes(32)); }
if ($estPost) {
    $jeton = $_POST['csrf'] ?? '';
    if (!is_string($jeton) || !hash_equals($_SESSION['csrf_mot_de_passe'], $jeton)) {
        $erreurs[] = 'Formulaire expiré. Actualise la page.';
    } else {
        try {
            $nouveau = compteVerifierMotDePasse($_POST['nouveau'] ?? null, $_POST['confirmation'] ?? null);
            $actuel = $_POST['actuel'] ?? '';
            if (!is_string($actuel) || $actuel === '' || strlen($actuel) > 72 || str_contains($actuel, "\0")) {
                throw new RuntimeException('Le mot de passe actuel est incorrect.');
            }
            $pdo->beginTransaction();
            $requete = $pdo->prepare('SELECT mot_de_passe, actif FROM utilisateurs WHERE id = :id FOR UPDATE');
            $requete->execute(['id' => $utilisateur['id']]); $compte = $requete->fetch();
            if (!$compte || (int) $compte['actif'] !== 1 || !password_verify($actuel, $compte['mot_de_passe'])) {
                throw new RuntimeException('Le mot de passe actuel est incorrect ou le compte est indisponible.');
            }
            if (password_verify($nouveau, $compte['mot_de_passe'])) {
                throw new RuntimeException('Choisis un mot de passe différent du précédent.');
            }
            $hash = password_hash($nouveau, PASSWORD_BCRYPT);
            $requete = $pdo->prepare('UPDATE utilisateurs SET mot_de_passe = :hash WHERE id = :id');
            $requete->execute(['hash' => $hash, 'id' => $utilisateur['id']]);
            $requete = $pdo->prepare("INSERT INTO historique_actions
                (utilisateur_id, action, entite, entite_id, description)
                VALUES (:auteur, 'mot_de_passe_modifie', 'utilisateur', :id, 'Mot de passe changé par le titulaire du compte.')");
            $requete->execute(['auteur' => $utilisateur['id'], 'id' => $utilisateur['id']]);
            $pdo->commit();
            // Déconnecter la session courante, puis reconnecter avec le nouveau secret.
            $_SESSION = [];
            if (ini_get('session.use_cookies')) {
                $p = session_get_cookie_params();
                setcookie(session_name(), '', ['expires' => time() - 42000, 'path' => $p['path'],
                    'domain' => $p['domain'], 'secure' => $p['secure'], 'httponly' => $p['httponly'],
                    'samesite' => $p['samesite'] ?? 'Lax']);
            }
            session_destroy();
            header('Location: connexion.php'); exit;
        } catch (Throwable $erreur) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            if ($erreur instanceof RuntimeException && !($erreur instanceof PDOException)) {
                $erreurs[] = $erreur->getMessage();
            } else { http_response_code(503); $erreurs[] = 'Modification temporairement indisponible.'; }
        }
    }
}
ouvrirPage('Changer mon mot de passe');
?>
<?php if ($erreurs !== []): ?><div class="alert alert-danger" role="alert"><ul class="mb-0">
<?php foreach ($erreurs as $message): ?><li><?= e($message) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<section class="bloc" style="max-width:650px">
    <p>Après modification, cette session sera déconnectée. Reconnecte-toi avec le nouveau mot de passe.</p>
    <form action="changer-mot-de-passe.php" method="post">
        <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf_mot_de_passe']) ?>">
        <div class="mb-3"><label for="actuel" class="form-label">Mot de passe actuel</label>
            <input id="actuel" name="actuel" type="password" class="form-control" maxlength="72" autocomplete="current-password" required></div>
        <div class="mb-3"><label for="nouveau" class="form-label">Nouveau mot de passe</label>
            <input id="nouveau" name="nouveau" type="password" class="form-control" minlength="12" maxlength="72" autocomplete="new-password" required></div>
        <div class="mb-3"><label for="confirmation" class="form-label">Confirmer le nouveau mot de passe</label>
            <input id="confirmation" name="confirmation" type="password" class="form-control" minlength="12" maxlength="72" autocomplete="new-password" required></div>
        <p class="small text-secondary">Au moins 12 caractères et 72 octets maximum ; les accents peuvent occuper plusieurs octets.</p>
        <button class="bouton-or" type="submit">Modifier mon mot de passe</button>
    </form>
</section>
<p class="mt-4"><a href="mon-compte.php" class="text-dark">Retour à mon compte</a></p>
<?php fermerPage(); ?>
