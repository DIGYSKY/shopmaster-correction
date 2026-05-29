<?php

final class PromoCodeService
{
    public function __construct(private PDO $db) {}

    public function markUsed(?array $promo): void
    {
        if (!$promo) {
            return;
        }
        $this->db->prepare(
            'UPDATE codes_promo SET nb_utilisations = nb_utilisations + 1 WHERE id = ?'
        )->execute([$promo['id']]);
    }
}
