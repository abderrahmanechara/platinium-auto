<?php

declare(strict_types=1);

function retourDecimal(string $valeur, string $libelle, int $chiffresEntiers = 6): int
{
    $valeur = str_replace(',', '.', trim($valeur));
    if (!preg_match('/^[0-9]{1,' . $chiffresEntiers . '}(?:\.[0-9]{1,2})?$/D', $valeur)) {
        throw new RuntimeException($libelle . ' : utilise un nombre positif ou nul, avec deux décimales maximum.');
    }
    [$entier, $fraction] = array_pad(explode('.', $valeur, 2), 2, '00');
    return (int) $entier * 100 + (int) str_pad($fraction, 2, '0');
}

function retourNombreDecimal(int $valeur): string
{
    return intdiv($valeur, 100) . '.' . str_pad((string) ($valeur % 100), 2, '0', STR_PAD_LEFT);
}

function retourMontant(int $centimes): string
{
    return number_format(intdiv($centimes, 100), 0, ',', ' ') . ','
        . str_pad((string) ($centimes % 100), 2, '0', STR_PAD_LEFT) . ' DH';
}

function calculerRetour(array $reservation, array $depart, array $vehicule, array $saisie, string $maintenant): array
{
    $lire = static function (string $nom) use ($saisie): string {
        $valeur = $saisie[$nom] ?? '';
        return is_string($valeur) ? trim($valeur) : '';
    };
    $dateTexte = $lire('date_constat');
    $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $dateTexte, new DateTimeZone('UTC'));
    if ($date === false || $date->format('Y-m-d\TH:i') !== $dateTexte) {
        throw new RuntimeException('La date et l’heure de retour sont invalides.');
    }
    $dateSql = $date->format('Y-m-d H:i:s');
    if ($dateSql < $depart['date_constat'] || $dateSql > $maintenant) {
        throw new RuntimeException('Le retour doit être postérieur ou égal au départ réel et ne peut pas être dans le futur.');
    }
    $km = filter_var($lire('kilometrage'), FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 0, 'max_range' => 4294967295],
    ]);
    if ($km === false || $km < max((int) $depart['kilometrage'], (int) $vehicule['kilometrage'])) {
        throw new RuntimeException('Le kilométrage ne peut pas être inférieur au départ ou au compteur déjà enregistré.');
    }
    $carburant = filter_var($lire('carburant'), FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 0, 'max_range' => 100],
    ]);
    if ($carburant === false) {
        throw new RuntimeException('Le niveau de carburant doit être un entier entre 0 et 100.');
    }
    $observations = $lire('observations');
    if (strlen($observations) > 8000 || !preg_match('//u', $observations)) {
        throw new RuntimeException('Les observations sont trop longues ou contiennent un texte invalide.');
    }
    $horsHoraires = $date->format('H:i') < '09:00' || $date->format('H:i') > '18:00';
    if ($horsHoraires && $observations === '') {
        throw new RuntimeException('Pour un retour réel hors horaires, explique la situation dans les observations.');
    }

    $litres = retourDecimal($lire('litres_manquants'), 'Litres manquants');
    $prixLitre = retourDecimal($lire('prix_litre'), 'Prix du litre');
    if ($carburant < (int) $depart['carburant_pourcentage'] && $litres === 0) {
        throw new RuntimeException('Le niveau a baissé : renseigne les litres manquants retenus, sans conversion automatique de la jauge.');
    }
    if ($litres > 0 && ($prixLitre === 0 || $carburant >= (int) $depart['carburant_pourcentage'])) {
        throw new RuntimeException('En cas de carburant manquant, le prix du litre doit être positif et le niveau inférieur au départ.');
    }
    if ($litres === 0) { $prixLitre = 0; }

    $finContractuelle = new DateTimeImmutable($reservation['date_fin'], new DateTimeZone('UTC'));
    $secondesRetard = max(0, $date->getTimestamp() - $finContractuelle->getTimestamp());
    $heures = intdiv($secondesRetard + 3599, 3600);
    // Le tarif vient de la réservation, jamais du navigateur.
    $tarifJournalier = retourDecimal((string) $reservation['prix_24h_applique'], 'Tarif journalier', 8);
    $fraisRetard = intdiv($heures * $tarifJournalier * 10 + 50, 100);
    $fraisFixes = $litres > 0 ? 10000 : 0;
    $carburantCentimes = intdiv($litres * $prixLitre + 50, 100) + $fraisFixes;

    return [
        'date' => $dateSql, 'km' => $km, 'carburant' => $carburant, 'observations' => $observations,
        'hors_horaires' => $horsHoraires, 'litres_centi' => $litres, 'prix_litre_centimes' => $prixLitre,
        'tarif_journalier_centimes' => $tarifJournalier, 'heures_retard' => $heures,
        'frais_retard_centimes' => $fraisRetard, 'frais_fixes_centimes' => $fraisFixes,
        'frais_carburant_centimes' => $carburantCentimes,
        'total_centimes' => $fraisRetard + $carburantCentimes,
        'fin_nettoyage' => $date->modify('+1 day')->format('Y-m-d H:i:s'),
    ];
}

function empreinteRetour(array $calcul): string
{
    return hash('sha256', json_encode($calcul, JSON_THROW_ON_ERROR));
}
