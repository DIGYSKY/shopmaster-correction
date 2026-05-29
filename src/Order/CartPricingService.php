<?php

final class CartPricingService
{
    public function __construct(private PDO $db) {}

    public function compute(array $lines, array $adresse, string $codePromo): array
    {
        $total = 0;
        foreach ($lines as $line) {
            $total += $line['pu'] * $line['qte'];
        }
        if ($total <= 0) {
            return ['ok' => false, 'msg' => 'Panier vide'];
        }

        $remise = 0;
        $promo  = null;
        if ($codePromo !== '') {
            $stmt = $this->db->prepare(
                "SELECT * FROM codes_promo WHERE code = ? AND actif = 1
                 AND (date_fin IS NULL OR date_fin >= date('now'))
                 AND nb_utilisations < max_utilisations"
            );
            $stmt->execute([$codePromo]);
            $promo = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$promo) {
                return ['ok' => false, 'msg' => 'Code promo invalide ou expiré'];
            }
            if ($total < $promo['min_commande']) {
                return ['ok' => false, 'msg' => 'Montant minimum non atteint pour ce code'];
            }
            if ($promo['type'] === 'pourcent') {
                $remise = $total * ($promo['valeur'] / 100);
            } elseif ($promo['type'] === 'fixe') {
                $remise = min($promo['valeur'], $total);
            }
        }

        $totalApresRemise = $total - $remise;
        $modeLivraison    = $adresse['mode_livraison'] ?? 'standard';
        $fraisPort        = fraisPort($totalApresRemise, $modeLivraison);
        if ($promo && $promo['type'] === 'livraison') {
            $fraisPort = 0;
        }

        $totalFinal = $totalApresRemise + $fraisPort;
        $totalHt    = ttcToHt($totalFinal, PricingConfig::TVA_RATE);
        $tva        = $totalFinal - $totalHt;

        return [
            'ok'          => true,
            'total'       => $total,
            'remise'      => $remise,
            'frais_port'  => $fraisPort,
            'total_final' => $totalFinal,
            'total_ht'    => round($totalHt, 2),
            'tva'         => round($tva, 2),
            'ref'         => genRef(),
            'promo'       => $promo,
            'code_promo'  => $codePromo,
        ];
    }
}
