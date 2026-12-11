<?php
declare(strict_types=1);

function parcPrix(string $valeur): string
{
    $valeur = str_replace(',', '.', trim($valeur));
    if (!preg_match('/^[0-9]{1,8}(?:\.[0-9]{1,2})?$/D', $valeur)) {
        throw new RuntimeException('Les tarifs doivent être des montants positifs avec deux décimales maximum.');
    }
    [$entier, $fraction] = array_pad(explode('.', $valeur, 2), 2, '00');
    $centimes = (int) $entier * 100 + (int) str_pad($fraction, 2, '0');
    if ($centimes <= 0) { throw new RuntimeException('Chaque tarif doit être supérieur à zéro.'); }
    return intdiv($centimes, 100) . '.' . str_pad((string) ($centimes % 100), 2, '0', STR_PAD_LEFT);
}

function parcValider(array $saisie): array
{
    $lire = static function (string $nom) use ($saisie): string {
        $valeur = $saisie[$nom] ?? ''; return is_string($valeur) ? trim($valeur) : '';
    };
    $donnees = [];
    foreach (['marque' => 100, 'modele' => 100, 'immatriculation' => 30] as $champ => $longueur) {
        $valeur = $lire($champ);
        if ($valeur === '' || !preg_match('//u', $valeur) || mb_strlen($valeur, 'UTF-8') > $longueur) {
            throw new RuntimeException('Renseigne correctement le champ ' . $champ . ' (maximum ' . $longueur . ' caractères).');
        }
        $donnees[$champ] = $champ === 'immatriculation' ? mb_strtoupper($valeur, 'UTF-8') : $valeur;
    }
    foreach (['categorie_id' => [1, 4294967295], 'nombre_places' => [1, 9], 'kilometrage' => [0, 4294967295]] as $champ => $limites) {
        $valeur = filter_var($lire($champ), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => $limites[0], 'max_range' => $limites[1]],
        ]);
        if ($valeur === false) { throw new RuntimeException('Valeur invalide pour ' . $champ . '.'); }
        $donnees[$champ] = $valeur;
    }
    foreach (['transmission' => ['manuelle', 'automatique'], 'carburant' => ['essence', 'diesel', 'hybride', 'electrique']] as $champ => $choix) {
        $valeur = $lire($champ);
        if (!in_array($valeur, $choix, true)) { throw new RuntimeException('Choix invalide pour ' . $champ . '.'); }
        $donnees[$champ] = $valeur;
    }
    $donnees['prix_24h'] = parcPrix($lire('prix_24h'));
    $donnees['prix_12h'] = parcPrix($lire('prix_12h'));
    if ((int) str_replace('.', '', $donnees['prix_12h']) > (int) str_replace('.', '', $donnees['prix_24h'])) {
        throw new RuntimeException('Le tarif de 12 h ne doit pas dépasser celui de 24 h.');
    }
    $description = $lire('description');
    if (strlen($description) > 60000 || !preg_match('//u', $description)) {
        throw new RuntimeException('La description est trop longue ou invalide.');
    }
    $donnees['description'] = $description !== '' ? $description : null;
    $donnees['actif'] = $lire('actif') === '1' ? 1 : 0;
    return $donnees;
}

function parcPhoto(?array $fichier, string $racine): ?string
{
    if ($fichier === null || ($fichier['error'] ?? null) === UPLOAD_ERR_NO_FILE) { return null; }
    if (($fichier['error'] ?? null) !== UPLOAD_ERR_OK
        || !is_string($fichier['tmp_name'] ?? null) || !is_uploaded_file($fichier['tmp_name'])) {
        throw new RuntimeException('Envoi de la photo impossible. Maximum : 5 Mo.');
    }
    if (!extension_loaded('gd')) { throw new RuntimeException('Active l’extension PHP GD dans WAMP pour importer les photos.'); }
    $temporaire = $fichier['tmp_name'];
    $taille = filesize($temporaire);
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($temporaire);
    if ($taille === false || $taille <= 0 || $taille > 5 * 1024 * 1024
        || !in_array($mime, ['image/jpeg', 'image/png'], true)) {
        throw new RuntimeException('Choisis une photo JPG ou PNG de 5 Mo maximum.');
    }
    $dimensions = @getimagesize($temporaire);
    if ($dimensions === false || $dimensions[0] < 1 || $dimensions[1] < 1
        || $dimensions[0] > 4000 || $dimensions[1] > 4000 || $dimensions[0] * $dimensions[1] > 6000000) {
        throw new RuntimeException('Photo invalide ou trop grande : 4 000 pixels par côté et 6 millions de pixels maximum.');
    }
    $source = $mime === 'image/jpeg' ? @imagecreatefromjpeg($temporaire) : @imagecreatefrompng($temporaire);
    if ($source === false) { throw new RuntimeException('Le fichier image est illisible.'); }
    $destination = null;
    $chemin = null;
    try {
        $ratio = min(1, 1600 / max($dimensions[0], $dimensions[1]));
        $largeur = max(1, (int) round($dimensions[0] * $ratio));
        $hauteur = max(1, (int) round($dimensions[1] * $ratio));
        $destination = imagecreatetruecolor($largeur, $hauteur);
        imagefill($destination, 0, 0, imagecolorallocate($destination, 255, 255, 255));
        imagecopyresampled($destination, $source, 0, 0, 0, 0, $largeur, $hauteur, $dimensions[0], $dimensions[1]);
        $dossier = $racine . '/assets/images/vehicules';
        if (!is_dir($dossier) && !mkdir($dossier, 0775, true) && !is_dir($dossier)) {
            throw new RuntimeException('Création du dossier des photos impossible.');
        }
        $relatif = 'assets/images/vehicules/' . bin2hex(random_bytes(20)) . '.jpg';
        $chemin = $racine . '/' . $relatif;
        // Réencodage : le contenu publié est une image JPEG produite par le serveur.
        if (!imagejpeg($destination, $chemin, 85)) {
            throw new RuntimeException('Enregistrement de la photo impossible.');
        }
        return $relatif;
    } catch (Throwable $erreur) {
        if ($chemin !== null && is_file($chemin)) { unlink($chemin); }
        throw $erreur;
    } finally {
        imagedestroy($source);
        if ($destination !== null) { imagedestroy($destination); }
    }
}
