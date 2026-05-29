<?php

function formatMontant(float $montant): string
{
    return number_format($montant, 2, ',', ' ') . ' €';
}

/** @deprecated Utiliser formatMontant() */
function f($montant)
{
    return formatMontant((float) $montant);
}

function nettoyer($str)
{
    return htmlspecialchars(strip_tags(trim($str)));
}

function genRef()
{
    return 'CMD-' . strtoupper(substr(md5(uniqid()), 0, 8));
}

function estConnecte()
{
    return isset($_SESSION['user_id']) && $_SESSION['user_id'] > 0;
}

function estAdmin()
{
    return isset($_SESSION['role']) && $_SESSION['role'] === 'admin';
}

function logErreur($msg, $contexte = '')
{
    $line = date('Y-m-d H:i:s') . ' | ' . $msg;
    if ($contexte) {
        $line .= ' | ' . $contexte;
    }
    $logDir = __DIR__ . '/../logs';
    if (!is_dir($logDir)) {
        mkdir($logDir, 0755, true);
    }
    file_put_contents($logDir . '/erreurs.log', $line . PHP_EOL, FILE_APPEND);
}

function calculerTVA($ht, $taux = null)
{
    $taux = $taux ?? PricingConfig::TVA_RATE;
    return $ht * $taux;
}

function htToTtc($ht, $taux = null)
{
    $taux = $taux ?? PricingConfig::TVA_RATE;
    return $ht * (1 + $taux);
}

function ttcToHt($ttc, $taux = null)
{
    $taux = $taux ?? PricingConfig::TVA_RATE;
    return $ttc / (1 + $taux);
}

function envoyerEmail($dest, $sujet, $corps)
{
    global $container;
    if (isset($container['mailer'])) {
        return $container['mailer']->send($dest, $sujet, $corps, ['Content-Type' => 'text/html; charset=UTF-8']);
    }
    $entetes  = 'From: ' . EMAIL_FROM . "\r\n";
    $entetes .= "MIME-Version: 1.0\r\n";
    $entetes .= "Content-Type: text/html; charset=UTF-8\r\n";
    return mail($dest, $sujet, $corps, $entetes);
}

function dateValide($d)
{
    $dt = DateTime::createFromFormat('Y-m-d', $d);
    return $dt && $dt->format('Y-m-d') === $d;
}

function tronquer($t, $l = 100)
{
    return strlen($t) > $l ? substr($t, 0, $l) . '...' : $t;
}

function fraisPort($total, $mode = 'standard')
{
    if ($total >= PricingConfig::FREE_SHIPPING_THRESHOLD) {
        return 0;
    }
    if ($mode === 'express') {
        return PricingConfig::SHIPPING_EXPRESS;
    }
    return PricingConfig::SHIPPING_STANDARD;
}

function getStatuts()
{
    return [
        'en_attente'  => 'En attente',
        'validee'     => 'Validée',
        'en_prep'     => 'En préparation',
        'expediee'    => 'Expédiée',
        'livree'      => 'Livrée',
        'annulee'     => 'Annulée',
        'remboursee'  => 'Remboursée',
    ];
}

function couleurStatut($s)
{
    return match ($s) {
        'validee'    => '#28a745',
        'expediee'   => '#17a2b8',
        'livree'     => '#007bff',
        'annulee'    => '#dc3545',
        'remboursee' => '#fd7e14',
        default      => '#6c757d',
    };
}

function slugifier($t)
{
    $t = strtolower($t);
    $t = str_replace(['é','è','ê','ë'], 'e', $t);
    $t = str_replace(['à','â','ä'], 'a', $t);
    $t = str_replace(['ù','û','ü'], 'u', $t);
    $t = str_replace(['ô','ö'], 'o', $t);
    $t = str_replace(['î','ï'], 'i', $t);
    $t = str_replace(['ç'], 'c', $t);
    $t = preg_replace('/[^a-z0-9]+/', '-', $t);
    return trim($t, '-');
}

function commandeRetourPossible(array $cmd): bool
{
    $dateCommande = strtotime($cmd['date_commande']);
    $joursEcoules  = (time() - $dateCommande) / PricingConfig::SECONDS_PER_DAY;
    return $cmd['statut'] === 'livree' && $joursEcoules <= PricingConfig::RETURN_WINDOW_DAYS;
}

function dateLimiteRetour(array $cmd): string
{
    $dateCommande = strtotime($cmd['date_commande']);
    return date('d/m/Y', $dateCommande + PricingConfig::RETURN_WINDOW_DAYS * PricingConfig::SECONDS_PER_DAY);
}
