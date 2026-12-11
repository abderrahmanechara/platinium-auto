<?php

declare(strict_types=1);

require __DIR__ . '/app/espace-agence.php';
require_once __DIR__ . '/app/annulations.php';

$id = identifiant($_GET, 'id');
if (!$id) {
    http_response_code(400);
    exit('Identifiant de réservation invalide.');
}

$estPost = $_SERVER['REQUEST_METHOD'] === 'POST';
if (!$estPost && $_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    header('Allow: GET, POST');
    exit('Méthode non autorisée.');
}

$maintenant = new DateTimeImmutable('now', new DateTimeZone('Africa/Casablanca'));
$dateSaisie = $maintenant->format('Y-m-d\TH:i');
$kilometrage = '';
$carburant = '100';
$observations = '';
$erreurs = [];
$succes = $_SESSION['depart_enregistre'] ?? null;
unset($_SESSION['depart_enregistre']);

if (!isset($_SESSION['csrf_depart'])) {
    $_SESSION['csrf_depart'] = bin2hex(random_bytes(32));
}

try {
    $requete = $pdo->prepare('SELECT r.*, v.marque, v.modele, v.kilometrage AS kilometrage_vehicule,
        u.prenom, u.nom FROM reservations r
        INNER JOIN vehicules v ON v.id = r.vehicule_id
        INNER JOIN utilisateurs u ON u.id = r.client_id WHERE r.id = :id');
    $requete->execute(['id' => $id]);
    $reservation = $requete->fetch();
    if (!$reservation) {
        http_response_code(404);
        exit('Dossier introuvable.');
    }
    $kilometrage = (string) $reservation['kilometrage_vehicule'];

    if ($estPost) {
        $lire = static function (string $nom): string {
            $valeur = $_POST[$nom] ?? '';
            return is_string($valeur) ? trim($valeur) : '';
        };
        $dateSaisie = $lire('date_constat');
        $kilometrage = $lire('kilometrage');
        $carburant = $lire('carburant');
        $observations = $lire('observations');
        if (!hash_equals($_SESSION['csrf_depart'], $lire('csrf'))) {
            $erreurs[] = 'Formulaire expiré. Actualise la page.';
        }
        // Horloge neutre pour comparer les heures calendaires locales de la base.
        $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $dateSaisie, new DateTimeZone('UTC'));
        if ($date === false || $date->format('Y-m-d\TH:i') !== $dateSaisie) {
            $erreurs[] = 'La date et l’heure du départ réel sont invalides.';
        } else {
            $dateSql = $date->format('Y-m-d H:i:s');
            if ($dateSql > $maintenant->format('Y-m-d H:i:s')) {
                $erreurs[] = 'Le départ réel ne peut pas être dans le futur.';
            }
            if ($date->format('H:i') < '09:00' || $date->format('H:i') > '18:00') {
                $erreurs[] = 'La remise du véhicule doit avoir lieu entre 9 h et 18 h.';
            }
        }
        $kmValide = filter_var($kilometrage, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 0, 'max_range' => 4294967295],
        ]);
        $carburantValide = filter_var($carburant, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 0, 'max_range' => 100],
        ]);
        if ($kmValide === false) {
            $erreurs[] = 'Le kilométrage doit être un entier positif ou nul.';
        }
        if ($carburantValide === false) {
            $erreurs[] = 'Le carburant doit être un pourcentage entier entre 0 et 100.';
        }
        if (strlen($observations) > 8000) {
            $erreurs[] = 'Les observations sont trop longues.';
        }

        if ($erreurs === []) {
            try {
                $pdo->beginTransaction();
                // Toujours verrouiller le véhicule avant la réservation,
                // comme pour la confirmation du paiement.
                $requete = $pdo->prepare('SELECT id, actif, kilometrage FROM vehicules WHERE id = :id FOR UPDATE');
                $requete->execute(['id' => $reservation['vehicule_id']]);
                $vehicule = $requete->fetch();
                $requete = $pdo->prepare('SELECT * FROM reservations WHERE id = :id FOR UPDATE');
                $requete->execute(['id' => $id]);
                $dossier = $requete->fetch();
                if (!$vehicule || !$dossier || (int) $dossier['vehicule_id'] !== (int) $vehicule['id']) {
                    throw new RuntimeException('Le dossier a changé. Actualise la page.');
                }
                annulationExigerAbsenceDemande($pdo, $id);
                if ($dossier['statut'] !== 'confirmee' || (int) $vehicule['actif'] !== 1) {
                    throw new RuntimeException('Le véhicule doit être actif et la réservation confirmée avant le départ.');
                }
                if ($dateSql < $dossier['date_debut'] || $dateSql >= $dossier['date_fin']) {
                    throw new RuntimeException('Le départ réel doit se situer dans la période contractuelle prévue.');
                }
                if ($kmValide < (int) $vehicule['kilometrage']) {
                    throw new RuntimeException('Le compteur ne peut pas être inférieur au kilométrage enregistré pour le véhicule.');
                }

                $requete = $pdo->prepare("SELECT id FROM paiements WHERE reservation_id = :id
                    AND statut = 'reussi' AND devise = 'MAD' AND montant = :montant LIMIT 1");
                $requete->execute(['id' => $id, 'montant' => $dossier['montant_location']]);
                if ($requete->fetchColumn() === false) {
                    throw new RuntimeException('Aucun paiement réussi correspondant au montant de location n’est enregistré.');
                }
                $requete = $pdo->prepare("SELECT d.type_document, d.statut FROM documents_client d
                    INNER JOIN (SELECT MAX(id) dernier_id FROM documents_client
                    WHERE reservation_id = :id AND type_document IN ('permis', 'identite')
                    GROUP BY type_document) derniers ON derniers.dernier_id = d.id");
                $requete->execute(['id' => $id]);
                $documents = $requete->fetchAll(PDO::FETCH_KEY_PAIR);
                if (($documents['permis'] ?? '') !== 'valide' || ($documents['identite'] ?? '') !== 'valide') {
                    throw new RuntimeException('Les deux derniers documents doivent être validés.');
                }

                $finBlocage = (new DateTimeImmutable($dossier['date_fin'], new DateTimeZone('UTC')))
                    ->modify('+1 day')->format('Y-m-d H:i:s');
                $requete = $pdo->prepare("SELECT EXISTS (
                    SELECT 1 FROM reservations r WHERE r.vehicule_id = :v1 AND r.id <> :id
                    AND r.statut IN ('confirmee', 'en_cours') AND r.date_debut < :fin1
                    AND (r.statut = 'en_cours' OR DATE_ADD(r.date_fin, INTERVAL 24 HOUR) > :debut1)
                ) OR EXISTS (
                    SELECT 1 FROM indisponibilites i WHERE i.vehicule_id = :v2 AND i.date_debut < :fin2
                    AND ((i.date_validation_fin IS NULL AND i.date_debut <= :maintenant)
                        OR GREATEST(i.date_fin_prevue, COALESCE(i.date_validation_fin, i.date_fin_prevue)) > :debut2)
                ) AS conflit");
                $requete->execute(['v1' => $vehicule['id'], 'id' => $id, 'fin1' => $finBlocage,
                    'debut1' => $dateSql, 'v2' => $vehicule['id'], 'fin2' => $finBlocage,
                    'maintenant' => $maintenant->format('Y-m-d H:i:s'), 'debut2' => $dateSql]);
                if ((int) $requete->fetchColumn() === 1) {
                    throw new RuntimeException('Un conflit de réservation ou une immobilisation empêche le départ.');
                }

                $requete = $pdo->prepare("INSERT INTO etats_lieux
                    (reservation_id, realise_par, type_etat, date_constat, kilometrage, carburant_pourcentage, observations)
                    VALUES (:reservation, :employe, 'depart', :date, :km, :carburant, :observations)");
                $requete->execute(['reservation' => $id, 'employe' => $utilisateur['id'],
                    'date' => $dateSql, 'km' => $kmValide, 'carburant' => $carburantValide,
                    'observations' => $observations !== '' ? $observations : null]);
                $requete = $pdo->prepare("UPDATE reservations SET statut = 'en_cours' WHERE id = :id");
                $requete->execute(['id' => $id]);
                $requete = $pdo->prepare('UPDATE vehicules SET kilometrage = :km WHERE id = :id');
                $requete->execute(['km' => $kmValide, 'id' => $vehicule['id']]);
                $requete = $pdo->prepare("INSERT INTO historique_actions
                    (utilisateur_id, action, entite, entite_id, description)
                    VALUES (:employe, 'depart_enregistre', 'reservation', :id, 'État de départ enregistré ; location en cours.')");
                $requete->execute(['employe' => $utilisateur['id'], 'id' => $id]);
                $pdo->commit();
                $_SESSION['depart_enregistre'] = $id;
                $_SESSION['csrf_depart'] = bin2hex(random_bytes(32));
                header('Location: agence-depart.php?id=' . $id);
                exit;
            } catch (Throwable $erreur) {
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                if ($erreur instanceof PDOException && (int) ($erreur->errorInfo[1] ?? 0) === 1062) {
                    $erreurs[] = 'Un état de départ existe déjà pour cette réservation.';
                } elseif ($erreur instanceof RuntimeException && !($erreur instanceof PDOException)) {
                    $erreurs[] = $erreur->getMessage();
                } else {
                    http_response_code(503);
                    $erreurs[] = 'Enregistrement temporairement indisponible.';
                }
            }
        }
    }

    $requete = $pdo->prepare("SELECT e.*, u.prenom, u.nom FROM etats_lieux e
        INNER JOIN utilisateurs u ON u.id = e.realise_par
        WHERE e.reservation_id = :id AND e.type_etat = 'depart'");
    $requete->execute(['id' => $id]);
    $depart = $requete->fetch();
} catch (PDOException $erreur) {
    http_response_code(503);
    exit('Chargement du départ temporairement indisponible.');
}

ouvrirPageAgence('Départ du dossier n° ' . $id);
?>
<?php if ($succes === $id): ?><div class="alert alert-success" role="status">Départ enregistré. La location est en cours.</div><?php endif; ?>
<?php if ($erreurs !== []): ?><div class="alert alert-danger" role="alert"><ul class="mb-0">
<?php foreach ($erreurs as $message): ?><li><?= e($message) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<section class="bloc mb-4">
    <h2 class="h4"><?= e($reservation['marque'] . ' ' . $reservation['modele']) ?></h2>
    <p class="mb-1">Client : <?= e($reservation['prenom'] . ' ' . $reservation['nom']) ?></p>
    <p class="mb-1">Départ prévu : <?= e((new DateTimeImmutable($reservation['date_debut']))->format('d/m/Y à H:i')) ?></p>
    <p class="mb-0">Retour prévu : <?= e((new DateTimeImmutable($reservation['date_fin']))->format('d/m/Y à H:i')) ?></p>
</section>
<?php if ($depart): ?>
    <section class="bloc"><h2 class="h4">État de départ enregistré</h2>
        <p>Date réelle : <?= e((new DateTimeImmutable($depart['date_constat']))->format('d/m/Y à H:i')) ?></p>
        <p>Kilométrage : <?= (int) $depart['kilometrage'] ?> km</p>
        <p>Carburant : <?= (int) $depart['carburant_pourcentage'] ?> %</p>
        <p>Employé : <?= e($depart['prenom'] . ' ' . $depart['nom']) ?></p>
        <p class="mb-0">Observations : <?= nl2br(e($depart['observations'] ?? 'Aucune observation.')) ?></p>
    </section>
<?php elseif ($reservation['statut'] !== 'confirmee'): ?>
    <div class="alert alert-info">Le départ nécessite une réservation confirmée et payée.</div>
<?php else: ?>
    <section class="bloc"><h2 class="h4">Enregistrer la remise des clés</h2>
        <p class="text-secondary">Saisis les valeurs réellement constatées. Pour cette version, le départ doit
            avoir lieu à partir du début prévu et avant la fin de la location, entre 9 h et 18 h.</p>
        <form method="post" action="agence-depart.php?id=<?= $id ?>">
            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf_depart']) ?>">
            <div class="row g-3">
                <div class="col-12 col-md-6"><label for="date" class="form-label">Date et heure réelles de départ</label>
                    <input type="datetime-local" id="date" name="date_constat" class="form-control"
                        step="60" max="<?= e($maintenant->format('Y-m-d\TH:i')) ?>" value="<?= e($dateSaisie) ?>" required></div>
                <div class="col-12 col-md-3"><label for="km" class="form-label">Kilométrage</label>
                    <input type="number" id="km" name="kilometrage" min="0" max="4294967295" step="1"
                        class="form-control" value="<?= e($kilometrage) ?>" required></div>
                <div class="col-12 col-md-3"><label for="carburant" class="form-label">Carburant (%)</label>
                    <input type="number" id="carburant" name="carburant" min="0" max="100" step="1"
                        class="form-control" value="<?= e($carburant) ?>" required></div>
                <div class="col-12"><label for="observations" class="form-label">État du véhicule et observations</label>
                    <textarea id="observations" name="observations" class="form-control" rows="4" maxlength="2000"
                        placeholder="Exemple : intérieur propre, rayure déjà présente sur la portière droite."><?= e($observations) ?></textarea></div>
            </div>
            <p class="small text-secondary mt-3">Le constat sera conservé pour la comparaison au retour.
                Les photos seront ajoutées dans une évolution ultérieure.</p>
            <button type="submit" class="bouton-or">Confirmer le départ</button>
        </form>
    </section>
<?php endif; ?>
<p class="mt-4"><a href="agence-dossier.php?id=<?= $id ?>" class="text-dark">Retour au dossier</a></p>
<?php fermerPage(); ?>
