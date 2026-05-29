<?php

final class OrderRepository
{
    public function __construct(private PDO $db) {}

    public function insert(int $userId, array $pricing, array $adresse, string $modePaiement): int
    {
        $stmt = $this->db->prepare(
            "INSERT INTO commandes
             (user_id, ref, statut, total, total_ht, tva_montant, remise, code_promo,
              adresse_livraison, ville_livraison, cp_livraison, pays_livraison,
              mode_paiement, date_commande)
             VALUES (?, ?, 'en_attente', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, datetime('now'))"
        );
        $stmt->execute([
            $userId,
            $pricing['ref'],
            $pricing['total_final'],
            $pricing['total_ht'],
            $pricing['tva'],
            round($pricing['remise'], 2),
            $pricing['code_promo'],
            $adresse['adresse'],
            $adresse['ville'],
            $adresse['cp'],
            $adresse['pays'] ?? 'FR',
            $modePaiement,
        ]);
        return (int) $this->db->lastInsertId();
    }

    public function insertLines(int $orderId, array $lines): void
    {
        foreach ($lines as $line) {
            $this->db->prepare(
                'INSERT INTO commande_lignes (commande_id, produit_id, quantite, prix_unitaire)
                 VALUES (?, ?, ?, ?)'
            )->execute([$orderId, $line['prod']['id'], $line['qte'], $line['pu']]);
        }
    }
}
