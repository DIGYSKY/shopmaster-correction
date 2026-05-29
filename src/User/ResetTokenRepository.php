<?php

final class ResetTokenRepository
{
    public function __construct(private PDO $db) {}

    public function store(int $userId, string $tokenHash, string $expiresAt): void
    {
        $this->db->prepare(
            'INSERT INTO password_reset_tokens (user_id, token_hash, expires_at) VALUES (?, ?, ?)'
        )->execute([$userId, $tokenHash, $expiresAt]);
    }
}
