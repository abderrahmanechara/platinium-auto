<?php

declare(strict_types=1);

require __DIR__ . '/config/session.php';
header('Cache-Control: no-store');

if (!isset($_SESSION['utilisateur_id'])) {
    header('Location: connexion.php');
    exit;
}

function e(string $valeur): string
{
    return htmlspecialchars($valeur, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function texte(array $source, string $nom): string
{
    $valeur = $source[$nom] ?? '';
    return is_string($valeur) ? trim($valeur) : '';
}

function dateLocale(string $date, string $heure): ?DateTimeImmutable
{
    // Horloge neutre pour appliquer la durée calendaire de notre base DATETIME.
    $texte = $date . ' ' . $heure;
    $resultat = DateTimeImmutable::createFromFormat(
        '!Y-m-d H:i', $texte, new DateTimeZone('UTC')
    );
    return $resultat !== false && $resultat->format('Y-m-d H:i') === $texte
        ? $resultat : null;
}

function centimes(string $montant): int
{
    [$entier, $fraction] = array_pad(explode('.', $montant, 2), 2, '00');
    return (int) $entier * 100 + (int) str_pad($fraction, 2, '0');
}

function montantDecimal(int $montant): string
{
    return intdiv($montant, 100) . '.'
        . str_pad((string) ($montant % 100), 2, '0', STR_PAD_LEFT);
}

$estPost = $_SERVER['REQUEST_METHOD'] === 'POST';
if (!$estPost && $_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    header('Allow: GET, POST');
    exit('Méthode non autorisée.');
}

$erreurs = [];
$vehicule = null;
$totalCentimes = null;
$heuresFacturees = null;
$pdo = null;
$utilisateur = null;
$source = $estPost ? $_POST : $_GET;
$id = filter_var(texte($source, 'id'), FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1],
]);
$dateDepart = texte($source, 'date_depart');
$heureDepart = texte($source, 'heure_depart');
$dateRetour = texte($source, 'date_retour');
$heureRetour = texte($source, 'heure_retour');
$telephone = $estPost ? texte($_POST, 'telephone') : '';

// Le message de réussite provient de la session, pas de l'adresse de la page.
$confirmation = $_SESSION['reservation_creee'] ?? null;
unset($_SESSION['reservation_creee']);

try {
    $pdo = require __DIR__ . '/config/database.php';
    $requete = $pdo->prepare(
        'SELECT id, prenom, telephone, role, actif FROM utilisateurs WHERE id = :id'
    );
    $requete->execute(['id' => $_SESSION['utilisateur_id']]);
    $utilisateur = $requete->fetch();

    if (!$utilisateur || (int) $utilisateur['actif'] !== 1) {
        $_SESSION = [];
        session_destroy();
        header('Location: connexion.php');
        exit;
    }

    if ($utilisateur['role'] !== 'client') {
        http_response_code(403);
        exit('La demande de réservation est réservée aux comptes clients.');
    }

    if (!$estPost) {
        $telephone = (string) ($utilisateur['telephone'] ?? '');
    }
} catch (PDOException $erreur) {
    http_response_code(503);
    $erreurs[] = 'Service temporairement indisponible.';
}

