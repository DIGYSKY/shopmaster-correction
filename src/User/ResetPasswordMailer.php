<?php

final class ResetPasswordMailer
{
    public function __construct(private MailerInterface $mailer) {}

    public function send(string $email, string $token): void
    {
        $link = SITE_URL . '/reset-password?token=' . $token;
        $body = '<p>Cliquez ici pour réinitialiser votre mot de passe : <a href="' . $link . '">'
              . $link . '</a></p><p>Ce lien expire dans 1 heure.</p>';
        $this->mailer->send(
            $email,
            '[ShopMaster] Réinitialisation de mot de passe',
            $body,
            ['Content-Type' => 'text/html; charset=UTF-8']
        );
    }
}
