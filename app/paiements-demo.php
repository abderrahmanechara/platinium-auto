<?php

declare(strict_types=1);
require_once __DIR__ . '/annulations.php';

function paiementDemoIndisponible(PDO $pdo, array $reservation, string $maintenant): bool
{
    $fin = (new DateTimeImmutable($reservation['date_fin'], new DateTimeZone('UTC')))
        ->modify('+1 day')->format('Y-m-d H:i:s');
    $requete = $pdo->prepare("SELECT EXISTS (
        SELECT 1 FROM reservations r WHERE r.vehicule_id = :v1 AND r.id <> :r1
        AND r.statut IN ('confirmee', 'en_cours') AND r.date_debut < :f1
        AND (r.statut = 'en_cours' OR DATE_ADD(r.date_fin, INTERVAL 24 HOUR) > :d1)
    ) OR EXISTS (
        SELECT 1 FROM blocages_paiement b INNER JOIN reservations r ON r.id = b.reservation_id
        WHERE r.vehicule_id = :v2 AND r.id <> :r2 AND r.statut = 'acceptee'
        AND b.statut = 'actif' AND b.date_expiration > :m2 AND r.date_debut < :f2
        AND DATE_ADD(r.date_fin, INTERVAL 24 HOUR) > :d2
    ) OR EXISTS (
        SELECT 1 FROM indisponibilites i WHERE i.vehicule_id = :v3 AND i.date_debut < :f3
        AND ((i.date_validation_fin IS NULL AND i.date_debut <= :m3)
            OR GREATEST(i.date_fin_prevue, COALESCE(i.date_validation_fin, i.date_fin_prevue)) > :d3)
    ) AS indisponible");
    $requete->execute([
        'v1' => $reservation['vehicule_id'], 'r1' => $reservation['id'], 'f1' => $fin, 'd1' => $reservation['date_debut'],
        'v2' => $reservation['vehicule_id'], 'r2' => $reservation['id'], 'f2' => $fin, 'd2' => $reservation['date_debut'], 'm2' => $maintenant,
        'v3' => $reservation['vehicule_id'], 'f3' => $fin, 'd3' => $reservation['date_debut'], 'm3' => $maintenant,
    ]);
    return (int) $requete->fetchColumn() === 1;
}

/*
 * Cette fonction ne parle à aucun service bancaire.
 * L'appelant doit ouvrir une transaction, puis la valider ou l'annuler.
 * Ordre des verrous : véhicule, réservation, paiement/blocage.
 */