if ($confirmation === null && $erreurs === []) {
    $debut = dateLocale($dateDepart, $heureDepart);
    $fin = dateLocale($dateRetour, $heureRetour);
    $maintenant = new DateTimeImmutable('now', new DateTimeZone('Africa/Casablanca'));

    if (!$id || $debut === null || $fin === null) {
        $erreurs[] = 'Véhicule ou période invalide. Reprends la recherche au catalogue.';
    } else {
        if ($debut->format('Y-m-d H:i:s') < $maintenant->format('Y-m-d H:i:s')) {
            $erreurs[] = 'Le départ ne peut pas être dans le passé.';
        }
        if ($heureDepart < '09:00' || $heureDepart > '18:00'
            || $heureRetour < '09:00' || $heureRetour > '18:00') {
            $erreurs[] = 'Les départs et retours doivent être entre 9 h et 18 h.';
        }
        if ($fin < $debut->modify('+1 day')) {
            $erreurs[] = 'La durée minimale est de 24 heures.';
        }
    }

    if ($estPost) {
        $jeton = texte($_POST, 'csrf');
        if (!isset($_SESSION['csrf_reservation'])
            || !hash_equals($_SESSION['csrf_reservation'], $jeton)) {
            $erreurs[] = 'Formulaire expiré ou déjà envoyé. Reprends la demande.';
        }
        if (!preg_match('/^\+?[0-9][0-9 ()\-.]{5,28}[0-9]$/D', $telephone)) {
            $erreurs[] = 'Renseigne un numéro de téléphone valide (30 caractères maximum).';
        }
    }

    if ($erreurs === []) {
        try {
            if ($estPost) {
                $pdo->beginTransaction();
            }

            // Le verrou protège la vérification et l'enregistrement lors du POST.
            // Les futurs traitements de confirmation devront suivre le même protocole.
            $requete = $pdo->prepare(
                'SELECT id, marque, modele, prix_24h, prix_12h
                 FROM vehicules WHERE id = :id AND actif = 1'
                 . ($estPost ? ' FOR UPDATE' : '')
            );
            $requete->execute(['id' => $id]);
            $vehicule = $requete->fetch();

            if (!$vehicule) {
                $erreurs[] = 'Ce véhicule n’est plus proposé à la location.';
            } else {
                $finBlocage = $fin->modify('+1 day')->format('Y-m-d H:i:s');
                $debutSql = $debut->format('Y-m-d H:i:s');
                $maintenantSql = $maintenant->format('Y-m-d H:i:s');

                $requete = $pdo->prepare("SELECT
                    EXISTS (
                        SELECT 1 FROM reservations r
                        WHERE r.vehicule_id = :v1
                        AND r.statut IN ('confirmee', 'en_cours')
                        AND r.date_debut < :f1
                        AND (r.statut = 'en_cours'
                             OR DATE_ADD(r.date_fin, INTERVAL 24 HOUR) > :d1)
                    )
                    OR EXISTS (
                        SELECT 1 FROM blocages_paiement b
                        INNER JOIN reservations r ON r.id = b.reservation_id
                        WHERE r.vehicule_id = :v2
                        AND r.statut = 'acceptee' AND b.statut = 'actif'
                        AND b.date_expiration > :m2 AND r.date_debut < :f2
                        AND DATE_ADD(r.date_fin, INTERVAL 24 HOUR) > :d2
                    )
                    OR EXISTS (
                        SELECT 1 FROM indisponibilites i
                        WHERE i.vehicule_id = :v3 AND i.date_debut < :f3
                        AND (
                            (i.date_validation_fin IS NULL AND i.date_debut <= :m3)
                            OR GREATEST(i.date_fin_prevue,
                                COALESCE(i.date_validation_fin, i.date_fin_prevue)) > :d3
                        )
                    ) AS indisponible");
                $requete->execute([
                    'v1' => $id, 'f1' => $finBlocage, 'd1' => $debutSql,
                    'v2' => $id, 'f2' => $finBlocage, 'd2' => $debutSql, 'm2' => $maintenantSql,
                    'v3' => $id, 'f3' => $finBlocage, 'd3' => $debutSql, 'm3' => $maintenantSql,
                ]);

                if ((int) $requete->fetchColumn() === 1) {
                    $erreurs[] = 'Ce véhicule n’est plus disponible pour cette période.';
                }

                $tranches = (int) ceil(($fin->getTimestamp() - $debut->getTimestamp()) / 43200);
                $heuresFacturees = $tranches * 12;
                $totalCentimes = intdiv($heuresFacturees, 24)
                    * centimes((string) $vehicule['prix_24h']);
                if ($heuresFacturees % 24 === 12) {
                    $totalCentimes += centimes((string) $vehicule['prix_12h']);
                }

                // Si le tarif a changé depuis l'affichage du formulaire,
                // présenter le nouveau montant avant de permettre l'envoi.
                if ($estPost && texte($_POST, 'montant_affiche') !== montantDecimal($totalCentimes)) {
                    $erreurs[] = 'Le montant a changé. Vérifie le nouveau prix puis renvoie la demande.';
                }

                if ($estPost && $erreurs === []) {
                    $requete = $pdo->prepare("INSERT INTO reservations (
                        client_id, vehicule_id, date_debut, date_fin, statut,
                        prix_24h_applique, prix_12h_applique,
                        duree_facturee_heures, montant_location
                    ) VALUES (
                        :client, :vehicule, :debut, :fin, 'en_attente',
                        :tarif24, :tarif12, :heures, :montant
                    )");
                    $requete->execute([
                        'client' => $utilisateur['id'], 'vehicule' => $id,
                        'debut' => $debutSql, 'fin' => $fin->format('Y-m-d H:i:s'),
                        'tarif24' => $vehicule['prix_24h'], 'tarif12' => $vehicule['prix_12h'],
                        'heures' => $heuresFacturees, 'montant' => montantDecimal($totalCentimes),
                    ]);
                    $reservationId = (int) $pdo->lastInsertId();

                    $requete = $pdo->prepare('UPDATE utilisateurs SET telephone = :telephone WHERE id = :id');
                    $requete->execute(['telephone' => $telephone, 'id' => $utilisateur['id']]);

                    $requete = $pdo->prepare("INSERT INTO historique_actions (
                        utilisateur_id, action, entite, entite_id, description
                    ) VALUES (:utilisateur, 'reservation_demandee', 'reservation', :reservation,
                        'Demande créée ; documents à compléter avant validation.')");
                    $requete->execute(['utilisateur' => $utilisateur['id'], 'reservation' => $reservationId]);

                    $pdo->commit();
                    unset($_SESSION['csrf_reservation']);
                    $_SESSION['reservation_creee'] = $reservationId;
                    header('Location: reservation.php');
                    exit;
                }
            }

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
        } catch (PDOException $erreur) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            http_response_code(503);
            $erreurs[] = 'Enregistrement temporairement indisponible. Réessaie plus tard.';
        }
    }
}

