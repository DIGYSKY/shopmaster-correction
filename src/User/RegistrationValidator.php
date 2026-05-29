<?php

final class RegistrationValidator
{
    public function validate(array $data): array
    {
        if (empty($data['email']) || !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'msg' => 'Email invalide'];
        }
        if (empty($data['mdp']) || strlen($data['mdp']) < PricingConfig::MIN_PASSWORD_LENGTH) {
            return ['ok' => false, 'msg' => 'Mot de passe trop court (' . PricingConfig::MIN_PASSWORD_LENGTH . ' caractères min)'];
        }
        if ($data['mdp'] !== ($data['mdp2'] ?? '')) {
            return ['ok' => false, 'msg' => 'Les mots de passe ne correspondent pas'];
        }
        if (empty($data['nom']) || empty($data['prenom'])) {
            return ['ok' => false, 'msg' => 'Nom et prénom obligatoires'];
        }
        return ['ok' => true];
    }
}
