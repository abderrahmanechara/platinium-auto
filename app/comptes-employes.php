<?php
declare(strict_types=1);

function employeInformations(array $saisie): array
{
    $lire = static function (string $nom) use ($saisie): string {
        $v = $saisie[$nom] ?? ''; return is_string($v) ? trim($v) : '';
    };
    $resultat = [];
    foreach (['nom', 'prenom'] as $champ) {
        $valeur = $lire($champ);
        if ($valeur === '' || !preg_match('//u', $valeur) || mb_strlen($valeur, 'UTF-8') > 100) {
            throw new RuntimeException('Le nom et le prénom sont obligatoires, avec 100 caractères maximum chacun.');
        }
        $resultat[$champ] = $valeur;
    }
    $email = strtolower($lire('email'));
    if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new RuntimeException('Renseigne une adresse email valide.');
    }
    $resultat['email'] = $email;
    $resultat['actif'] = $lire('actif') === '1' ? 1 : 0;
    return $resultat;
}

function compteVerifierMotDePasse(mixed $motDePasse, mixed $confirmation): string
{
    if (!is_string($motDePasse) || !preg_match('//u', $motDePasse)
        || str_contains($motDePasse, "\0") || mb_strlen($motDePasse, 'UTF-8') < 12
        || strlen($motDePasse) > 72) {
        throw new RuntimeException('Le mot de passe doit contenir au moins 12 caractères et ne pas dépasser 72 octets.');
    }
    if (!is_string($confirmation) || $motDePasse !== $confirmation) {
        throw new RuntimeException('Les deux mots de passe ne correspondent pas.');
    }
    return $motDePasse;
}
