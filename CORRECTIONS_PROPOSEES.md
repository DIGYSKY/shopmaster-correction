# Corrections proposées — ShopMaster

**Lilyan CHAUVEAU** — Bonnes pratiques / SOLID — mai 2026

Analyse basée sur [`CATALOGUE_VIOLATIONS.md`](CATALOGUE_VIOLATIONS.md) et le code source cité. Propositions uniquement : le dépôt n’a pas été modifié.

Structure de chaque point : **emplacement** → **problème** → **résolution**.

---

## 1. SRP — Single Responsibility Principle

### `CommandeManager::creerCommande()` — `src/CommandeManager.php` **21-188**

**Problème**

Une seule méthode enchaîne au moins huit traitements distincts (**23 - 185**) :
- validation utilisateur
- parcours du panier, contrôle stock et calcul du total
- application du code promo
- frais de port et TVA en dur
- INSERT commande + lignes + décrément stock
- alertes stock par `mail()`
- mise à jour du code promo et des stats user
- construction HTML et envoi de deux emails

Toute évolution (nouveau transporteur, règle de remise, schéma BDD, template mail) impose de rouvrir cette méthode. Le README (**35**) interdit même de la modifier sans accord — symptôme d’une responsabilité devenue critique. C’est une violation SRP et un cas de **Divergent Change**.

**Résolution**

Extraire un orchestrateur `OrderCreationService` et des classes à périmètre unique. `CommandeManager` conserve l’API publique mais ne fait plus que déléguer.

| Responsabilité actuelle | Lignes | Classe proposée |
|-------------------------|--------|-----------------|
| Validation user + panier | 23-51 | `OrderValidator` |
| Promo, port, TVA | 53-97 | `CartPricingService` |
| INSERT commande / lignes | 100-114 | `OrderRepository` |
| Stock | 117-125 | `StockService` |
| Alerte stock bas | 127-136 | `StockAlertMailer` |
| Emails confirmation | 153-185 | `OrderConfirmationMailer` |
| Stats utilisateur | 146-151 | `UserStatsUpdater` |

```php
final class OrderCreationService {
    public function create(int $userId, array $panier, array $adresse, string $modePaiement, string $codePromo = ''): array {
        $user  = $this->validator->assertActiveUser($userId);
        $lines = $this->validator->buildCartLines($panier);
        $pricing = $this->pricing->compute($lines, $adresse, $codePromo);
        if (!$pricing['ok']) return $pricing;

        $orderId = $this->orders->insert($userId, $pricing, $adresse, $modePaiement);
        $this->stock->decrementForOrder($orderId, $lines);
        $this->stockAlerts->notifyIfLow($lines);
        $this->promos->markUsed($pricing['promo'] ?? null);
        $this->userStats->increment($userId, $pricing['total_final']);
        $this->mailer->sendConfirmation($user, $pricing, $lines);

        return ['ok' => true, 'commande_id' => $orderId, 'ref' => $pricing['ref'], 'total' => $pricing['total_final']];
    }
}
```

Chaque service devient testable isolément (mock du mailer, BDD en mémoire, etc.).

---

### `CommandeManager::getStats()` — **273-307**

**Problème**

`getStats()` agrège des indicateurs commandes (CA total, nb commandes, en attente — **274-281**, **294-298**) mais exécute aussi une requête « meilleur produit » (**283-291**) qui joint `commande_lignes`, `produits` et `commandes`. Cette requête relève du domaine **produit / ventes**, pas des commandes : **Feature Envy**. Le commentaire ligne 283 le reconnaît explicitement.

**Résolution**

- `CommandeManager::getStats()` ne retourne que les métriques liées aux commandes.
- Nouvelle méthode `ProduitManager::getMeilleurVendeur()` avec la requête déplacée.
- Dans `index.php`, case `admin` (**144-147**) : `$stats = $cm->getStats(); $top = $pm->getMeilleurVendeur();` passés au template.

---

### `CommandeManager::genererFacture()` — **311-336**

