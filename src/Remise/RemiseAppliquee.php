<?php

interface RemiseAppliquee
{
  /** Montant de remise entre 0 et $total, sans effet de bord. */
    public function calculer(float $total): float;
}

interface RemiseTemporelle
{
    public function estActive(): bool;
}

final class RemiseNulle implements RemiseAppliquee
{
    public function calculer(float $total): float
    {
        return 0.0;
    }
}

final class RemisePourcentage implements RemiseAppliquee
{
    public function __construct(private float $valeur) {}

    public function calculer(float $total): float
    {
        return $total * ($this->valeur / 100);
    }
}

final class RemiseFixe implements RemiseAppliquee
{
    public function __construct(private float $valeur) {}

    public function calculer(float $total): float
    {
        return min($this->valeur, max(0.0, $total));
    }
}

final class RemiseSpeciale implements RemiseAppliquee
{
    public function __construct(
        private float $valeur,
        private ?int $produitOffert = null,
    ) {}

    public function calculer(float $total): float
    {
        return $total * ($this->valeur / 100);
    }

    public function appliquerAuPanier(array &$panier): void
    {
        if ($this->produitOffert !== null) {
            $panier[$this->produitOffert] = 1;
        }
    }
}

final class RemiseSaisonniere implements RemiseAppliquee, RemiseTemporelle
{
    public function __construct(
        private float $valeur,
        private string $dateDebut,
        private string $dateFin,
    ) {}

    public function calculer(float $total): float
    {
        return $this->estActive() ? $total * ($this->valeur / 100) : 0.0;
    }

    public function estActive(): bool
    {
        $today = date('Y-m-d');
        return $today >= $this->dateDebut && $today <= $this->dateFin;
    }
}

final class CalculateurRemise
{
    public static function depuisType(string $type, float $valeur, array $options = []): RemiseAppliquee
    {
        return match ($type) {
            'pourcent'    => new RemisePourcentage($valeur),
            'fixe'        => new RemiseFixe($valeur),
            'livraison'   => new RemiseNulle(),
            'speciale'    => new RemiseSpeciale($valeur, isset($options['produit_offert']) ? (int) $options['produit_offert'] : null),
            'saisonniere' => new RemiseSaisonniere(
                $valeur,
                $options['debut'] ?? date('Y-m-d'),
                $options['fin'] ?? date('Y-m-d'),
            ),
            default       => new RemiseNulle(),
        };
    }

    public static function appliquer(string $type, float $valeur, float $total, array $options = []): float
    {
        return self::depuisType($type, $valeur, $options)->calculer($total);
    }
}