if (!isset($_SESSION['csrf_reservation'])) {
    $_SESSION['csrf_reservation'] = bin2hex(random_bytes(32));
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Demande de réservation — Platinium Auto</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css"
        rel="stylesheet"
        integrity="sha384-sRIl4kxILFvY47J16cr9ZwB07vP4J8+LH7qKQnuqkuIAvNWLzeN8tE5YBujZqJLB"
        crossorigin="anonymous">
    <style>
        body { background: #faf8f4; color: #222426; }
        h1, h2, .marque { font-family: Georgia, serif; }
        .marque { color: #222426; font-size: 1.5rem; text-decoration: none; }
        .texte-or { color: #876326; }
        .bloc { max-width: 760px; margin: 35px auto; padding: 28px;
            background: white; border: 1px solid #e8e2d8; border-radius: 10px; }
        .bouton-or { display: inline-block; padding: 12px 22px; background: #876326;
            color: white; border: 0; border-radius: 5px; text-decoration: none; }
        .bouton-or:hover { background: #65491c; color: white; }
        a:focus-visible, button:focus-visible { outline: 3px solid #b9924f; outline-offset: 4px; }
    </style>
</head>
<body>
<header class="bg-white border-bottom">
    <nav class="container d-flex flex-wrap justify-content-between gap-3 py-3" aria-label="Navigation principale">
        <a href="index.php" class="marque">PLATINIUM <span class="texte-or">AUTO</span></a>
        <a href="mon-compte.php" class="text-dark">Mon compte</a>
    </nav>
</header>
<main class="container">
    <section class="bloc" aria-labelledby="titre-demande">
        <h1 id="titre-demande" class="h2">Demande de réservation</h1>

        <?php if ($confirmation !== null): ?>
            <div class="alert alert-success" role="status">
                Demande n° <?= (int) $confirmation ?> enregistrée.
            </div>
            <p>Le dossier est en attente. Le véhicule n’est pas encore réservé.</p>
            <p>L’envoi du permis et de la pièce d’identité sera ajouté à la prochaine étape.
                Aucun paiement ne sera autorisé avant vérification de ces documents.</p>
            <a href="mon-compte.php" class="bouton-or">Mon compte</a>
        <?php else: ?>
            <?php if ($erreurs !== []): ?>
                <div class="alert alert-danger" role="alert"><ul class="mb-0">
                    <?php foreach ($erreurs as $message): ?>
                        <li><?= e($message) ?></li>
                    <?php endforeach; ?>
                </ul></div>
            <?php endif; ?>

            <?php if ($vehicule && $totalCentimes !== null): ?>
                <h2 class="h4 mt-4"><?= e($vehicule['marque'] . ' ' . $vehicule['modele']) ?></h2>
                <dl class="row mt-3">
                    <dt class="col-sm-5">Départ</dt>
                    <dd class="col-sm-7"><?= e($debut->format('d/m/Y à H:i')) ?></dd>
                    <dt class="col-sm-5">Retour prévu</dt>
                    <dd class="col-sm-7"><?= e($fin->format('d/m/Y à H:i')) ?></dd>
                    <dt class="col-sm-5">Durée facturée</dt>
                    <dd class="col-sm-7"><?= $heuresFacturees ?> h</dd>
                    <dt class="col-sm-5">Montant de location</dt>
                    <dd class="col-sm-7 fw-bold texte-or"><?= e(str_replace('.', ',', montantDecimal($totalCentimes))) ?> DH</dd>
                </dl>
                <p class="small text-secondary">Hors suppléments de retour. L’envoi de cette demande
                    ne bloque pas la voiture et ne constitue pas une confirmation.</p>

                <form action="reservation.php" method="post">
                    <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf_reservation']) ?>">
                    <input type="hidden" name="id" value="<?= (int) $vehicule['id'] ?>">
                    <input type="hidden" name="date_depart" value="<?= e($dateDepart) ?>">
                    <input type="hidden" name="heure_depart" value="<?= e($heureDepart) ?>">
                    <input type="hidden" name="date_retour" value="<?= e($dateRetour) ?>">
                    <input type="hidden" name="heure_retour" value="<?= e($heureRetour) ?>">
                    <input type="hidden" name="montant_affiche" value="<?= e(montantDecimal($totalCentimes)) ?>">

                    <label for="telephone" class="form-label">Numéro de téléphone</label>
                    <input type="tel" id="telephone" name="telephone" class="form-control mb-3"
                        autocomplete="tel" maxlength="30" value="<?= e($telephone) ?>" required>
                    <button type="submit" class="bouton-or">Envoyer ma demande</button>
                </form>
            <?php endif; ?>
            <p class="mt-4 mb-0"><a href="catalogue.php" class="text-dark">Retour au catalogue</a></p>
        <?php endif; ?>
    </section>
</main>
</body>
</html>
