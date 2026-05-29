<?php

interface ProductReportFormatter
{
    public function format(array $data): string;
}

final class ProductReportHtmlFormatter implements ProductReportFormatter
{
    public function format(array $data): string
    {
        $html = '<table class="table"><thead><tr>'
              . '<th>Ref</th><th>Nom</th><th>Prix</th><th>Stock</th>'
              . '<th>CA généré</th><th>Qté vendue</th></tr></thead><tbody>';
        foreach ($data as $produit) {
            $class = $produit['stock'] <= $produit['stock_min'] ? ' class="table-danger"' : '';
            $html .= "<tr$class><td>{$produit['ref']}</td><td>{$produit['nom']}</td>"
                   . '<td>' . number_format($produit['prix'], 2, ',', ' ') . " €</td>"
                   . "<td>{$produit['stock']}</td>"
                   . '<td>' . number_format($produit['ca_genere'], 2, ',', ' ') . " €</td>"
                   . "<td>{$produit['total_vendu']}</td></tr>";
        }
        return $html . '</tbody></table>';
    }
}

final class ProductReportCsvFormatter implements ProductReportFormatter
{
    public function format(array $data): string
    {
        $out = "Ref;Nom;Prix;Stock;CA généré;Qté vendue\n";
        foreach ($data as $produit) {
            $out .= $produit['ref'] . ';' . $produit['nom'] . ';'
                  . $produit['prix'] . ';' . $produit['stock'] . ';'
                  . number_format($produit['ca_genere'], 2, ',', ' ') . ';'
                  . $produit['total_vendu'] . "\n";
        }
        return $out;
    }
}

final class ProductReportJsonFormatter implements ProductReportFormatter
{
    public function format(array $data): string
    {
        return json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    }
}
