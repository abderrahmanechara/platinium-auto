<?php

declare(strict_types=1);
require __DIR__ . '/app/espace-client.php';
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405); header('Allow: GET'); exit('Méthode non autorisée.');
}
$id = identifiant($_GET, 'id');
if (!$id) { http_response_code(400); exit('Identifiant invalide.'); }
try {
    $requete = $pdo->prepare("SELECT d.id, d.chemin_fichier, d.reference_document, r.client_id
        FROM documents_location d INNER JOIN reservations r ON r.id = d.reservation_id
        WHERE d.id = :id AND d.type_document = 'contrat'");
    $requete->execute(['id' => $id]);
    $document = $requete->fetch();
} catch (PDOException $erreur) {
    http_response_code(503); exit('Téléchargement temporairement indisponible.');
}
if (!$document || !(
    ($utilisateur['role'] === 'client' && (int) $document['client_id'] === (int) $utilisateur['id'])
    || in_array($utilisateur['role'], ['employe', 'proprietaire'], true)
)) {
    http_response_code(404); exit('Document introuvable.');
}
if (!preg_match('/^[a-f0-9]{40}\.pdf$/D', $document['chemin_fichier'])) {
    http_response_code(404); exit('Document indisponible.');
}
$stockage = require __DIR__ . '/config/stockage.php';
$base = realpath(dirname($stockage['documents_clients']) . '/contrats');
$chemin = $base !== false ? realpath($base . '/' . $document['chemin_fichier']) : false;
if ($chemin === false || !is_file($chemin) || !is_readable($chemin)
    || strcasecmp(dirname($chemin), $base) !== 0) {
    http_response_code(404); exit('Document indisponible.');
}
header('Content-Type: application/pdf');
header('X-Content-Type-Options: nosniff');
header('Content-Disposition: attachment; filename="contrat-' . (int) $document['id'] . '.pdf"');
header('Content-Length: ' . filesize($chemin));
session_write_close();
readfile($chemin);
exit;
