# GesAsso
Module WorPress de gestion d'une association loi 1901.

## Documentation

- [Cahier des charges V2](docs/cahier-des-charges-v2.md)
- [Spécification technique du Core](docs/specification-technique-core.md)
- [Plan d'organisation du développement](docs/plan-de-developpement.md)
- [Matrice de compatibilité WordPress / PHP / MySQL-MariaDB](docs/cahier-des-charges-v2.md#211-matrice-de-compatibilité)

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
composer audit --locked
npm audit
```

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

Le Core ne crée encore ni tables, ni options, ni tâches planifiées. Activation,
désactivation et désinstallation ne suppriment aucune donnée ni aucun réglage ;
prévoir une sauvegarde et respecter les obligations de conservation avant toute
suppression manuelle. Les modules métier seront ajoutés dans les lots suivants.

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

Les identifiants sont composés de minuscules, chiffres et tirets ; les versions
utilisent le format numérique `major.minor.patch`. Le manifeste, la classe et
les dépendances sont validés avant le démarrage. Une dépendance absente ou
inactive, ou un cycle, provoque une exception explicite avant tout appel à
`register()` ou `boot()`. Les dépendances sont enregistrées avant leurs
dépendants, puis tous les modules retenus sont démarrés dans le même ordre.

`ModuleManager` accepte un `ModuleStateStoreInterface` et une liste de modules
fondamentaux définie par le Core. L'état explicite prime sur `default_enabled` ;
l'activation exige des dépendances actives et la désactivation est refusée pour
un module fondamental ou requis par un module actif. Ces opérations ne suppriment
aucune donnée et ne retirent pas les hooks déjà enregistrés. Pour l'instant,
le stockage fourni est uniquement en mémoire et ne survit pas à la requête :
aucun changement durable ni interface d'administration n'est proposé. La
persistance `asm_modules` est prévue pour un lot ultérieur.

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
Les suites PHPUnit/Jest/Playwright et le build `@wordpress/scripts` restent à
configurer ; aucun test applicatif automatisé n'existe à ce stade.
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
