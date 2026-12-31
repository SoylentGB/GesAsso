# AssoManager Core — Spécification technique détaillée du noyau WordPress

ST-CORE-001 | Version 1.0 | Proposition ; décisions du §26 consignées dans les ADR

| Paramètre | Valeur |
|---|---|
| Plugin | `assomanager` |
| Architecture | Modulaire, orientée services |
| Commercialisation | Core gratuit + extension Premium |
| Référence | AssoManager, [cahier des charges V2](cahier-des-charges-v2.md) |
| Périmètre | Une association par installation WordPress |

Le multisite WordPress n'est pas pris en charge pour la première version, en activation réseau comme par site ; voir les [arbitrages produit](cahier-des-charges-v2.md#27-arbitrages-produit).

## 1. Objectif du document

Définir la fondation technique stable des 13 modules : installation, configuration, modules, services communs, autorisations, persistance, API REST, événements, migrations, audit et maintenance. Le noyau technique est distinct des modules métiers gratuits.

- Autonomie sans Premium
- Extensibilité par contrats publics
- Conservation et export des données
- Sécurité et tests dès le départ

## 2. Choix technologiques

| Composant | Technologie |
|---|---|
| CMS / backend | WordPress / PHP orienté objet |
| Autoloading | Composer PSR-4 |
| Données | MySQL/MariaDB, `$wpdb` et repositories |
| API | WordPress REST API |
| Interfaces | Administration native + React |
| Authentification | WordPress |
| Autorisations | Capabilities + politiques métiers |
| Planification | Abstraction WP-Cron, Action Scheduler envisageable |
| Tests | PHPUnit, Jest, Playwright |
| Build JS | `@wordpress/scripts` |