**Problème**

La méthode assemble une chaîne HTML (`<html>`, `<table>`, `number_format` — **318-334**) alors que son rôle attendu est métier (récupérer commande, lignes, client). Tout changement de charte graphique ou passage au PDF impose de modifier une classe « manager ». Mélange **présentation / domaine**.

**Résolution**

- `getFactureData(int $cmdId): ?array` — données brutes (commande, lignes, client).
- `InvoiceHtmlRenderer::render(array $data): string` ou template `templates/facture.php` — markup uniquement.

---

### `UserManager::inscrire()` — **21-78**

**Problème**

Quatre raisons de modification distinctes dans une méthode (déjà listées lignes **17-20**) :
1. règles de validation email / mdp
2. INSERT en base
3. email de bienvenue via `mail()`
4. initialisation `$_SESSION`

Un changement de politique mot de passe ou de fournisseur SMTP impacte toute la méthode.

**Résolution**

`inscrire()` devient un coordinateur : `RegistrationValidator` → `UserRepository` → `WelcomeMailer` → `SessionManager`. Chaque composant expose une seule raison de changer.

---

### `UserManager::connecter()` — **80-104**

**Problème**

La méthode vérifie le couple email/mdp (**81-89**), met à jour `derniere_connexion` (**92-94**) et remplit la session (**96-101**). L’authentification (qui est l’utilisateur ?) et la gestion de session (comment le maintenir connecté ?) sont deux problèmes différents. Impossible de réutiliser l’auth pour une API token sans traîner la session.

**Résolution**

- `Authenticator::authenticate($email, $password)` — retourne `['ok', 'user']` ou erreur.
- `SessionManager::login($user)` — seul responsable de `$_SESSION`.
- `UserManager::connecter()` enchaîne les deux.

---

### `UserManager::getProfil()` — **112-136**

**Problème**

Après chargement du user (**113-117**), la méthode exécute une requête sur `commandes` (**119-125**) et un `SUM` / `COUNT` (**128-133**). `UserManager` connaît le schéma des commandes : couplage fort et **Feature Envy** vers le domaine commande.

**Résolution**

- `UserManager` ne charge que l’utilisateur (sans mot de passe).
- `CommandeManager::getCommandesUser($uid)` et `getStatsUtilisateur($uid)` reprennent les requetes **119-133**.
- `getProfil()` les appelle via injection (interface si besoin de casser la dépendance circulaire).

---

### `UserManager::changerMdp()` / `demanderReinitialisationMdp()` — **155-204**

**Problème**

- `changerMdp` : logique métier correcte (**156-168**) mais envoi mail inline (**170-179**), même pattern que `inscrire`.
- `demanderReinitialisationMdp` : le token est concaténé dans `users.notes` (**195-196**) avec le préfixe `reset:` — contournement documenté comme « solution temporaire ». Risques : écrasement des notes, pas d’invalidation propre, fuite si les notes sont affichées ailleurs.

**Résolution**

- `PasswordChangeMailer` pour les deux flux mail.
- Table dédiée `password_reset_tokens` (hash du token, expiration, `used_at`) + `ResetTokenRepository::store()` / `consume()`.

---

### `RapportManager::genererRapportMensuel()` — **23-145**

**Problème**

Une méthode en trois phases non séparées :
1. **Collecte** — sept requêtes SQL (CA, remises, top produits, nouveaux clients, statuts — **27-88**) ;
2. **Formatage** — construction manuelle du CSV (**91-114**) ;
3. **Distribution** — MIME multipart et `mail()` (**116-134**).

Modifier le destinataire, ajouter du JSON ou changer une métrique oblige à toucher la même méthode (**Divergent Change**, commentaire **8-10**).

**Résolution**

```
MonthlyMetricsCollector::collect($annee, $mois) → array
CsvMonthlyReportFormatter::format($metrics) → string
ReportMailer::sendMonthly($annee, $mois, $csv) → void
```

