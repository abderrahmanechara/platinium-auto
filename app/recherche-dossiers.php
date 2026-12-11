<?php
declare(strict_types=1);

/** Les noms de colonnes sont fixes ; seules les valeurs deviennent des paramètres. */
function rechercheDossiersCondition(string $statut, string $recherche): array
{
    $conditions = [];
    $parametres = [];
    if ($statut !== '') {
        $conditions[] = 'r.statut = :statut';
        $parametres['statut'] = $statut;
    }
    if ($recherche !== '') {
        // Le caractère d'échappement explicite rend % et _ littéraux.
        $motif = '%' . strtr($recherche, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
        $champs = ['u.nom', 'u.prenom', 'u.email', 'v.marque', 'v.modele', 'v.immatriculation',
            "CONCAT(u.prenom, ' ', u.nom)", "CONCAT(u.nom, ' ', u.prenom)", "CONCAT(v.marque, ' ', v.modele)"];
        $alternatives = [];
        foreach ($champs as $index => $champ) {
            $cle = 'recherche' . $index;
            $alternatives[] = $champ . ' LIKE :' . $cle . " ESCAPE '!'";
            $parametres[$cle] = $motif;
        }
        $numero = ltrim($recherche, '#');
        if (preg_match('/^[1-9][0-9]{0,9}$/D', $numero) === 1 && (float) $numero <= 4294967295) {
            $alternatives[] = 'r.id = :numero';
            $parametres['numero'] = (int) $numero;
        }
        $conditions[] = '(' . implode(' OR ', $alternatives) . ')';
    }
    return ['sql' => $conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions),
        'parametres' => $parametres];
}
