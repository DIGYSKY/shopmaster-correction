<?php

interface CategoryPricingStrategy
{
    public function supports(string $categorie): bool;
    public function apply(float $prix, int $quantite): float;
}

final class ElectroniquePricingStrategy implements CategoryPricingStrategy
{
    public function supports(string $categorie): bool { return $categorie === 'electronique'; }
    public function apply(float $prix, int $quantite): float
    {
        if ($quantite >= 10) return $prix * 0.85;
        if ($quantite >= 5) return $prix * 0.92;
        return $prix;
    }
}

final class VetementsPricingStrategy implements CategoryPricingStrategy
{
    public function supports(string $categorie): bool { return $categorie === 'vetements'; }
    public function apply(float $prix, int $quantite): float
    {
        if ($quantite >= 20) return $prix * 0.80;
        if ($quantite >= 10) return $prix * 0.88;
        return $prix;
    }
}

final class AlimentairePricingStrategy implements CategoryPricingStrategy
{
    public function supports(string $categorie): bool { return $categorie === 'alimentaire'; }
    public function apply(float $prix, int $quantite): float
    {
        if ($quantite >= 50) return $prix * 0.75;
        if ($quantite >= 20) return $prix * 0.82;
        if ($quantite >= 10) return $prix * 0.90;
        return $prix;
    }
}

final class LivresPricingStrategy implements CategoryPricingStrategy
{
    public function supports(string $categorie): bool { return $categorie === 'livres'; }
    public function apply(float $prix, int $quantite): float { return $prix; }
}

final class DefaultCategoryPricingStrategy implements CategoryPricingStrategy
{
    public function supports(string $categorie): bool
    {
        return !in_array($categorie, ['electronique', 'vetements', 'alimentaire', 'livres'], true);
    }
    public function apply(float $prix, int $quantite): float
    {
        return $quantite >= 10 ? $prix * 0.90 : $prix;
    }
}

final class ClientPricingService
{
    public function apply(float $prix, string $typeClient): float
    {
        if ($typeClient === 'vip') {
            $prix *= 0.90;
        } elseif ($typeClient === 'pro') {
            $prix *= 0.85;
            $prix /= (1 + PricingConfig::TVA_RATE);
        } elseif ($typeClient === 'revendeur') {
            $prix *= 0.70;
            $prix /= (1 + PricingConfig::TVA_RATE);
        }
        return $prix;
    }
}
