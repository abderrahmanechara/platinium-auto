<?php

declare(strict_types=1);

// Ce socle charge la session, PDO et l'utilisateur actif.
// Il ne réserve l'accès aux clients que si exigerClient() est appelée.
require __DIR__ . '/espace-client.php';

if (!in_array($utilisateur['role'], ['employe', 'proprietaire'], true)) {
    http_response_code(403);
    exit('Accès réservé aux employés et au propriétaire.');
}

function ouvrirPageAgence(string $titre): void
{
    global $utilisateur;
    $lienParc = $utilisateur['role'] === 'proprietaire'
        ? '<a href="proprietaire-vehicules.php" class="text-dark">Parc automobile</a>'
            . '<a href="proprietaire-employes.php" class="text-dark">Comptes employés</a>'
            . '<a href="proprietaire-historique.php" class="text-dark">Historique des actions</a>'
        : '';
    $titre = e($titre);
    echo <<<HTML
    <!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{$titre} — Platinium Auto</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css"
    rel="stylesheet" integrity="sha384-sRIl4kxILFvY47J16cr9ZwB07vP4J8+LH7qKQnuqkuIAvNWLzeN8tE5YBujZqJLB" crossorigin="anonymous">
    <style>
    body{background:#faf8f4;color:#222426}h1,h2,.marque{font-family:Georgia,serif}
    .marque{font-size:1.5rem;text-decoration:none;color:#222426}.texte-or{color:#876326}
    .bloc{padding:24px;background:white;border:1px solid #e8e2d8;border-radius:10px}
    .bouton-or{display:inline-block;padding:11px 18px;border:0;border-radius:5px;
    background:#876326;color:white;text-decoration:none}.bouton-or:hover{background:#65491c;color:white}
    a:focus-visible,button:focus-visible{outline:3px solid #b9924f;outline-offset:4px}
    </style></head><body>
    <header class="bg-white border-bottom"><nav class="container d-flex flex-wrap
    justify-content-between align-items-center gap-3 py-3" aria-label="Navigation agence">
    <a href="tableau-de-bord.php" class="marque">PLATINIUM <span class="texte-or">AUTO</span></a>
    <div class="d-flex flex-wrap gap-3"><a href="tableau-de-bord.php" class="text-dark">Tableau de bord</a><a href="agence.php" class="text-dark">Dossiers agence</a>
    <a href="agence-annulations.php" class="text-dark">Annulations</a>
    <a href="agence-supplements.php" class="text-dark">Suppléments</a>
    <a href="agence-indisponibilites.php" class="text-dark">Indisponibilités</a>
    {$lienParc}
    <a href="mon-compte.php" class="text-dark">Mon compte</a></div>
    </nav></header><main class="container py-5"><h1 class="mb-4">{$titre}</h1>
    HTML;
}
