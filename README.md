# GesAsso
Module WordPress de gestion d'une association loi 1901.

## Documentation

- [Cahier des charges V2](docs/cahier-des-charges-v2.md)
- [Spécification technique du Core](docs/specification-technique-core.md)
- [Plan d'organisation du développement](docs/plan-de-developpement.md)
- [Phase 9 : Premium, licences, expiration et paiement en ligne (proposition)](docs/specification-phase-9-premium.md)
- [Matrice de compatibilité WordPress / PHP / MySQL-MariaDB](docs/cahier-des-charges-v2.md#211-matrice-de-compatibilité)
- [Architecture actuelle](#architecture)
- [Guide d'installation et de mise à jour](#installation-et-mise-à-jour)
- [Guide développeur et conventions](#développement-et-conventions)

## Notes de version provisoires — 0.1.0

Version de développement, non validée pour la production. Le Core comprend
notamment les migrations, les permissions, le journal d'audit, le stockage privé,
les services d'adhérents et de cotisations, ainsi que des interfaces
d'administration, d'événements et de documents. Le portail adhérent et ses
limites sont décrits ci-dessous. Le Core ne nécessite pas Premium.

Avant publication, restent notamment à réaliser et documenter :

- les tests de sécurité en environnement WordPress et la revue des accès,
  téléchargements, exports, sauvegardes et restaurations ;
- l'examen RGPD des traitements et des procédures d'information, d'accès,
  de rectification, d'effacement et de conservation. La désinstallation
  conserve les données et le paramètre de conservation ne constitue pas une
  purge automatique ni une garantie de conformité ;
- des benchmarks sur des données synthétiques représentatives, avec versions,
  configuration, volumétrie, charge, latences et ressources mesurées, puis la
  définition de seuils et la vérification des requêtes lentes ;
- les parcours clavier et lecteur d'écran et les contrôles d'accessibilité
  visant WCAG 2.2 AA sur les interfaces réelles ;
- les tests de la matrice de compatibilité complète et une installation ainsi
  qu'une mise à jour depuis l'artefact distribuable.

Ces points ne sont pas validés par les seuls tests automatisés du dépôt ; aucune
conformité juridique ou d'accessibilité n'est revendiquée.

Contrôle local du 31 décembre 2026 : sur Node.js 24.22.1, les huit tests
JavaScript et le build réussissent ; ESLint échoue sur des diagnostics existants.
Les tests PHP n'ont pas été exécutés : l'installation des dépendances de
développement Composer n'a pas abouti et aucune base de test n'était disponible.

## Architecture

La [spécification technique](docs/specification-technique-core.md) décrit
l'architecture cible ; les [ADR](docs/adr/) expliquent les décisions. Le code
présent dans le dépôt ne réalise pas nécessairement toutes les fonctionnalités
prévues. Le Core est autonome et ne requiert pas de plugin Premium.

| Partie | Responsabilité actuelle |
|---|---|
| `assomanager/assomanager.php` | Prérequis, hooks WordPress, activation et démarrage |
| `src/Core/` | Bootstrap, conteneur et composition explicite des services |
| `src/Modules/` | Découverte, validation des dépendances et état des modules |
| `src/Database/` | Migrations et historique, avec le préfixe WordPress |
| `src/Security/`, `src/Settings/`, `src/Audit/`, `src/Files/`, `src/Events/` | Services transverses et contrats |
| `src/Members/`, `src/Memberships/` | Services et persistance des personnes, adhésions et paiements |
| `src/Rest/`, `src/Admin/`, `src/Portal/` | Adaptateurs REST et interfaces WordPress |
| `assets/src/`, `admin/`, `portal/` | Code JavaScript des interfaces ; le bundle React est généré dans `assets/build/` |
| `tests/` | Tests PHP ; les tests JavaScript sont à côté du code dans `assets/src/lib/` |

Les chemins `src/`, `assets/`, `admin/` et `portal/` ci-dessus sont relatifs à
`assomanager/`. L'entrée WordPress vérifie les prérequis puis lance le bootstrap
sur `plugins_loaded`. Celui-ci applique les migrations si nécessaire, compose
les services via `ServiceProvider`, démarre les modules et enregistre les routes
REST et les interfaces. Les contrôleurs et services utilisent les autorisations ;
les repositories accèdent aux tables via `$wpdb`. Les points d'extension et
contrats effectivement disponibles sont détaillés dans le guide ci-dessous.

## Installation et mise à jour

### Prérequis

Prévoir un site WordPress **non multisite** en HTTPS, WordPress 7.0 au minimum,
PHP 64 bits 8.3 ou supérieur, `mysqli`, et MySQL 8.4 ou MariaDB 10.11 avec
InnoDB et `utf8mb4`. Consulter la [matrice de compatibilité](docs/cahier-des-charges-v2.md#211-matrice-de-compatibilité)
pour les branches ciblées : les versions supérieures ne sont pas toutes garanties.
Le compte de base de données doit pouvoir créer et modifier les tables. Pour les
fichiers privés, prévoir aussi `fileinfo` et un répertoire protégé
([configuration](#fichiers-privés)). Le plugin vérifie PHP, WordPress,
le multisite et son autoloader à l'activation ; vérifier les autres prérequis
auprès de l'hébergeur.

### Préparer et installer le plugin

Depuis une copie du dépôt, sur une machine disposant de Composer 2 et Node.js 24,
exécuter à la racine :

```sh
composer install --working-dir=assomanager --no-dev --optimize-autoloader
npm ci --ignore-scripts
npm run build
```

Copier le dossier `assomanager/` ainsi préparé dans `wp-content/plugins/` du site,
avec `vendor/` et `assets/build/` ; ne pas copier le dépôt entier comme plugin.
Activer **AssoManager Core** dans **Extensions** avec un compte administrateur.
L'activation crée les tables et installe la capacité de gestion des paramètres ;
elle peut être relancée sans supprimer les données. Dans **AssoManager →
Assistant d'installation**, renseigner l'identité, les coordonnées, l'exercice,
les adhésions et les modules, puis vérifier et terminer. Le nom et le courriel
sont nécessaires pour terminer. L'étape Responsables est en lecture seule.

Vérifier que le menu et l'assistant sont accessibles, que les pages affichent
leur contenu et qu'aucune erreur de migration n'est signalée. Si les pages
n'affichent que leur titre, vérifier la présence de `assets/build/admin.js` et
`assets/build/admin.asset.php`. En cas de refus d'activation, vérifier les
prérequis et `assomanager/vendor/autoload.php`.

### Mise à jour, reprise et désinstallation

Avant toute mise à jour, sauvegarder la base, le dossier privé et les fichiers du
site, puis vérifier la compatibilité et essayer la mise à jour sur une copie.
Remplacer le dossier du plugin par une version préparée avec son autoloader et
son bundle, puis ouvrir l'administration avec un compte autorisé à activer les
extensions pour déclencher les migrations. Vérifier les notifications et le
fonctionnement du site avant de le remettre en service.

Si une migration est en cours, attendre puis réessayer ; en cas d'échec, consulter
`<préfixe WordPress>asm_migrations`, corriger la cause et recharger
l'administration ou réactiver le plugin. Voir [Migrations et reprise](#migrations-et-reprise).
La désactivation et la désinstallation conservent les données et réglages : ne
pas confondre désinstallation et purge. Toute suppression manuelle exige une
sauvegarde et une procédure tenant compte des obligations de conservation.

### Portail adhérent

Ajouter le shortcode `[assomanager_portal]` à une page WordPress. Le visiteur
doit se connecter avec son compte lié à une fiche adhérent : il peut alors
modifier ses coordonnées, consulter ses adhésions, cotisations et reçus, et
demander un renouvellement. Le mot de passe reste géré par WordPress. Un compte
non lié doit contacter l'association ; une liaison proposée doit être confirmée
par le titulaire. Exclure les pages et réponses authentifiées des caches publics.
L'API `GET /assomanager/v1/me/dues/{id}` permet au titulaire de consulter le
montant, le solde, le statut et les paiements d'une cotisation avant règlement ;
une cotisation absente ou appartenant à une autre personne renvoie une erreur 404.

## Développement et conventions

Prérequis : PHP 8.3 minimum (branches prises en charge : 8.3, 8.4, 8.5), Composer 2,
extensions PHP `mbstring` et `xml`, Node.js 24 LTS et npm. Exécuter les commandes
depuis la racine du dépôt, dans un shell POSIX (Linux, macOS ou WSL).

```sh
composer install
npm ci --ignore-scripts
composer validate --strict
composer check
npm run lint:js
npm run test:js
npm run build
composer audit --locked
npm audit
```

`composer check` exécute PHPCS et PHPStan, pas PHPUnit. Pour lancer `composer test`,
préparer également l'autoloader du plugin, les sources WordPress et une base
dédiée comme indiqué dans [Migrations et reprise](#migrations-et-reprise).
`npm run start` reconstruit le bundle en mode développement à chaque modification.

Les fichiers `composer.lock` et `package-lock.json` sont versionnés pour utiliser
les mêmes dépendances en local et en CI. Ne pas versionner `vendor/`,
`node_modules/`, les caches ou les fichiers générés.

### Plugin Core

Le plugin se trouve dans `assomanager/`. Générer son autoloader séparément de
celui de l'outillage racine :

```sh
composer install --working-dir=assomanager --no-dev --optimize-autoloader
```

Distribuer le dossier `assomanager/` avec son dossier `vendor/` généré. Sans
autoloader, ou si PHP 8.3 et WordPress 7.0 ne sont pas disponibles, le plugin
refuse l'activation et affiche une erreur dans l'administration. Le multisite,
y compris l'activation réseau, n'est pas pris en charge.

Le Core crée les tables préfixées `asm_migrations` et `asm_modules` à
l’activation, puis applique les évolutions lors du prochain accès à
l’administration par un utilisateur autorisé à activer les extensions.
L’option `asm_schema_version` évite toute migration lorsque
le schéma est à jour ; les visites publiques ne déclenchent pas de mise à jour.
Aucune tâche n’est planifiée. Activation,
désactivation et désinstallation ne suppriment aucune donnée ni aucun réglage ;
prévoir une sauvegarde et respecter les obligations de conservation avant toute
suppression manuelle.

### Modules

Au démarrage, le Core découvre les fichiers locaux de confiance
`assomanager/modules/<id>/manifest.json`, par ordre de chemin. Leur classe doit
être disponible via un autoloader de confiance et implémenter
`AssoManager\Modules\ModuleInterface` avec un constructeur sans argument :

```json
{
  "id": "exemple",
  "name": "Exemple",
  "description": "Exemple de module",
  "version": "1.0.0",
  "required_core": "0.1.0",
  "dependencies": [],
  "edition": "free",
  "default_enabled": true,
  "capabilities": [],
  "class": "Exemple\\Module"
}
```

Les identifiants sont composés de minuscules, chiffres et tirets (191 caractères
maximum) ; les versions
utilisent le format numérique `major.minor.patch`. Le manifeste, la classe et
les dépendances sont validés avant le démarrage. Une dépendance absente ou
inactive, ou un cycle, provoque une exception explicite avant tout appel à
`register()` ou `boot()`. Les dépendances sont enregistrées avant leurs
dépendants, puis tous les modules retenus sont démarrés dans le même ordre.

`ModuleManager` accepte un `ModuleStateStoreInterface` et une liste de modules
fondamentaux définie par le Core. L'état explicite prime sur `default_enabled` ;
l'activation exige des dépendances actives et la désactivation est refusée pour
un module fondamental ou requis par un module actif. Ces opérations ne suppriment
aucune donnée et ne retirent pas les hooks déjà enregistrés. Le stockage fourni
est `DatabaseModuleStateStore` : les états explicites survivent aux requêtes dans
`asm_modules`, sans enregistrer ni écraser les valeurs par défaut du manifeste.
`MemoryModuleStateStore` reste disponible pour les usages sans base de données.

### Migrations et reprise

Les migrations de confiance implémentent `AssoManager\Database\MigrationInterface`
et sont enregistrées explicitement dans `ServiceProvider`, sous une clé unique
`YYYYMMDDNNNN_NomDeMigration`. Elles sont exécutées dans l’ordre lexical ;
incrémenter aussi `ServiceProvider::SCHEMA_VERSION` lors de l’ajout d’une migration.
Une migration appliquée ne doit plus être modifiée.

Le gestionnaire utilise le préfixe réel `$wpdb->prefix` et un verrou MySQL/MariaDB
`GET_LOCK`, propre à la base et au préfixe, sans attente ni expiration arbitraire.
Il faut une connexion directe et stable au même serveur pendant toute la
migration (pas de pool transactionnel, ni de reconnexion dans `up()`).
Le verrou survit aux commits implicites du DDL et est libéré à la fermeture de
la connexion. Si une mise à jour est en cours, les autres requêtes ne démarrent
pas les modules sur un schéma partiellement modifié.

`asm_migrations` conserve une ligne par tentative : version, état
`running`/`applied`/`failed`/`interrupted`, début et fin UTC et détail d’échec
réservé à la maintenance. Au prochain essai, les tentatives laissées `running`
sont marquées `interrupted`, les succès sont ignorés et les autres sont rejoués.
Les erreurs SQL sont remontées, jamais assimilées à un succès ou à un état de
module absent. Aucun détail SQL n’est affiché dans les notifications publiques.
Les tables utilisent InnoDB, des clés internes numériques et des identifiants
de module uniques ; l’historique est indexé par version et état. Il n’y a pas de
clé étrangère vers les manifestes, qui restent des fichiers.

Avant une mise à jour, sauvegarder la base. Après un échec, consulter l’historique,
corriger la cause et recharger l’administration (ou réactiver le plugin).
Chaque `up()` **doit être idempotent après chaque instruction**, car MySQL/MariaDB
ne permettent pas d’annuler globalement le DDL. La création initiale utilise
`CREATE TABLE IF NOT EXISTS` ; `dbDelta()` n’est pas nécessaire pour ces tables
neuves, et reste à évaluer pour les futures altérations compatibles. Ne pas
modifier manuellement un schéma sans migration suivie. `down()` n’est jamais
appelé automatiquement ; la suppression des tables Core est volontairement
refusée et exige une procédure de maintenance destructive, sauvegardée et validée.

Les tests d’intégration utilisent PHPUnit et la vraie classe `wpdb`, deux
connexions concurrentes et un processus interrompu après un DDL. Prévoir une
base **dédiée aux tests** et les sources de WordPress 7.0, sans installation de
site nécessaire :

```sh
composer install --working-dir=assomanager --no-dev --optimize-autoloader
ASM_TEST_WORDPRESS=/chemin/vers/wordpress ASM_TEST_DB_NAME=asm_tests composer test
```

Les variables facultatives `ASM_TEST_DB_HOST`, `ASM_TEST_DB_USER` et
`ASM_TEST_DB_PASSWORD` configurent la connexion (par défaut `127.0.0.1`, `root`,
mot de passe vide). Les tests créent puis suppriment uniquement leurs tables
sous un préfixe aléatoire `asmtest_…`. Ils ne doivent jamais viser une base de
production.

### Paramètres

`SettingsManager`, enregistré dans le conteneur, gère les valeurs simples
globales (`global`) ou propres à un module (son identifiant). Les clés du Core
sont celles de la [spécification](docs/specification-technique-core.md#16-configuration).
Les valeurs absentes retournent `null` ; les types acceptés sont `string`,
`integer` et `boolean`, sans conversion implicite. Chaque option est conservée
séparément, sans autoload, et reste présente après désactivation.

Les modules enregistrent leurs définitions à chaque construction du service
avant de les utiliser : `register($moduleId, $cle, $type, $validation)` accepte
un prédicat facultatif retournant `true`. `get($moduleId, $cle)` et
`set($moduleId, $cle, $valeur)` refusent les clés inconnues, les valeurs
invalides et les utilisateurs dépourvus de `asm_manage_settings`. Ce contrôle
s'applique aussi aux lectures : les traitements sans utilisateur doivent
prévoir explicitement leur contexte d'autorisation. La capacité est accordée
une fois au rôle administrateur WordPress à l'activation ou lors de la première
mise à niveau par un administrateur ; son retrait ultérieur est respecté.
Les autres capacités ne sont pas attribuées automatiquement.

Les secrets ne passent pas par les options : les définir hors du dépôt,
par exemple dans `wp-config.php`, puis déclarer le nom de la constante avec
`registerSecret($moduleId, $cle, 'NOM_DE_CONSTANTE')` et la lire explicitement
avec `getSecret($moduleId, $cle)`. Une constante absente ou vide provoque une
erreur. Ne pas exposer cette valeur dans une réponse, un journal ou un audit.
Cette séparation ne protège pas contre du code PHP tiers déjà exécuté sur le
serveur. Les données métier structurées restent dans leurs propres tables.

### Permissions et politiques

`PermissionManager` connaît les capacités `asm_*` du Core décrites dans
la [spécification](docs/specification-technique-core.md#10-permissions-et-autorisations).
`set($userId, $capacite, true)` les attribue individuellement et
`set($userId, $capacite, false)` les refuse explicitement, même si un rôle les
accorde. Seul un utilisateur doté de `asm_manage_settings` peut modifier ces
droits. Un refus individuel n'est pas une suppression de l'attribution :
il prime sur les droits hérités du rôle. Les tentatives de modification
autorisées sont auditées avant écriture, sans enregistrer le nom de la capacité.
Les fonctions associatives ne donnent aucun droit implicite.

`AuthorizationServiceInterface::can($userId, $action, $ressource)` refuse les
utilisateurs inexistants, les actions inconnues et les ressources sans politique.
Sans ressource, une capacité connue est vérifiée auprès de WordPress ; si une
politique est enregistrée pour cette capacité, la ressource devient obligatoire.
Avec une ressource, la politique doit l'autoriser et, pour une action portant le
nom d'une capacité du Core, cette capacité reste également obligatoire.
Les actions personnelles distinctes, telles que `me.view`, nécessitent une
politique mais pas de capacité de gestion.

Les modules enregistrent leurs politiques sur l'action
`assomanager_register_policies` et conservent le service reçu pour leurs
contrôles serveur. `OwnerPolicy` prend un résolveur de propriétaire confirmé ;
`SectionPolicy` prend un résolveur de section et un vérificateur de périmètre.
Ces résolveurs doivent consulter des données fiables côté serveur, jamais un
propriétaire ou une section fournis par la requête. Une liaison absente ou non
confirmée doit retourner `null`. Les politiques sont propres à chaque action :
autoriser la consultation personnelle ne permet ni modification arbitraire,
ni export. Les futurs services, routes REST, exports et téléchargements doivent
tous appeler ces contrôles ; les listes doivent aussi filtrer chaque ressource
selon son périmètre. Les modules ASM-08 et ASM-10 appliquent ces règles aux
événements, inscriptions et documents privés.

### Journal d'audit

La migration crée `asm_audit_logs` en InnoDB. `AuditLogger::record()` accepte
uniquement les types d'événements prévus par le Core, un identifiant interne
numérique facultatif et une corrélation hexadécimale de 32 caractères facultative
(générée sinon). L'acteur est le compte WordPress courant, ou `null` pour un
traitement sans compte. La date est en UTC ; le contexte est toujours vide.
Ne pas utiliser les identifiants ou la corrélation pour transmettre des secrets
ou des données personnelles. Ajouter de nouveaux types exige une modification
explicite du catalogue et un examen de confidentialité.

Le Core enregistre actuellement les **tentatives** validées de modification des
paramètres et d'activation ou de désactivation des modules, avant leur écriture.
Une tentative ne prouve donc pas que l'opération a réussi. Une erreur d'audit
empêche la modification ; aucune valeur, clé de paramètre ou donnée de module
n'est copiée. Les services construits hors du conteneur doivent recevoir
explicitement le journal pour bénéficier de cette intégration. Les futures
opérations sensibles devront intégrer leur propre audit, et les opérations
financières devront écrire l'audit dans la même transaction que le résultat.

`AuditRepository::latest($limit, $offset)` et
`AuditRepository::purgeOlderThan($days)` vérifient `asm_manage_settings` côté
serveur. La consultation est paginée (100 entrées maximum). La conservation
est définie par l'administrateur : aucune purge automatique n'est effectuée ;
la méthode de purge explicite accepte une durée de 1 à 36500 jours. Définir une
durée adaptée aux obligations applicables et organiser son exécution contrôlée.
La désactivation et la désinstallation préservent les traces. Le paramètre
`security.audit_enabled` n'interrompt pas ce journal de sécurité.

### Fichiers privés

Définir dans `wp-config.php` un dossier existant, accessible en écriture par PHP
et situé hors de la racine web, de WordPress, de `wp-content` et des uploads :

```php
define( 'ASSOMANAGER_PRIVATE_DIR', '/var/lib/assomanager-private' );
```

Sans cette constante, ou si le dossier chevauche un de ces répertoires publics,
le stockage refuse toute opération ; le Core continue de démarrer. Vérifier que
le serveur web n'expose pas ce dossier par un alias, inconnu du plugin, et
l'inclure dans les sauvegardes. L'extension PHP `fileinfo` est requise.

`FileStorageInterface` propose `store`, `exists`, `read`, `metadata` et `delete`,
sans contrôle d'autorisation : ces méthodes sont réservées au code serveur.
`store($source, 'recus/2027/nom.pdf')` copie la source (qui reste en place) sous
un nom aléatoire ; seuls le dossier et l'extension demandés sont conservés.
Les dossiers sont en minuscules, chiffres, tirets ou soulignés. Sont acceptés
les PDF, JPEG et PNG non vides de 10 Mio maximum, dont le contenu correspond à
l'extension. Pour un envoi HTTP, l'appelant vérifie `is_uploaded_file()` et ne
prend jamais le chemin source dans un paramètre client. Une entrée refusée lève
`InvalidArgumentException`, une panne `RuntimeException`. Aucune analyse
antivirus n'est effectuée.

Les modules déclarent leurs téléchargements sur l'action
`assomanager_register_files` avec
`$files->register('recu', 'recus.download', $resolveur)`. Le résolveur reçoit un
identifiant et retourne, depuis des données fiables, `null` ou un `PrivateFile`
(chemin stocké, nom proposé, ressource pour la politique, disponibilité selon
l'état). L'action doit avoir une politique enregistrée.

`GET /wp-json/assomanager/v1/files/{type}/{id}` exige une session et un nonce
REST (`X-WP-Nonce` ou `_wpnonce`). Il répond 401 sans authentification, et 404
si la ressource est absente, indisponible ou non autorisée. Chaque tentative
autorisée est auditée (`file.download_attempt`) avant l'envoi ; une erreur
d'audit bloque le téléchargement.

### Types d'adhésion

Sous `/wp-json/assomanager/v1`, `GET /membership-types` exige
`asm_manage_settings`, `asm_manage_memberships` ou `asm_view_members` ;
`POST /membership-types` et `PATCH /membership-types/{id}` exigent
`asm_manage_settings` ou `asm_manage_memberships`. Le corps JSON contient
`label` (1 à 191 caractères), `default_amount_cents` (entier de 0 à
100 000 000), `duration_months` (entier de 1 à 120) et `active`
(booléen, vrai par défaut à la création). Les trois premiers champs sont
obligatoires à la création ; la modification est partielle. Désactiver un type
le conserve dans la liste administrative. Les tentatives de création et de
modification sont auditées avant écriture.

`GET /public/membership-types` est public et ne retourne que les types actifs,
avec leur identifiant, libellé, montant et durée. Les deux listes acceptent
`page` et `per_page` (1 à 100, 10 par défaut) et renvoient les en-têtes
`X-WP-Total` et `X-WP-TotalPages`. La création répond 201 ; les champs inconnus
ou invalides sont refusés.

### Événements et documents

`GET /events` et `GET /events/{id}` sont publics uniquement pour les événements
publiés et visibles publiquement ; les utilisateurs liés et explicitement
autorisés peuvent aussi consulter leurs événements privés. Les inscriptions
actives conservent l'accès à leur événement annulé. Les gestionnaires peuvent
associer des documents qu'ils sont autorisés à consulter ; cette association ne
donne aucun droit de téléchargement.
La gestion (`POST /events`, `PATCH /events/{id}`, `POST
/events/{id}/cancel` et `GET /events/{id}/registrations`) exige
`asm_manage_events`. Le corps événement comprend les dates ISO 8601 avec
fuseau, le fuseau IANA d'affichage, type, organisateur, lieu, capacité
facultative, tarif indicatif, visibilité, état et identifiants WordPress
explicitement autorisés. Une inscription (`POST /events/{id}/registrations`)
ou son annulation (`DELETE` sur la même route) est personnelle et exige une
liaison confirmée à une personne ; elle n'accepte aucun identifiant de personne.
La capacité est garantie sous verrou transactionnel et l'inscription d'une
même personne est idempotente.

`GET /documents` et `GET /documents/{id}` ne retournent que les métadonnées
accessibles à l'utilisateur authentifié. La gestion des documents et
téléversements (`POST /documents`, multipart avec champ `file`) exige
`asm_manage_documents`; le dépôt utilise le stockage privé configuré, PDF/JPEG/PNG
jusqu'à 10 Mio et n'expose jamais son chemin. `DELETE /documents/{id}` rend le
document indisponible sans supprimer le fichier ni ses métadonnées.
`GET /files/document/{id}` sert un document seulement après contrôle de la
capacité ou des destinataires explicites/propriétaire lié ; un accès refusé
répond comme une ressource absente. La récurrence, billetterie, paiements,
présences, versions, commentaires, validation et archivage ne sont pas inclus.

### API publique du Core

Après le démarrage du Core, `assomanager_core_api()` retourne
`AssoManager\Core\Contracts\CoreApiInterface` ; avant le démarrage, elle retourne
`null`. `version()` retourne la version publique de compatibilité, distincte de
`schema_version`. L'API expose les contrats `events()`, `payments()` et `tasks()`
sans demander aux extensions de construire ou résoudre les classes internes du
Core. Elle ne dépend pas de Premium.

`payments()->recordVerified()` est réservé au code serveur de confiance qui a
déjà vérifié l'état, le montant et la cotisation auprès de l'API du prestataire.
Ce n'est pas une route REST ni un mécanisme de vérification des webhooks. Le
paiement est idempotent par couple prestataire/identifiant externe ; les paiements
manuels conservent leur autorisation `asm_manage_payments` et leurs modes habituels.

`tasks()` permet `dispatch()`, `schedule()`, `cancel()` et l'inscription d'un
`TaskHandlerInterface`. Les handlers peuvent être inscrits avec
`assomanager_register_tasks`, après les migrations. Les tâches sont persistées dans `asm_jobs`; WP-Cron ne
fait que les réveiller. Les tâches utilisent une clé idempotente facultative,
trois tentatives au plus, un bail de 15 minutes renouvelable par `heartbeat()`,
un délai de reprise borné et une récupération horaire des verrous expirés.
Les handlers de longue durée doivent renouveler leur bail. L'heure d'exécution
n'est pas garantie par WP-Cron.

### Événements internes

Le service `AssoManager\Events\EventDispatcherInterface`, enregistré dans le
conteneur, livre les événements synchroniquement, dans l'ordre d'inscription.
Le domaine utilise `EventInterface`, sans dépendance à WordPress.
`Event::create($nom, $typeRessource, $idRessource, $donnees, $correlation, $version)`
crée un identifiant unique, une date UTC et, par défaut, une corrélation égale à
l'identifiant. Le constructeur permet de reconstituer une occurrence existante.
Les données sont un dictionnaire minimal de scalaires finis ou `null`, sans objet
mutable, secret ni copie systématique de données personnelles. Le nom et la version
définissent le contrat ; un consommateur doit refuser les versions non prises en charge.

Implémenter `EventSubscriberInterface` avec un identifiant de consommateur stable,
`getSubscribedEvents()` (noms exacts) et `handle(EventInterface $event)`, puis
l'inscrire avec `EventRegistry::register()`. Une identité dupliquée est refusée.
Dans le plugin, le hook WordPress `assomanager_register_events` reçoit ce même
registre après les migrations et avant le démarrage des modules. Les extensions
peuvent y inscrire leurs consommateurs avant `core.initialized`.

| Événement émis (version 1) | Ressource | Données |
|---|---|---|
| `core.initialized` | `core` / `assomanager` | Dictionnaire vide ; après le démarrage des modules, une fois par requête |
| `module.activated` | `module` / identifiant du module | Dictionnaire vide ; après changement effectif de l'état persistant |
| `module.deactivated` | `module` / identifiant du module | Dictionnaire vide ; après changement effectif de l'état persistant |

Les événements métier v1 sont émis après validation de leurs écritures :

| Événement | Ressource | Données |
|---|---|---|
| `member.created` | `member` / identifiant stable | Dictionnaire vide |
| `member.updated` | `member` / identifiant stable | Dictionnaire vide |
| `membership.created` | `membership` / identifiant stable | Dictionnaire vide |
| `membership.approved` | `membership` / identifiant stable | Dictionnaire vide |
| `membership.cancelled` | `membership` / identifiant stable | Dictionnaire vide |
| `membership.expired` | `membership` / identifiant stable | `end_date` ; occurrence stable publiée à la première lecture après échéance |
| `payment.recorded` | `payment` / identifiant stable | `due_id`, `amount_cents`, `method`, `provider` pour un paiement système |
| `payment.confirmed` | `payment` / identifiant stable | Même contrat que `payment.recorded` |
| `payment.refunded` | `payment` / identifiant stable | Dictionnaire vide |
| `document.created` | `document` / identifiant stable | Dictionnaire vide |

Une évolution incompatible exige une nouvelle version. Les événements ne copient
pas de données personnelles ou l'identifiant externe d'un paiement.

Les reçus `asm_event_consumptions` mémorisent uniquement une clé opaque du couple
consommateur/événement et la date UTC de succès, jamais le contenu de l'événement.
Un verrou MySQL/MariaDB par couple empêche deux exécutions concurrentes, y compris
réentrantes ; une contention est remontée pour reprise ultérieure. Les succès
sont ignorés lors d'une nouvelle livraison, même depuis une autre requête.
Un échec n'enregistre aucun reçu et ne bloque pas les autres consommateurs.
`EventDispatchException::getFailures()` expose les erreurs par consommateur pour
une supervision à accès restreint ; son message public ne contient ni données
métier ni détail d'erreur. Ne pas afficher les exceptions internes aux visiteurs.

**Limites :** aucune file persistante, reprise automatique ou livraison garantie.
L'appelant doit conserver l'enveloppe (`EventDispatchException::getEvent()`) et
la redistribuer avec le **même identifiant** après correction ; recréer un événement
contournerait la déduplication. Les consommateurs doivent aussi rendre leurs effets
métier idempotents : un arrêt après un effet mais avant le reçu peut le rejouer.
Publier **après validation de la transaction métier** ; le dispatcher n'annule pas
un état déjà enregistré lorsqu'un consommateur échoue. Une outbox transactionnelle
reste nécessaire pour fiabiliser les flux financiers critiques.
Les producteurs métier isolent les erreurs de livraison du résultat métier et
déclenchent `assomanager_event_dispatch_failed` avec l'enveloppe originale et les
erreurs par consommateur ; un superviseur peut redélivrer la même enveloppe.
Les reçus sont conservés à la désactivation ; leur purge autoriserait une nouvelle
exécution et exige donc une politique de maintenance explicite.

### Administration React

Le menu **AssoManager** (`assomanager/src/Admin/AdminMenu.php`, capacité
`asm_manage_settings`) regroupe : Tableau de bord, Assistant d'installation,
Association, Types d'adhésion, Modules, Utilisateurs et permissions, Paramètres, Outils
et État du système. Les écrans Événements et Documents sont des menus séparés,
protégés respectivement par `asm_manage_events` et `asm_manage_documents`.
Chaque page monte l'application React de
`assomanager/assets/src/` avec les composants `@wordpress/components`, `apiFetch`
(cookie et nonce REST) et les routes `assomanager/v1`. Le bundle
(`assomanager/assets/build/`, non versionné) doit être construit par `npm run build`
avant de tester ou de distribuer le plugin ; sans lui, les pages affichent seulement
leur titre. Les inscriptions personnelles sont disponibles par l'API authentifiée ;
les écrans d'administration gèrent les événements et les documents.

Le menu Utilisateurs et permissions et l'étape « Responsables » de l'assistant sont
en lecture seule (droits du compte courant) : aucune API d'attribution des droits n'existe
encore. L'assistant enregistre chaque étape (identité, coordonnées, exercice et
politique de renouvellement, types d'adhésion, modules) puis pose
`installation.completed`, refusé par l'API si le nom ou le courriel manque.

### Standards de code

- **PHP :** [WordPress Coding Standards](https://developer.wordpress.org/coding-standards/wordpress-coding-standards/php/),
  appliqués par PHPCS (`phpcs.xml.dist`, commande `composer lint:php`).
  Seule la règle `WordPress.Files.FileName` est écartée pour permettre les fichiers
  de classes en PascalCase conformes à l'[ADR PSR-4](docs/adr/0002-autoloading-psr4.md).
  Les namespaces commencent par `AssoManager`, les symboles globaux utilisent
  `assomanager_` ou `asm_` et le domaine de traduction est `assomanager`.
- **Analyse statique :** PHPStan **niveau 6**, syntaxe PHP 8.3,
  extension `szepeviktor/phpstan-wordpress` et stubs WordPress 7.0
  (`phpstan.neon.dist`, commande `composer analyse`). Typer les paramètres,
  retours et propriétés ; préciser les collections par PHPDoc lorsque nécessaire.
  Ne pas ajouter de baseline ni masquer globalement les erreurs pour faire passer la CI.
- **JavaScript / JSX :** configuration recommandée de
  `@wordpress/eslint-plugin` (React, accessibilité et internationalisation),
  avec Prettier et le domaine `assomanager` (`eslint.config.mjs`).
  `npm run lint:js -- --fix` applique les corrections automatiques.
  TypeScript est une dépendance d'outillage du preset, pas un choix de langage imposé.
- **Éditeur :** UTF-8, fins de ligne LF, tabulations pour le code et espaces pour
  YAML/Markdown, selon `.editorconfig`.
- **Sécurité :** vérifier les capacités côté serveur, valider les entrées,
  échapper les sorties et préparer les requêtes SQL. Ne jamais committer de secret.
  Toute dérogation locale à une règle doit être limitée et justifiée.

Les contrôles couvrent le code du dépôt, y compris les futurs tests ; dépendances,
caches et bundles `assets/build/` sont exclus. ESLint contrôle déjà sa
configuration et détectera les futurs fichiers JS/JSX.

### Intégration continue et définition de « terminé »

Le workflow [Qualité](.github/workflows/quality.yml) s'exécute sur chaque push et
pull request : validation Composer, installation depuis les lockfiles, audits
des dépendances, PHPCS et PHPStan sur PHP 8.3/8.4/8.5, ESLint sur Node.js 24.
Les erreurs et avertissements de style doivent être corrigés avant intégration.
Configurer les contrôles `PHP 8.3`, `PHP 8.4`, `PHP 8.5` et `JavaScript` comme
obligatoires dans la protection de la branche principale.

Cette CI d'outillage ne remplace pas les tests fonctionnels : ajouter les tests
unitaires, d'intégration et de sécurité avec chaque fonctionnalité, puis les
parcours E2E critiques selon l'[ADR tests](docs/adr/0012-strategie-tests.md).
La suite PHPUnit de migrations s’exécute aussi en CI sur MySQL 8.4 et MariaDB
10.11 avec PHP 8.3 et la couche base de données WordPress 7.0.
Le bundle d'administration est construit par `npm run build` (webpack et
`@wordpress/dependency-extraction-webpack-plugin`) et sa logique pure est testée par
`npm run test:js`. Les suites Playwright restent à configurer.
La matrice WordPress × PHP × MySQL/MariaDB du cahier des charges reste obligatoire
pour les futurs tests d'intégration ; ce workflow ne prétend pas encore la couvrir.
Voir la [définition de « terminé »](docs/plan-de-developpement.md#9-définition-de--terminé-).

## Licence du code

Le code de ce dépôt est sous **GNU GPL version 3 uniquement**
(`GPL-3.0-only`), conformément au fichier [LICENSE](LICENSE) existant.
Conserver cette licence et utiliser ce même identifiant dans les métadonnées et
les en-têtes des futurs fichiers source.
La licence du code est distincte de l'activation commerciale du produit Premium,
qui ne conditionne jamais l'utilisation du Core gratuit.
