<?php

declare(strict_types=1);

require __DIR__ . '/config/session.php';

function e(string $valeur): string
{
    return htmlspecialchars(
        $valeur,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

if (isset($_SESSION['utilisateur_id'])) {
    header('Location: mon-compte.php');
    exit;
}

if (!isset($_SESSION['csrf_connexion'])) {
    $_SESSION['csrf_connexion'] = bin2hex(random_bytes(32));
}

$email = '';
$erreurs = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $emailRecu = $_POST['email'] ?? '';
    $motDePasse = $_POST['mot_de_passe'] ?? '';
    $jeton = $_POST['csrf'] ?? '';

    $email = is_string($emailRecu)
        ? strtolower(trim($emailRecu))
        : '';

    if (
        !is_string($jeton)
        || !hash_equals($_SESSION['csrf_connexion'], $jeton)
    ) {
        $erreurs[] = 'Formulaire expiré. Actualise la page.';
    }

    if (
        !filter_var($email, FILTER_VALIDATE_EMAIL)
        || strlen($email) > 254
        || !is_string($motDePasse)
        || $motDePasse === ''
        || strlen($motDePasse) > 72
        || str_contains($motDePasse, "\0")
    ) {
        $erreurs[] = 'Adresse email ou mot de passe incorrect.';
    }

    if ($erreurs === []) {
        try {
            $pdo = require __DIR__ . '/config/database.php';

            $requete = $pdo->prepare(
                'SELECT id, mot_de_passe, actif, role
                 FROM utilisateurs
                 WHERE email = :email
                 LIMIT 1'
            );

            $requete->execute(['email' => $email]);

            $utilisateur = $requete->fetch();

            $connexionValide =
                $utilisateur !== false
                && password_verify(
                    $motDePasse,
                    $utilisateur['mot_de_passe']
                )
                && (int) $utilisateur['actif'] === 1;

            if ($connexionValide) {
                /*
                 * Nouvel identifiant de session après connexion.
                 * Seul l'identifiant utilisateur est conservé :
                 * son rôle sera relu depuis la base.
                 */
                session_regenerate_id(true);

                $_SESSION = [
                    'utilisateur_id' => (int) $utilisateur['id'],
                    'csrf_deconnexion' => bin2hex(random_bytes(32)),
                ];

                $destination = $utilisateur['role'] === 'client'
                    ? 'index.php'
                    : 'mon-compte.php';
                header('Location: ' . $destination);
                exit;
            }

            $erreurs[] =
                'Adresse email ou mot de passe incorrect, '
                . 'ou compte indisponible.';
        } catch (PDOException $erreur) {
            http_response_code(503);

            $erreurs[] =
                'Connexion temporairement indisponible. Réessaie plus tard.';
        }
    }
}

?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>Connexion — Platinium Auto</title>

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

        .carte {
            max-width: 500px;
            margin: 60px auto;
            padding: 32px;
            border: 1px solid #e8e2d8;
            border-radius: 10px;
            background: white;
        }

        .form-control {
            min-height: 48px;
        }

        .bouton-or {
            min-height: 48px;
            border: 0;
            border-radius: 5px;
            background: #876326;
            color: white;
            font-weight: 600;
        }

        .bouton-or:hover {
            background: #65491c;
        }

        a:focus-visible,
        button:focus-visible {
            outline: 3px solid #b9924f;
            outline-offset: 4px;
        }
    </style>
</head>

<body>
    <header class="bg-white border-bottom">
        <nav
            class="container py-3"
            aria-label="Navigation principale"
        >
            <a href="index.php" class="marque">
                PLATINIUM <span class="texte-or">AUTO</span>
            </a>
        </nav>
    </header>

    <main class="container">
        <section class="carte" aria-labelledby="titre-connexion">
            <h1 id="titre-connexion" class="h2">Connexion</h1>

            <p class="text-secondary">
                Retrouvez votre espace Platinium Auto.
            </p>

            <?php if ($erreurs !== []): ?>
                <div class="alert alert-danger" role="alert">
                    <ul class="mb-0">
                        <?php foreach ($erreurs as $message): ?>
                            <li><?= e($message) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form action="connexion.php" method="post">
                <input
                    type="hidden"
                    name="csrf"
                    value="<?= e($_SESSION['csrf_connexion']) ?>"
                >

                <div class="mb-3">
                    <label for="email" class="form-label">
                        Adresse email
                    </label>

                    <input
                        type="email"
                        id="email"
                        name="email"
                        class="form-control"
                        autocomplete="username"
                        maxlength="254"
                        value="<?= e($email) ?>"
                        required
                    >
                </div>

                <div class="mb-4">
                    <label for="mot-de-passe" class="form-label">
                        Mot de passe
                    </label>

                    <input
                        type="password"
                        id="mot-de-passe"
                        name="mot_de_passe"
                        class="form-control"
                        autocomplete="current-password"
                        maxlength="72"
                        required
                    >
                </div>

                <button type="submit" class="bouton-or w-100">
                    Se connecter
                </button>
            </form>

            <p class="text-center mt-4 mb-0">
                Pas encore de compte ?
                <a href="inscription.php" class="texte-or">
                    Créer un compte
                </a>
            </p>
        </section>
    </main>
</body>
</html>