<?php

class UserManager
{
    public function __construct(
        private PDO $db,
        private MailerInterface $mailer,
        private SessionManager $sessions,
        private RegistrationValidator $registrationValidator,
        private UserRepository $users,
        private WelcomeMailer $welcomeMailer,
        private Authenticator $authenticator,
        private PasswordChangeMailer $passwordChangeMailer,
        private ResetTokenRepository $resetTokens,
        private ResetPasswordMailer $resetPasswordMailer,
    ) {}

    public function inscrire($data)
    {
        $validation = $this->registrationValidator->validate($data);
        if (!$validation['ok']) {
            return $validation;
        }
        if ($this->users->emailExists($data['email'])) {
            return ['ok' => false, 'msg' => 'Cet email est déjà utilisé'];
        }

        $userId = $this->users->create($data);
        $this->welcomeMailer->send($data['email'], $data['prenom']);
        $this->sessions->loginClient($userId, $data);

        return ['ok' => true, 'user_id' => $userId];
    }

    public function connecter($email, $mdp)
    {
        $result = $this->authenticator->authenticate($email, $mdp);
        if (!$result['ok']) {
            return $result;
        }
        $this->sessions->login($result['user']);
        return $result;
    }

    public function deconnecter()
    {
        $this->sessions->logout();
    }

    public function getClientSummary(int $uid): ?array
    {
        $user = $this->users->findByIdWithoutPassword($uid);
        if (!$user) {
            return null;
        }
        return [
            'nom'    => $user['nom'],
            'prenom' => $user['prenom'],
            'email'  => $user['email'],
        ];
    }

    public function getProfil($uid, ?CommandeManager $commandes = null)
    {
        $user = $this->users->findByIdWithoutPassword((int) $uid);
        if (!$user) {
            return null;
        }
        if ($commandes) {
            $user['commandes_recentes'] = $commandes->getCommandesRecentes((int) $uid);
            $user['stats']              = $commandes->getStatsUtilisateur((int) $uid);
        }
        return $user;
    }

    public function majProfil($uid, $data)
    {
        $champs = [];
        $vals   = [];
        if (!empty($data['nom']))     { $champs[] = 'nom = ?';     $vals[] = nettoyer($data['nom']); }
        if (!empty($data['prenom']))  { $champs[] = 'prenom = ?';  $vals[] = nettoyer($data['prenom']); }
        if (!empty($data['tel']))     { $champs[] = 'tel = ?';     $vals[] = nettoyer($data['tel']); }
        if (!empty($data['adresse'])) { $champs[] = 'adresse = ?'; $vals[] = nettoyer($data['adresse']); }
        if (!empty($data['ville']))   { $champs[] = 'ville = ?';   $vals[] = nettoyer($data['ville']); }
        if (!empty($data['cp']))      { $champs[] = 'cp = ?';      $vals[] = nettoyer($data['cp']); }
        if (empty($champs)) {
            return false;
        }
        $vals[] = $uid;
        $this->db->prepare('UPDATE users SET ' . implode(', ', $champs) . ' WHERE id = ?')->execute($vals);
        return true;
    }

    public function changerMdp($uid, $ancien, $nouveau)
    {
        $hash = $this->users->findPasswordHash((int) $uid);
        if (!$hash || !password_verify($ancien, $hash)) {
            return ['ok' => false, 'msg' => 'Ancien mot de passe incorrect'];
        }
        if (strlen($nouveau) < PricingConfig::MIN_PASSWORD_LENGTH) {
            return ['ok' => false, 'msg' => 'Nouveau mot de passe trop court'];
        }

        $this->users->updatePassword((int) $uid, $nouveau);
        $this->passwordChangeMailer->notify((int) $uid, $this->users);

        return ['ok' => true];
    }

    public function demanderReinitialisationMdp($email)
    {
        $user = $this->users->findActiveByEmail($email);
        if (!$user) {
            return false;
        }

        $token     = bin2hex(random_bytes(32));
        $expiresAt = date('Y-m-d H:i:s', strtotime('+1 hour'));
        $this->resetTokens->store((int) $user['id'], hash('sha256', $token), $expiresAt);
        $this->resetPasswordMailer->send($email, $token);
        return true;
    }

    public function lister($filtre = '')
    {
        if ($filtre) {
            $stmt = $this->db->prepare(
                "SELECT id, nom, prenom, email, role, actif, date_inscription,
                        nb_commandes, total_achats
                 FROM users WHERE nom LIKE ? OR prenom LIKE ? OR email LIKE ?
                 ORDER BY date_inscription DESC"
            );
            $like = '%' . $filtre . '%';
            $stmt->execute([$like, $like, $like]);
        } else {
            $stmt = $this->db->query(
                "SELECT id, nom, prenom, email, role, actif, date_inscription,
                        nb_commandes, total_achats
                 FROM users ORDER BY date_inscription DESC"
            );
        }
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
