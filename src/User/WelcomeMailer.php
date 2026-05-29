<?php

final class WelcomeMailer
{
    public function __construct(private MailerInterface $mailer) {}

    public function send(string $email, string $prenom): void
    {
        $body = '<html><body>'
              . '<h2>Bienvenue sur ShopMaster !</h2>'
              . '<p>Bonjour ' . htmlspecialchars($prenom) . ',</p>'
              . '<p>Votre compte a bien été créé. Vous pouvez maintenant commander.</p>'
              . '<p><a href="' . SITE_URL . '/connexion">Se connecter</a></p>'
              . '</body></html>';
        $this->mailer->send($email, 'Bienvenue sur ShopMaster', $body, ['Content-Type' => 'text/html; charset=UTF-8']);
    }
}
