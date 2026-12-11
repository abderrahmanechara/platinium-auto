<?php

/*
 * Ce fichier est inclus par vehicule.php.
 * Il utilise $vehicule et la fonction e().
 */

$lireParametre = static function (string $nom): string {
    $valeur = $_GET[$nom] ?? '';

    return is_string($valeur) ? trim($valeur) : '';
};

$dateDepart = $lireParametre('date_depart');
$heureDepart = $lireParametre('heure_depart');
$dateRetour = $lireParametre('date_retour');
$heureRetour = $lireParametre('heure_retour');

$periodeDemandee =
    $dateDepart !== ''
    || $heureDepart !== ''
    || $dateRetour !== ''
    || $heureRetour !== '';

$erreursEstimation = [];
$estimation = null;

/*
 * Les dates représentent les heures locales de l'agence.
 * Pour cette tarification calendaire, on calcule les écarts
 * sur une horloge neutre, comme les DATETIME de notre base.
 */
$lireDate = static function (
    string $date,
    string $heure
): ?DateTimeImmutable {
    $texte = $date . ' ' . $heure;

    $resultat = DateTimeImmutable::createFromFormat(
        '!Y-m-d H:i',
        $texte,
        new DateTimeZone('UTC')
    );

    if (
        $resultat === false
        || $resultat->format('Y-m-d H:i') !== $texte
    ) {
        return null;
    }

    return $resultat;
};

$maintenantAgence = new DateTimeImmutable(
    'now',
    new DateTimeZone('Africa/Casablanca')
);

if ($periodeDemandee) {
    $debut = $lireDate($dateDepart, $heureDepart);
    $fin = $lireDate($dateRetour, $heureRetour);

    if ($debut === null || $fin === null) {
        $erreursEstimation[] =
            'Complète les quatre champs avec des dates et heures valides.';
    } else {
        if (
            $debut->format('Y-m-d H:i:s')
            < $maintenantAgence->format('Y-m-d H:i:s')
        ) {
            $erreursEstimation[] =
                'Le départ ne peut pas être dans le passé.';
        }

        if (
            $heureDepart < '09:00'
            || $heureDepart > '18:00'
            || $heureRetour < '09:00'
            || $heureRetour > '18:00'
        ) {
            $erreursEstimation[] =
                'Les départs et retours doivent être entre 9 h et 18 h.';
        }

        $dureeSecondes = $fin->getTimestamp() - $debut->getTimestamp();

        if ($dureeSecondes < 24 * 3600) {
            $erreursEstimation[] =
                'La durée minimale de location est de 24 heures.';
        }

        if ($erreursEstimation === []) {
            $nombreTranches = (int) ceil(
                $dureeSecondes / (12 * 3600)
            );

            $heuresFacturees = $nombreTranches * 12;
            $joursFactures = intdiv($heuresFacturees, 24);
            $trancheSupplementaire = $heuresFacturees % 24 === 12;

            /*
             * Conversion exacte des tarifs DECIMAL en centimes.
             * Aucun calcul monétaire en nombres flottants.
             */
            $enCentimes = static function (string $montant): int {
                [$entier, $decimales] = array_pad(
                    explode('.', $montant, 2),
                    2,
                    '00'
                );

                return ((int) $entier * 100)
                    + (int) str_pad($decimales, 2, '0');
            };

            $tarif24 = $enCentimes(
                (string) $vehicule['prix_24h']
            );

            $tarif12 = $enCentimes(
                (string) $vehicule['prix_12h']
            );

            $totalCentimes = $joursFactures * $tarif24;

            if ($trancheSupplementaire) {
                $totalCentimes += $tarif12;
            }

            $estimation = [
                'heures_facturees' => $heuresFacturees,
                'jours' => $joursFactures,
                'tranche_12h' => $trancheSupplementaire,
                'total_centimes' => $totalCentimes,
            ];
        }
    }
}

$formaterCentimes = static function (int $montant): string {
    return number_format(
        intdiv($montant, 100),
        0,
        ',',
        ' '
    ) . ',' . str_pad(
        (string) ($montant % 100),
        2,
        '0',
        STR_PAD_LEFT
    );
};

?>

<section class="bloc mt-4" aria-labelledby="titre-estimation">
    <h2 id="titre-estimation" class="h4">
        Estimer votre location
    </h2>

    <form action="vehicule.php" method="get">
        <input
            type="hidden"
            name="id"
            value="<?= (int) $vehicule['id'] ?>"
        >

        <div class="row g-3 mt-1">
            <div class="col-12 col-sm-6">
                <label for="date-depart" class="form-label">
                    Date de départ
                </label>

                <input
                    type="date"
                    id="date-depart"
                    name="date_depart"
                    class="form-control"
                    min="<?= e($maintenantAgence->format('Y-m-d')) ?>"
                    value="<?= e($dateDepart) ?>"
                    required
                >
            </div>

            <div class="col-12 col-sm-6">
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
                    value="<?= e($heureDepart ?: '09:00') ?>"
                    required
                >
            </div>

            <div class="col-12 col-sm-6">
                <label for="date-retour" class="form-label">
                    Date de retour
                </label>

                <input
                    type="date"
                    id="date-retour"
                    name="date_retour"
                    class="form-control"
                    min="<?= e($maintenantAgence->format('Y-m-d')) ?>"
                    value="<?= e($dateRetour) ?>"
                    required
                >
            </div>

            <div class="col-12 col-sm-6">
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
                    value="<?= e($heureRetour ?: '09:00') ?>"
                    required
                >
            </div>
        </div>

        <button
            type="submit"
            class="bouton-or w-100 border-0 mt-3"
        >
            Calculer le prix
        </button>
    </form>

    <?php if ($erreursEstimation !== []): ?>
        <div class="alert alert-danger mt-3" role="alert">
            <ul class="mb-0">
                <?php foreach ($erreursEstimation as $message): ?>
                    <li><?= e($message) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if ($estimation !== null): ?>
        <div class="bg-light border rounded p-3 mt-3">
            <p class="mb-2">
                <strong>Durée facturée :</strong>
                <?= $estimation['heures_facturees'] ?> h
            </p>

            <p class="small text-secondary mb-2">
                <?= $estimation['jours'] ?> période(s) de 24 h

                <?php if ($estimation['tranche_12h']): ?>
                    + une tranche de 12 h.
                <?php endif; ?>
            </p>

            <p class="tarif mb-1">
                <?= $formaterCentimes(
                    $estimation['total_centimes']
                ) ?>
                DH
            </p>

            <p class="small text-secondary mb-0">
                Montant de location estimé, hors suppléments de retour.
                Ce calcul ne réserve pas le véhicule et ne confirme
                pas sa disponibilité.
            </p>
        </div>
        <?php if (isset($_SESSION['utilisateur_id'])): ?>
    <a
        href="<?= e('reservation.php?' . http_build_query([
            'id' => (int) $vehicule['id'],
            'date_depart' => $dateDepart,
            'heure_depart' => $heureDepart,
            'date_retour' => $dateRetour,
            'heure_retour' => $heureRetour,
        ])) ?>"
        class="bouton-or w-100 mt-3"
    >
        Demander une réservation
    </a>
<?php else: ?>
    <p class="mt-3 mb-0">
        <a href="connexion.php">
            Connectez-vous
        </a>
        pour demander une réservation.
        Après connexion, revenez sur cette fiche et choisissez vos dates.
    </p>
<?php endif; ?>
    <?php endif; ?>
</section>