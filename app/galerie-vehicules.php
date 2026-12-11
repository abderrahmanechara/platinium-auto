<?php
declare(strict_types=1);
require_once __DIR__ . '/photos-vehicules.php';

function galerieCheminAutorise(string $chemin): bool
{
    return preg_match('#^assets/images/vehicules/[a-f0-9]{40}\.jpg$#D', $chemin) === 1
        || preg_match('#^assets/images/voiture-[1-9][0-9]*\.jpg$#D', $chemin) === 1;
}

function galeriePhotos(PDO $pdo, array $vehicule): array
{
    $requete = $pdo->prepare('SELECT id, chemin, legende FROM photos_vehicules
        WHERE vehicule_id = :id ORDER BY ordre, id LIMIT 12');
    $requete->execute(['id' => $vehicule['id']]);
    $photos = [];
    $principale = photoPubliqueVehicule($vehicule['photo'], (int) $vehicule['id']);
    $racine = dirname(__DIR__);
    foreach ($requete->fetchAll() as $photo) {
        if (galerieCheminAutorise($photo['chemin']) && is_file($racine . '/' . $photo['chemin'])) {
            $photos[$photo['chemin']] = $photo;
        }
    }
    if ($principale !== null) {
        $couverture = $photos[$principale] ?? ['id' => null, 'chemin' => $principale, 'legende' => 'Photo principale'];
        unset($photos[$principale]);
        $photos = [$principale => $couverture] + $photos;
    }
    return array_values($photos);
}

function galerieFichiers(array $fichiers): array
{
    if (!isset($fichiers['error']) || !is_array($fichiers['error'])) {
        throw new RuntimeException('Sélectionne une ou plusieurs photos.');
    }
    $resultat = [];
    foreach ($fichiers['error'] as $index => $erreur) {
        if ($erreur === UPLOAD_ERR_NO_FILE) { continue; }
        $fichier = ['error' => $erreur];
        foreach (['name', 'tmp_name', 'type', 'size'] as $champ) {
            if (!isset($fichiers[$champ]) || !is_array($fichiers[$champ])
                || !array_key_exists($index, $fichiers[$champ])) {
                throw new RuntimeException('Envoi de photos invalide.');
            }
            $fichier[$champ] = $fichiers[$champ][$index];
        }
        $resultat[] = $fichier;
    }
    if (count($resultat) < 1 || count($resultat) > 8) {
        throw new RuntimeException('Envoie de 1 à 8 photos à la fois.');
    }
    return $resultat;
}
