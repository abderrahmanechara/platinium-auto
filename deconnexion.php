<?php

declare(strict_types=1);

require __DIR__ . '/config/session.php';

header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Méthode non autorisée.');
}

$jeton = $_POST['csrf'] ?? '';
$jetonSession = $_SESSION['csrf_deconnexion'] ?? '';

if (
    !is_string($jeton)
    || !is_string($jetonSession)
    || $jetonSession === ''
    || !hash_equals($jetonSession, $jeton)
) {
    http_response_code(403);
    exit('Formulaire invalide. Retourne sur ton espace personnel.');
}

/*
 * Effacer les données et le cookie de session.
 */
$_SESSION = [];

if (ini_get('session.use_cookies')) {
    $parametres = session_get_cookie_params();

    setcookie(session_name(), '', [
        'expires' => time() - 42000,
        'path' => $parametres['path'],
        'domain' => $parametres['domain'],
        'secure' => $parametres['secure'],
        'httponly' => $parametres['httponly'],
        'samesite' => $parametres['samesite'] ?? 'Lax',
    ]);
}

session_destroy();

header('Location: connexion.php');
exit;