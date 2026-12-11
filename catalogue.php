<?php

declare(strict_types=1);
require __DIR__ . '/config/session.php';
require __DIR__ . '/app/photos-vehicules.php';

date_default_timezone_set('Africa/Casablanca');

/* ========================================
   FONCTIONS
======================================== */

function e(string $valeur): string
{
    return htmlspecialchars(
        $valeur,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

function parametre(string $nom): string
{
    $valeur = $_GET[$nom] ?? '';

    return is_string($valeur) ? trim($valeur) : '';
}

function lireDateHeure(
    string $date,
    string $heure
): ?DateTimeImmutable {
    $valeur = $date . ' ' . $heure;

    $resultat = DateTimeImmutable::createFromFormat(
        '!Y-m-d H:i',
        $valeur,
        new DateTimeZone('Africa/Casablanca')
    );

    if (
        $resultat === false
        || $resultat->format('Y-m-d H:i') !== $valeur
    ) {
        return null;
    }

    return $resultat;
}

function prix(float $montant): string
{
    return number_format($montant, 2, ',', ' ');
}

/* ========================================
   PARAMETRES DE RECHERCHE
======================================== */

$dateDepart = parametre('date_depart');
$heureDepart = parametre('heure_depart');
$dateRetour = parametre('date_retour');
$heureRetour = parametre('heure_retour');

$categorieChoisie = parametre('categorie');
$transmissionChoisie = parametre('transmission');
$prixMaximum = parametre('prix_max');

$rechercheDemandee =
    $dateDepart !== ''
    || $heureDepart !== ''
    || $dateRetour !== ''
    || $heureRetour !== '';

$maintenant = new DateTimeImmutable();
$aujourdhui = $maintenant->format('Y-m-d');

$debut = null;
$fin = null;
$erreurs = [];

/* ========================================
   VALIDATION DES FILTRES
======================================== */

if (
    $categorieChoisie !== ''
    && !preg_match('/^[1-9][0-9]{0,9}$/', $categorieChoisie)
) {
    $erreurs[] = 'La catégorie sélectionnée est invalide.';
}

if (
    $transmissionChoisie !== ''
    && !in_array(
        $transmissionChoisie,
        ['manuelle', 'automatique'],
        true
    )
) {
    $erreurs[] = 'La transmission sélectionnée est invalide.';
}

if (
    $prixMaximum !== ''
    && !preg_match(
        '/^[0-9]{1,8}(?:\.[0-9]{1,2})?$/',
        $prixMaximum
    )
) {
    $erreurs[] = 'Le prix maximum doit être un montant positif ou nul.';
}

/* ========================================
   VALIDATION DE LA PERIODE
======================================== */

if ($rechercheDemandee) {
    $debut = lireDateHeure($dateDepart, $heureDepart);
    $fin = lireDateHeure($dateRetour, $heureRetour);

    if ($debut === null || $fin === null) {
        $erreurs[] =
            'Pour rechercher par dates, complète les quatre champs de période.';
    } else {
        if ($debut < $maintenant) {
            $erreurs[] = 'Le départ ne peut pas être dans le passé.';
        }

        if (
            $heureDepart < '09:00'
            || $heureDepart > '18:00'
            || $heureRetour < '09:00'
            || $heureRetour > '18:00'
        ) {
            $erreurs[] =
                'Les départs et retours sont possibles entre 9 h et 18 h.';
        }

        /*
         * Règle calendaire identique à celle de la base :
         * au moins le lendemain à la même heure.
         */
        if ($fin < $debut->modify('+1 day')) {
            $erreurs[] = 'La durée minimale de location est de 24 heures.';
        }
    }
}

/* ========================================
   CONNEXION ET CATEGORIES
======================================== */

$categories = [];
$vehicules = [];
$erreurChargement = false;
$pdo = null;

try {
    $pdo = require __DIR__ . '/config/database.php';

    $categories = $pdo
        ->query('SELECT id, nom FROM categories ORDER BY nom')
        ->fetchAll();
} catch (PDOException $erreur) {
    $erreurChargement = true;
}

/*
 * Vérifier que la catégorie demandée existe réellement.
 */
if (
    !$erreurChargement
    && $categorieChoisie !== ''
    && preg_match('/^[1-9][0-9]{0,9}$/', $categorieChoisie)
) {
    $categorieExiste = false;

    foreach ($categories as $categorie) {
        if ((string) $categorie['id'] === $categorieChoisie) {
            $categorieExiste = true;
            break;
        }
    }

    if (!$categorieExiste) {
        $erreurs[] = 'Cette catégorie n’existe pas.';
    }
}

$rechercheValide =
    $rechercheDemandee
    && $erreurs === []
    && !$erreurChargement;

/* ========================================
   RECHERCHE DES VEHICULES
======================================== */

if (!$erreurChargement && $erreurs === []) {
    try {
        $sql = '
            SELECT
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
        ';

        $parametres = [];

        if ($categorieChoisie !== '') {
            $sql .= ' AND v.categorie_id = :categorie';

            $parametres['categorie'] = $categorieChoisie;
        }

        if ($transmissionChoisie !== '') {
            $sql .= ' AND v.transmission = :transmission';

            $parametres['transmission'] = $transmissionChoisie;
        }

        if ($prixMaximum !== '') {
            $sql .= ' AND v.prix_24h <= :prix_max';

            $parametres['prix_max'] = $prixMaximum;
        }

        if ($rechercheValide) {
            /*
             * La nouvelle location doit aussi laisser
             * 24 h de nettoyage/révision avant la suivante.
             */
            $debutSql = $debut->format('Y-m-d H:i:s');

            $finBlocageSql = $fin
                ->modify('+1 day')
                ->format('Y-m-d H:i:s');

            $maintenantSql = $maintenant->format('Y-m-d H:i:s');

            /*
             * Réservations confirmées :
             * période prévue + nettoyage/révision.
             *
             * Locations en cours :
             * restent bloquantes tant que le retour
             * n'a pas été enregistré.
             */
            $sql .= "
                AND NOT EXISTS (
                    SELECT 1
                    FROM reservations AS r
                    WHERE r.vehicule_id = v.id
                      AND r.statut IN ('confirmee', 'en_cours')
                      AND r.date_debut < :fin_reservation
                      AND (
                          r.statut = 'en_cours'
                          OR DATE_ADD(
                              r.date_fin,
                              INTERVAL 24 HOUR
                          ) > :debut_reservation
                      )
                )
            ";

            $parametres['fin_reservation'] = $finBlocageSql;
            $parametres['debut_reservation'] = $debutSql;

            /*
             * Blocages temporaires de paiement non expirés.
             */
            $sql .= "
                AND NOT EXISTS (
                    SELECT 1
                    FROM blocages_paiement AS b
                    INNER JOIN reservations AS r
                        ON r.id = b.reservation_id
                    WHERE r.vehicule_id = v.id
                      AND b.statut = 'actif'
                      AND b.date_expiration > :maintenant_paiement
                      AND r.statut = 'acceptee'
                      AND r.date_debut < :fin_paiement
                      AND DATE_ADD(
                          r.date_fin,
                          INTERVAL 24 HOUR
                      ) > :debut_paiement
                )
            ";

            $parametres['maintenant_paiement'] = $maintenantSql;
            $parametres['fin_paiement'] = $finBlocageSql;
            $parametres['debut_paiement'] = $debutSql;

            /*
             * Indisponibilités :
             * entretien, réparation, nettoyage/révision.
             *
             * Une intervention commencée et non clôturée
             * reste bloquante même après sa fin prévue.
             */
            $sql .= '
                AND NOT EXISTS (
                    SELECT 1
                    FROM indisponibilites AS i
                    WHERE i.vehicule_id = v.id
                      AND i.date_debut < :fin_indisponibilite
                      AND (
                          (
                              i.date_validation_fin IS NULL
                              AND i.date_debut <= :maintenant_intervention
                          )
                          OR GREATEST(
                              i.date_fin_prevue,
                              COALESCE(
                                  i.date_validation_fin,
                                  i.date_fin_prevue
                              )
                          ) > :debut_indisponibilite
                      )
                )
            ';

            $parametres['fin_indisponibilite'] = $finBlocageSql;
            $parametres['maintenant_intervention'] = $maintenantSql;
            $parametres['debut_indisponibilite'] = $debutSql;
        }

        $sql .= ' ORDER BY v.prix_24h ASC, v.id ASC';

        $requete = $pdo->prepare($sql);
        $requete->execute($parametres);

        $vehicules = $requete->fetchAll();
    } catch (PDOException $erreur) {
        $erreurChargement = true;
    }
}

if ($erreurChargement) {
    http_response_code(503);
} elseif ($erreurs !== []) {
    http_response_code(400);
}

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

    <title>Nos voitures — Platinium Auto</title>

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
            margin: 0;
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

        a {
            text-underline-offset: 5px;
        }

        a:focus-visible,
        button:focus-visible {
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

        .navigation ul {
            display: flex;
            flex-wrap: wrap;
            gap: 24px;
            margin: 0;
            padding: 0;
            list-style: none;
        }

        .navigation ul a {
            color: var(--noir);
            text-decoration: none;
        }

        .navigation ul a:hover,
        .navigation ul a[aria-current="page"] {
            color: var(--or);
            text-decoration: underline;
        }

        .introduction {
            padding: 55px 0;
            background: #eee7db;
        }

        .introduction h1 {
            font-size: clamp(2.3rem, 5vw, 3.5rem);
        }

        .panneau-recherche {
            margin-bottom: 32px;
            padding: 28px;
            border: 1px solid var(--bordure);
            border-radius: 10px;
            background: #fff;
            box-shadow: 0 8px 25px rgb(0 0 0 / 4%);
        }

        .form-label {
            font-size: 0.9rem;
            font-weight: 600;
        }

        .form-control,
        .form-select {
            min-height: 46px;
        }

        .form-control:focus,
        .form-select:focus {
            border-color: var(--or);
            box-shadow: 0 0 0 0.2rem rgb(135 99 38 / 16%);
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
            height: 240px;
            object-fit: cover;
        }

        .photo-attente {
            display: flex;
            height: 240px;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, #eee7db, #d6ccbc);
            color: #5f5545;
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
            font-size: 0.85rem;
        }

        .caracteristiques {
            display: flex;
            flex-wrap: wrap;
            gap: 8px 16px;
            margin: 18px 0;
            padding: 0;
            list-style: none;
            color: #626262;
            font-size: 0.9rem;
        }

        .prix {
            color: var(--or);
            font-size: 1.5rem;
            font-weight: 700;
        }

        .prix span {
            color: #626262;
            font-size: 0.9rem;
            font-weight: 400;
        }

        .bouton-or {
            display: inline-flex;
            justify-content: center;
            align-items: center;
            min-height: 48px;
            padding: 10px 24px;
            border: 1px solid var(--or);
            border-radius: 5px;
            background: var(--or);
            color: #fff;
            font-weight: 600;
            text-decoration: none;
        }

        .bouton-or:hover {
            border-color: var(--or-sombre);
            background: var(--or-sombre);
            color: #fff;
        }

        footer {
            margin-top: 30px;
            padding: 28px 0;
            background: var(--noir);
            color: #eee;
        }

        @media (max-width: 575px) {
            .navigation {
                justify-content: center;
            }

            .introduction {
                padding: 35px 0;
            }

            .panneau-recherche {
                padding: 20px;
            }
        }
    </style>
</head>

<body>
    <!-- EN-TETE -->
    <header class="entete">
        <nav
            class="container navigation"
            aria-label="Navigation principale"
        >
            <a href="index.php" class="marque">
                PLATINIUM <span class="texte-or">AUTO</span>
            </a>

            <ul>
                <li>
                    <a href="index.php">Accueil</a>
                </li>

                <li>
                    <a href="catalogue.php" aria-current="page">
                        Nos voitures
                    </a>
                </li>

                <li>
                    <a href="index.php#agence">Notre agence</a>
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

    <main>
        <!-- PRESENTATION -->
        <section class="introduction">
            <div class="container">
                <h1>Notre catalogue</h1>

                <p class="mb-0">
                    Trouvez le véhicule adapté à votre prochain départ.
                </p>
            </div>
        </section>

        <div class="container py-5">
            <!-- RECHERCHE ET FILTRES -->
            <form
                action="catalogue.php"
                method="get"
                class="panneau-recherche"
                aria-labelledby="titre-recherche"
                aria-describedby="aide-periode"
            >
                <h2 id="titre-recherche" class="h4 mb-3">
                    Affiner votre recherche
                </h2>

                <p id="aide-periode" class="small text-secondary">
                    Pour vérifier la disponibilité, renseignez les quatre
                    champs de période. Sinon, laissez-les tous vides.
                </p>

                <div class="row g-3">
                    <div class="col-12 col-md-6 col-lg-3">
                        <label for="date-depart" class="form-label">
                            Date de départ
                        </label>

                        <input
                            type="date"
                            id="date-depart"
                            name="date_depart"
                            class="form-control"
                            min="<?= e($aujourdhui) ?>"
                            value="<?= e($dateDepart) ?>"
                        >
                    </div>

                    <div class="col-12 col-md-6 col-lg-3">
                        <label for="heure-depart" class="form-label">
                            Heure de départ
                        </label>

                        <input
                            type="time"
                            id="heure-depart"
                            name="heure_depart"
                            class="form-control"
                            min="09:00"
                            max="18:00"
                            step="60"
                            value="<?= e($heureDepart) ?>"
                        >
                    </div>

                    <div class="col-12 col-md-6 col-lg-3">
                        <label for="date-retour" class="form-label">
                            Date de retour
                        </label>

                        <input
                            type="date"
                            id="date-retour"
                            name="date_retour"
                            class="form-control"
                            min="<?= e($aujourdhui) ?>"
                            value="<?= e($dateRetour) ?>"
                        >
                    </div>

                    <div class="col-12 col-md-6 col-lg-3">
                        <label for="heure-retour" class="form-label">
                            Heure de retour
                        </label>

                        <input
                            type="time"
                            id="heure-retour"
                            name="heure_retour"
                            class="form-control"
                            min="09:00"
                            max="18:00"
                            step="60"
                            value="<?= e($heureRetour) ?>"
                        >
                    </div>
                </div>

                <hr class="my-4">

                <div class="row g-3">
                    <div class="col-12 col-md-4">
                        <label for="categorie" class="form-label">
                            Catégorie
                        </label>

                        <select
                            id="categorie"
                            name="categorie"
                            class="form-select"
                        >
                            <option value="">
                                Toutes les catégories
                            </option>

                            <?php foreach ($categories as $categorie): ?>
                                <option
                                    value="<?= (int) $categorie['id'] ?>"
                                    <?= $categorieChoisie === (string) $categorie['id']
                                        ? 'selected'
                                        : '' ?>
                                >
                                    <?= e($categorie['nom']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-12 col-md-4">
                        <label for="transmission" class="form-label">
                            Transmission
                        </label>

                        <select
                            id="transmission"
                            name="transmission"
                            class="form-select"
                        >
                            <option value="">
                                Toutes les transmissions
                            </option>

                            <option
                                value="automatique"
                                <?= $transmissionChoisie === 'automatique'
                                    ? 'selected'
                                    : '' ?>
                            >
                                Automatique
                            </option>

                            <option
                                value="manuelle"
                                <?= $transmissionChoisie === 'manuelle'
                                    ? 'selected'
                                    : '' ?>
                            >
                                Manuelle
                            </option>
                        </select>
                    </div>

                    <div class="col-12 col-md-4">
                        <label for="prix-max" class="form-label">
                            Prix maximum pour 24 h — DH
                        </label>

                        <input
                            type="number"
                            id="prix-max"
                            name="prix_max"
                            class="form-control"
                            min="0"
                            max="99999999.99"
                            step="0.01"
                            value="<?= e($prixMaximum) ?>"
                            placeholder="Exemple : 1500"
                        >
                    </div>
                </div>

                <div
                    class="d-flex flex-wrap justify-content-between
                           align-items-center gap-3 mt-4"
                >
                    <p class="small text-secondary mb-0">
                        Départs et retours : 9 h – 18 h.
                        Location minimum : 24 heures.
                    </p>

                    <div class="d-flex align-items-center gap-3">
                        <a href="catalogue.php" class="text-dark">
                            Réinitialiser
                        </a>

                        <button type="submit" class="bouton-or">
                            Rechercher
                        </button>
                    </div>
                </div>
            </form>

            <!-- ERREURS ET RESULTATS -->
            <section aria-labelledby="titre-resultats">
                <h2 id="titre-resultats" class="h3 mb-3">
                    <?= $rechercheValide
                        ? 'Véhicules disponibles'
                        : 'Nos véhicules' ?>
                </h2>

                <?php if ($erreurChargement): ?>

                    <div class="alert alert-warning" role="alert">
                        Le catalogue est temporairement indisponible.
                        Merci de réessayer plus tard.
                    </div>

                <?php elseif ($erreurs !== []): ?>

                    <div class="alert alert-danger" role="alert">
                        <ul class="mb-0">
                            <?php foreach ($erreurs as $message): ?>
                                <li><?= e($message) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>

                <?php else: ?>

                    <?php if ($rechercheValide): ?>
                        <p class="text-secondary">
                            Du
                            <strong>
                                <?= e($debut->format('d/m/Y à H:i')) ?>
                            </strong>
                            au
                            <strong>
                                <?= e($fin->format('d/m/Y à H:i')) ?>
                            </strong>.
                        </p>
                    <?php else: ?>
                        <p class="text-secondary">
                            Renseignez vos dates pour vérifier
                            la disponibilité.
                        </p>
                    <?php endif; ?>

                    <p class="text-secondary mb-4">
                        Nombre de véhicules :
                        <strong><?= count($vehicules) ?></strong>
                    </p>

                    <?php if ($vehicules === []): ?>

                        <div class="bg-white border rounded p-4">
                            <h3 class="h5">Aucun véhicule trouvé</h3>

                            <p class="mb-0 text-secondary">
                                Essayez d’autres dates ou modifiez vos filtres.
                            </p>
                        </div>

                    <?php else: ?>

                        <div class="row g-4">
                            <?php foreach ($vehicules as $vehicule): ?>
                                <?php
                                $id = (int) $vehicule['id'];

                                $nom = $vehicule['marque']
                                    . ' '
                                    . $vehicule['modele'];

                                $photo = photoPubliqueVehicule($vehicule['photo'], $id);
                                $photoExiste = $photo !== null;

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
                                        <?php if ($photoExiste): ?>

                                            <img
                                                src="<?= e($photo) ?>"
                                                alt="<?= e($nom) ?>"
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

                                            <h3 class="h4 mt-3">
                                                <?= e($nom) ?>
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

                                            <?php if ($rechercheValide): ?>
                                                <p class="small text-success">
                                                    Disponible pour vos dates
                                                </p>
                                            <?php endif; ?>

                                            <p class="prix">
                                                <?= prix(
                                                    (float) $vehicule['prix_24h']
                                                ) ?>
                                                DH
                                                <span>/ 24 h</span>
                                            </p>

                                            <a
href="<?= e('vehicule.php?' . http_build_query(
    array_merge(
        ['id' => $id],
        $rechercheValide
            ? [
                'date_depart' => $dateDepart,
                'heure_depart' => $heureDepart,
                'date_retour' => $dateRetour,
                'heure_retour' => $heureRetour,
            ]
            : []
    )
)) ?>"
                                                class="bouton-or w-100"
                                                aria-label="Voir les détails de <?= e($nom) ?>"
                                            >
                                                Voir les détails
                                            </a>
                                        </div>
                                    </article>
                                </div>
                            <?php endforeach; ?>
                        </div>

                    <?php endif; ?>

                <?php endif; ?>
            </section>
        </div>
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