`genererRapportMensuel()` ne fait qu’enchaîner ces trois étapes.

---

### `scripts/rapport_mensuel.py` — **39-152**, **156-188**

**Problème**

`faire_rapport(m, a)` :
- lit la BDD (**51-80**) ;
- construit le CSV (**83-93**) ;
- écrit `/tmp/...` (**96-99**) ;
- envoie l’email SMTP (**101-138**, erreur seulement `print` **137-138**) ;
- sauvegarde aussi du JSON (**140-150**).

`analyser_tendances()` mélange requêtes SQL (**169-174**), calcul de variation (**184-186**) et `print` (**179-181**).

**Résolution**

Fonctions à responsabilité unique + `faire_rapport(mois, annee, conn)` avec connexion injectée (plus de `global conn` **28**). En cas d’échec SMTP : logger et propager l’exception, ne pas faire croire que le rapport est parti.

---

## 2. OCP — Open/Closed Principle

### `ProduitManager::calculerPrix()` — **17-50**

**Problème**

Cascade `if/elseif` sur `$produit['categorie']` (**21-35**) puis sur `$typeClient` (**38-47**). Ajouter la catégorie `maison` ou une remise `association` = modifier cette méthode et risquer une régression sur les catégories existantes. Les tests lignes **70-74** de `tests.php` documentent déjà la fragilité.

**Résolution**

Pattern **Strategy** : une interface par axe (catégorie, type client), enregistrement dans un tableau. Nouvelle règle = nouvelle classe, sans toucher `calculerPrix()`.

```php
foreach ($this->categoryStrategies as $strategy) {
    if ($strategy->supports($produit['categorie'])) {
        $prix = $strategy->apply($prix, $quantite);
        break;
    }
}
return round($this->clientPricing->apply($prix, $typeClient), 2);
```

---

### `CalculateurRemise::appliquer()` — **240-268**

**Problème**

Le `switch ($type)` recopie la logique des classes `RemisePourcentage`, `RemiseFixe`, `RemiseSpeciale` (**163-237**), y compris la modification de `$_SESSION` (**253-255**). Deux chemins pour le même comportement : maintenance double et risque de divergence.

**Résolution**

Factory qui instancie la bonne implémentation de `RemiseAppliquee`, puis appelle uniquement `calculer($total)`. Le `switch` ne vit que dans la factory (un seul endroit à étendre).

---

### `RapportManager::rapportProduits()` — **148-187**

**Problème**

Branche `if ($format === 'csv')` / `elseif json` / `else html` (**161-186**). Chaque format mélange récupération des données (**149-158**, commune) et sérialisation. Format XML = nouveau `elseif`.

**Résolution**

`ProductReportFormatter` par format ; `rapportProduits($format)` résout le formatter dans un registre. Les données sont chargées une fois, le format choisi à l’exécution.

---

### `index.php` — `switch($action)` — **18-197**

**Problème**

Fichier unique = routeur + contrôleur + logique métier (panier **40-68**, calcul total **57-66**). ~180 lignes, 15 `case`. Nouvelle route = modifier ce fichier et augmenter le risque de régression sur les routes existantes.

**Résolution**

- `bootstrap.php` : création des dépendances (DIP).
- `Router` : map `action → callable` ou classe `*Action`.
- `index.php` réduit à `session_start()`, chargement bootstrap, `dispatch()`.

---

## 3. LSP — Liskov Substitution Principle

### Hiérarchie `Remise` — `src/ProduitManager.php` **140-207**

**Problème**

Le contrat implicite de `calculer($total)` est : *retourner un montant de remise*. Or :

| Classe | Lignes | Comportement réel |
|--------|--------|-------------------|
| `Remise` | **149-152** | retourne toujours `0` — les sous-classes semblent optionnelles |
| `RemiseFixe` | **176-183** | si `$total < $valeur`, retourne `$total` et non `$valeur` — surprise pour l’appelant |
| `RemiseSpeciale` | **200-207** | modifie `$_SESSION['panier']` **et** retourne un pourcentage — effet de bord caché |

