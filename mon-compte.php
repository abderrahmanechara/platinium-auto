<?php

declare(strict_types=1);

require __DIR__ . '/config/session.php';

/*
 * Empêcher la mise en cache du contenu privé.
 */
header('Cache-Control: no-store');

if (!isset($_SESSION['utilisateur_id'])) {
    header('Location: connexion.php');
    exit;
}

try {
    $pdo = require __DIR__ . '/config/database.php';

    $requete = $pdo->prepare(
        'SELECT id, nom, prenom, email, role, actif
         FROM utilisateurs
         WHERE id = :id'
    );

    $requete->execute([
        'id' => $_SESSION['utilisateur_id'],
    ]);

    $utilisateur = $requete->fetch();
} catch (PDOException $erreur) {
    http_response_code(503);
    exit('Espace personnel temporairement indisponible.');
}

if (
    $utilisateur === false
    || (int) $utilisateur['actif'] !== 1
) {
    $_SESSION = [];
    session_destroy();

    header('Location: connexion.php');
    exit;
}

if (!isset($_SESSION['csrf_deconnexion'])) {
    $_SESSION['csrf_deconnexion'] = bin2hex(random_bytes(32));
}

function e(string $valeur): string
{
    return htmlspecialchars(
        $valeur,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

$roles = [
    'client' => 'Client',
    'employe' => 'Employé',
    'proprietaire' => 'Propriétaire',
];

?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>Mon compte — Platinium Auto</title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css"
        rel="stylesheet"
        integrity="sha384-sRIl4kxILFvY47J16cr9ZwB07vP4J8+LH7qKQnuqkuIAvNWLzeN8tE5YBujZqJLB"
        crossorigin="anonymous"
    >

    <style>
        body {
            background: #faf8f4;
            color: #222426;
        }

        h1,
        .marque {
            font-family: Georgia, "Times New Roman", serif;
        }

        .marque {
            color: #222426;
            font-size: 1.6rem;
            text-decoration: none;
        }

        .texte-or {
            color: #876326;
        }

        .bloc {
            padding: 28px;
            border: 1px solid #e8e2d8;
            border-radius: 10px;
            background: white;
        }

        .bouton-or {
            display: inline-block;
            padding: 12px 24px;
            border-radius: 5px;
            background: #876326;
            color: white;
            text-decoration: none;
        }

        .bouton-or:hover {
            background: #65491c;
            color: white;
        }
    </style>
</head>

<body>
    <header class="bg-white border-bottom">
        <nav
            class="container d-flex flex-wrap justify-content-between
                   align-items-center gap-3 py-3"
            aria-label="Navigation principale"
        >
            <a href="index.php" class="marque">
                PLATINIUM <span class="texte-or">AUTO</span>
            </a>

            <form action="deconnexion.php" method="post">
                <input
                    type="hidden"
                    name="csrf"
                    value="<?= e($_SESSION['csrf_deconnexion']) ?>"
                >

                <button type="submit" class="btn btn-outline-dark">
                    Se déconnecter
                </button>
            </form>
        </nav>
    </header>

    <main class="container py-5">
        <h1>Bonjour <?= e($utilisateur['prenom']) ?></h1>

        <p class="text-secondary">
            Bienvenue dans votre espace personnel.
        </p>

        <section
            class="bloc mt-4"
            aria-labelledby="titre-informations"
        >
            <h2 id="titre-informations" class="h4 mb-3">
                Mes informations
            </h2>

            <dl class="row mb-0">
                <dt class="col-sm-3">Nom complet</dt>
                <dd class="col-sm-9">
                    <?= e(
                        $utilisateur['prenom']
                        . ' '
                        . $utilisateur['nom']
                    ) ?>
                </dd>

                <dt class="col-sm-3">Email</dt>
                <dd class="col-sm-9">
                    <?= e($utilisateur['email']) ?>
                </dd>

                <dt class="col-sm-3">Rôle</dt>
                <dd class="col-sm-9">
                    <?= e(
                        $roles[$utilisateur['role']] ?? 'Utilisateur'
                    ) ?>
                </dd>
            </dl>

            <p class="mt-3 mb-0">
                <a href="changer-mot-de-passe.php" class="texte-or">
                    Changer mon mot de passe
                </a>
            </p>
        </section>

<section class="bloc mt-4" aria-labelledby="titre-espace">
    <?php if ($utilisateur['role'] === 'client'): ?>

        <h2 id="titre-espace" class="h4">
            Mes locations
        </h2>

        <p class="text-secondary">
            Consultez vos demandes et transmettez les documents nécessaires.
        </p>

        <a href="mes-reservations.php" class="bouton-or">
            Mes réservations et documents
        </a>

    <?php elseif (
        in_array(
            $utilisateur['role'],
            ['employe', 'proprietaire'],
            true
        )
    ): ?>

        <h2 id="titre-espace" class="h4">
            Espace agence
        </h2>

        <p class="text-secondary">
            Consultez les demandes et vérifiez les dossiers clients.
        </p>

        <a href="tableau-de-bord.php" class="bouton-or">Voir le tableau de bord</a>
        <a href="agence.php" class="bouton-or">
            Gérer les dossiers
        </a>

    <?php endif; ?>
</section>
    </main>
</body>
</html>