<?php
declare(strict_types=1);
require_once __DIR__ . '/suivi-supplements.php';

/** Les dates de la base suivent l'heure locale de l'agence. */
function tableauBordRequetes(DateTimeImmutable $instant): array
{
    $instant = $instant->setTimezone(new DateTimeZone('Africa/Casablanca'));
    $debut = $instant->setTime(0, 0)->format('Y-m-d H:i:s');
    $fin = $instant->setTime(0, 0)->modify('+1 day')->format('Y-m-d H:i:s');
    $maintenant = $instant->format('Y-m-d H:i:s');
    $details = 'SELECT r.id, r.date_debut, r.date_fin, u.prenom, u.nom,
        v.marque, v.modele FROM reservations r
        INNER JOIN utilisateurs u ON u.id = r.client_id
        INNER JOIN vehicules v ON v.id = r.vehicule_id ';
    $suivi=suiviSupplementsSql();
    $montant=$suivi['montant'];
    return [
        'annulations' => ['sql'=>"SELECT COUNT(*) AS total FROM demandes_annulation WHERE statut = 'en_attente'",'params'=>[]],
        'supplements' => ['sql'=>"SELECT
            COALESCE(SUM(CASE WHEN s.id IS NULL AND $montant > 0 THEN 1 ELSE 0 END),0) AS a_regler,
            COALESCE(SUM(CASE WHEN s.id IS NOT NULL AND s.montant <> $montant THEN 1 ELSE 0 END),0) AS a_verifier"
            .$suivi['jointures']." WHERE r.statut = 'terminee'",'params'=>[]],
        'reservations' => ['sql' => "SELECT
            COALESCE(SUM(CASE WHEN statut = 'en_attente' THEN 1 ELSE 0 END), 0) AS en_attente,
            COALESCE(SUM(CASE WHEN statut = 'acceptee' THEN 1 ELSE 0 END), 0) AS acceptees,
            COALESCE(SUM(CASE WHEN statut = 'en_cours' THEN 1 ELSE 0 END), 0) AS en_cours,
            COALESCE(SUM(CASE WHEN statut = 'confirmee' AND date_debut >= :debut1 AND date_debut < :fin1 THEN 1 ELSE 0 END), 0) AS departs,
            COALESCE(SUM(CASE WHEN statut = 'en_cours' AND date_fin >= :debut2 AND date_fin < :fin2 THEN 1 ELSE 0 END), 0) AS retours,
            COALESCE(SUM(CASE WHEN statut = 'en_cours' AND date_fin < :maintenant THEN 1 ELSE 0 END), 0) AS retards
            FROM reservations", 'params' => ['debut1'=>$debut, 'fin1'=>$fin, 'debut2'=>$debut, 'fin2'=>$fin, 'maintenant'=>$maintenant]],
        'parc' => ['sql' => 'SELECT COUNT(*) AS total,
            COALESCE(SUM(CASE WHEN actif = 1 THEN 1 ELSE 0 END), 0) AS actifs FROM vehicules', 'params'=>[]],
        'interventions' => ['sql' => 'SELECT COUNT(DISTINCT vehicule_id) AS vehicules
            FROM indisponibilites WHERE date_validation_fin IS NULL AND date_debut <= :maintenant',
            'params'=>['maintenant'=>$maintenant]],
        'departs' => ['sql' => $details . "WHERE r.statut = 'confirmee' AND r.date_debut >= :debut AND r.date_debut < :fin
            ORDER BY r.date_debut, r.id LIMIT 10", 'params'=>['debut'=>$debut, 'fin'=>$fin]],
        'retours' => ['sql' => $details . "WHERE r.statut = 'en_cours' AND r.date_fin >= :debut AND r.date_fin < :fin
            ORDER BY r.date_fin, r.id LIMIT 10", 'params'=>['debut'=>$debut, 'fin'=>$fin]],
        'retards' => ['sql' => $details . "WHERE r.statut = 'en_cours' AND r.date_fin < :maintenant
            ORDER BY r.date_fin, r.id LIMIT 10", 'params'=>['maintenant'=>$maintenant]],
    ];
}

function chargerTableauBord(PDO $pdo, DateTimeImmutable $instant): array
{
    $donnees = [];
    foreach (tableauBordRequetes($instant) as $cle => $configuration) {
        $requete = $pdo->prepare($configuration['sql']);
        $requete->execute($configuration['params']);
        $donnees[$cle] = in_array($cle, ['reservations', 'parc', 'interventions', 'annulations', 'supplements'], true)
            ? $requete->fetch(PDO::FETCH_ASSOC) : $requete->fetchAll(PDO::FETCH_ASSOC);
    }
    return $donnees;
}
