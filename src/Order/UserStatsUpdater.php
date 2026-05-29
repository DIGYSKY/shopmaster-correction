<?php

final class UserStatsUpdater
{
    public function __construct(private PDO $db) {}

    public function increment(int $userId, float $total): void
    {
        $this->db->prepare(
            'UPDATE users SET nb_commandes = nb_commandes + 1, total_achats = total_achats + ? WHERE id = ?'
        )->execute([$total, $userId]);
    }
}
