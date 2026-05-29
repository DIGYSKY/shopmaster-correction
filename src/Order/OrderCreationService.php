<?php

final class OrderCreationService
{
    public function __construct(
        private OrderValidator $validator,
        private CartPricingService $pricing,
        private OrderRepository $orders,
        private StockService $stock,
        private PromoCodeService $promos,
        private StockAlertMailer $stockAlerts,
        private OrderConfirmationMailer $mailer,
        private UserStatsUpdater $userStats,
    ) {}

    public function create(int $userId, array $panier, array $adresse, string $modePaiement, string $codePromo = ''): array
    {
        try {
            $user  = $this->validator->assertActiveUser($userId);
            $lines = $this->validator->buildCartLines($panier);
            if ($lines === []) {
                return ['ok' => false, 'msg' => 'Panier vide'];
            }

            $pricing = $this->pricing->compute($lines, $adresse, $codePromo);
            if (!$pricing['ok']) {
                return $pricing;
            }

            $orderId = $this->orders->insert($userId, $pricing, $adresse, $modePaiement);
            $this->orders->insertLines($orderId, $lines);
            $lowStock = $this->stock->decrementForOrder($lines);
            $this->stockAlerts->notifyIfLow($lowStock);
            $this->promos->markUsed($pricing['promo'] ?? null);
            $this->userStats->increment($userId, $pricing['total_final']);
            $this->mailer->sendConfirmation($user, $pricing, $lines);

            return [
                'ok'          => true,
                'commande_id' => $orderId,
                'ref'         => $pricing['ref'],
                'total'       => $pricing['total_final'],
            ];
        } catch (RuntimeException $e) {
            return ['ok' => false, 'msg' => $e->getMessage()];
        }
    }
}
