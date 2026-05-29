<?php

/**
 * Tests ShopMaster (version corrigée).
 * Lancez avec : php tests/tests.php
 */

$container = require __DIR__ . '/../bootstrap.php';
$db = $container['db'];
$pm = $container['pm'];
$cm = $container['cm'];

$passed = 0;
$failed = 0;
$errs   = [];

function assert_eq($desc, $attendu, $obtenu) {
    global $passed, $failed, $errs;
    if ($attendu == $obtenu) {
        echo "  ✓ $desc\n";
        $passed++;
    } else {
        echo "  ✗ $desc\n";
        echo '    Attendu : ' . var_export($attendu, true) . "\n";
        echo '    Obtenu  : ' . var_export($obtenu, true) . "\n";
        $failed++;
        $errs[] = $desc;
    }
}

function assert_true($desc, $val) {
    assert_eq($desc, true, (bool) $val);
}

function assert_false($desc, $val) {
    assert_eq($desc, false, (bool) $val);
}

echo "=== Tests ShopMaster (correction) ===\n\n";

echo "-- helpers.php --\n";
assert_eq('formatMontant(10)', '10,00 €', formatMontant(10));
assert_eq('f(10) alias', '10,00 €', f(10));
assert_eq('fraisPort < seuil', PricingConfig::SHIPPING_STANDARD, fraisPort(30));
assert_eq('fraisPort >= seuil', 0, fraisPort(50));
assert_eq('fraisPort express', PricingConfig::SHIPPING_EXPRESS, fraisPort(30, 'express'));
echo "\n";

echo "-- ProduitManager (calcul prix) --\n";
$prodElec = ['prix' => 100.0, 'categorie' => 'electronique'];
$prodVet  = ['prix' => 50.0,  'categorie' => 'vetements'];
$prodAlim = ['prix' => 10.0,  'categorie' => 'alimentaire'];

assert_eq('Prix électronique qte=1', 100.0, $pm->calculerPrix($prodElec, 1));
assert_eq('Prix électronique qte=5', 92.0, $pm->calculerPrix($prodElec, 5));
assert_eq('Prix électronique qte=10', 85.0, $pm->calculerPrix($prodElec, 10));
assert_eq('Prix vêtements qte=10', 44.0, $pm->calculerPrix($prodVet, 10));
assert_eq('Prix alimentaire qte=50', 7.5, $pm->calculerPrix($prodAlim, 50));
echo "\n";

echo "-- Remise (LSP) --\n";
$rPct = new RemisePourcentage(10);
$rFixe = new RemiseFixe(15);

assert_eq('RemisePourcentage 10% sur 100', 10.0, $rPct->calculer(100));
assert_eq('RemiseFixe 15€ sur 100', 15.0, $rFixe->calculer(100));
assert_eq('RemiseFixe plafonnée à total', 10.0, $rFixe->calculer(10));

$_SESSION = ['panier' => [1 => 2]];
$speciale = new RemiseSpeciale(10, 99);
$speciale->calculer(100);
assert_true('calculer() ne modifie pas la session', !isset($_SESSION['panier'][99]));
$speciale->appliquerAuPanier($_SESSION['panier']);
assert_true('appliquerAuPanier() explicite', isset($_SESSION['panier'][99]));

assert_eq('Calculateur pourcent', 10.0, CalculateurRemise::appliquer('pourcent', 10, 100));
echo "\n";

echo "-- CommandeManager (BDD) --\n";
$db->exec("DELETE FROM users WHERE email = 'test@shopmaster-test.fr'");
$db->prepare(
    "INSERT INTO users (nom, prenom, email, mdp, actif, date_inscription)
     VALUES ('Test', 'Utilisateur', 'test@shopmaster-test.fr', 'hash', 1, datetime('now'))"
)->execute();
$uid = $db->lastInsertId();

$db->exec("DELETE FROM produits WHERE ref = 'TEST-001'");
$db->prepare(
    "INSERT INTO produits (ref, nom, prix, stock, stock_min, actif, tva, categorie)
     VALUES ('TEST-001', 'Produit de test', 29.99, 100, 5, 1, 20, 'test')"
)->execute();
$pid = $db->lastInsertId();

$res = $cm->creerCommande($uid, [], ['adresse' => '1 rue test', 'ville' => 'Paris', 'cp' => '75001'], 'carte');
assert_false('Panier vide', $res['ok']);

$panier  = [$pid => 2];
$adresse = ['adresse' => '1 rue du Test', 'ville' => 'Paris', 'cp' => '75001', 'mode_livraison' => 'standard'];
$res     = $cm->creerCommande($uid, $panier, $adresse, 'carte');
assert_true('Commande valide', $res['ok']);

$db->prepare('DELETE FROM commande_lignes WHERE commande_id IN (SELECT id FROM commandes WHERE user_id = ?)')->execute([$uid]);
$db->prepare('DELETE FROM commandes WHERE user_id = ?')->execute([$uid]);
$db->prepare('DELETE FROM users WHERE id = ?')->execute([$uid]);
$db->prepare('DELETE FROM produits WHERE id = ?')->execute([$pid]);

echo "\n=== Résultat : $passed/" . ($passed + $failed) . " tests passés ===\n";
if ($failed > 0) {
    echo "\nÉchecs :\n";
    foreach ($errs as $e) {
        echo "  - $e\n";
    }
    exit(1);
}
echo "Tous les tests sont verts !\n";
