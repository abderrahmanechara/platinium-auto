<?php
declare(strict_types=1);

function photoPubliqueVehicule(?string $photo, int $id): ?string
{
    $racine = dirname(__DIR__);
    if ($photo !== null
        && (preg_match('#^assets/images/vehicules/[a-f0-9]{40}\.jpg$#D', $photo)
            || $photo === 'assets/images/voiture-' . $id . '.jpg')
        && is_file($racine . '/' . $photo)) {
        return $photo;
    }
    // Compatibilité avec les premières photos du projet.
    $ancienne = 'assets/images/voiture-' . $id . '.jpg';
    return is_file($racine . '/' . $ancienne) ? $ancienne : null;
}
