<?php
declare(strict_types=1);
require __DIR__ . '/espace-agence.php';
if ($utilisateur['role'] !== 'proprietaire') {
    http_response_code(403);
    exit('Cette page est réservée au propriétaire.');
}
