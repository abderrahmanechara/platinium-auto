<?php
declare(strict_types=1);

function annulationCentimes(string $montant): int
{
    if (preg_match('/^([0-9]{1,10})(?:\.([0-9]{1,2}))?$/D', $montant, $parties) !== 1) {
        throw new RuntimeException('Montant enregistré invalide. Contacte le propriétaire.');
    }
    return (int) $parties[1] * 100 + (int) str_pad($parties[2] ?? '', 2, '0');
}

function annulationDecimal(int $centimes): string
{
    return intdiv($centimes, 100) . '.' . str_pad((string) ($centimes % 100), 2, '0', STR_PAD_LEFT);
}

function annulationCalculer(array $reservation, string $dateDemande, int $paye): array
{
    $zone = new DateTimeZone('Africa/Casablanca');
    $debut = new DateTimeImmutable($reservation['date_debut'], $zone);
    $demande = new DateTimeImmutable($dateDemande, $zone);
    $frais = $debut->getTimestamp() - $demande->getTimestamp() >= 86400
        ? 0 : min($paye, annulationCentimes((string) $reservation['prix_24h_applique']));
    return ['frais' => $frais, 'remboursement' => $paye - $frais];
}

function annulationExigerAbsenceDemande(PDO $pdo, int $reservationId): void
{
    $requete = $pdo->prepare("SELECT id FROM demandes_annulation
        WHERE reservation_id = :id AND statut = 'en_attente' LIMIT 1 FOR UPDATE");
    $requete->execute(['id' => $reservationId]);
    if ($requete->fetchColumn() !== false) {
        throw new RuntimeException('Une demande d’annulation est en attente. L’agence doit la traiter avant le paiement ou le départ.');
    }
}

/** Ordre partagé avec le paiement et le départ : véhicule, réservation, demande. */
function annulationVerrouiller(PDO $pdo, int $reservationId, int $vehiculeId): array
{
    if (!$pdo->inTransaction()) { throw new LogicException('Transaction obligatoire.'); }
    $requete = $pdo->prepare('SELECT id FROM vehicules WHERE id = :id FOR UPDATE');
    $requete->execute(['id' => $vehiculeId]);
    if ($requete->fetchColumn() === false) { throw new RuntimeException('Véhicule introuvable.'); }
    $requete = $pdo->prepare('SELECT * FROM reservations WHERE id = :id FOR UPDATE');
    $requete->execute(['id' => $reservationId]);
    $reservation = $requete->fetch(PDO::FETCH_ASSOC);
    if (!$reservation || (int) $reservation['vehicule_id'] !== $vehiculeId) {
        throw new RuntimeException('Le dossier a changé. Actualise la page.');
    }
    return $reservation;
}

function annulationHistoriser(PDO $pdo, int $acteur, int $id, string $action, string $texte): void
{
    $requete = $pdo->prepare("INSERT INTO historique_actions
        (utilisateur_id, action, entite, entite_id, description)
        VALUES (:acteur, :action, 'reservation', :id, :texte)");
    $requete->execute(['acteur'=>$acteur, 'action'=>$action, 'id'=>$id, 'texte'=>$texte]);
}

function demanderAnnulation(PDO $pdo, int $id, int $vehiculeId, int $client, string $motif, string $maintenant): string
{
    if (trim($motif) === '' || strlen($motif) > 4000 || preg_match('/^.{1,1000}$/usD', $motif) !== 1) {
        throw new RuntimeException('Indique un motif de 1 à 1 000 caractères maximum.');
    }
    $r = annulationVerrouiller($pdo, $id, $vehiculeId);
    if ((int) $r['client_id'] !== $client) { throw new RuntimeException('Dossier introuvable.'); }
    if (!in_array($r['statut'], ['en_attente', 'acceptee', 'confirmee'], true)) {
        throw new RuntimeException('L’annulation est possible uniquement avant la remise du véhicule, pour un dossier non clôturé.');
    }
    // Le verrou réservation empêche deux demandes simultanées pour ce dossier.
    $requete = $pdo->prepare("SELECT id FROM demandes_annulation
        WHERE reservation_id = :id AND statut = 'en_attente' LIMIT 1 FOR UPDATE");
    $requete->execute(['id'=>$id]);
    if ($requete->fetchColumn() !== false) { return 'Ta demande est déjà en attente. Aucun doublon créé.'; }
    $requete = $pdo->prepare("INSERT INTO demandes_annulation
        (reservation_id, demande_par, motif_demande, statut, date_demande)
        VALUES (:id, :client, :motif, 'en_attente', :date)");
    $requete->execute(['id'=>$id, 'client'=>$client, 'motif'=>trim($motif), 'date'=>$maintenant]);
    annulationHistoriser($pdo, $client, $id, 'annulation_demandee', 'Demande d’annulation transmise à l’agence.');
    return 'Demande transmise. La réservation reste à son statut actuel jusqu’à la décision de l’agence.';
}

function traiterAnnulation(PDO $pdo, int $id, int $vehiculeId, int $demandeId, int $employe,
    string $action, string $commentaire, string $maintenant, bool $simulationAutorisee): string
{
    if (!in_array($action, ['accepter', 'refuser'], true) || strlen($commentaire) > 4000
        || preg_match('/^.{0,1000}$/usD', $commentaire) !== 1 || ($action === 'refuser' && trim($commentaire) === '')) {
        throw new RuntimeException('Décision invalide. Un motif est obligatoire pour refuser.');
    }
    $r = annulationVerrouiller($pdo, $id, $vehiculeId);
    $requete = $pdo->prepare('SELECT * FROM demandes_annulation WHERE id = :demande AND reservation_id = :id FOR UPDATE');
    $requete->execute(['demande'=>$demandeId, 'id'=>$id]);
    $demande = $requete->fetch(PDO::FETCH_ASSOC);
    if (!$demande) { throw new RuntimeException('Demande introuvable.'); }
    if ($demande['statut'] !== 'en_attente') { return 'Cette demande a déjà été traitée. Aucun nouveau remboursement créé.'; }
    if ($maintenant < $demande['date_demande']) { throw new RuntimeException('L’horloge du serveur est incohérente.'); }
    $frais = null; $remboursement = null;
    if ($action === 'accepter') {
        if (!in_array($r['statut'], ['en_attente', 'acceptee', 'confirmee'], true)) {
            throw new RuntimeException('Ce dossier ne peut plus être annulé. Refuse la demande et indique le motif.');
        }
        $requete = $pdo->prepare("SELECT id FROM etats_lieux WHERE reservation_id = :id AND type_etat = 'depart' LIMIT 1");
        $requete->execute(['id'=>$id]);
        if ($requete->fetchColumn() !== false) { throw new RuntimeException('Le véhicule a déjà été remis. Une annulation avec remboursement est interdite.'); }
        $requete = $pdo->prepare('SELECT * FROM paiements WHERE reservation_id = :id ORDER BY id FOR UPDATE');
        $requete->execute(['id'=>$id]); $paiements = $requete->fetchAll(PDO::FETCH_ASSOC);
        $reussis = array_values(array_filter($paiements, static fn(array $p): bool => $p['statut'] === 'reussi'));
        if (count($reussis) > 1 || ($r['statut'] === 'confirmee' && count($reussis) !== 1)) {
            throw new RuntimeException('Les paiements de ce dossier nécessitent une vérification manuelle.');
        }
        foreach ($paiements as $p) {
            if (in_array($p['statut'], ['en_attente', 'reussi'], true)
                && ($p['prestataire'] !== 'simulateur_local' || (int) $p['mode_test'] !== 1)) {
                throw new RuntimeException('Ce module traite uniquement les paiements du simulateur local.');
            }
        }
        $paye = 0; $paiement = $reussis[0] ?? null;
        if ($paiement !== null) {
            if (!$simulationAutorisee || $paiement['devise'] !== 'MAD'
                || annulationCentimes((string) $paiement['montant']) !== annulationCentimes((string) $r['montant_location'])) {
                throw new RuntimeException('Remboursement impossible : vérifier le mode local, la devise et le montant payé.');
            }
            $paye = annulationCentimes((string) $paiement['montant']);
            $requete = $pdo->prepare('SELECT id FROM remboursements WHERE paiement_id = :id FOR UPDATE');
            $requete->execute(['id'=>$paiement['id']]);
            if ($requete->fetchColumn() !== false) { throw new RuntimeException('Un remboursement existe déjà pour ce paiement. Vérification manuelle nécessaire.'); }
        }
        $calcul = annulationCalculer($r, $demande['date_demande'], $paye);
        $frais = annulationDecimal($calcul['frais']);
        $remboursement = annulationDecimal($calcul['remboursement']);
        if ($calcul['remboursement'] > 0) {
            $reference = 'SIM-REM-ANN-' . $demandeId;
            $requete = $pdo->prepare("INSERT INTO remboursements (paiement_id, demande_annulation_id,
                demande_par, reference_interne, reference_prestataire, montant, statut, date_remboursement)
                VALUES (:paiement, :demande, :employe, :reference, :prestataire, :montant, 'reussi', :date)");
            $requete->execute(['paiement'=>$paiement['id'], 'demande'=>$demandeId, 'employe'=>$employe,
                'reference'=>$reference, 'prestataire'=>$reference, 'montant'=>$remboursement, 'date'=>$maintenant]);
        }
        // Annuler les tentatives non payées sans altérer la trace du paiement réussi.
        $requete = $pdo->prepare("UPDATE paiements SET statut = 'annule' WHERE reservation_id = :id
            AND statut = 'en_attente' AND prestataire = 'simulateur_local' AND mode_test = 1");
        $requete->execute(['id'=>$id]);
        $requete = $pdo->prepare("UPDATE blocages_paiement SET statut = 'libere', date_cloture = :date
            WHERE reservation_id = :id AND statut = 'actif'");
        $requete->execute(['id'=>$id, 'date'=>$maintenant]);
        $requete = $pdo->prepare("UPDATE reservations SET statut = 'annulee' WHERE id = :id");
        $requete->execute(['id'=>$id]);
    }
    $requete = $pdo->prepare('UPDATE demandes_annulation SET statut = :statut, traite_par = :employe,
        date_traitement = :date, commentaire_traitement = :commentaire, frais_annulation = :frais,
        montant_a_rembourser = :montant WHERE id = :id');
    $requete->execute(['statut'=>$action === 'accepter' ? 'acceptee' : 'refusee', 'employe'=>$employe,
        'date'=>$maintenant, 'commentaire'=>trim($commentaire), 'frais'=>$frais, 'montant'=>$remboursement, 'id'=>$demandeId]);
    $texte = $action === 'accepter'
        ? 'Annulation acceptée. Frais : ' . $frais . ' DH. Remboursement simulé : ' . $remboursement . ' DH.'
        : 'Demande d’annulation refusée. La réservation est conservée.';
    annulationHistoriser($pdo, $employe, $id, 'annulation_' . $action, $texte);
    return $texte;
}
