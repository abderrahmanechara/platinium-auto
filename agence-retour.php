<?php

declare(strict_types=1);
require __DIR__ . '/app/espace-agence.php';
require __DIR__ . '/app/retours.php';
$id = identifiant($_GET, 'id');
if (!$id) { http_response_code(400); exit('Identifiant invalide.'); }
$estPost = $_SERVER['REQUEST_METHOD'] === 'POST';
if (!$estPost && $_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405); header('Allow: GET, POST'); exit('Méthode non autorisée.');
}
$maintenant = new DateTimeImmutable('now', new DateTimeZone('Africa/Casablanca'));
$erreurs = [];
$calcul = null;
$succes = $_SESSION['retour_enregistre'] ?? null;
unset($_SESSION['retour_enregistre']);
if (!isset($_SESSION['csrf_retour'])) { $_SESSION['csrf_retour'] = bin2hex(random_bytes(32)); }

try {
    $requete = $pdo->prepare('SELECT r.*, v.marque, v.modele, v.kilometrage AS kilometrage_vehicule,
        u.prenom, u.nom FROM reservations r INNER JOIN vehicules v ON v.id = r.vehicule_id
        INNER JOIN utilisateurs u ON u.id = r.client_id WHERE r.id = :id');
    $requete->execute(['id' => $id]);
    $reservation = $requete->fetch();
    if (!$reservation) { http_response_code(404); exit('Dossier introuvable.'); }
    $requete = $pdo->prepare("SELECT * FROM etats_lieux WHERE reservation_id = :id AND type_etat = 'depart'");
    $requete->execute(['id' => $id]); $depart = $requete->fetch();
    $requete = $pdo->prepare("SELECT * FROM etats_lieux WHERE reservation_id = :id AND type_etat = 'retour'");
    $requete->execute(['id' => $id]); $retour = $requete->fetch();
    $saisie = $estPost ? $_POST : [
        'date_constat' => $maintenant->format('Y-m-d\TH:i'),
        'kilometrage' => (string) $reservation['kilometrage_vehicule'],
        'carburant' => $depart ? (string) $depart['carburant_pourcentage'] : '100',
        'litres_manquants' => '0', 'prix_litre' => '0', 'observations' => '',
    ];

    if ($estPost) {
        $jeton = $_POST['csrf'] ?? '';
        $etape = $_POST['etape'] ?? '';
        if (!is_string($jeton) || !hash_equals($_SESSION['csrf_retour'], $jeton)
            || !is_string($etape) || !in_array($etape, ['calculer', 'enregistrer'], true)) {
            $erreurs[] = 'Formulaire invalide. Actualise la page.';
        } elseif (!$depart || $retour || $reservation['statut'] !== 'en_cours') {
            $erreurs[] = 'Le retour nécessite une location en cours avec départ enregistré, sans retour existant.';
        } else {
            try {
                $calcul = calculerRetour($reservation, $depart,
                    ['kilometrage' => $reservation['kilometrage_vehicule']], $saisie,
                    $maintenant->format('Y-m-d H:i:s'));
                if ($etape === 'calculer') {
                    $_SESSION['apercu_retour'][$id] = empreinteRetour($calcul);
                } else {
                    if (!isset($_SESSION['apercu_retour'][$id])
                        || !hash_equals($_SESSION['apercu_retour'][$id], empreinteRetour($calcul))) {
                        throw new RuntimeException('Les informations ont changé. Clique sur « Calculer et vérifier » avant de confirmer.');
                    }
                    $pdo->beginTransaction();
                    // Même ordre de verrouillage que pour le paiement et le départ.
                    $requete = $pdo->prepare('SELECT id, kilometrage FROM vehicules WHERE id = :id FOR UPDATE');
                    $requete->execute(['id' => $reservation['vehicule_id']]); $vehicule = $requete->fetch();
                    $requete = $pdo->prepare('SELECT * FROM reservations WHERE id = :id FOR UPDATE');
                    $requete->execute(['id' => $id]); $dossier = $requete->fetch();
                    if (!$vehicule || !$dossier || $dossier['statut'] !== 'en_cours'
                        || (int) $dossier['vehicule_id'] !== (int) $vehicule['id']) {
                        throw new RuntimeException('Le dossier a changé ou le retour est déjà traité.');
                    }
                    $requete = $pdo->prepare("SELECT * FROM etats_lieux WHERE reservation_id = :id AND type_etat = 'depart' FOR UPDATE");
                    $requete->execute(['id' => $id]); $departVerrouille = $requete->fetch();
                    if (!$departVerrouille) { throw new RuntimeException('État de départ introuvable.'); }
                    $calcul = calculerRetour($dossier, $departVerrouille, $vehicule, $saisie,
                        $maintenant->format('Y-m-d H:i:s'));
                    if (!hash_equals($_SESSION['apercu_retour'][$id], empreinteRetour($calcul))) {
                        throw new RuntimeException('Les données ont changé depuis l’aperçu. Recalcule les frais.');
                    }
                    $requete = $pdo->prepare("INSERT INTO etats_lieux
                        (reservation_id, realise_par, type_etat, date_constat, kilometrage, carburant_pourcentage, observations)
                        VALUES (:reservation, :employe, 'retour', :date, :km, :carburant, :observations)");
                    $requete->execute(['reservation' => $id, 'employe' => $utilisateur['id'], 'date' => $calcul['date'],
                        'km' => $calcul['km'], 'carburant' => $calcul['carburant'], 'observations' => $calcul['observations'] ?: null]);
                    $requete = $pdo->prepare('INSERT INTO frais_retour
                        (reservation_id, calcule_par, heures_retard_facturees, tarif_journalier_applique,
                         taux_retard_pourcentage, litres_manquants, prix_litre_applique, frais_remise_niveau, observations)
                        VALUES (:reservation, :employe, :heures, :tarif, 10, :litres, :prix, :fixes, :observations)');
                    $requete->execute(['reservation' => $id, 'employe' => $utilisateur['id'],
                        'heures' => $calcul['heures_retard'], 'tarif' => $dossier['prix_24h_applique'],
                        'litres' => retourNombreDecimal($calcul['litres_centi']),
                        'prix' => retourNombreDecimal($calcul['prix_litre_centimes']),
                        'fixes' => retourNombreDecimal($calcul['frais_fixes_centimes']),
                        'observations' => $calcul['observations'] ?: null]);
                    $requete = $pdo->prepare("UPDATE reservations SET statut = 'terminee' WHERE id = :id");
                    $requete->execute(['id' => $id]);
                    $requete = $pdo->prepare('UPDATE vehicules SET kilometrage = :km WHERE id = :id');
                    $requete->execute(['km' => $calcul['km'], 'id' => $vehicule['id']]);
                    $requete = $pdo->prepare("INSERT INTO indisponibilites
                        (vehicule_id, reservation_id, cree_par, motif, date_debut, date_fin_prevue, description)
                        VALUES (:vehicule, :reservation, :employe, 'nettoyage_revision', :debut, :fin,
                            'Nettoyage et révision après retour. Validation manuelle nécessaire.')");
                    $requete->execute(['vehicule' => $vehicule['id'], 'reservation' => $id,
                        'employe' => $utilisateur['id'], 'debut' => $calcul['date'], 'fin' => $calcul['fin_nettoyage']]);
                    $requete = $pdo->prepare("INSERT INTO historique_actions
                        (utilisateur_id, action, entite, entite_id, description)
                        VALUES (:employe, 'retour_enregistre', 'reservation', :id,
                            'Retour enregistré, location terminée, nettoyage/révision bloqué pour 24 h minimum.')");
                    $requete->execute(['employe' => $utilisateur['id'], 'id' => $id]);
                    $pdo->commit();
                    unset($_SESSION['apercu_retour'][$id]);
                    $_SESSION['csrf_retour'] = bin2hex(random_bytes(32));
                    $_SESSION['retour_enregistre'] = $id;
                    header('Location: agence-retour.php?id=' . $id); exit;
                }
            } catch (Throwable $erreur) {
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                if ($erreur instanceof RuntimeException && !($erreur instanceof PDOException)) {
                    $erreurs[] = $erreur->getMessage();
                } else {
                    http_response_code(503); $erreurs[] = 'Enregistrement temporairement indisponible.';
                }
            }
        }
    }

    $frais = null; $nettoyage = null; $conflits = [];
    if ($retour) {
        $requete = $pdo->prepare('SELECT * FROM frais_retour WHERE reservation_id = :id');
        $requete->execute(['id' => $id]); $frais = $requete->fetch();
        $requete = $pdo->prepare("SELECT * FROM indisponibilites WHERE reservation_id = :id
            AND motif = 'nettoyage_revision' ORDER BY id DESC LIMIT 1");
        $requete->execute(['id' => $id]); $nettoyage = $requete->fetch();
        if ($nettoyage) {
            $requete = $pdo->prepare("SELECT id FROM reservations WHERE vehicule_id = :vehicule AND id <> :id
                AND statut IN ('confirmee', 'en_cours') AND date_debut < :fin AND date_fin > :debut");
            $requete->execute(['vehicule' => $reservation['vehicule_id'], 'id' => $id,
                'fin' => $nettoyage['date_fin_prevue'], 'debut' => $nettoyage['date_debut']]);
            $conflits = $requete->fetchAll(PDO::FETCH_COLUMN);
        }
        if ($frais) {
            $retard = intdiv((int) $frais['heures_retard_facturees']
                * retourDecimal($frais['tarif_journalier_applique'], 'Tarif', 8) * 10 + 50, 100);
            $carburantFrais = intdiv(retourDecimal($frais['litres_manquants'], 'Litres')
                * retourDecimal($frais['prix_litre_applique'], 'Prix') + 50, 100)
                + retourDecimal($frais['frais_remise_niveau'], 'Frais fixes');
        }
    }
} catch (PDOException $erreur) {
    http_response_code(503); exit('Chargement du retour temporairement indisponible.');
}

$valeur = static function (string $nom) use ($saisie): string {
    $v = $saisie[$nom] ?? ''; return is_string($v) ? $v : '';
};
ouvrirPageAgence('Retour du dossier n° ' . $id);
if ($reservation['statut'] === 'terminee') {
    echo '<p><a class="bouton-or" href="recapitulatif.php?id=' . $id . '">Récapitulatif final et PDF</a></p>';
}

?>
<?php if ($succes === $id): ?><div class="alert alert-success" role="status">Retour enregistré. La location est terminée.</div><?php endif; ?>
<?php if ($erreurs !== []): ?><div class="alert alert-danger" role="alert"><ul class="mb-0">
<?php foreach ($erreurs as $message): ?><li><?= e($message) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<section class="bloc mb-4"><h2 class="h4"><?= e($reservation['marque'] . ' ' . $reservation['modele']) ?></h2>
    <p>Client : <?= e($reservation['prenom'] . ' ' . $reservation['nom']) ?></p>
    <p class="mb-1">Retour contractuel : <?= e((new DateTimeImmutable($reservation['date_fin']))->format('d/m/Y à H:i')) ?></p>
    <?php if ($depart): ?><p class="mb-0">Départ : <?= (int) $depart['kilometrage'] ?> km — carburant <?= (int) $depart['carburant_pourcentage'] ?> %</p><?php endif; ?>
</section>
<?php if ($retour): ?>
    <section class="bloc"><h2 class="h4">État de retour enregistré</h2>
        <p>Retour réel : <?= e((new DateTimeImmutable($retour['date_constat']))->format('d/m/Y à H:i')) ?></p>
        <p>Compteur : <?= (int) $retour['kilometrage'] ?> km — carburant <?= (int) $retour['carburant_pourcentage'] ?> %</p>
        <p>Observations : <?= nl2br(e($retour['observations'] ?? 'Aucune.')) ?></p>
        <?php if ($frais): ?><hr><p>Retard : <?= (int) $frais['heures_retard_facturees'] ?> h facturée(s) — <?= retourMontant($retard) ?></p>
            <p>Carburant, frais fixes compris : <?= retourMontant($carburantFrais) ?></p>
            <p><strong>Total des suppléments : <?= retourMontant($retard + $carburantFrais) ?></strong></p>
            <p class="small text-secondary">Le règlement simulé des suppléments est suivi dans le récapitulatif final.</p>
        <?php endif; ?>
        <?php if ($nettoyage): ?><p>Nettoyage et révision jusqu’au plus tôt le
            <?= e((new DateTimeImmutable($nettoyage['date_fin_prevue']))->format('d/m/Y à H:i')) ?>.
            <?= $nettoyage['date_validation_fin'] === null ? 'La validation manuelle reste nécessaire.' : 'Contrôle validé par l’agence.' ?></p><?php endif; ?>
    </section>
    <?php if ($conflits !== []): ?><div class="alert alert-warning mt-4" role="alert">
        Le retour et son délai de nettoyage affectent les dossiers confirmés n° <?= e(implode(', ', $conflits)) ?>.
        L’agence doit les traiter ; leur statut n’a pas été modifié automatiquement.</div><?php endif; ?>
<?php elseif (!$depart || $reservation['statut'] !== 'en_cours'): ?>
    <div class="alert alert-info">Le véhicule doit être en location avec un départ enregistré.</div>
<?php else: ?>
    <section class="bloc"><h2 class="h4">Constat de retour et calcul des frais</h2>
        <form action="agence-retour.php?id=<?= $id ?>" method="post">
            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf_retour']) ?>">
            <div class="row g-3">
                <div class="col-12 col-md-6"><label for="date" class="form-label">Date et heure réelles du retour</label>
                    <input type="datetime-local" id="date" name="date_constat" class="form-control" step="60"
                        max="<?= e($maintenant->format('Y-m-d\TH:i')) ?>" value="<?= e($valeur('date_constat')) ?>" required></div>
                <div class="col-12 col-md-3"><label for="km" class="form-label">Kilométrage au retour</label>
                    <input type="number" id="km" name="kilometrage" class="form-control" min="0" max="4294967295" step="1"
                        value="<?= e($valeur('kilometrage')) ?>" required></div>
                <div class="col-12 col-md-3"><label for="carburant" class="form-label">Carburant (%)</label>
                    <input type="number" id="carburant" name="carburant" class="form-control" min="0" max="100" step="1"
                        value="<?= e($valeur('carburant')) ?>" required></div>
                <div class="col-12 col-md-6"><label for="litres" class="form-label">Litres manquants retenus par l’agence</label>
                    <input type="number" id="litres" name="litres_manquants" class="form-control" min="0" max="999999.99" step="0.01"
                        value="<?= e($valeur('litres_manquants')) ?>" required></div>
                <div class="col-12 col-md-6"><label for="prix" class="form-label">Prix du litre appliqué (DH)</label>
                    <input type="number" id="prix" name="prix_litre" class="form-control" min="0" max="999999.99" step="0.01"
                        value="<?= e($valeur('prix_litre')) ?>" required></div>
                <div class="col-12"><label for="observations" class="form-label">État du véhicule et observations</label>
                    <textarea id="observations" name="observations" rows="3" maxlength="2000" class="form-control"><?= e($valeur('observations')) ?></textarea></div>
            </div>
            <p class="small text-secondary mt-3">Retard : 10 % du tarif journalier par heure commencée.
                Carburant manquant : litres × prix du litre + 100 DH. Aucun supplément kilométrique.
                Les litres sont évalués séparément, jamais calculés automatiquement depuis la jauge.</p>
            <p class="small text-secondary">Un retour anticipé ne réduit pas le montant de location.
                Un retour réel hors horaires peut être constaté avec une explication obligatoire dans les observations.</p>
            <button type="submit" name="etape" value="calculer" class="bouton-or">Calculer et vérifier</button>
            <?php if ($calcul !== null && $erreurs === []): ?>
                <div class="bg-light border rounded p-3 mt-4">
                    <h3 class="h5">Aperçu avant clôture</h3>
                    <p>Retard : <?= $calcul['heures_retard'] ?> h facturée(s) — <?= retourMontant($calcul['frais_retard_centimes']) ?></p>
                    <p>Carburant, frais fixes compris : <?= retourMontant($calcul['frais_carburant_centimes']) ?></p>
                    <p><strong>Total des suppléments : <?= retourMontant($calcul['total_centimes']) ?></strong></p>
                    <p>Nettoyage/révision : 24 h minimum après le retour réel, puis validation manuelle.</p>
                    <button type="submit" name="etape" value="enregistrer" class="bouton-or">Confirmer le retour et clôturer la location</button>
                </div>
            <?php endif; ?>
        </form>
    </section>
<?php endif; ?>
<p class="mt-4"><a class="text-dark" href="agence-dossier.php?id=<?= $id ?>">Retour au dossier</a></p>
<?php fermerPage(); ?>
