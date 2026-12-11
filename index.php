<?php

declare(strict_types=1);
require __DIR__ . '/config/session.php';
require __DIR__ . '/app/photos-vehicules.php';

date_default_timezone_set('Africa/Casablanca');

/*
 * Échappe les valeurs affichées dans le HTML.
 */
function e(string $valeur): string
{
    return htmlspecialchars(
        $valeur,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

/*
 * Formate les montants en dirhams.
 */
function prix(float $montant): string
{
    return number_format($montant, 2, ',', ' ');
}

/*
 * Chargement des véhicules mis en avant.
 */
$vehicules = [];
$erreurChargement = false;

try {
    $pdo = require __DIR__ . '/config/database.php';

    $requete = $pdo->query(
        'SELECT
            v.id,
            v.marque,
            v.modele,
            v.transmission,
            v.carburant,
            v.nombre_places,
            v.photo,
            v.prix_24h,
            c.nom AS categorie
        FROM vehicules AS v
        INNER JOIN categories AS c
            ON c.id = v.categorie_id
        WHERE v.actif = 1
        ORDER BY v.id DESC
        LIMIT 3'
    );

    $vehicules = $requete->fetchAll();
} catch (PDOException $erreur) {
    http_response_code(503);
    $erreurChargement = true;
}

/*
 * Les photos publiques seront placées dans assets/images.
 * Exemple pour le véhicule d'identifiant 1 : voiture-1.jpg.
 */

$photoAccueil = is_file(
    __DIR__ . '/assets/images/accueil.jpg'
);

$aujourdhui = new DateTimeImmutable('today');
$demain = $aujourdhui->modify('+1 day');
$apresDemain = $aujourdhui->modify('+2 days');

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

    <meta
        name="description"
        content="Découvrez Platinium Auto et sa sélection de voitures de luxe.
                 Choisissez vos dates et préparez votre demande de location."
    >

    <title>Platinium Auto — Location de voitures de luxe</title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css"
        rel="stylesheet"
        integrity="sha384-sRIl4kxILFvY47J16cr9ZwB07vP4J8+LH7qKQnuqkuIAvNWLzeN8tE5YBujZqJLB"
        crossorigin="anonymous"
    >

    <style>
        /* =========================
           COULEURS ET BASE
        ========================= */

        :root {
            --or: #876326;
            --or-clair: #b9924f;
            --or-sombre: #65491c;
            --noir: #222426;
            --fond: #faf8f4;
            --bordure: #e8e2d8;
        }

        body {
            margin: 0;
            background: var(--fond);
            color: var(--noir);
            font-family: Arial, Helvetica, sans-serif;
            line-height: 1.6;
        }

        h1,
        h2,
        h3,
        .marque {
            font-family: Georgia, "Times New Roman", serif;
        }

        a {
            text-underline-offset: 5px;
        }

        a:focus-visible,
        button:focus-visible {
            outline: 3px solid var(--or-clair);
            outline-offset: 4px;
        }

        .texte-or {
            color: var(--or);
        }

        .lien-evitement {
            position: absolute;
            top: -100px;
            left: 16px;
            z-index: 1000;
            padding: 12px 18px;
            background: #fff;
            color: var(--noir);
        }

        .lien-evitement:focus {
            top: 12px;
        }

        /* =========================
           EN-TETE
        ========================= */

        .entete {
            background: #fff;
            border-bottom: 1px solid var(--bordure);
        }

        .navigation {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            padding-top: 20px;
            padding-bottom: 20px;
        }

        .marque {
            color: var(--noir);
            font-size: 1.6rem;
            text-decoration: none;
            letter-spacing: 1px;
        }

        .navigation-liens {
            display: flex;
            flex-wrap: wrap;
            gap: 24px;
            list-style: none;
            margin: 0;
            padding: 0;
        }

        .navigation-liens a {
            color: var(--noir);
            text-decoration: none;
        }

        .navigation-liens a:hover {
            color: var(--or);
            text-decoration: underline;
        }

        /* =========================
           PRESENTATION
        ========================= */

        .hero {
            position: relative;
            isolation: isolate;
            background:
                radial-gradient(
                    ellipse at 85% 20%,
                    #d5b985,
                    transparent 60%
                ),
                linear-gradient(120deg, #f4eee3, #d9cebb);
        }

        .hero-avec-photo::before {
            content: "";
            position: absolute;
            inset: 0;
            z-index: -1;
            background-image:
                linear-gradient(
                    90deg,
                    rgba(249, 245, 237, 0.97),
                    rgba(249, 245, 237, 0.78) 42%,
                    rgba(249, 245, 237, 0.12)
                ),
                url("assets/images/accueil.jpg");
            background-position: center;
            background-size: cover;
        }

        .hero-contenu {
            padding-top: 85px;
            padding-bottom: 85px;
        }

        .surtitre {
            color: var(--or-sombre);
            font-size: 0.8rem;
            font-weight: 700;
            letter-spacing: 3px;
            text-transform: uppercase;
        }

        .hero h1 {
            max-width: 660px;
            margin-top: 14px;
            font-size: clamp(2.5rem, 5vw, 4.5rem);
            line-height: 1.1;
        }

        .hero-description {
            max-width: 550px;
            margin-top: 22px;
            font-size: 1.15rem;
        }

        /* =========================
           FORMULAIRE
        ========================= */

        .recherche {
            margin-top: 40px;
            padding: 28px;
            background: #fff;
            border: 1px solid var(--bordure);
            border-radius: 10px;
            box-shadow: 0 16px 45px rgb(0 0 0 / 9%);
        }

        .form-label {
            font-size: 0.9rem;
            font-weight: 600;
        }

        .form-control {
            min-height: 48px;
            border-color: #d8d5ce;
        }

        .form-control:focus {
            border-color: var(--or);
            box-shadow: 0 0 0 0.2rem rgb(135 99 38 / 16%);
        }

        .bouton-or {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 48px;
            padding: 10px 24px;
            border: 1px solid var(--or);
            border-radius: 5px;
            background: var(--or);
            color: #fff;
            font-weight: 600;
            text-decoration: none;
            transition: background-color 0.2s;
        }

        .bouton-or:hover {
            border-color: var(--or-sombre);
            background: var(--or-sombre);
            color: #fff;
        }

        /* =========================
           VEHICULES
        ========================= */

        .section-vehicules {
            padding-top: 70px;
            padding-bottom: 70px;
        }

        .titre-section {
            margin-bottom: 12px;
            font-size: clamp(2rem, 4vw, 2.7rem);
        }

        .separateur {
            width: 60px;
            height: 3px;
            margin: 18px auto;
            background: var(--or-clair);
        }

        .carte-voiture {
            height: 100%;
            overflow: hidden;
            border: 1px solid var(--bordure);
            border-radius: 8px;
            background: #fff;
            box-shadow: 0 5px 18px rgb(0 0 0 / 3%);
        }

        .photo-voiture {
            display: block;
            width: 100%;
            height: 230px;
            object-fit: cover;
        }

        .photo-attente {
            display: flex;
            min-height: 230px;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, #eee7db, #d6ccbc);
            color: #5f5545;
            font-family: Georgia, "Times New Roman", serif;
            font-size: 1.2rem;
        }

        .carte-contenu {
            padding: 24px;
        }

        .categorie {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 4px;
            background: #f3ede2;
            color: var(--or-sombre);
            font-size: 0.8rem;
        }

        .carte-contenu h3 {
            margin-top: 14px;
            font-size: 1.5rem;
        }

        .caracteristiques {
            display: flex;
            flex-wrap: wrap;
            gap: 8px 16px;
            padding: 0;
            margin: 18px 0;
            list-style: none;
            color: #626262;
            font-size: 0.9rem;
        }

        .prix {
            margin: 20px 0;
            color: var(--or);
            font-size: 1.5rem;
            font-weight: 700;
        }

        .prix span {
            color: #626262;
            font-size: 0.9rem;
            font-weight: 400;
        }

        /* =========================
           AGENCE ET PIED DE PAGE
        ========================= */

        .section-agence {
            padding: 65px 0;
            border-top: 1px solid var(--bordure);
            background: #eee8de;
        }

        .bloc-horaires {
            padding: 28px;
            border: 1px solid var(--bordure);
            border-radius: 8px;
            background: #fff;
        }

        .pied-page {
            padding: 28px 0;
            background: var(--noir);
            color: #eee;
        }

        .pied-page .marque {
            color: #fff;
        }

        .pied-page .texte-or {
            color: #d5b477;
        }

        .pied-page a {
            color: #eee;
        }

        .mention-demo {
            margin: 20px 0 0;
            padding-top: 16px;
            border-top: 1px solid #494949;
            color: #ccc;
            font-size: 0.8rem;
        }

        @media (max-width: 767px) {
            .navigation {
                justify-content: center;
            }

            .navigation-liens {
                justify-content: center;
                gap: 18px;
            }

            .hero-contenu {
                padding-top: 45px;
                padding-bottom: 45px;
            }

            .hero-avec-photo::before {
                background-image:
                    linear-gradient(
                        rgba(249, 245, 237, 0.88),
                        rgba(249, 245, 237, 0.94)
                    ),
                    url("assets/images/accueil.jpg");
            }

            .recherche {
                padding: 20px;
            }

            .section-vehicules {
                padding-top: 45px;
                padding-bottom: 45px;
            }
        }
    </style>
</head>

<body>
    <a href="#contenu" class="lien-evitement">
        Aller au contenu
    </a>

    <!-- EN-TETE -->
    <header class="entete">
        <nav
            class="container navigation"
            aria-label="Navigation principale"
        >
            <a href="index.php" class="marque">
                PLATINIUM <span class="texte-or">AUTO</span>
            </a>

            <ul class="navigation-liens">
                <li>
<a href="catalogue.php">Nos voitures</a>                </li>
                <li>
                    <a href="#agence">Notre agence</a>
                </li>
                <li>
                    <a href="#horaires">Horaires</a>
                </li>
                <?php if (isset($_SESSION['utilisateur_id'])): ?>
    <li>
        <a href="mon-compte.php">Mon compte</a>
    </li>
<?php else: ?>
    <li>
        <a href="connexion.php">Connexion</a>
    </li>

    <li>
        <a href="inscription.php">Inscription</a>
    </li>
<?php endif; ?>
            </ul>
        </nav>
    </header>

    <main id="contenu">

        <!-- PRESENTATION ET RECHERCHE -->
        <section
            class="hero <?= $photoAccueil ? 'hero-avec-photo' : '' ?>"
            aria-labelledby="titre-accueil"
        >
            <div class="container hero-contenu">
                <p class="surtitre">Platinium Auto</p>

                <h1 id="titre-accueil">
                    Location de<br>
                    voitures de luxe
                </h1>

                <p class="hero-description">
                    Choisissez votre véhicule.
                    Préparez votre départ.
                </p>

                <form
                    action="catalogue.php"
                    method="get"
                    class="recherche"
                    aria-label="Rechercher un véhicule"
                    aria-describedby="regles-recherche"
                >
                    <div class="row g-3 align-items-end">
                        <div class="col-12 col-sm-6 col-lg-3">
                            <label for="date-depart" class="form-label">
                                Date de départ
                            </label>

                            <input
                                type="date"
                                class="form-control"
                                id="date-depart"
                                name="date_depart"
                                min="<?= e($aujourdhui->format('Y-m-d')) ?>"
                                value="<?= e($demain->format('Y-m-d')) ?>"
                                required
                            >
                        </div>

                        <div class="col-12 col-sm-6 col-lg-2">
                            <label for="heure-depart" class="form-label">
                                Heure de départ
                            </label>

                            <input
                                type="time"
                                class="form-control"
                                id="heure-depart"
                                name="heure_depart"
                                min="09:00"
                                max="18:00"
                                step="60"
                                value="09:00"
                                required
                            >
                        </div>

                        <div class="col-12 col-sm-6 col-lg-3">
                            <label for="date-retour" class="form-label">
                                Date de retour
                            </label>

                            <input
                                type="date"
                                class="form-control"
                                id="date-retour"
                                name="date_retour"
                                min="<?= e($aujourdhui->format('Y-m-d')) ?>"
                                value="<?= e($apresDemain->format('Y-m-d')) ?>"
                                required
                            >
                        </div>

                        <div class="col-12 col-sm-6 col-lg-2">
                            <label for="heure-retour" class="form-label">
                                Heure de retour
                            </label>

                            <input
                                type="time"
                                class="form-control"
                                id="heure-retour"
                                name="heure_retour"
                                min="09:00"
                                max="18:00"
                                step="60"
                                value="09:00"
                                required
                            >
                        </div>

                        <div class="col-12 col-lg-2">
                            <button
                                type="submit"
                                class="bouton-or w-100"
                            >
                                Rechercher
                            </button>
                        </div>
                    </div>

                    <p
                        id="regles-recherche"
                        class="small text-secondary mt-3 mb-0"
                    >
                        Départs et retours : 9 h – 18 h.
                        Location minimum : 24 heures.
                    </p>
                </form>
            </div>
        </section>

        <!-- VEHICULES MIS EN AVANT -->
        <section
            id="vehicules"
            class="section-vehicules"
            aria-labelledby="titre-vehicules"
        >
            <div class="container">
                <div class="text-center mb-5">
                    <h2 id="titre-vehicules" class="titre-section">
                        Nos véhicules
                    </h2>

                    <div class="separateur" aria-hidden="true"></div>

                    <p class="text-secondary">
                        Découvrez notre sélection.
                        La disponibilité dépend de vos dates de location.
                    </p>
                </div>

                <?php if ($erreurChargement): ?>

                    <div class="alert alert-warning" role="alert">
                        Le catalogue est temporairement indisponible.
                        Merci de réessayer plus tard.
                    </div>

                <?php elseif ($vehicules === []): ?>

                    <p class="text-center text-secondary">
                        Aucun véhicule n’est proposé pour le moment.
                    </p>

                <?php else: ?>

                    <div class="row g-4">
                        <?php foreach ($vehicules as $vehicule): ?>
                            <?php
                            $id = (int) $vehicule['id'];

                            $nomVehicule = $vehicule['marque']
                                . ' '
                                . $vehicule['modele'];

                            $photo = photoPubliqueVehicule($vehicule['photo'], $id);

                            $transmission =
                                $vehicule['transmission'] === 'automatique'
                                    ? 'Automatique'
                                    : 'Manuelle';

                            $carburant = $libellesCarburant[
                                $vehicule['carburant']
                            ] ?? $vehicule['carburant'];
                            ?>

                            <div class="col-12 col-md-6 col-lg-4">
                                <article class="carte-voiture">
                                    <?php if ($photo !== null): ?>

                                        <img
                                            src="<?= e($photo) ?>"
                                            alt="<?= e($nomVehicule) ?>"
                                            class="photo-voiture"
                                            width="640"
                                            height="420"
                                            loading="lazy"
                                        >

                                    <?php else: ?>

                                        <div class="photo-attente">
                                            Photo à venir
                                        </div>

                                    <?php endif; ?>

                                    <div class="carte-contenu">
                                        <span class="categorie">
                                            <?= e($vehicule['categorie']) ?>
                                        </span>

                                        <h3>
                                            <?= e($nomVehicule) ?>
                                        </h3>

                                        <ul class="caracteristiques">
                                            <li>
                                                <?= e($transmission) ?>
                                            </li>
                                            <li>
                                                <?= (int) $vehicule['nombre_places'] ?>
                                                places
                                            </li>
                                            <li>
                                                <?= e($carburant) ?>
                                            </li>
                                        </ul>

                                        <p class="prix">
                                            <?= prix((float) $vehicule['prix_24h']) ?>
                                            DH
                                            <span>/ 24 h</span>
                                        </p>

                                        <a
                                            href="vehicule.php?id=<?= $id ?>"
                                            class="bouton-or w-100"
                                            aria-label="Voir les détails de <?= e($nomVehicule) ?>"
                                        >
                                            Voir les détails
                                        </a>
                                    </div>
                                </article>
                            </div>
                        <?php endforeach; ?>
                    </div>

                <?php endif; ?>
            </div>
        </section>

        <!-- PRESENTATION DE L'AGENCE -->
        <section
            id="agence"
            class="section-agence"
            aria-labelledby="titre-agence"
        >
            <div class="container">
                <div class="row g-4 align-items-center">
                    <div class="col-12 col-lg-7">
                        <p class="surtitre">Notre agence</p>

                        <h2 id="titre-agence" class="titre-section">
                            Votre agence Platinium Auto
                        </h2>

                        <p>
                            Découvrez une sélection de voitures de luxe
                            pour vos déplacements personnels et professionnels.
                        </p>

                        <p class="text-secondary mb-0">
                            Choisissez vos dates, consultez les véhicules
                            et préparez votre demande. Votre dossier sera
                            vérifié par notre équipe avant le paiement.
                        </p>
                    </div>

                    <div class="col-12 col-lg-5">
                        <div id="horaires" class="bloc-horaires">
                            <h3 class="h4 mb-3">
                                Préparer votre location
                            </h3>

                            <ul class="mb-0">
                                <li>Départs et retours entre 9 h et 18 h.</li>
                                <li>Durée minimale de 24 heures.</li>
                                <li>Kilométrage illimité.</li>
                                <li>
                                    Permis et identité vérifiés
                                    avant paiement.
                                </li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </main>

    <!-- PIED DE PAGE -->
    <footer class="pied-page">
        <div class="container">
            <div
                class="d-flex flex-wrap justify-content-between
                       align-items-center gap-3"
            >
                <a href="index.php" class="marque">
                    PLATINIUM <span class="texte-or">AUTO</span>
                </a>

                <p class="mb-0">Horaires : 9 h – 18 h</p>

                <a href="#contenu">Retour en haut</a>
            </div>

            <p class="mention-demo">
                © <?= date('Y') ?> Platinium Auto.
                Projet de démonstration — données fictives.
            </p>
        </div>
    </footer>

    <script>
        /*
         * Contrôle de confort dans le navigateur.
         * Ces règles devront aussi être vérifiées en PHP
         * dans la page catalogue.
         */
        const formulaire = document.querySelector('.recherche');

        const dateDepart = document.getElementById('date-depart');
        const heureDepart = document.getElementById('heure-depart');
        const dateRetour = document.getElementById('date-retour');
        const heureRetour = document.getElementById('heure-retour');

        function verifierPeriode() {
            dateRetour.setCustomValidity('');

            if (
                !dateDepart.value ||
                !heureDepart.value ||
                !dateRetour.value ||
                !heureRetour.value
            ) {
                return;
            }

            /*
             * Calcul des heures calendaires locales.
             * Date.UTC évite de dépendre du fuseau du navigateur.
             * La durée exacte sera contrôlée côté serveur.
             */
            function minutesCalendaires(date, heure) {
                const [annee, mois, jour] = date.split('-').map(Number);
                const [heures, minutes] = heure.split(':').map(Number);

                return Date.UTC(
                    annee,
                    mois - 1,
                    jour,
                    heures,
                    minutes
                ) / 60000;
            }

            const debut = minutesCalendaires(
                dateDepart.value,
                heureDepart.value
            );

            const fin = minutesCalendaires(
                dateRetour.value,
                heureRetour.value
            );

            if (fin - debut < 24 * 60) {
                dateRetour.setCustomValidity(
                    'La location doit durer au moins 24 heures.'
                );
            }
        }

        [
            dateDepart,
            heureDepart,
            dateRetour,
            heureRetour
        ].forEach(function (champ) {
            champ.addEventListener('input', verifierPeriode);
            champ.addEventListener('change', verifierPeriode);
        });

        formulaire.addEventListener('submit', function (evenement) {
            verifierPeriode();

            if (!formulaire.reportValidity()) {
                evenement.preventDefault();
            }
        });
    </script>
</body>
</html>
