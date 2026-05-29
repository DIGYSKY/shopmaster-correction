# ShopMaster — Version corrigée (SOLID / Clean Code)

Application de gestion de commandes — refactorisation pédagogique du projet `shopmaster/`.

## Prérequis

- PHP 8.0+
- SQLite 3
- Python 3.10+ (scripts de rapport)

## Installation

```bash
php scripts/init_db.php
php -S localhost:8000
```

## Architecture (corrections appliquées)

```
bootstrap.php          Composition root (DIP)
config/PricingConfig.php   Constantes TVA / port centralisées
src/Mail/              MailerInterface + adaptateurs
src/Order/             SRP creerCommande (OrderCreationService, …)
src/User/              SRP inscription / reset token
src/Pricing/           OCP calculerPrix (Strategy)
src/Remise/            LSP + OCP remises
src/Report/            SRP rapports mensuels + OCP formats
src/Presentation/      Facture HTML hors manager
```

## Tests

```bash
php tests/tests.php
```

## Différences principales vs `shopmaster/`

- Injection `PDO` et `MailerInterface` (plus de `global $db` / `mail()` direct)
- `creerCommande()` délégué à `OrderCreationService`
- `getStats()` sans logique produit ; `getMeilleurVendeur()` dans `ProduitManager`
- Hiérarchie `Remise` conforme LSP
- `password_reset_tokens` à la place du champ `notes`
- Script Python découpé + variables d'environnement SMTP
