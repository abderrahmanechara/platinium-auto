<?php

declare(strict_types=1);
require __DIR__ . '/app/espace-client.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    exit('Méthode non autorisée.');
}

$id = identifiant($_GET, 'id');
if (!$id) {
    http_response_code(400);
    exit('Identifiant invalide.');
}

try {
    $requete = $pdo->prepare('SELECT d.id, d.chemin_fichier, d.type_mime, r.client_id
        FROM documents_client d INNER JOIN reservations r ON r.id = d.reservation_id
        WHERE d.id = :id');
    $requete->execute(['id' => $id]);
    $document = $requete->fetch();
} catch (PDOException $erreur) {
    http_response_code(503);
    exit('Téléchargement temporairement indisponible.');
}

$autorise = $document && (
    ($utilisateur['role'] === 'client' && (int) $document['client_id'] === (int) $utilisateur['id'])
    || in_array($utilisateur['role'], ['employe', 'proprietaire'], true)
);
if (!$autorise) {
    http_response_code(404);
    exit('Document introuvable.');
}

$nomStocke = $document['chemin_fichier'];
if (!preg_match('/^[a-f0-9]{40}\.(jpg|png|pdf)$/D', $nomStocke, $correspondances)) {
    http_response_code(404);
    exit('Document indisponible.');
}

$stockage = require __DIR__ . '/config/stockage.php';
$base = realpath($stockage['documents_clients']);
$chemin = $base !== false ? realpath($base . '/' . $nomStocke) : false;
if ($chemin === false || !is_file($chemin) || !is_readable($chemin)
    || strcasecmp(dirname($chemin), $base) !== 0) {
    http_response_code(404);
    exit('Document indisponible.');
}

// Téléchargement forcé : ne pas afficher un fichier transmis comme une page du site.
header('Content-Type: application/octet-stream');
header('X-Content-Type-Options: nosniff');
header('Content-Disposition: attachment; filename="document-' . (int) $document['id'] . '.' . $correspondances[1] . '"');
header('Content-Length: ' . filesize($chemin));
session_write_close();
readfile($chemin);
exit;
