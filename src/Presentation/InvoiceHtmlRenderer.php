<?php

final class InvoiceHtmlRenderer
{
    public function render(array $data): string
    {
        $cmd    = $data['commande'];
        $lignes = $data['lignes'];
        $user   = $data['client'];
        $tvaRate = 1 + PricingConfig::TVA_RATE;

        $html  = '<html><body>';
        $html .= '<h1>FACTURE - ' . htmlspecialchars($cmd['ref']) . '</h1>';
        $html .= '<p>' . htmlspecialchars($user['prenom'] . ' ' . $user['nom']) . '<br>';
        $html .= htmlspecialchars($user['adresse'] ?? '') . '<br>'
               . htmlspecialchars(($user['cp'] ?? '') . ' ' . ($user['ville'] ?? '')) . '</p>';
        $html .= '<table><tr><th>Produit</th><th>Qté</th><th>PU HT</th><th>Total HT</th></tr>';
        foreach ($lignes as $ligne) {
            $puHt  = $ligne['prix_unitaire'] / $tvaRate;
            $totHt = $puHt * $ligne['quantite'];
            $html .= '<tr><td>' . htmlspecialchars($ligne['nom']) . '</td><td>' . $ligne['quantite'] . '</td>'
                   . '<td>' . number_format($puHt, 2) . '€</td>'
                   . '<td>' . number_format($totHt, 2) . '€</td></tr>';
        }
        $html .= '</table>';
        $html .= '<p>Total HT : ' . number_format($cmd['total_ht'], 2) . ' €</p>';
        $html .= '<p>TVA ' . (PricingConfig::TVA_RATE * 100) . '% : ' . number_format($cmd['tva_montant'], 2) . ' €</p>';
        $html .= '<p>Total TTC : ' . number_format($cmd['total'], 2) . ' €</p>';
        $html .= '</body></html>';
        return $html;
    }
}