Les versions minimales, branches ciblées et combinaisons de tests sont fixées par la [matrice de compatibilité du cahier des charges §21.1](cahier-des-charges-v2.md#211-matrice-de-compatibilité), référence commune au Core et au Premium. Respecter les standards WordPress, le typage pertinent, la séparation des responsabilités, la validation des données et la gestion explicite des erreurs. Éviter de recréer un framework complet.

## 3. Architecture logicielle

| Couche | Responsabilité |
|---|---|
| Presentation | Administration, portail, formulaires et React |
| Application | Cas d'utilisation et orchestration |
| Domain | Entités, règles métiers, contrats |
| Infrastructure | SQL, fichiers, emails, migrations |
| Integration | WordPress et services externes |

Le domaine ne dépend pas de WordPress ; l'application dépend de contrats ; l'infrastructure implémente les interfaces ; les modules communiquent via contrats ou événements documentés.

## 4. Arborescence du plugin

```text
assomanager/
  assomanager.php
  uninstall.php
  readme.txt
  composer.json
  package.json
  phpunit.xml.dist
  src/
    Core/{Application,Bootstrap,Container,ServiceProvider}.php
    Core/Contracts/
    Modules/{ModuleInterface,ModuleManager,ModuleRegistry,ModuleManifest}.php
    Database/{Connection,MigrationManager,MigrationInterface,SchemaVersion}.php
    Database/Migrations/
    Security/{PermissionManager,RoleManager,AuthorizationService,PolicyInterface}.php
    Security/Policies/
    Events/{EventDispatcher,EventInterface,EventSubscriberInterface,EventRegistry}.php
    Api/{RestManager,Controllers,Requests,Responses}/
    Settings/{SettingsManager,SettingsRepository,SettingsValidator}.php
    Audit/{AuditLogger,AuditRepository,AuditEvent}.php
    Files/{FileStorageInterface,PrivateFileStorage,FileAccessService}.php
    Jobs/{JobDispatcher,JobInterface,Scheduler}.php
    Admin/{AdminManager,MenuManager,AssetManager}.php
    Support/{DateService,Money,UuidGenerator,Result}.php
  modules/
    administration/ members/ memberships/ intranet/ extranet/
    finance/ accounting/ events/ communication/ documents/
    governance/ volunteers/ automation/
  assets/{src,build}/
  templates/ languages/ tests/{Unit,Integration,E2E}/ docs/
```

Les dossiers de modules constituent une cible d'architecture ; seuls les modules du MVP seront implémentés initialement. Les modules Premium seront dans un plugin séparé.

## 5. Bootstrap et cycle de vie

- **Entrée** `assomanager.php` : métadonnées, prérequis, autoloader, hooks et lancement, sans logique métier
- **Démarrage** : prérequis → conteneur → services → modules → dépendances → hooks → routes REST → interfaces
- **Activation** : tables, options, rôles, capacités, version du schéma, modules obligatoires ; idempotence
- **Désactivation** : arrêter les traitements concernés sans supprimer données ni paramètres
- **Désinstallation** : politique explicite, sauvegarde recommandée et conservation réglementaire

## 6. Conteneur de services

Conteneur léger avec dépendances injectées explicitement par constructeur ; pas de service locator universel ni de singletons métiers.

```php
namespace AssoManager\Core\Contracts;

interface ContainerInterface {
    public function get(string $id): object;
    public function has(string $id): bool;
}
```

| Service | Rôle |
|---|---|
| ModuleManager | Modules et dépendances |
| MigrationManager | Schéma SQL |
| PermissionManager | Capabilities |
| AuthorizationService | Politiques métiers |
| EventDispatcher | Événements |
| RestManager | Routes REST |
| SettingsManager | Configuration |
| AuditLogger | Audit |
| FileStorage | Fichiers privés |
| JobDispatcher | Traitements différés |
| DateService | Dates et fuseaux |

## 7. Système de modules

```php
namespace AssoManager\Modules;

interface ModuleInterface {
    public function getId(): string;
    public function getVersion(): string;
    public function register(): void;
    public function boot(): void;
}
```

Manifeste : `id`, `name`, `version`, `description`, `dependencies`, `required_core`, `edition`, `default_enabled`, `capabilities`. `ModuleManager` découvre, valide, trie, active et désactive les modules. Les cycles de dépendances sont refusés ; les modules fondamentaux ne sont pas désactivables. La désactivation conserve les données.

Premium utilise des points d'extension publics sans modifier les classes internes ni contourner les permissions.

## 8. Base de données

Utiliser le préfixe réel `$wpdb->prefix` : par exemple `wp_asm_people`, sans coder `wp_` en dur. Les données métiers volumineuses sont dans des tables dédiées ; les options simples dans l'Options API.

| Table noyau | Usage |
|---|---|
| `asm_modules` | État des modules |
| `asm_migrations` | Historique des migrations |
| `asm_audit_logs` | Audit |
| `asm_jobs` | Tâches asynchrones si nécessaire |

- Clés numériques internes et identifiants publics opaques si nécessaires
- Montants en centimes entiers, jamais en float : 15,00 € = `1500`
- Horodatages techniques UTC, affichage selon fuseau WordPress
- Périodes métier avec bornes explicites
- Relations, index, unicité, transactions et intégrité à documenter

## 9. Migrations

```php
interface MigrationInterface {
    public function up(): void;
    public function down(): void;
}
```

Convention proposée : `202701010001_CreateCoreTables.php`. Le gestionnaire détecte les migrations non appliquées, prend un verrou, exécute dans l'ordre, enregistre les résultats et signale les échecs. Les migrations destructives exigent une procédure spécifique. La méthode `down()` ne constitue pas un rollback automatique de production.

Prendre en compte les limites transactionnelles du DDL MySQL/MariaDB. Étudier `dbDelta()` pour les changements de schéma compatibles. Tester interruptions et reprises.

## 10. Permissions et autorisations

Deux niveaux : capabilities WordPress et politiques métiers par ressource, propriétaire et section. Refus par défaut, contrôle côté serveur, aucun droit fondé sur le seul masquage d'un bouton.

```php
interface AuthorizationServiceInterface {
    public function can(int $userId, string $action, mixed $resource = null): bool;
}
```

- Capacités : `asm_manage_settings`, `asm_view_members`, `asm_create_members`, `asm_edit_members`, `asm_manage_memberships`, `asm_manage_payments`, `asm_view_finances`, `asm_manage_accounting`, `asm_manage_events`, `asm_manage_documents`
- Contrôles dans UI, services, REST, exports et téléchargements
- Fonctions associatives distinctes des rôles WordPress

| Action | Administrateur associatif | Gestionnaire | Adhérent |
|---|---|---|---|
| Configurer | Oui | Non | Non |
| Voir les membres | Oui | Selon périmètre | Sa fiche |
| Modifier membre | Oui | Selon périmètre | Champs autorisés |
| Valider adhésion | Oui | Si autorisé | Non |
| Enregistrer paiement | Si autorisé | Si autorisé | Non |

## 11. API REST

Namespace : `/wp-json/assomanager/v1/`. Contrôleurs dédiés, `permission_callback` sur chaque route, schémas, validation, pagination, erreurs `WP_Error` et vérifications d'autorisation dans les services.

| Méthode | Route | Fonction |
|---|---|---|
| GET | `/system/status` | État |
| GET | `/modules` | Liste |
| GET | `/modules/{id}` | Détail |
| POST | `/modules/{id}/activate` | Activation |
| POST | `/modules/{id}/deactivate` | Désactivation |
| GET/PATCH | `/settings` | Configuration |
| GET | `/me` | Utilisateur courant |
| GET | `/me/permissions` | Permissions effectives |
| GET | `/files/{type}/{id}` | Téléchargement autorisé |

Les routes système, modules et paramètres exigent `asm_manage_settings` ; `/me` et `/me/permissions` exigent une session authentifiée. La liste des modules accepte `page` (défaut 1) et `per_page` (défaut 10, maximum 100) et renvoie `X-WP-Total` et `X-WP-TotalPages`. Les modifications de modules prennent effet au prochain démarrage du Core.

`GET /settings` retourne les paramètres globaux non secrets enregistrés, avec `null` pour les valeurs absentes. `PATCH /settings` accepte un objet JSON dont les clés sont les identifiants de paramètres enregistrés (par exemple `{"association.name":"Mon association"}`). Tous les champs sont validés avant les écritures ; les clés inconnues, les secrets, les valeurs `null` et les types incorrects sont refusés. Une erreur de stockage peut interrompre une modification après certaines écritures.

Exemple d'erreur :

```json
{
  "code": "asm_permission_denied",
  "message": "Accès non autorisé.",
  "data": {"status": 403}
}
```

Sessions WordPress, cookies et nonces REST pour les interfaces intégrées. Un nonce ne remplace pas une autorisation. Les intégrations externes auront une authentification dédiée.

## 12. Événements internes

```php
interface EventDispatcherInterface {
    public function dispatch(EventInterface $event): void;
}
```

- Événements : `core.initialized`, `module.activated`/`deactivated`, `member.created`/`updated`, `membership.created`/`approved`/`expired`, `payment.recorded`/`confirmed`, `document.created`
- Contrat : ID, nom, version, date UTC, ressource, corrélation et données minimales
- Consommateurs idempotents et erreurs surveillées
- Outbox transactionnelle à envisager pour les flux financiers critiques

## 13. Journal d'audit

Table `asm_audit_logs` : `id`, `event_type`, `actor_user_id`, `entity_type`, `entity_id`, `action`, `context` (JSON contrôlé), `created_at` (UTC) et `correlation_id`. Journaliser paramètres, permissions, adhésions, paiements, exports, accès sensibles et modules.

Exclure mots de passe, secrets et copies systématiques de données personnelles ; restreindre l'accès et définir la conservation. Séparer audit et débogage.

## 14. Gestion des fichiers

```php
interface FileStorageInterface {
    public function store(string $sourcePath, string $destination): string;
    public function exists(string $path): bool;
    public function delete(string $path): bool;
    public function read(string $path); // flux
    public function metadata(string $path): array; // mime_type, size
}
```

Entrées refusées : `InvalidArgumentException` ; panne ou fichier illisible : `RuntimeException`. Documents privés hors accès public ou protégés de manière vérifiable ; téléchargement après authentification, identification, autorisation et contrôle d'état.

- Contrôle MIME et extension
- Limites de taille
- Noms générés
- Protection contre path traversal
- Analyse antivirus optionnelle

## 15. Tâches planifiées

Abstraction `JobDispatcher` / `Scheduler` / `JobInterface` / `JobHandler`. Chaque tâche porte ID, type, paramètres, échéance, statut, tentatives et dernière erreur. Prévoir idempotence, verrouillage, retries bornés et supervision. WP-Cron initialement, adaptateur Action Scheduler envisageable.

## 16. Configuration

`SettingsManager` centralise paramètres globaux et par module, validation, permissions et secrets. Options API pour valeurs simples ; tables métiers pour données structurées.

```text
association.name, association.acronym, association.rna,
association.siret, association.address, association.email,
general.currency, general.locale, general.timezone,
memberships.default_duration, memberships.renewal_policy,
security.audit_enabled, security.retention_policy
```

## 17. Interface d'administration

Menu AssoManager : Tableau de bord, Association, Modules, Utilisateurs et permissions, Paramètres, Outils, État du système. React intégré aux pages dédiées avec composants WordPress lorsque pertinents, REST, validation et accessibilité.

Composants partagés : `DataTable`, `FormField`, `SearchInput`, `FilterPanel`, `StatusBadge`, `ConfirmDialog`, `NotificationCenter`, `LoadingState`, `EmptyState`, `ErrorMessage`, `Pagination`.

## 18. Compatibilité Premium

Premium vérifie présence, activation, version et services du Core. Le Core expose interfaces, événements et contrats versionnés ; la licence et la commercialisation restent dans Premium.

```php
interface FeatureManagerInterface {
    public function isAvailable(string $feature): bool;
}
```

Disponibilité de fonctionnalité ≠ permission utilisateur. Après expiration : Core actif, données conservées, fonctions gratuites disponibles, export maintenu et restrictions Premium documentées.

## 19. Sécurité applicative

- Authentification et autorisation systématiques
- Validation des entrées, échappement des sorties, SQL préparé, CSRF
- Protection des uploads et secrets
- Erreurs sans fuite de données
- Contrôles non contournables par les modules
- Export, rectification, effacement applicable et conservation RGPD par module

## 20. Stratégie de tests

| Type | Périmètre |
|---|---|
| Unitaires | Conteneur, modules, dépendances, permissions, événements, objets valeur |
| Intégration | Activation, tables, migrations, rôles, REST, stockage, planification |
| Fonctionnels | Installation, configuration, activation/désactivation, mise à jour, export |
| Sécurité | Anonyme, accès non autorisé, autre utilisateur/section, requêtes malformées, fichiers |

## 21. Performance

Chargement contextuel selon administration, frontend, REST, tâches et WP-CLI. Pagination, index, cache pertinent et analyse des requêtes lentes. Cibles initiales : zéro erreur fatale, zéro accès non autorisé accepté, zéro migration non reproductible et 100 % de réussite des tests critiques. Seuils de temps de réponse à établir par benchmark.

## 22. Installation et mise à jour

- **Installation** : ajout, activation, prérequis, tables, permissions, assistant
- **Assistant** : identité, coordonnées, exercice, adhésions, responsables, modules, vérification
- **Mise à jour** : prérequis, migrations, préservation des données, incompatibilités et version enregistrée ; signaler les interruptions

## 23. Roadmap technique

| Sprint | Livrable |
|---|---|
| 1 | Structure et bootstrap |
| 2 | Conteneur et services |
| 3 | Modules et registre |
| 4 | Base et migrations |
| 5 | Permissions |
| 6 | API REST |
| 7 | Événements |
| 8 | Audit et fichiers |
| 9 | Administration |
| 10 | Tests et stabilisation |

Ces sprints indiquent un ordre de travail, pas une durée contractuelle.

## 24. Critères d'acceptation

- Installation sur WordPress vierge, prérequis et activation idempotente
- Tables, permissions et migrations fonctionnelles
- Modules découverts, dépendances validées, cycles refusés
- Routes REST et fichiers privés sécurisés
- Journal d'audit opérationnel
- Module de démonstration avec service, permission, route et événement
- Désactivation sans perte de données
- Tests critiques réussis et documentation disponible

## 25. Livrables attendus

| Référence | Livrable |
|---|---|
| CORE-001 | Plugin Core |
| CORE-002 | Documentation architecture |
| CORE-003 | Système de modules |
| CORE-004 | Conteneur |
| CORE-005 | Migrations |
| CORE-006 | Permissions |
| CORE-007 | API REST |
| CORE-008 | Événements |
| CORE-009 | Audit |
| CORE-010 | Fichiers |
| CORE-011 | Administration |
| CORE-012 | Tests |
| CORE-013 | Guide développeur |
| CORE-014 | Guide installation |

## 26. Décisions techniques

Les recommandations sont retenues, avec les limites et précisions documentées dans les ADR suivants :

1. [Architecture modulaire en couches](adr/0001-architecture-modulaire.md)
2. [Autoloading PSR-4](adr/0002-autoloading-psr4.md)
3. [Persistance avec `$wpdb` et repositories](adr/0003-persistance-wpdb.md)
4. [Conteneur léger](adr/0004-conteneur-leger.md)
5. [Interface hybride](adr/0005-interface-hybride.md)
6. [API REST native](adr/0006-api-rest-wordpress.md)
7. [Capabilities et politiques métier](adr/0007-autorisations.md)
8. [Dispatcher d'événements](adr/0008-evenements.md)
9. [Migrations versionnées](adr/0009-migrations.md)
10. [Stockage privé](adr/0010-stockage-prive.md)
11. [Tâches planifiées abstraites](adr/0011-taches-planifiees.md)
12. [Outils de test](adr/0012-strategie-tests.md)
13. [Premium indépendant](adr/0013-premium-independant.md)
14. [Montants en centimes entiers](adr/0014-montants-entiers.md)
15. [Horodatages techniques en UTC](adr/0015-horodatages-utc.md)
16. [Core autonome](adr/0016-core-autonome.md)

## 27. Ordre de développement

- **Lot A** : bootstrap, autoloading, conteneur, modules
- **Lot B** : SQL, migrations, paramètres, événements, audit
- **Lot C** : permissions, REST, administration, fichiers
- **Lot D** : tests, documentation, module de démonstration et compatibilité

Le développement des adhérents et cotisations commence après validation de ces fondations.

## 28. Conclusion

Le noyau AssoManager Core doit être autonome, modulaire, sécurisé, maintenable, évolutif, testable et pérenne. Prochaine étape : plan d'implémentation du Lot A avec fichiers d'entrée, bootstrap, autoloading, conteneur, manifeste, gestionnaire de modules et premiers tests.

## Références techniques

- <https://developer.wordpress.org/plugins/>
- <https://developer.wordpress.org/rest-api/>
- <https://developer.wordpress.org/plugins/users/roles-and-capabilities/>
- <https://developer.wordpress.org/plugins/rest-api/controller-classes/>
