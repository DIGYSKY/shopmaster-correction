<?php

final class Authenticator
{
    public function __construct(private UserRepository $users) {}

    public function authenticate(string $email, string $password): array
    {
        $user = $this->users->findActiveByEmail($email);
        if (!$user || !password_verify($password, $user['mdp'])) {
            logErreur('Tentative de connexion échouée', $email);
            return ['ok' => false, 'msg' => 'Email ou mot de passe incorrect'];
        }
        $this->users->touchLastLogin((int) $user['id']);
        return ['ok' => true, 'user' => $user];
    }
}
