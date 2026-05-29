<?php

final class OrderConfirmationMailer
{
    public function __construct(private MailerInterface $mailer) {}

    public function sendConfirmation(array $user, array $pricing, array $lines): void
    {
        $rowsHtml = '';
        foreach ($lines as $line) {
            $rowsHtml .= '<tr>'
                . '<td>' . htmlspecialchars($line['prod']['nom']) . '</td>'
                . '<td>' . $line['qte'] . '</td>'
                . '<td>' . number_format($line['pu'], 2, ',', ' ') . ' €</td>'
                . '<td>' . number_format($line['pu'] * $line['qte'], 2, ',', ' ') . ' €</td>'
                . '</tr>';
        }

        $body = '
        <html><body>
        <h2>Merci pour votre commande !</h2>
        <p>Bonjour ' . htmlspecialchars($user['prenom']) . ',</p>
        <p>Votre commande <strong>' . $pricing['ref'] . '</strong> a bien été enregistrée.</p>
        <table border="1" cellpadding="5">
        <tr><th>Produit</th><th>Qté</th><th>Prix unit.</th><th>Total</th></tr>
        ' . $rowsHtml . '
        </table>
        <p>Remise : ' . number_format($pricing['remise'], 2, ',', ' ') . ' €</p>
        <p>Frais de port : ' . number_format($pricing['frais_port'], 2, ',', ' ') . ' €</p>
        <p><strong>Total TTC : ' . number_format($pricing['total_final'], 2, ',', ' ') . ' €</strong></p>
        </body></html>';

        $this->mailer->send(
            $user['email'],
            'Confirmation commande ' . $pricing['ref'],
            $body,
            ['Content-Type' => 'text/html; charset=UTF-8']
        );

        $this->mailer->send(
            'admin@shopmaster.fr',
            '[Admin] Nouvelle commande ' . $pricing['ref'] . ' - ' . number_format($pricing['total_final'], 2) . '€',
            'Nouvelle commande de ' . $user['prenom'] . ' ' . $user['nom']
        );
    }
}
