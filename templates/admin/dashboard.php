<?php
/**
 * Dashboard admin — variables injectées par index.php (case `admin`).
 *
 * @var array{ca_total: float|int, ca_mois: float|int, nb_commandes: int, en_attente: int} $stats
 * @var array{nom: string, total_vendu: int|string}|null $top_produit
 */
if (!isset($stats)) {
    http_response_code(500);
    exit('Accéder au tableau de bord via ?action=admin');
}
?>
<!DOCTYPE html>
<html><head><meta charset="UTF-8"><title>Admin — Dashboard</title></head>
<body>
<h1>Tableau de bord</h1>
<p>CA total : <?= formatMontant($stats['ca_total']) ?></p>
<p>CA mois : <?= formatMontant($stats['ca_mois']) ?></p>
<p>Commandes : <?= $stats['nb_commandes'] ?></p>
<p>En attente : <?= $stats['en_attente'] ?></p>
<?php if (!empty($top_produit)): ?>
<p>Top produit : <?= htmlspecialchars($top_produit['nom']) ?>
   (<?= $top_produit['total_vendu'] ?> ventes)</p>
<?php endif; ?>
<nav>
    <a href="?action=admin-commandes">Commandes</a> |
    <a href="?action=admin-produits">Produits</a> |
    <a href="?action=admin-rapport">Rapport mensuel</a>
</nav>
</body></html>