Un appelant qui traite toutes les remises via `Remise $r` ne peut pas supposer un comportement uniforme : violation LSP.

**Résolution**

1. Interface `RemiseAppliquee` avec contrat documenté : retour ∈ [0, $total], pas d’effet de bord.
2. `RemiseNulle` pour le cas par défaut (supprimer la classe de base qui « ne fait rien »).
3. `RemiseFixe::calculer` → `return min($this->valeur, max(0.0, $total));`
4. `RemiseSpeciale` : `calculer()` pur ; `appliquerAuPanier(array &$panier)` appelé explicitement par l’orchestrateur de commande.

---

## 4. ISP — Interface Segregation Principle

### `RemiseSaisonniere` — **210-237**

**Problème**

`estActive()` (**233-235**) n’a de sens que pour les remises bornées dans le temps, mais vit dans une hiérarchie commune à toutes les `Remise`. `$zoneGeo` (**216**) est déclaré « pour plus tard » et jamais lu — bruit et fausse promesse d’API.

**Résolution**

- `RemiseAppliquee` : `calculer()` uniquement.
- `RemiseTemporelle` : `estActive()` — implémentée seulement par `RemiseSaisonniere`.
- Supprimer `$zoneGeo` jusqu’à existence d’une règle métier.

### `tests/tests.php` — **65-74**

**Problème**

Les tests construisent `['prix' => 100, 'categorie' => 'electronique']` au lieu d’un enregistrement produit réel. Si `calculerPrix()` commence à utiliser `tva`, `stock` ou `ref`, les tests restent verts à tort.

**Résolution**

Fixture en BDD ou factory ; appeler `calculerPrix($pm->getById($id), $qte)`.

---

## 5. DIP — Dependency Inversion Principle

### Dépendances concrètes

**Problème**

| Symptôme | Où | Conséquence |
|----------|-----|-------------|
| `global $db` | `CommandeManager` **15-18**, `UserManager` **10-14**, `RapportManager` **16-18** | tests impossibles sans charger tout `config/db.php` ; couplage à l’état global |
| `mail()` | `CommandeManager` **134-135**, **178-179** ; `UserManager` **64-68**, etc. | pas de mock ; échec silencieux si SMTP absent |
| `session_start()` dans constructeur | `UserManager` **13** | effet de bord dès `new UserManager()` ; ordre d’initialisation fragile |
| `new XManager()` | `index.php` **11-13** | pas de composition root ; impossible de substituer des implémentations |
| `conn` globale + mot de passe en clair | `rapport_mensuel.py` **26-28** | credentials dans le repo ; tests non déterministes |

**Résolution**

- Dépendre de `PDO` et `MailerInterface` injectés au constructeur.
- `session_start()` une fois dans `index.php` ou `SessionManager::ensureStarted()`.
- `bootstrap.php` : seul endroit qui fait `new` et câble les implémentations concrètes.
- Python : `os.environ['SMTP_PASS']` ; passer `conn` en paramètre.

```php
interface MailerInterface {
    public function send(string $to, string $subject, string $body, array $headers = []): bool;
}

final class LoggingMailer implements MailerInterface {
    public function __construct(private MailerInterface $inner) {}
    public function send(...): bool {
        $ok = $this->inner->send(...);
        if (!$ok) logErreur('Échec envoi email', $to);
        return $ok;
    }
}
```

`LoggingMailer` uniformise le traitement des échecs (aujourd’hui `logErreur` seulement dans `connecter`, ligne **87**).

---

## 6. Code smells

### Feature Envy

**Problème** : une méthode utilise intensivement les données d’un autre module plutôt que les siennes.

| Cas | Lignes | Détail |
|-----|--------|--------|
| Top produit | `CommandeManager` **283-291** | JOIN produits / lignes dans un manager commandes |
| Profil + commandes | `UserManager` **119-133** | SQL sur table `commandes` |
| Rapport multi-domaines | `RapportManager` **27-73** | métriques commandes, produits et users |
| SQL en vue | `commande_detail.php` **13-16** | `global $db` + SELECT user dans le template |

