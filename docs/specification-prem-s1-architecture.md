# PREM-S1 — Spécification détaillée de l’architecture du plugin Premium

**Statut : spécification validée le 2026-12-31.** Cette validation autorise l’implémentation du seul sprint PREM-S1 conformément au périmètre ci-dessous. Elle ne valide aucune fonctionnalité métier ni le système de licence.

| Paramètre | Valeur confirmée |
|---|---|
| Identifiant | PREM-S1 |
| Périmètre | Architecture initiale du plugin AssoManager Premium |
| Dépôt cible | Dépôt GitHub privé `SoylentGB/assomanager-premium` (création confirmée par le demandeur) |
| Dépendance | Plugin AssoManager Core, sans modification de celui-ci |
| Références | [Roadmap Premium](roadmap-premium.md), [spécification de phase 9](specification-phase-9-premium.md), ADR [0013](adr/0013-premium-independant.md), [0016](adr/0016-core-autonome.md) |

## 1. Objet

Définir le socle technique minimal du plugin séparé `assomanager-premium` : autoloading Composer PSR-4, entrée WordPress, vérification du Core, conteneur léger, registre de modules et intégration continue. PREM-S1 ne fournit aucun module métier ni système de licence.

Les décisions du §10 ont été confirmées explicitement le 2026-12-31. La validation autorise l’implémentation de ce sprint seulement ; les fonctionnalités métier et les licences restent soumises à leurs spécifications dédiées. L’accès effectif de l’équipe au dépôt privé est un prérequis opérationnel avant publication de code.

## 2. Périmètre et exclusions

### Inclus

- Plugin Premium installable séparément du Core et chargeable par WordPress.
- Métadonnées de compatibilité et diagnostics non bloquants pour le Core absent ou incompatible.
- Bootstrap à responsabilité limitée, conteneur interne et registre extensible de modules.
- Vérifications automatisées d’activation, de compatibilité, de démarrage et de conservation des données.
- CI du dépôt Premium, alignée sur les versions et vérifications PHP du dépôt Core.

### Exclus

- Toute fonction métier ASM-P01 à ASM-P06, licence, écran de licence, appel réseau, mise à jour commerciale ou gestion de paiement.
- Tables, migrations, options, rôles, capacités, tâches ou données Premium persistantes.
- Modification, fork, chargement de classes internes ou dépendance Composer envers le code privé du Core.
- Activation multisite et activation réseau, non prises en charge par le Core.
- Déploiement d’une archive sur le portail client ; le packaging de distribution sera spécifié séparément.

## 3. Dépendance et compatibilité Core

- Le Core demeure autonome et ne dépend jamais du plugin Premium.
- Le plugin Premium cible WordPress 7.0.x et 7.1.x et PHP 8.3.x, 8.4.x et 8.5.x, conformément à la matrice commune validée. Les métadonnées déclarent `Requires at least: 7.0` et `Requires PHP: 8.3`. Les bases cibles de la matrice produit sont MySQL 8.4.x ou MariaDB 10.11.x ; PREM-S1 ne crée toutefois aucune table.
- Le Core est considéré présent et compatible uniquement si son point d’intégration public `assomanager_core_api()` existe, retourne une API non nulle et expose une version prise en charge.
- La compatibilité retenue pour PREM-S1 est limitée à l’API Core `0.1.x` (à partir de `0.1.0` et avant `0.2.0`). Toute nouvelle version mineure ou majeure du Core devra faire l’objet d’une vérification explicite de compatibilité avant d’être acceptée. Comparer les versions avec une fonction de versionnement, pas comme de simples chaînes.
- Aucun accès aux classes internes du Core, à ses fichiers `vendor/` ou à ses tables internes n’est autorisé. Les échanges futurs passeront par ses contrats publics versionnés.
- Si le Core est absent, inactif, pas encore initialisé ou incompatible, Premium n’exécute aucun module. Un diagnostic destiné aux administrateurs explique le prérequis sans produire d’erreur fatale ; les pages et fonctions Core restent intactes.
- Premium ne désactive pas automatiquement le Core, ne change pas ses capacités et ne bloque pas son démarrage.

## 4. Structure cible

```text
assomanager-premium/
  assomanager-premium.php
  composer.json
  composer.lock
  phpunit.xml.dist
  phpcs.xml.dist
  phpstan.neon.dist
  src/
    Bootstrap/
    Compatibility/
    Container/
    Modules/
  tests/
    Unit/
    Integration/
  .github/workflows/quality.yml
```