function traiterPaiementDemo(
    PDO $pdo, int $reservationId, int $clientId, int $vehiculeId, string $action,
    int $paiementId, string $maintenant
): string {
    if (!$pdo->inTransaction()) {
        throw new LogicException('Une transaction est obligatoire.');
    }
    if (!in_array($action, ['demarrer', 'reussir', 'echouer', 'abandonner'], true)) {
        throw new RuntimeException('Action invalide.');
    }
    // L'identifiant du véhicule vient de la lecture du dossier par l'appelant,
    // avant l'ouverture de la transaction. Il est revérifié sous verrou ci-dessous.
    // Ne pas ouvrir de lecture cohérente avant le verrou véhicule (MySQL REPEATABLE READ).
    $requete = $pdo->prepare('SELECT id, actif FROM vehicules WHERE id = :id FOR UPDATE');
    $requete->execute(['id' => $vehiculeId]);
    $vehicule = $requete->fetch();

    $requete = $pdo->prepare('SELECT * FROM reservations WHERE id = :id AND client_id = :client FOR UPDATE');
    $requete->execute(['id' => $reservationId, 'client' => $clientId]);
    $reservation = $requete->fetch();
    if (!$reservation || (int) $reservation['vehicule_id'] !== (int) $vehiculeId) {
        throw new RuntimeException('Le dossier a changé. Actualise la page.');
    }

    if (in_array($action, ['demarrer', 'reussir'], true)) {
        annulationExigerAbsenceDemande($pdo, $reservationId);
    }

    // Rejouer une notification de succès ne doit pas créer de nouveau paiement.
    if ($action !== 'demarrer' && $reservation['statut'] === 'confirmee') {
        $requete = $pdo->prepare("SELECT id FROM paiements WHERE id = :paiement
            AND reservation_id = :reservation AND statut = 'reussi'
            AND prestataire = 'simulateur_local' AND mode_test = 1");
        $requete->execute(['paiement' => $paiementId, 'reservation' => $reservationId]);
        if ($requete->fetchColumn() !== false) {
            return 'Cette réservation est déjà confirmée. Aucun nouveau paiement n’a été créé.';
        }
    }

    if (!$vehicule || (int) $vehicule['actif'] !== 1 || $reservation['statut'] !== 'acceptee') {
        throw new RuntimeException('Le véhicule doit être actif et le dossier accepté pour payer.');
    }
    if ($reservation['date_debut'] <= $maintenant) {
        throw new RuntimeException('Le départ prévu est déjà passé. Contacte l’agence.');
    }

    $requete = $pdo->prepare("SELECT d.type_document, d.statut FROM documents_client d
        INNER JOIN (SELECT MAX(id) dernier_id FROM documents_client
        WHERE reservation_id = :id AND type_document IN ('permis', 'identite')
        GROUP BY type_document) derniers ON derniers.dernier_id = d.id");
    $requete->execute(['id' => $reservationId]);
    $documents = $requete->fetchAll(PDO::FETCH_KEY_PAIR);
    if (($documents['permis'] ?? '') !== 'valide' || ($documents['identite'] ?? '') !== 'valide') {
        throw new RuntimeException('Les deux derniers documents doivent être validés avant paiement.');
    }
    $requete = $pdo->prepare("SELECT id FROM documents_location
        WHERE reservation_id = :id AND type_document = 'contrat' LIMIT 1");
    $requete->execute(['id' => $reservationId]);
    if ($requete->fetchColumn() === false) {
        throw new RuntimeException('L’agence doit générer le contrat avant paiement.');
    }

    if ($action === 'demarrer') {
        // Clôturer les anciennes tentatives expirées de cette réservation.
        $requete = $pdo->prepare("UPDATE paiements p INNER JOIN blocages_paiement b ON b.paiement_id = p.id
            SET p.statut = 'expire', b.statut = 'expire', b.date_cloture = :date
            WHERE p.reservation_id = :id AND p.prestataire = 'simulateur_local'
            AND p.statut = 'en_attente' AND b.statut = 'actif' AND b.date_expiration <= :maintenant");
        $requete->execute(['date' => $maintenant, 'id' => $reservationId, 'maintenant' => $maintenant]);

        if (paiementDemoIndisponible($pdo, $reservation, $maintenant)) {
            throw new RuntimeException('Le véhicule n’est plus disponible pour cette période. Aucun paiement effectué.');
        }
        $requete = $pdo->prepare("SELECT p.id FROM paiements p
            INNER JOIN blocages_paiement b ON b.paiement_id = p.id
            WHERE p.reservation_id = :id AND p.prestataire = 'simulateur_local'
            AND p.mode_test = 1 AND p.statut = 'en_attente' AND b.statut = 'actif'
            AND b.date_expiration > :maintenant LIMIT 1");
        $requete->execute(['id' => $reservationId, 'maintenant' => $maintenant]);
        if ($requete->fetchColumn() !== false) {
            return 'La tentative existante est toujours active. Le délai n’a pas été prolongé.';
        }
        $reference = 'DEMO-' . bin2hex(random_bytes(16));
        $requete = $pdo->prepare("INSERT INTO paiements (reservation_id, reference_interne,
            prestataire, montant, devise, statut, mode_test, date_creation)
            VALUES (:reservation, :reference, 'simulateur_local', :montant, 'MAD', 'en_attente', 1, :date)");
        $requete->execute(['reservation' => $reservationId, 'reference' => $reference,
            'montant' => $reservation['montant_location'], 'date' => $maintenant]);
        $paiementId = (int) $pdo->lastInsertId();
        // Horloge neutre : 15 minutes calendaires, comme le CHECK MySQL.
        $expiration = (new DateTimeImmutable($maintenant, new DateTimeZone('UTC')))
            ->modify('+15 minutes')->format('Y-m-d H:i:s');
        $requete = $pdo->prepare("INSERT INTO blocages_paiement
            (reservation_id, paiement_id, statut, date_creation, date_expiration)
            VALUES (:reservation, :paiement, 'actif', :date, :expiration)");
        $requete->execute(['reservation' => $reservationId, 'paiement' => $paiementId,
            'date' => $maintenant, 'expiration' => $expiration]);
        $message = 'Simulation démarrée. La période est bloquée pendant 15 minutes.';
        $actionHistorique = 'paiement_demo_demarre';
    } else {
        $requete = $pdo->prepare("SELECT p.*, b.id AS blocage_id, b.statut AS statut_blocage,
            b.date_expiration FROM paiements p
            INNER JOIN blocages_paiement b ON b.paiement_id = p.id AND b.reservation_id = p.reservation_id
            WHERE p.id = :paiement AND p.reservation_id = :reservation
            AND p.prestataire = 'simulateur_local' AND p.mode_test = 1 FOR UPDATE");
        $requete->execute(['paiement' => $paiementId, 'reservation' => $reservationId]);
        $paiement = $requete->fetch();
        if (!$paiement || $paiement['statut'] !== 'en_attente' || $paiement['statut_blocage'] !== 'actif') {
            throw new RuntimeException('Cette tentative est déjà terminée ou invalide.');
        }

        if ($paiement['date_expiration'] <= $maintenant) {
            $statutPaiement = 'expire';
            $statutBlocage = 'expire';
            $message = 'Les 15 minutes sont écoulées. Aucun paiement confirmé. Recommence la simulation.';
        } elseif ($action === 'reussir') {
            if ((string) $paiement['montant'] !== (string) $reservation['montant_location']
                || $paiement['devise'] !== 'MAD') {
                throw new RuntimeException('Le montant ne correspond plus à la réservation. Contacte l’agence.');
            }
            if (paiementDemoIndisponible($pdo, $reservation, $maintenant)) {
                throw new RuntimeException('La disponibilité a changé. Aucun paiement confirmé. Contacte l’agence.');
            }
            $statutPaiement = 'reussi';
            $statutBlocage = 'converti';
            $message = 'Paiement simulé réussi. La réservation est maintenant confirmée.';
            $requete = $pdo->prepare("UPDATE reservations SET statut = 'confirmee' WHERE id = :id");
            $requete->execute(['id' => $reservationId]);
        } elseif ($action === 'echouer') {
            $statutPaiement = 'echoue'; $statutBlocage = 'libere';
            $message = 'Paiement simulé refusé. Le blocage est libéré ; tu peux réessayer.';
        } else {
            $statutPaiement = 'annule'; $statutBlocage = 'libere';
            $message = 'Simulation abandonnée. Le blocage est libéré. La demande reste acceptée.';
        }
        $requete = $pdo->prepare('UPDATE paiements SET statut = :statut, date_paiement = :date WHERE id = :id');
        $requete->execute(['statut' => $statutPaiement,
            'date' => $statutPaiement === 'reussi' ? $maintenant : null, 'id' => $paiementId]);
        $requete = $pdo->prepare('UPDATE blocages_paiement SET statut = :statut, date_cloture = :date WHERE id = :id');
        $requete->execute(['statut' => $statutBlocage, 'date' => $maintenant, 'id' => $paiement['blocage_id']]);
        $actionHistorique = 'paiement_demo_' . $statutPaiement;
    }

    $requete = $pdo->prepare('INSERT INTO historique_actions
        (utilisateur_id, action, entite, entite_id, description)
        VALUES (:client, :action, :entite, :id, :description)');
    $requete->execute(['client' => $clientId, 'action' => $actionHistorique,
        'entite' => 'paiement', 'id' => $paiementId, 'description' => $message]);
    return $message;
}
