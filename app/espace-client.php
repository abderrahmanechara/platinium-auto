<?php

declare(strict_types=1);

require __DIR__ . '/../config/session.php';
header('Cache-Control: no-store');

function e(string $valeur): string
{
    return htmlspecialchars($valeur, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

if (!isset($_SESSION['utilisateur_id'])) {
    header('Location: connexion.php');
    exit;
}

try {
    $pdo = require __DIR__ . '/../config/database.php';
    $requete = $pdo->prepare('SELECT id, prenom, role, actif FROM utilisateurs WHERE id = :id');
    $requete->execute(['id' => $_SESSION['utilisateur_id']]);
    $utilisateur = $requete->fetch();
} catch (PDOException $erreur) {
    http_response_code(503);
    exit('Service temporairement indisponible.');
}

if (!$utilisateur || (int) $utilisateur['actif'] !== 1) {
    $_SESSION = [];
    session_destroy();
    header('Location: connexion.php');
    exit;
}

function exigerClient(array $utilisateur): void
{
    if ($utilisateur['role'] !== 'client') {
        http_response_code(403);
        exit('Cette page est réservée aux comptes clients.');
    }
}

function identifiant(array $source, string $nom): int
{
    $valeur = $source[$nom] ?? '';
    if (!is_string($valeur)) {
        return 0;
    }
    return (int) filter_var($valeur, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1],
    ]);
}

function ouvrirPage(string $titre): void
{
    $titre = e($titre);
    echo <<<HTML
    <!DOCTYPE html><html lang="fr"><head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{$titre} — Platinium Auto</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css"
        rel="stylesheet"
        integrity="sha384-sRIl4kxILFvY47J16cr9ZwB07vP4J8+LH7qKQnuqkuIAvNWLzeN8tE5YBujZqJLB"
        crossorigin="anonymous">
    <style>
    body{background:#faf8f4;color:#222426}h1,h2,.marque{font-family:Georgia,serif}
    .marque{font-size:1.5rem;text-decoration:none;color:#222426}.texte-or{color:#876326}
    .bloc{background:white;border:1px solid #e8e2d8;border-radius:10px;padding:24px}
    .bouton-or{display:inline-block;background:#876326;color:white;border:0;
    border-radius:5px;padding:12px 20px;text-decoration:none}
    .bouton-or:hover{background:#65491c;color:white}
    a:focus-visible,button:focus-visible{outline:3px solid #b9924f;outline-offset:4px}
    </style></head><body>
    <header class="bg-white border-bottom"><nav class="container d-flex flex-wrap
    justify-content-between align-items-center gap-3 py-3" aria-label="Navigation principale">
    <a href="index.php" class="marque">PLATINIUM <span class="texte-or">AUTO</span></a>
    <div class="d-flex flex-wrap gap-3"><a class="text-dark" href="mes-reservations.php">Mes réservations</a>
    <a class="text-dark" href="mon-compte.php">Mon compte</a></div>
    </nav></header><main class="container py-5"><h1 class="mb-4">{$titre}</h1>
    HTML;
}

function fermerPage(): void
{
    echo '</main></body></html>';
}
