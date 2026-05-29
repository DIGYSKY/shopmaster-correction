<?php

final class StockAlertMailer
{
    public function __construct(private MailerInterface $mailer) {}

    public function notifyIfLow(array $lowStockItems): void
    {
        foreach ($lowStockItems as $item) {
            $product   = $item['prod'];
            $remaining = $item['remaining'];
            $subject   = '[ShopMaster] Stock bas : ' . $product['nom'];
            $body      = '<p>Le produit <strong>' . htmlspecialchars($product['nom']) . '</strong>'
                       . ' n\'a plus que <strong>' . $remaining . '</strong> unités en stock.</p>';
            $this->mailer->send(
                'stock@shopmaster.fr',
                $subject,
                $body,
                ['Content-Type' => 'text/html; charset=UTF-8']
            );
        }
    }
}
