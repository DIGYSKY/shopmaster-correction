<?php

final class UserRepository
{
    public function __construct(private PDO $db) {}

    public function emailExists(string $email): bool
    {
        $stmt = $this->db->prepare('SELECT id FROM users WHERE email = ?');
        $stmt->execute([strtolower(trim($email))]);
        return (bool) $stmt->fetch();
    }

    public function create(array $data): int
    {
        $stmt = $this->db->prepare(
            "INSERT INTO users (nom, prenom, email, mdp, role, date_inscription)
             VALUES (?, ?, ?, ?, 'client', datetime('now'))"
        );
        $stmt->execute([
            nettoyer($data['nom']),
            nettoyer($data['prenom']),
            strtolower(trim($data['email'])),
            password_hash($data['mdp'], PASSWORD_BCRYPT),
        ]);
        return (int) $this->db->lastInsertId();
    }

    public function findActiveByEmail(string $email): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM users WHERE email = ? AND actif = 1');
        $stmt->execute([strtolower(trim($email))]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        return $user ?: null;
    }

    public function touchLastLogin(int $userId): void
    {
        $this->db->prepare(
            "UPDATE users SET derniere_connexion = datetime('now') WHERE id = ?"
        )->execute([$userId]);
    }

    public function findByIdWithoutPassword(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM users WHERE id = ?');
        $stmt->execute([$id]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$user) {
            return null;
        }
        unset($user['mdp']);
        return $user;
    }

    public function findPasswordHash(int $id): ?string
    {
        $stmt = $this->db->prepare('SELECT mdp FROM users WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row['mdp'] ?? null;
    }

    public function updatePassword(int $id, string $password): void
    {
        $this->db->prepare('UPDATE users SET mdp = ? WHERE id = ?')
                 ->execute([password_hash($password, PASSWORD_BCRYPT), $id]);
    }

    public function findEmailAndName(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT email, prenom FROM users WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }
}