**Résolution** : chaque donnée est chargée par le manager ou le contrôleur du domaine concerné ; la vue n’a que des variables prêtes à afficher.

---

### Shotgun Surgery — TVA et frais de port

**Problème**

La règle « TVA 20 % » et « port gratuit dès 50 € » est recopiée à plusieurs endroits avec des formulations différentes :

- `define('TVA', 0.20)` — `config/db.php` **76** ;
- `$totalFinal / 1.20` — `CommandeManager.php` **96-97** ;
- `htToTtc($ht, 0.20)` — `helpers.php` **36-48** ;
- `fraisPort()` avec `50`, `4.90`, `9.90` — `helpers.php` **73-76** ;
- recalcul `$fp` dans la vue — `commande_detail.php` **103-106** ;
- `fraisPort($totalPanier)` — `index.php` **67**.

Changer le taux ou le seuil exige une chasse aux occurrences — risque d’incohérence panier / commande / facture.

**Résolution**

`PricingConfig` centralise les constantes (en s’appuyant sur les `define` existants). Tous les calculs passent par `fraisPort()`, `ttcToHt()`, `htToTtc()` avec `PricingConfig::TVA_RATE`.

---

### Primitive Obsession

**Problème**

- Adresse = tableau `['adresse', 'ville', 'cp', 'pays']` — `CommandeManager` **111**, `index.php` **77-82** : pas de validation structurelle.
- Montants en `float` sans devise.
- Statut commande = `string` libre — `changerStatut` **192-193** : faute de frappe possible (`'valide'` vs `'validee'`).

**Résolution** (phase DDD, catalogue session 3)

`Address`, `Money`, `enum OrderStatus` aligné sur `getStatuts()` — `helpers.php` **80-89**.

---

### Nommage et magic numbers

**Problème**

Noms non explicites (`f()`, `$r1`, `$u`, `$ok/$ko`) obligent à lire le corps pour comprendre. Valeurs littérales (`14` jours retour — `commande_detail.php` **145**, `86400` **144**, `6` caractères mdp — `UserManager` **26**) sans lien sémantique.

**Résolution**

Renommer (`formatMontant`, `$caRow`, `$passed`) ; regrouper les constantes dans `PricingConfig` (`RETURN_WINDOW_DAYS`, `MIN_PASSWORD_LENGTH`, `SECONDS_PER_DAY`).

---

### Commentaires et erreurs silencieuses

**Problème**

- TODO non traités : `db.php` **70**, `helpers.php` **51**.
- `except Exception: print(...)` — `rapport_mensuel.py` **137-138** : le script continue comme si l’envoi avait réussi.
- `mail()` sans vérification du retour — `CommandeManager` **134-135** : alerte stock peut échouer sans trace.

**Résolution**

Traiter les TODO ou les supprimer ; politique d’erreur explicite (`raise`, `LoggingMailer`) ; ne jamais avaler une exception métier critique.

---

## 7. Tests — `tests/tests.php`

**Problème**

| Point | Lignes | Impact |
|-------|--------|--------|
| BDD fichier réel | **113-171** | tests non reproductibles ; pollution de `shopmaster.db` |
| Nettoyage manuel | **167-171** | si un test plante, données fantômes |
| Pas de test `RemiseSpeciale` | — | effet de bord session non détecté |
| `// BUG connu` prix PRO | **79-82** | test faible (`assert_true($prixPro < 100)`) qui masque le bug |
| Framework maison | **21-41** | pas de rapports CI standard |

**Résolution**

- PHPUnit + `PDO('sqlite::memory:')` en `setUp`.
- `FakeMailer` implémentant `MailerInterface`.
- Test explicite : après refactor LSP, `calculer()` ne touche pas `$_SESSION`.
- Corriger le calcul PRO et assert sur la valeur attendue (`70.83`).
