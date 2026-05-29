<?php

final class SessionManager
{
    public function ensureStarted(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
    }

    public function loginClient(int $userId, array $data): void
    {
        $_SESSION['user_id'] = $userId;
        $_SESSION['role']    = 'client';
        $_SESSION['nom']     = $data['nom'];
        $_SESSION['prenom']  = $data['prenom'];
    }

    public function login(array $user): void
    {
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['role']    = $user['role'];
        $_SESSION['nom']     = $user['nom'];
        $_SESSION['prenom']  = $user['prenom'];
        $_SESSION['email']   = $user['email'];
    }

    public function logout(): void
    {
        session_unset();
        session_destroy();
    }
}
