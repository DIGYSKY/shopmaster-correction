<?php

final class StockService
{
    public function __construct(private PDO $db) {}

    public function decrementForOrder(array $lines): array
    {
        $lowStock = [];
        foreach ($lines as $line) {
            $this->db->prepare(
                'UPDATE produits SET stock = stock - ? WHERE id = ?'
            )->execute([$line['qte'], $line['prod']['id']]);

            $remaining = $line['prod']['stock'] - $line['qte'];
            if ($remaining <= $line['prod']['stock_min']) {
                $lowStock[] = [
                    'prod'      => $line['prod'],
                    'remaining' => $remaining,
                ];
            }
        }
        return $lowStock;
    }
}
