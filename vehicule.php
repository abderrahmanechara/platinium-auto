<?php

declare(strict_types=1);
require __DIR__ . '/config/session.php';
require __DIR__ . '/app/galerie-vehicules.php';

function e(string $valeur): string
{
    return htmlspecialchars(
        $valeur,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

function prix(float $montant): string
{
    return number_format($montant, 2, ',', ' ');
}

/*
 * Vérification de l'identifiant reçu dans l'adresse.
 * Exemple : vehicule.php?id=1
 */
$id = filter_input(
    INPUT_GET,
    'id',
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

$vehicule = null;
$photos = [];
$messageErreur = null;

if ($id === false || $id === null) {
    http_response_code(400);
    $messageErreur = 'L’identifiant du véhicule est invalide.';
} else {
    try {
        $pdo = require __DIR__ . '/config/database.php';

        /*
         * Requête préparée : l'identifiant n'est jamais
         * ajouté directement dans le texte SQL.
         */
        $requete = $pdo->prepare(
            'SELECT
                v.id,
                v.marque,
                v.modele,
                v.transmission,
                v.carburant,
                v.nombre_places,
                v.photo,
                v.prix_24h,
                v.prix_12h,
                v.description,
                c.nom AS categorie
            FROM vehicules AS v
            INNER JOIN categories AS c
                ON c.id = v.categorie_id
            WHERE v.id = :id
              AND v.actif = 1'
        );

        $requete->execute(['id' => $id]);

        $resultat = $requete->fetch();

        if ($resultat === false) {
            http_response_code(404);
            $messageErreur = 'Ce véhicule est introuvable ou n’est plus proposé.';
        } else {
            $vehicule = $resultat;
            $photos = galeriePhotos($pdo, $vehicule);
        }
    } catch (PDOException $erreur) {
        http_response_code(503);
        $messageErreur = 'La fiche est temporairement indisponible.';
    }
}

$nomVehicule = $vehicule !== null
    ? $vehicule['marque'] . ' ' . $vehicule['modele']
    : 'Véhicule';

$photo = $vehicule !== null
    ? photoPubliqueVehicule($vehicule['photo'], (int) $vehicule['id'])
    : null;

$photoExiste = $photo !== null;

$libellesCarburant = [
    'essence' => 'Essence',
    'diesel' => 'Diesel',
    'hybride' => 'Hybride',
    'electrique' => 'Électrique',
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

    <title><?= e($nomVehicule) ?> — Platinium Auto</title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css"
        rel="stylesheet"
        integrity="sha384-sRIl4kxILFvY47J16cr9ZwB07vP4J8+LH7qKQnuqkuIAvNWLzeN8tE5YBujZqJLB"
        crossorigin="anonymous"
    >

    <style>
        :root {
            --or: #876326;
            --or-sombre: #65491c;
            --noir: #222426;
            --fond: #faf8f4;
            --bordure: #e8e2d8;
        }

        body {
            background: var(--fond);
            color: var(--noir);
            font-family: Arial, Helvetica, sans-serif;
            line-height: 1.6;
        }

        h1,
        h2,
        .marque {
            font-family: Georgia, "Times New Roman", serif;
        }

        a:focus-visible {
            outline: 3px solid var(--or);
            outline-offset: 4px;
        }

        .entete {
            background: #fff;
            border-bottom: 1px solid var(--bordure);
        }

        .navigation {
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            gap: 18px;
            padding-top: 20px;
            padding-bottom: 20px;
        }

        .marque {
            color: var(--noir);
            font-size: 1.6rem;
            text-decoration: none;
            letter-spacing: 1px;
        }

        .texte-or {
            color: var(--or);
        }

        .navigation-liens {
            display: flex;
            flex-wrap: wrap;
            gap: 24px;
        }

        .navigation-liens a,
        .retour-catalogue {
            color: var(--noir);
            text-underline-offset: 5px;
        }

        .photo-vehicule {
            display: block;
            width: 100%;
            aspect-ratio: 3 / 2;
            object-fit: cover;
            border-radius: 10px;
        }

        .photo-attente {
            display: flex;
            aspect-ratio: 3 / 2;
            align-items: center;
            justify-content: center;
            border-radius: 10px;
            background: linear-gradient(135deg, #eee7db, #d6ccbc);
            color: #5f5545;
        }

        .bloc {
            padding: 28px;
            border: 1px solid var(--bordure);
            border-radius: 10px;
            background: #fff;
        }

        .categorie {
            display: inline-block;
            padding: 5px 12px;
            border-radius: 4px;
            background: #f3ede2;
            color: var(--or-sombre);
            font-size: 0.85rem;
        }

        .caracteristique {
            height: 100%;
            padding: 16px;
            border: 1px solid var(--bordure);
            border-radius: 6px;
            background: #fff;
        }

        .caracteristique dt {
            margin-bottom: 5px;
            color: #626262;
            font-size: 0.85rem;
            font-weight: 400;
        }

        .caracteristique dd {
            margin: 0;
            font-weight: 600;
        }

        .tarif {
            color: var(--or);
            font-size: 2rem;
            font-weight: 700;
        }

        .bouton-or {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 48px;
            padding: 10px 24px;
            border-radius: 5px;
            background: var(--or);
            color: #fff;
            font-weight: 600;
            text-decoration: none;
        }

        .bouton-or:hover {
            background: var(--or-sombre);
            color: #fff;
        }

        footer {
            margin-top: 40px;
            padding: 28px 0;
            background: var(--noir);
            color: #eee;
        }

        @media (max-width: 575px) {
            .navigation {
                justify-content: center;
            }

            .bloc {
                padding: 20px;
            }
        }
    </style>
</head>

<body>
    <header class="entete">
        <nav
            class="container navigation"
            aria-label="Navigation principale"
        >
            <a href="index.php" class="marque">
                PLATINIUM <span class="texte-or">AUTO</span>
            </a>

            <div class="navigation-liens">
                <a href="index.php">Accueil</a>
                <a href="catalogue.php">Nos voitures</a>
                <?php if (isset($_SESSION['utilisateur_id'])): ?>
    <a href="mon-compte.php">Mon compte</a>
<?php else: ?>
    <a href="connexion.php">Connexion</a>
    <a href="inscription.php">Inscription</a>
<?php endif; ?>
            </div>
        </nav>
    </header>

    <main class="container py-5">
        <a href="catalogue.php" class="retour-catalogue">
            ← Retour au catalogue
        </a>

        <?php if ($messageErreur !== null): ?>

            <div class="alert alert-warning mt-4" role="alert">
                <?= e($messageErreur) ?>
            </div>

        <?php else: ?>
            <?php
            $transmission =
                $vehicule['transmission'] === 'automatique'
                    ? 'Automatique'
                    : 'Manuelle';

            $carburant = $libellesCarburant[
                $vehicule['carburant']
            ] ?? $vehicule['carburant'];
            ?>

            <div class="row g-4 mt-2">
                <!-- PHOTO ET INFORMATIONS -->
                <div class="col-12 col-lg-8">
                    <?php require __DIR__ . '/app/views/galerie-vehicule.php'; ?>

                    <div class="mt-4">
                        <span class="categorie">
                            <?= e($vehicule['categorie']) ?>
                        </span>

                        <h1 class="mt-3">
                            <?= e($nomVehicule) ?>
                        </h1>

                        <dl class="row g-3 mt-2">
                            <div class="col-12 col-sm-4">
                                <div class="caracteristique">
                                    <dt>Transmission</dt>
                                    <dd><?= e($transmission) ?></dd>
                                </div>
                            </div>

                            <div class="col-12 col-sm-4">
                                <div class="caracteristique">
                                    <dt>Nombre de places</dt>
                                    <dd>
                                        <?= (int) $vehicule['nombre_places'] ?>
                                        places
                                    </dd>
                                </div>
                            </div>

                            <div class="col-12 col-sm-4">
                                <div class="caracteristique">
                                    <dt>Motorisation</dt>
                                    <dd><?= e($carburant) ?></dd>
                                </div>
                            </div>
                        </dl>
                    </div>

                    <section class="bloc mt-4">
                        <h2 class="h4">Présentation du véhicule</h2>

                        <p class="mb-0">
                            <?= nl2br(e(
                                $vehicule['description']
                                ?: 'Découvrez ce véhicule de notre sélection.'
                            )) ?>
                        </p>
                    </section>
                </div>

                <!-- TARIFS ET CONDITIONS -->
                <div class="col-12 col-lg-4">
                    <section class="bloc">
                        <h2 class="h4">Tarifs de location</h2>

                        <p class="tarif mb-0">
                            <?= prix((float) $vehicule['prix_24h']) ?>
                            DH
                        </p>

                        <p class="text-secondary">
                            Pour 24 heures
                        </p>

                        <hr>

                        <p>
                            <strong>12 h supplémentaires :</strong><br>

                            <?= prix((float) $vehicule['prix_12h']) ?>
                            DH
                        </p>

                        <p class="small text-secondary">
                            Minimum 24 h. Toute tranche supplémentaire
                            de 12 h commencée est facturée.
                        </p>

                        <a
                            href="catalogue.php"
                            class="bouton-or w-100"
                        >
                            Retour au choix des véhicules
                        </a>

                    </section>
<?php require __DIR__ . '/app/views/estimation-location.php'; ?>

                    <section class="bloc mt-4">
                        <h2 class="h5">Conditions principales</h2>

                        <ul class="ps-3 mb-0">
                            <li>Départs et retours de 9 h à 18 h.</li>
                            <li>Location de 24 h minimum.</li>
                            <li>Kilométrage illimité.</li>
                            <li>
                                Permis et pièce d’identité vérifiés
                                avant paiement.
                            </li>
                            <li>
                                Retour avec le même niveau de carburant.
                            </li>
                        </ul>
                    </section>
                </div>
            </div>

        <?php endif; ?>
    </main>

    <footer>
        <div class="container text-center">
            <p class="mb-1">
                © <?= date('Y') ?> Platinium Auto
            </p>

            <p class="small mb-0">
                Projet de démonstration — données fictives.
            </p>
        </div>
    </footer>
</body>
</html>