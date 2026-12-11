<?php

declare(strict_types=1);

/* ========================================
   SESSION ET FONCTIONS
======================================== */

require __DIR__ . '/config/session.php';

function e(string $valeur): string
{
    return htmlspecialchars(
        $valeur,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

function champTexte(string $nom): string
{
    $valeur = $_POST[$nom] ?? '';

    return is_string($valeur) ? trim($valeur) : '';
}

/*
 * Protection contre l'envoi d'un formulaire
 * depuis un autre site.
 */
if (!isset($_SESSION['csrf_inscription'])) {
    $_SESSION['csrf_inscription'] = bin2hex(random_bytes(32));
}

$erreurs = [];
$nom = '';
$prenom = '';
$email = '';

$succes = $_SESSION['succes_inscription'] ?? false;
unset($_SESSION['succes_inscription']);

/* ========================================
   TRAITEMENT DU FORMULAIRE
======================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nom = champTexte('nom');
    $prenom = champTexte('prenom');
    $email = strtolower(champTexte('email'));

    /*
     * Ne pas appliquer trim() au mot de passe :
     * ses espaces éventuels font partie de sa valeur.
     */
    $motDePasse = $_POST['mot_de_passe'] ?? '';
    $confirmation = $_POST['confirmation'] ?? '';
    $jeton = $_POST['csrf'] ?? '';

    if (
        !is_string($jeton)
        || !hash_equals($_SESSION['csrf_inscription'], $jeton)
    ) {
        $erreurs[] =
            'Le formulaire a expiré. Actualise la page et réessaie.';
    }

    if ($nom === '' || strlen($nom) > 100) {
        $erreurs[] =
            'Renseigne un nom de 100 octets maximum.';
    }

    if ($prenom === '' || strlen($prenom) > 100) {
        $erreurs[] =
            'Renseigne un prénom de 100 octets maximum.';
    }

    if (
        strlen($email) > 254
        || !filter_var($email, FILTER_VALIDATE_EMAIL)
    ) {
        $erreurs[] = 'Renseigne une adresse email valide.';
    }

    /*
     * PASSWORD_BCRYPT utilise au maximum 72 octets.
     * Nous refusons une valeur plus longue pour éviter
     * qu'une partie du mot de passe soit ignorée.
     */
    if (
        !is_string($motDePasse)
        || strlen($motDePasse) < 12
        || strlen($motDePasse) > 72
        || str_contains($motDePasse, "\0")
    ) {
        $erreurs[] =
            'Choisis un mot de passe entre 12 et 72 octets. '
            . 'Une phrase longue est conseillée.';
    }

    if (
        !is_string($confirmation)
        || !is_string($motDePasse)
        || $confirmation !== $motDePasse
    ) {
        $erreurs[] = 'Les deux mots de passe ne correspondent pas.';
    }

    if ($erreurs === []) {
        try {
            $pdo = require __DIR__ . '/config/database.php';

            $motDePasseHache = password_hash(
                $motDePasse,
                PASSWORD_BCRYPT
            );

            /*
             * Le rôle est imposé côté serveur.
             * Le formulaire ne peut pas créer un administrateur.
             */
            $requete = $pdo->prepare(
                "INSERT INTO utilisateurs (
                    nom,
                    prenom,
                    email,
                    mot_de_passe,
                    role,
                    actif
                ) VALUES (
                    :nom,
                    :prenom,
                    :email,
                    :mot_de_passe,
                    'client',
                    1
                )"
            );

            $requete->execute([
                'nom' => $nom,
                'prenom' => $prenom,
                'email' => $email,
                'mot_de_passe' => $motDePasseHache,
            ]);

            /*
             * Renouveler le jeton et rediriger :
             * actualiser la page ne renverra pas l'inscription.
             */
            $_SESSION['csrf_inscription'] = bin2hex(
                random_bytes(32)
            );

            $_SESSION['succes_inscription'] = true;

            header('Location: inscription.php');
            exit;
        } catch (PDOException $erreur) {
            $codeMySQL = (int) ($erreur->errorInfo[1] ?? 0);

            if ($codeMySQL === 1062) {
                $erreurs[] =
                    'Impossible de créer un compte avec cette adresse email. '
                    . 'Elle est peut-être déjà utilisée.';
            } else {
                http_response_code(503);

                $erreurs[] =
                    'Le service est temporairement indisponible. '
                    . 'Réessaie plus tard.';
            }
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

    <title>Créer un compte — Platinium Auto</title>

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
            font-family: Arial, Helvetica, sans-serif;
        }

        h1,
        .marque {
            font-family: Georgia, "Times New Roman", serif;
        }

        .marque {
            color: #222426;
            font-size: 1.6rem;
            text-decoration: none;
            letter-spacing: 1px;
        }

        .texte-or {
            color: #876326;
        }

        .carte-inscription {
            max-width: 620px;
            margin: 50px auto;
            padding: 35px;
            border: 1px solid #e8e2d8;
            border-radius: 10px;
            background: #fff;
            box-shadow: 0 10px 35px rgb(0 0 0 / 5%);
        }

        .form-control {
            min-height: 48px;
        }

        .form-control:focus {
            border-color: #876326;
            box-shadow: 0 0 0 0.2rem rgb(135 99 38 / 16%);
        }

        .bouton-or {
            min-height: 48px;
            border: 1px solid #876326;
            border-radius: 5px;
            background: #876326;
            color: #fff;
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

        @media (max-width: 575px) {
            .carte-inscription {
                margin: 25px auto;
                padding: 22px;
            }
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

            <a href="catalogue.php" class="text-dark">
                Nos voitures
            </a>
        </nav>
    </header>

    <main class="container">
        <section
            class="carte-inscription"
            aria-labelledby="titre-inscription"
        >
            <h1 id="titre-inscription" class="h2">
                Créer un compte
            </h1>

            <p class="text-secondary mb-4">
                Préparez vos prochaines locations avec Platinium Auto.
            </p>

            <?php if ($succes): ?>
                <div class="alert alert-success" role="status">
                    Ton compte client a été créé.
<a href="connexion.php" class="alert-link">
    Connecte-toi maintenant.
</a>
                </div>
            <?php endif; ?>

            <?php if ($erreurs !== []): ?>
                <div class="alert alert-danger" role="alert">
                    <ul class="mb-0">
                        <?php foreach ($erreurs as $message): ?>
                            <li><?= e($message) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form action="inscription.php" method="post">
                <input
                    type="hidden"
                    name="csrf"
                    value="<?= e($_SESSION['csrf_inscription']) ?>"
                >

                <div class="row g-3">
                    <div class="col-12 col-sm-6">
                        <label for="prenom" class="form-label">
                            Prénom
                        </label>

                        <input
                            type="text"
                            id="prenom"
                            name="prenom"
                            class="form-control"
                            autocomplete="given-name"
                            maxlength="100"
                            value="<?= e($prenom) ?>"
                            required
                        >
                    </div>

                    <div class="col-12 col-sm-6">
                        <label for="nom" class="form-label">
                            Nom
                        </label>

                        <input
                            type="text"
                            id="nom"
                            name="nom"
                            class="form-control"
                            autocomplete="family-name"
                            maxlength="100"
                            value="<?= e($nom) ?>"
                            required
                        >
                    </div>

                    <div class="col-12">
                        <label for="email" class="form-label">
                            Adresse email
                        </label>

                        <input
                            type="email"
                            id="email"
                            name="email"
                            class="form-control"
                            autocomplete="email"
                            maxlength="254"
                            value="<?= e($email) ?>"
                            required
                        >
                    </div>

                    <div class="col-12">
                        <label for="mot-de-passe" class="form-label">
                            Mot de passe
                        </label>

                        <input
                            type="password"
                            id="mot-de-passe"
                            name="mot_de_passe"
                            class="form-control"
                            autocomplete="new-password"
                            minlength="12"
                            maxlength="72"
                            aria-describedby="aide-mot-de-passe"
                            required
                        >

                        <p
                            id="aide-mot-de-passe"
                            class="form-text"
                        >
                            Utilise une phrase longue.
                            Les lettres accentuées peuvent compter
                            pour plusieurs octets.
                        </p>
                    </div>

                    <div class="col-12">
                        <label for="confirmation" class="form-label">
                            Confirmer le mot de passe
                        </label>

                        <input
                            type="password"
                            id="confirmation"
                            name="confirmation"
                            class="form-control"
                            autocomplete="new-password"
                            minlength="12"
                            maxlength="72"
                            required
                        >
                    </div>

                    <div class="col-12 mt-4">
                        <button
                            type="submit"
                            class="bouton-or w-100"
                        >
                            Créer mon compte
                        </button>
                    </div>
                </div>
            </form>
        </section>
    </main>
</body>
</html>