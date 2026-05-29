<?php

final class MonthlyMetricsCollector
{
    public function __construct(private PDO $db) {}

    public function collect(int $annee, int $mois): array
    {
        $debut = sprintf('%04d-%02d-01', $annee, $mois);
        $fin   = date('Y-m-t', strtotime($debut));

        $caStmt = $this->db->prepare(
            "SELECT COALESCE(SUM(total), 0) as ca,
                    COALESCE(SUM(total_ht), 0) as ca_ht,
                    COUNT(*) as nb_commandes
             FROM commandes
             WHERE date(date_commande) BETWEEN ? AND ?
             AND statut NOT IN ('annulee')"
        );
        $caStmt->execute([$debut, $fin]);
        $caData = $caStmt->fetch(PDO::FETCH_ASSOC);

        $remisesStmt = $this->db->prepare(
            "SELECT COALESCE(SUM(remise), 0) as total_remises,
                    COUNT(CASE WHEN remise > 0 THEN 1 END) as nb_avec_remise
             FROM commandes WHERE date(date_commande) BETWEEN ? AND ?"
        );
        $remisesStmt->execute([$debut, $fin]);
        $remisesData = $remisesStmt->fetch(PDO::FETCH_ASSOC);

        $topsStmt = $this->db->prepare(
            "SELECT p.ref, p.nom, p.categorie,
                    SUM(cl.quantite) as qte_vendue,
                    SUM(cl.quantite * cl.prix_unitaire) as ca_produit,
                    COUNT(DISTINCT cl.commande_id) as nb_commandes
             FROM commande_lignes cl
             JOIN produits p ON p.id = cl.produit_id
             JOIN commandes c ON c.id = cl.commande_id
             WHERE date(c.date_commande) BETWEEN ? AND ?
             AND c.statut NOT IN ('annulee')
             GROUP BY p.id ORDER BY ca_produit DESC LIMIT 10"
        );
        $topsStmt->execute([$debut, $fin]);
        $topProduits = $topsStmt->fetchAll(PDO::FETCH_ASSOC);

        $ncStmt = $this->db->prepare(
            "SELECT COUNT(*) as nouveaux FROM users WHERE date(date_inscription) BETWEEN ? AND ?"
        );
        $ncStmt->execute([$debut, $fin]);
        $nouveauxClients = $ncStmt->fetch(PDO::FETCH_ASSOC)['nouveaux'];

        $statutsStmt = $this->db->prepare(
            "SELECT statut, COUNT(*) as nb, COALESCE(SUM(total), 0) as total
             FROM commandes WHERE date(date_commande) BETWEEN ? AND ? GROUP BY statut"
        );
        $statutsStmt->execute([$debut, $fin]);
        $statutsData = $statutsStmt->fetchAll(PDO::FETCH_ASSOC);

        $panierMoyen = $caData['nb_commandes'] > 0
            ? $caData['ca'] / $caData['nb_commandes']
            : 0;

        return [
            'ca'               => $caData,
            'remises'          => $remisesData,
            'top_produits'     => $topProduits,
            'nouveaux_clients' => $nouveauxClients,
            'panier_moyen'     => $panierMoyen,
            'statuts'          => $statutsData,
            'periode'          => ['annee' => $annee, 'mois' => $mois],
        ];
    }
}