Le namespace racine proposé est `AssoManager\Premium\`, associé à `src/` par Composer PSR-4. Le point d’entrée WordPress contient les métadonnées et le raccordement des hooks ; il ne contient ni logique métier ni définition manuelle de chaque classe. L’autoloader est généré par Composer et inclus depuis le répertoire du plugin.

Le dépôt Premium est distinct du dépôt public Core. Son accès et ses workflows ne doivent pas publier le source Premium dans le dépôt Core ni sur WordPress.org. Les actions CI sont limitées aux permissions nécessaires et épinglées à une révision immuable.

## 5. Cycle de vie du plugin

1. **Chargement** : vérifier le contexte WordPress et la disponibilité de l’autoloader ; ne pas démarrer de code Premium si ces prérequis manquent.
2. **Compatibilité** : rechercher le point d’intégration public du Core et vérifier sa version au moment où les plugins sont initialisés.
3. **Démarrage** : lorsque le Core est compatible, construire le conteneur et le registre, enregistrer les modules disponibles puis démarrer ceux dont les dépendances sont satisfaites.
4. **Activation** : effectuer uniquement les contrôles de prérequis et laisser l’installation sans changement de données. Le sprint ne crée aucune table, option, capacité, rôle ou tâche.
5. **Désactivation** : arrêter les hooks et traitements propres à Premium ; ne supprimer ni données, ni options, ni tables du Core ou de Premium.
6. **Désinstallation** : ne fournir aucune routine de purge dans PREM-S1. Aucun hook de désinstallation ne supprime de données.

Les étapes doivent être sûres en cas d’appel répété. Une erreur de compatibilité ou un échec de démarrage Premium ne doit pas rendre le Core inutilisable.

## 6. Conteneur de services

Le conteneur est un composant interne à Premium, léger et sans dépendance de framework. Il fournit au minimum l’enregistrement explicite d’un service, la résolution par identifiant et la vérification de présence. Une résolution inconnue échoue avec une exception documentée ; un service déjà enregistré ne peut pas être remplacé silencieusement.

Les services sont construits avec dépendances explicites. Le conteneur ne sert pas de registre global accessible arbitrairement depuis les modules ; il n’introduit ni singleton métier ni accès aux composants privés du Core.

## 7. Registre des modules

Le registre est interne à Premium et n’altère pas le gestionnaire de modules du Core.

- Un module expose un identifiant stable, une version, une liste de dépendances Premium et une méthode d’enregistrement/démarrage.
- Le registre refuse les identifiants invalides ou dupliqués, les dépendances absentes et les cycles.
- Les modules sont initialisés une seule fois par requête et dans un ordre déterministe après validation de compatibilité du Core.
- Une erreur d’un module est isolée : elle est signalée à l’administration et ne provoque pas de fatal error globale.
- Le registre n’active pas de capacités ni n’effectue de migrations dans PREM-S1. Aucun module métier n’est livré avec ce sprint ; les fixtures de test ne font pas partie de la production.
- La licence ne conditionne pas ce socle technique. Les futurs contrôles de disponibilité et les autorisations utilisateurs seront des responsabilités distinctes.

## 8. Tests et critères d’acceptation

### Tests requis

- Chargement du plugin avec un autoloader valide et absence de fatal error si le Core est absent ou pas encore initialisé.
- Cas Core compatible et version minimale, Core trop ancien/incompatible, API absente ou nulle ; dans tous ces cas d’échec, aucun module Premium ne démarre.
- Conteneur : résolution d’un service, service inconnu et refus d’un identifiant enregistré en doublon.
- Registre : ordre stable, dépendance manquante, identifiant dupliqué, cycle et démarrage unique.
- Activation et désactivation répétées : aucune table, option, capacité, rôle ou donnée Core/Premium n’est supprimée ni modifiée par le cycle de vie.
- Le Core continue de fonctionner lorsque Premium est absent, désactivé ou en échec.

Les tests d’activation s’exécutent dans un environnement WordPress d’intégration cohérent avec le dépôt Core. Les cas simulés doivent utiliser des fixtures isolées et ne pas contourner les points d’intégration publics.

### Critères d’acceptation

1. WordPress reconnaît et peut activer le plugin lorsque les prérequis sont satisfaits.
2. Core absent ou incompatible produit un diagnostic administrateur sans fatal error ni effet sur le Core ; aucun module Premium ne démarre.
3. Le conteneur et le registre satisfont les tests unitaires décrits ci-dessus.
4. Activation, désactivation et absence de routine destructive préservent les données, réglages et capacités.
5. Aucun accès aux classes internes du Core, aucune licence et aucune fonctionnalité métier ne sont introduits.
6. Les contrôles CI requis passent sur chaque pull request et push vers les branches protégées.

## 9. Intégration continue

Le workflow du dépôt Premium doit, au minimum :

- valider `composer.json` en mode strict et installer le `composer.lock` de façon reproductible ;
- exécuter l’audit Composer des dépendances verrouillées ;
- lancer les tests unitaires et d’intégration d’activation ;
- exécuter PHPCS et PHPStan selon les configurations du dépôt Premium ;
- tester les versions PHP supportées définies par la matrice de compatibilité commune ;
- utiliser des permissions minimales, ne pas exposer de secrets et ne pas publier d’artefacts commerciaux.

La CI cible WordPress 7.0.x et 7.1.x, PHP 8.3.x, 8.4.x et 8.5.x, ainsi que MySQL 8.4.x ou MariaDB 10.11.x pour les tests d’intégration qui nécessiteraient une base. La matrice s’aligne sur le cahier des charges commun. Le workflow ne doit pas télécharger ni exécuter de source Premium depuis le dépôt Core.

## 10. Décisions validées le 2026-12-31

- Dépôt cible : `SoylentGB/assomanager-premium`, privé ; sa création a été confirmée par le demandeur. L’accès du runner et de chaque contributeur autorisé doit être vérifié avant les opérations dans ce dépôt.
- Matrice : WordPress 7.0.x et 7.1.x ; PHP 8.3.x, 8.4.x et 8.5.x ; MySQL 8.4.x ou MariaDB 10.11.x.
- Compatibilité Core : API `0.1.x`, à partir de `0.1.0` et avant `0.2.0`. L’acceptation d’une nouvelle version mineure ou majeure nécessite une vérification explicite.
- Aucune persistance Premium, migration, option, capacité, rôle ou routine de suppression n’est introduite par PREM-S1. Activation et désactivation ne suppriment ni ne modifient de données.
- WordPress multisite et activation réseau ne sont pas pris en charge dans cette première version.

**État :** spécification PREM-S1 validée. Le contrôle d’accès au dépôt privé reste un prérequis opérationnel et n’est pas attesté par cette validation.
