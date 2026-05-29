<?php

final class CsvMonthlyReportFormatter
{
    public function format(array $metrics): string
    {
        $annee = $metrics['periode']['annee'];
        $mois  = $metrics['periode']['mois'];
        $ca    = $metrics['ca'];
        $rem   = $metrics['remises'];

        $csv  = 'Rapport mensuel ShopMaster — ' . sprintf('%02d/%04d', $mois, $annee) . "\n\n";
        $csv .= "CHIFFRE D'AFFAIRES\n";
        $csv .= 'CA TTC;' . number_format($ca['ca'], 2, ',', ' ') . " €\n";
        $csv .= 'CA HT;' . number_format($ca['ca_ht'], 2, ',', ' ') . " €\n";
        $csv .= 'Nb commandes;' . $ca['nb_commandes'] . "\n";
        $csv .= 'Panier moyen;' . number_format($metrics['panier_moyen'], 2, ',', ' ') . " €\n";
        $csv .= 'Total remises;' . number_format($rem['total_remises'], 2, ',', ' ') . " €\n";
        $csv .= 'Commandes avec remise;' . $rem['nb_avec_remise'] . "\n";
        $csv .= 'Nouveaux clients;' . $metrics['nouveaux_clients'] . "\n\n";

        $csv .= "STATUTS\nStatut;Nb;CA\n";
        foreach ($metrics['statuts'] as $statut) {
            $csv .= $statut['statut'] . ';' . $statut['nb'] . ';' . number_format($statut['total'], 2, ',', ' ') . " €\n";
        }

        $csv .= "\nTOP 10 PRODUITS\nRef;Nom;Catégorie;Qté vendue;CA;Nb commandes\n";
        foreach ($metrics['top_produits'] as $produit) {
            $csv .= $produit['ref'] . ';' . $produit['nom'] . ';' . $produit['categorie'] . ';'
                  . $produit['qte_vendue'] . ';'
                  . number_format($produit['ca_produit'], 2, ',', ' ') . ' €;'
                  . $produit['nb_commandes'] . "\n";
        }
        return $csv;
    }
}
