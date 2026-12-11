<?php
declare(strict_types=1);
require __DIR__ . '/app/espace-proprietaire.php';
$recherche = $_GET['recherche'] ?? '';
$recherche = is_string($recherche) ? trim($recherche) : '';
if (strlen($recherche) > 200) { http_response_code(400); exit('Recherche trop longue.'); }
$page = min(1000000, max(1, identifiant($_GET, 'page') ?: 1));
$limite = 20; $offset = ($page - 1) * $limite;
$message = $_SESSION['employe_message'] ?? null; unset($_SESSION['employe_message']);
try {
    $condition = " WHERE role = 'employe'";
    if ($recherche !== '') { $condition .= ' AND CONCAT_WS(CHAR(32), nom, prenom, email) LIKE :recherche'; }
    $requete = $pdo->prepare('SELECT COUNT(*) FROM utilisateurs' . $condition);
    $requete->execute($recherche !== '' ? ['recherche' => '%' . $recherche . '%'] : []);
    $total = (int) $requete->fetchColumn();
    $requete = $pdo->prepare('SELECT id, nom, prenom, email, actif, date_creation FROM utilisateurs'
        . $condition . ' ORDER BY nom, prenom, id LIMIT :limite OFFSET :offset');
    if ($recherche !== '') { $requete->bindValue('recherche', '%' . $recherche . '%'); }
    $requete->bindValue('limite', $limite, PDO::PARAM_INT);
    $requete->bindValue('offset', $offset, PDO::PARAM_INT);
    $requete->execute(); $employes = $requete->fetchAll();
} catch (PDOException $erreur) { http_response_code(503); exit('Liste des employés temporairement indisponible.'); }
ouvrirPageAgence('Comptes employés');
?>
<?php if (is_string($message)): ?><div class="alert alert-success" role="status"><?= e($message) ?></div><?php endif; ?>
<p class="text-secondary">Les employés peuvent traiter les locations et indisponibilités. Ils ne peuvent pas modifier les véhicules, les tarifs ou les comptes employés.</p>
<div class="d-flex flex-wrap justify-content-between gap-3 mb-4">
    <a href="proprietaire-employe.php" class="bouton-or">Créer un compte employé</a>
    <form method="get" action="proprietaire-employes.php" class="d-flex gap-2">
        <label for="recherche" class="visually-hidden">Nom ou email</label>
        <input id="recherche" name="recherche" class="form-control" placeholder="Nom ou email" value="<?= e($recherche) ?>">
        <button type="submit" class="bouton-or">Rechercher</button>
    </form>
</div>
<p><?= $total ?> employé(s)</p>
<div class="bloc table-responsive"><table class="table align-middle">
    <caption>Comptes employés — page <?= $page ?></caption>
    <thead><tr><th scope="col">Nom</th><th scope="col">Email</th><th scope="col">Compte</th><th scope="col">Action</th></tr></thead><tbody>
    <?php foreach ($employes as $employe): ?>
        <tr><td><?= e($employe['prenom'] . ' ' . $employe['nom']) ?></td><td><?= e($employe['email']) ?></td>
            <td><?= (int) $employe['actif'] === 1 ? 'Actif' : 'Désactivé' ?></td>
            <td><a class="bouton-or" href="proprietaire-employe.php?id=<?= (int) $employe['id'] ?>">Modifier</a></td></tr>
    <?php endforeach; ?>
    <?php if ($employes === []): ?><tr><td colspan="4">Aucun employé trouvé.</td></tr><?php endif; ?>
    </tbody></table></div>
<nav class="d-flex gap-3 mt-4" aria-label="Pagination des employés">
    <?php if ($page > 1): ?><a class="text-dark" href="<?= e('proprietaire-employes.php?' . http_build_query(['recherche' => $recherche, 'page' => $page - 1])) ?>">Page précédente</a><?php endif; ?>
    <?php if ($offset + $limite < $total): ?><a class="text-dark" href="<?= e('proprietaire-employes.php?' . http_build_query(['recherche' => $recherche, 'page' => $page + 1])) ?>">Page suivante</a><?php endif; ?>
</nav>
<?php fermerPage(); ?>
