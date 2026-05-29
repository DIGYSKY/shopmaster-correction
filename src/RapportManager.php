<?php

class RapportManager
{
    /** @param array<string, ProductReportFormatter> $productFormatters */
    public function __construct(
        private PDO $db,
        private MonthlyMetricsCollector $metricsCollector,
        private CsvMonthlyReportFormatter $csvFormatter,
        private ReportMailer $reportMailer,
        private array $productFormatters,
    ) {}

    public function genererRapportMensuel($annee, $mois)
    {
        $metrics = $this->metricsCollector->collect((int) $annee, (int) $mois);
        $csv     = $this->csvFormatter->format($metrics);
        $this->reportMailer->sendMonthly((int) $annee, (int) $mois, $csv);

        return array_merge($metrics, ['csv' => $csv]);
    }

    public function rapportProduits($format = 'html')
    {
        $data = $this->db->query(
            "SELECT p.*,
                    COALESCE(SUM(cl.quantite), 0) as total_vendu,
                    COALESCE(SUM(cl.quantite * cl.prix_unitaire), 0) as ca_genere
             FROM produits p
             LEFT JOIN commande_lignes cl ON cl.produit_id = p.id
             LEFT JOIN commandes c ON c.id = cl.commande_id AND c.statut != 'annulee'
             GROUP BY p.id
             ORDER BY ca_genere DESC"
        )->fetchAll(PDO::FETCH_ASSOC);

        $formatter = $this->productFormatters[$format] ?? $this->productFormatters['html'];
        return $formatter->format($data);
    }

    public function rapportClients()
    {
        return $this->db->query(
            "SELECT u.id, u.nom, u.prenom, u.email, u.date_inscription,
                    COUNT(c.id) as nb_commandes,
                    COALESCE(SUM(c.total), 0) as total_depense,
                    MAX(c.date_commande) as derniere_commande
             FROM users u
             LEFT JOIN commandes c ON c.user_id = u.id AND c.statut != 'annulee'
             GROUP BY u.id
             ORDER BY total_depense DESC"
        )->fetchAll(PDO::FETCH_ASSOC);
    }
}
