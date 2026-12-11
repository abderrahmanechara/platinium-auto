<?php

declare(strict_types=1);

function immobilisationDate(string $valeur): string
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $valeur, new DateTimeZone('UTC'));
    if ($date === false || $date->format('Y-m-d\TH:i') !== $valeur) {
        throw new RuntimeException('La date ou l’heure est invalide.');
    }
    return $date->format('Y-m-d H:i:s');
}

function immobilisationPeutValider(array $ligne, string $maintenant): bool
{
    if ($ligne['date_validation_fin'] !== null || $maintenant < $ligne['date_fin_prevue']
        || $maintenant < $ligne['date_debut']) {
        return false;
    }
    if ($ligne['motif'] === 'nettoyage_revision') {
        $minimum = (new DateTimeImmutable($ligne['date_debut'], new DateTimeZone('UTC')))
            ->modify('+1 day')->format('Y-m-d H:i:s');
        return $maintenant >= $minimum;
    }
    return true;
}

function immobilisationConflits(PDO $pdo, int $vehicule, string $debut, string $fin, string $maintenant): array
{
    $requete = $pdo->prepare("SELECT r.id, r.statut FROM reservations r
        WHERE r.vehicule_id = :v1 AND r.statut IN ('confirmee', 'en_cours')
        AND r.date_debut < :fin1
        AND (r.statut = 'en_cours' OR DATE_ADD(r.date_fin, INTERVAL 24 HOUR) > :debut1)
        UNION
        SELECT r.id, r.statut FROM reservations r
        INNER JOIN blocages_paiement b ON b.reservation_id = r.id
        WHERE r.vehicule_id = :v2 AND r.statut = 'acceptee' AND b.statut = 'actif'
        AND b.date_expiration > :maintenant AND r.date_debut < :fin2
        AND DATE_ADD(r.date_fin, INTERVAL 24 HOUR) > :debut2");
    $requete->execute(['v1' => $vehicule, 'fin1' => $fin, 'debut1' => $debut,
        'v2' => $vehicule, 'fin2' => $fin, 'debut2' => $debut, 'maintenant' => $maintenant]);
    return $requete->fetchAll();
}

// Tous les appelants doivent verrouiller le véhicule avant de modifier une période.
function traiterImmobilisation(PDO $pdo, int $auteur, array $saisie, string $maintenant): string
{
    if (!$pdo->inTransaction()) { throw new LogicException('Transaction obligatoire.'); }
    $lire = static function (string $nom) use ($saisie): string {
        $valeur = $saisie[$nom] ?? ''; return is_string($valeur) ? trim($valeur) : '';
    };
    $action = $lire('action');
    if (!in_array($action, ['creer', 'prolonger', 'valider'], true)) {
        throw new RuntimeException('Action invalide.');
    }

    $ligne = null;
    if ($action === 'creer') {
        $vehiculeId = filter_var($lire('vehicule_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$vehiculeId) { throw new RuntimeException('Choisis un véhicule valide.'); }
    } else {
        $id = filter_var($lire('id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$id) { throw new RuntimeException('Identifiant invalide.'); }
        // Lecture de routage AVANT les lectures transactionnelles cohérentes :
        // READ COMMITTED ci-dessous garantit une relecture à jour après attente du verrou.
        $requete = $pdo->prepare('SELECT vehicule_id FROM indisponibilites WHERE id = :id');
        $requete->execute(['id' => $id]); $vehiculeId = $requete->fetchColumn();
        if ($vehiculeId === false) { throw new RuntimeException('Indisponibilité introuvable.'); }
    }

    $requete = $pdo->prepare('SELECT id FROM vehicules WHERE id = :id FOR UPDATE');
    $requete->execute(['id' => $vehiculeId]);
    if ($requete->fetchColumn() === false) { throw new RuntimeException('Véhicule introuvable.'); }
    if ($action !== 'creer') {
        $requete = $pdo->prepare('SELECT * FROM indisponibilites WHERE id = :id FOR UPDATE');
        $requete->execute(['id' => $id]); $ligne = $requete->fetch();
        if (!$ligne || (int) $ligne['vehicule_id'] !== (int) $vehiculeId) {
            throw new RuntimeException('Les données ont changé. Actualise la page.');
        }
        if ($ligne['date_validation_fin'] !== null) {
            throw new RuntimeException('Cette intervention est déjà validée.');
        }
    }

    if ($action === 'valider') {
        if (!immobilisationPeutValider($ligne, $maintenant)) {
            throw new RuntimeException('La fin prévue n’est pas atteinte. Le délai de nettoyage/révision de 24 h minimum doit être respecté.');
        }
        $requete = $pdo->prepare('UPDATE indisponibilites SET date_validation_fin = :date,
            valide_par = :auteur WHERE id = :id');
        $requete->execute(['date' => $maintenant, 'auteur' => $auteur, 'id' => $id]);
        $message = 'Fin de contrôle validée. Les autres réservations et indisponibilités restent appliquées.';
    } else {
        $description = $lire('description');
        if ($description === '' || strlen($description) > 4000 || !preg_match('//u', $description)) {
            throw new RuntimeException('Ajoute une explication non vide de longueur raisonnable.');
        }
        if ($action === 'creer') {
            $motif = $lire('motif');
            if (!in_array($motif, ['entretien', 'reparation', 'autre'], true)) {
                throw new RuntimeException('Motif invalide. Le nettoyage/révision est créé automatiquement au retour.');
            }
            $debut = immobilisationDate($lire('date_debut'));
            $fin = immobilisationDate($lire('date_fin'));
            if ($fin <= $debut || $fin <= $maintenant) {
                throw new RuntimeException('La fin doit être postérieure au début et à l’heure actuelle.');
            }
        } else {
            $debut = $ligne['date_debut'];
            $fin = immobilisationDate($lire('date_fin'));
            if ($fin <= $ligne['date_fin_prevue'] || $fin <= $maintenant) {
                throw new RuntimeException('La nouvelle fin doit dépasser la fin actuelle et l’heure présente.');
            }
        }

        $conflits = immobilisationConflits($pdo, (int) $vehiculeId, $debut, $fin, $maintenant);
        $numeros = implode(', ', array_column($conflits, 'id'));
        if ($conflits !== [] && $lire('prioritaire') !== '1') {
            throw new RuntimeException('Conflit avec les dossiers n° ' . $numeros
                . '. Choisis une autre période ou confirme explicitement l’immobilisation prioritaire.');
        }
        if ($conflits !== []) {
            $description .= "\nImmobilisation prioritaire : dossiers affectés n° " . $numeros . '.';
        }
        if ($action === 'creer') {
            $requete = $pdo->prepare('INSERT INTO indisponibilites
                (vehicule_id, cree_par, motif, date_debut, date_fin_prevue, description)
                VALUES (:vehicule, :auteur, :motif, :debut, :fin, :description)');
            $requete->execute(['vehicule' => $vehiculeId, 'auteur' => $auteur, 'motif' => $motif,
                'debut' => $debut, 'fin' => $fin, 'description' => $description]);
            $id = (int) $pdo->lastInsertId();
            $message = 'Indisponibilité créée.';
        } else {
            $description = ($ligne['description'] ?? '') . "\nProlongation : " . $description;
            if (strlen($description) > 60000) {
                throw new RuntimeException('Historique de description trop long.');
            }
            $requete = $pdo->prepare('UPDATE indisponibilites SET date_fin_prevue = :fin,
                description = :description WHERE id = :id');
            $requete->execute(['fin' => $fin, 'description' => $description, 'id' => $id]);
            $message = 'Période prolongée.';
        }
        if ($conflits !== []) {
            $message .= ' Attention : dossiers n° ' . $numeros . ' à traiter par l’agence. Aucun de ces dossiers n’a été annulé automatiquement.';
        }
    }

    $requete = $pdo->prepare('INSERT INTO historique_actions
        (utilisateur_id, action, entite, entite_id, description)
        VALUES (:auteur, :action, :entite, :id, :description)');
    $requete->execute(['auteur' => $auteur, 'action' => 'indisponibilite_' . $action,
        'entite' => 'indisponibilite', 'id' => $id, 'description' => $message]);
    return $message;
}
