<?php
declare(strict_types=1);
require __DIR__ . '/app/espace-client.php';
exigerClient($utilisateur);
$modeAgence = false;
require __DIR__ . '/app/page-annulation.php';
