<?php

final class ReportMailer
{
    public function __construct(private MailerInterface $mailer) {}

    public function sendMonthly(int $annee, int $mois, string $csv): void
    {
        $filename = 'rapport_' . $annee . '_' . sprintf('%02d', $mois) . '.csv';
        $boundary = md5(uniqid());
        $headers  = [
            'MIME-Version: 1.0',
            'Content-Type: multipart/mixed; boundary="' . $boundary . '"',
        ];

        $body  = "--$boundary\r\n";
        $body .= "Content-Type: text/plain; charset=UTF-8\r\n\r\n";
        $body .= 'Veuillez trouver ci-joint le rapport du mois de ' . sprintf('%02d/%04d', $mois, $annee) . ".\r\n\r\n";
        $body .= "--$boundary\r\n";
        $body .= "Content-Type: text/csv; name=\"$filename\"\r\n";
        $body .= "Content-Disposition: attachment; filename=\"$filename\"\r\n\r\n";
        $body .= $csv . "\r\n";
        $body .= "--$boundary--";

        $this->mailer->send(
            'direction@shopmaster.fr',
            'Rapport mensuel ' . sprintf('%02d/%04d', $mois, $annee),
            $body,
            $headers
        );
    }
}
