<?php

final class PasswordChangeMailer
{
    public function __construct(private MailerInterface $mailer) {}

    public function notify(int $userId, UserRepository $users): void
    {
        $info = $users->findEmailAndName($userId);
        if (!$info) {
            return;
        }
        $body = '<p>Bonjour ' . htmlspecialchars($info['prenom']) . ', votre mot de passe vient d\'être modifié.</p>';
        $this->mailer->send(
            $info['email'],
            '[ShopMaster] Votre mot de passe a été modifié',
            $body,
            ['Content-Type' => 'text/html; charset=UTF-8']
        );
    }
}
