<?php

final class OrderValidator
{
    public function __construct(private PDO $db) {}

    public function assertActiveUser(int $userId): array
    {
        $stmt = $this->db->prepare('SELECT * FROM users WHERE id = ?');
        $stmt->execute([$userId]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$user || !$user['actif']) {
            throw new RuntimeException('Utilisateur invalide');
        }
        return $user;
    }

    public function buildCartLines(array $panier): array
    {
        $lines = [];
        foreach ($panier as $productId => $quantity) {
            $stmt = $this->db->prepare('SELECT * FROM produits WHERE id = ? AND actif = 1');
            $stmt->execute([$productId]);
            $product = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$product) {
                continue;
            }
            if ($product['stock'] < $quantity) {
                throw new RuntimeException('Stock insuffisant pour ' . $product['nom']);
            }
            $lines[] = ['prod' => $product, 'qte' => $quantity, 'pu' => $product['prix']];
        }
        return $lines;
    }
}
