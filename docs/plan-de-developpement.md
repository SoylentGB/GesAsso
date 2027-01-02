# AssoManager — Plan d'organisation du développement

Dérivé du [cahier des charges V2](cahier-des-charges-v2.md) (§22-25, 27) et de la [spécification technique du Core](specification-technique-core.md) (§23-28). Document vivant : les durées ne sont pas estimées avant la conception détaillée du MVP.

## 1. Principes

- Ne pas tout développer simultanément : Core → MVP adhérents/cotisations → portail → reste.
- Chaque module suit : **spécification → conception → implémentation → tests → validation → documentation**. Aucune implémentation avant validation de la spécification.
- Core autonome ; Premium dans un plugin séparé, sans modification des classes internes du Core.
- Sécurité, audit et tests dès le premier lot (définition de « terminé » ci-dessous).

## 2. Phases (cahier des charges §24)

| Phase | Livrable | Statut |
|---|---|---|
| 0 | Architecture et spécifications validées | **En cours** |
| 1 | Noyau WordPress installable (Lots A-D) | À faire |
| 2 | MVP adhérents et cotisations | À faire |
| 3 | Portail adhérent | À faire |
| 4 | Trésorerie et budgets | À faire |
| 5 | Comptabilité simplifiée puis complète | À faire |
| 6 | Événements et documents | À faire |
| 7 | Intranet et communication | En cours |
| 8 | Gouvernance et bénévolat | À faire |
| 9 | Premium et licences | À faire |
| 10 | Stabilisation et production | À faire |

Le **MVP** correspond aux phases 1 à 3 (cahier §22).

## 3. Phase 0 — Prérequis à lever avant code

- [x] Valider les décisions techniques de [ST-CORE-001 §26](specification-technique-core.md#26-décisions-techniques) (voir les ADR associés)
- [x] Fixer la matrice de versions WordPress / PHP / MySQL-MariaDB (voir [cahier §21.1](cahier-des-charges-v2.md#211-matrice-de-compatibilité))
- [x] Trancher les points ouverts : nom, distribution, paiement prioritaire, licence Premium, multisite et PWA (voir [cahier §27](cahier-des-charges-v2.md#27-arbitrages-produit))
- [ ] Valider la spécification détaillée du MVP (§5 : entités, tables, endpoints, permissions, critères d'acceptation)
- [x] Choisir licence du code et conventions (PHPCS WordPress, PHPStan, ESLint) : GPL-3.0-only et [outillage/CI](../README.md#développement-et-conventions)

## 4. Phase 1 — Core (lots de ST-CORE-001 §23, §27)

| Lot | Sprints | Contenu | Livrables |
|---|---|---|---|
| A | 1-3 | Structure/bootstrap, autoloading PSR-4, conteneur, modules et registre | CORE-001, 003, 004 |
| B | 4, 7, 8 | Base et migrations, paramètres, événements, audit | CORE-005, 008, 009 |
| C | 5, 6, 8, 9 | Permissions, API REST, fichiers privés, administration | CORE-006, 007, 010, 011 |
| D | 10 | Tests, documentation, module de démonstration, compatibilité Premium | CORE-002, 012, 013, 014 |

Critères de sortie : ST-CORE-001 §24 (installation idempotente, migrations, cycles de dépendances refusés, REST et fichiers sécurisés, audit, désactivation sans perte, tests critiques verts).

### 4.1. Lot A — périmètre et ordre d'implémentation

Ce plan prépare CORE-001, CORE-003 et CORE-004 ; il ne signifie pas que le Core est déjà installable ou que les critères de sortie de la phase 1 sont acquis. Les contrats et l'arborescence suivent [ST-CORE-001 §4-7](specification-technique-core.md#4-arborescence-du-plugin) et les ADR [PSR-4](adr/0002-autoloading-psr4.md), [conteneur](adr/0004-conteneur-leger.md) et [tests](adr/0012-strategie-tests.md).

| Ordre | Travail | Résultat attendu |
|---|---|---|
| 1 | Squelette et entrée | Plugin `assomanager/`, métadonnées, prérequis, autoloading et branchement WordPress sans logique métier |
| 2 | Composition | Bootstrap, application, conteneur et enregistrement explicite des services |
| 3 | Modules | Contrat, manifeste, registre, validation des dépendances et cycle de vie |
| 4 | Vérification | Premiers tests unitaires et d'intégration, contrôles qualité et documentation des commandes |

**Limites :** pas de modules métier, migrations, tables, rôles, API REST, interface ou gestion de licence dans ce lot. Le contrat de stockage de l'état des modules est prévu ici, mais son implémentation persistante via `asm_modules` relève du lot B. Les tests du lot A utilisent un stockage en mémoire : ils ne démontrent ni persistance entre requêtes ni installation complète. Les contrôles d'accès aux futures opérations d'administration relèvent du lot C ; aucune route publique de modification de l'état n'est exposée au lot A. Le Core doit fonctionner sans Premium.

### 4.2. Fichiers et démarrage

| Chemin depuis la racine | Responsabilité au lot A |
|---|---|
| `assomanager/assomanager.php` | En-tête WordPress, vérification des prérequis, chargement de l'autoloader, hooks et lancement ; aucune logique métier |
| `assomanager/composer.json` | Mapping PSR-4 `"AssoManager\\": "src/"` et dépendances d'exécution éventuelles ; autoloader généré et inclus dans l'artefact distribuable |
| `assomanager/src/Core/{Bootstrap,Application,Container,ServiceProvider}.php` et `Core/Contracts/ContainerInterface.php` | Assemblage et démarrage du Core |
| `assomanager/src/Modules/{ModuleInterface,ModuleManifest,ModuleRegistry,ModuleManager}.php` | Contrats, catalogue et cycle de vie des modules |
| `assomanager/src/Modules/ModuleStateStoreInterface.php` | Contrat d'accès à l'état activé ; substitut mémoire dans les tests, adaptateur persistant au lot B |
| `assomanager/phpunit.xml.dist`, `assomanager/tests/{Unit,Integration}/` | Configuration PHPUnit et premiers tests ; fixtures de modules dans les tests uniquement |

Le Composer racine reste l'outillage du dépôt ; le Composer du plugin produit l'autoloader livré avec celui-ci. Documenter les commandes de génération et de test lors de l'implémentation, sans versionner `vendor/`. Vérifier aussi le chargement depuis un artefact avec son autoloader, pas seulement depuis l'arbre de développement.

L'entrée, compatible syntaxiquement avec les environnements qu'elle doit refuser, vérifie les versions PHP et WordPress de la [matrice](cahier-des-charges-v2.md#211-matrice-de-compatibilité), l'absence de multisite et la présence de l'autoloader avant de charger les classes PHP 8.3. En cas d'échec, ne pas démarrer ni laisser de fatal error : signaler une erreur administrateur et refuser l'activation. Pour une activation réseau ou par site en multisite, refuser de même. Sur un site compatible, enregistrer les hooks WordPress une seule fois, puis lancer au moment approprié : composition → découverte et validation des modules → enregistrement de tous les modules retenus → démarrage de ceux-ci dans l'ordre des dépendances. Les hooks d'activation et de désactivation du lot A ne créent ni ne suppriment de données ; leur répétition ne doit pas produire d'effets supplémentaires.

### 4.3. Contrats et cycle de vie

**Conteneur.** Implémenter `ContainerInterface::get(string $id): object` et `has(string $id): bool` conformément à ST-CORE-001 §6. Le `ServiceProvider` déclare explicitement les fabriques et leurs dépendances ; le conteneur met en cache les instances de services par identifiant, signale les identifiants inconnus, les définitions dupliquées et les cycles de construction par une erreur explicite. Pas d'autowiring magique, de service locator universel ni de singleton métier. Les services reçoivent leurs dépendances au constructeur et restent substituables en test.

**Manifeste et découverte.** Chaque module de confiance placé dans `assomanager/modules/<id>/` fournit un `manifest.json` et une classe implémentant `ModuleInterface` (`getId`, `getVersion`, `register`, `boot`). Découvrir ces manifestes locaux par chemin trié, sans charger de chemin ou de classe fourni par une requête utilisateur ; les fixtures utilisent le même contrat. Le manifeste est un objet JSON avec :

| Champ | Format |
|---|---|
| `id` | Identifiant stable en minuscules, chiffres et tirets, identique au nom du répertoire |
| `name`, `description` | Chaînes non vides |
| `version`, `required_core` | Versions numériques `major.minor.patch` ; `required_core` est la version minimale du Core |
| `dependencies` | Liste d'identifiants de modules, sans doublons |
| `edition` | `free` ou `premium` |
| `default_enabled` | Booléen |
| `capabilities` | Liste de noms de capacités non vides, sans doublons |
| `class` | Nom complet de la classe du module, chargeable par un autoloader de confiance |

Valider la structure, les types, les valeurs, l'unicité de l'identifiant et la compatibilité avec la version du Core avant l'enregistrement ; vérifier que la classe implémente le contrat et que son identifiant et sa version correspondent au manifeste. Rejeter les versions ou contraintes non prises en charge. Les points d'extension Premium restent publics et versionnés, sans dépendance du Core envers Premium.

**Registre et gestionnaire.** Le registre conserve les modules validés par identifiant et fournit un ordre de découverte déterministe ; le gestionnaire résout le graphe avant tout `register` ou `boot`. Rejeter avec une erreur exploitable les identifiants dupliqués, dépendances absentes ou désactivées, auto-dépendances et cycles, sans démarrage partiel dû à un graphe invalide. Un tri topologique place chaque dépendance avant ses dépendants ; enregistrer tous les modules retenus avant de les démarrer dans ce même ordre. Les erreurs d'un module ne doivent pas être silencieuses.

Le stockage d'état distingue absence d'état enregistré et état explicite : appliquer `default_enabled` uniquement en l'absence d'état. L'activation vérifie les dépendances avant toute modification ; la désactivation refuse un module fondamental ou encore requis par un module actif, sans suppression de données ou de paramètres. Définir explicitement la liste des modules fondamentaux côté Core plutôt que de faire confiance à une déclaration d'un module tiers. Une opération répétée est sans effet supplémentaire ; un refus laisse l'état inchangé. Au lot A, les changements d'état ne sont exercés qu'avec le substitut mémoire ; aucun changement durable n'est proposé à l'utilisateur. Une fois la persistance du lot B disponible, le changement prend effet au prochain démarrage ; ne pas prétendre défaire des hooks déjà enregistrés pendant la requête.

### 4.4. Premiers tests et critères de sortie du lot A

- **Unitaires PHPUnit, sans WordPress :** résolution et réutilisation des services, inconnus, doublons et cycles du conteneur ; validation de chaque champ du manifeste, doublons et incompatibilités ; graphe linéaire et ramifié, dépendance absente ou inactive, auto-cycle et cycle indirect ; ordre `register`/`boot` et absence d'appel pour un graphe invalide.
- **État des modules :** valeur par défaut seulement sans état enregistré, activation et désactivation répétées, refus d'une dépendance inactive, d'un module fondamental ou requis ; état inchangé en cas de refus et données conservées. Utiliser un substitut mémoire, sans conclure à une persistance SQL.
- **Intégration WordPress :** chargement et activation sur installation compatible, répétition des hooks, désactivation sans suppression ; prérequis et autoloader manquants, multisite et activation réseau refusés sans erreur fatale ; démarrage autonome sans Premium. Vérifier également l'artefact de distribution. Exécuter les combinaisons applicables de la matrice avant de revendiquer leur compatibilité.
- **Qualité :** configurer PHPUnit avec les premières sources et intégrer les commandes ciblées à la CI existante ; conserver `composer validate --strict`, `composer check` et les contrôles existants. Documenter l'installation des dépendances, les commandes de test et les résultats effectivement vérifiés.

Le lot A est terminé lorsque ces cas passent, que les contrats et erreurs sont documentés et que l'autoloader livré fonctionne. La persistance réelle des états, les migrations et les critères de sécurité REST/fichiers restent des critères des lots suivants, pas des résultats supposés de ce lot.

## 5. Phase 2-3 — MVP (cahier §22)

Périmètre : installation/assistant, fiche association, permissions, personnes, adhésions, cotisations, paiements manuels, portail, tableau de bord, CSV, audit minimal.

Parcours cible : formulaire visiteur → demande → validation → cotisation → paiement manuel → activation → portail → justificatifs → renouvellement.

Modules : ASM-01 (administration), ASM-02 (adhérents), ASM-03 (cotisations), ASM-05 (extranet). Tables : `asm_settings`, `asm_people`, `asm_memberships`, `asm_membership_types`, `asm_dues`, `asm_payments`, `asm_audit_logs`, plus tables noyau.

### 5.1. Objectifs et limites

Cette spécification est proposée à validation avant implémentation ; le [Core](specification-technique-core.md) et les ADR restent les références pour les services transverses. Le MVP est gratuit, fonctionne sans Premium et concerne une association par installation WordPress. Il permet à un visiteur de demander une adhésion, à un gestionnaire de la traiter et d'enregistrer son règlement, puis à la personne liée à un compte WordPress de consulter ses données et de renouveler. Les personnes sans compte restent gérables.

Sont exclus : paiement en ligne, relances et fractionnement automatisés, comptabilité, trésorerie, sections et leurs périmètres, événements, intranet, gestion documentaire générale, familles, multisite et PWA. Les paiements partiels saisis manuellement sont néanmoins pris en charge. Le justificatif MVP est un reçu simple produit à la demande, pas un module documentaire.

### 5.2. Entités et règles métier

| Entité | Données et invariants |
|---|---|
| Association | Nom et coordonnées obligatoires pour terminer l'assistant ; sigle, RNA, SIRET et adresse facultatifs. Une seule fiche. Exercice et politique de renouvellement configurés ; devise MVP EUR. |
| Personne | Identifiant stable, numéro unique, nom, prénom, email, téléphone et adresse facultatifs, lien facultatif vers un compte WordPress unique, dates de création et modification. Une personne peut avoir plusieurs adhésions successives. Le statut d'une adhésion n'efface jamais la personne. |
| Type d'adhésion | Libellé, montant par défaut en centimes, durée en mois, actif/inactif. Un type gratuit a un montant nul. Un type inactif reste lisible dans l'historique mais ne peut servir à une nouvelle demande. |
| Adhésion | Personne, type, période métier inclusive (`date_debut`, `date_fin`), statut et dates de décision. La période et le montant sont figés à la création ; modifier un type ne modifie pas l'historique. Une seule adhésion non refusée/non annulée par personne et période ; aucune période active ne peut chevaucher une autre pour cette personne. |
| Cotisation | Une cotisation par adhésion acceptée, montant attendu figé en centimes, échéance et statut calculé. Montant attendu non négatif ; solde = attendu − somme des paiements nets confirmés, jamais négatif. |
| Paiement manuel | Cotisation, montant positif en centimes, mode espèces/chèque/virement, date métier, référence facultative et statut confirmé/remboursé. Un remboursement est total pour ce paiement et conserve sa trace ; correction par remboursement puis nouvelle saisie, jamais suppression silencieuse. Aucun paiement ne peut dépasser le solde. |
| Audit | Acteur, action, ressource, date UTC, corrélation et contexte minimal ; jamais de mot de passe, secret ou copie systématique de données personnelles. |

Une demande publique crée une personne et une adhésion en `demande`, sans créer ni lier automatiquement de compte WordPress sur la seule foi d'un email. Le formulaire signale une réception générique ; les doublons potentiels sont examinés par un gestionnaire, sans révéler l'existence d'une personne. Le gestionnaire rattache explicitement la demande à une personne existante avant décision si nécessaire ; la fiche provisoire sans autre référence est alors supprimée, sans modifier la fiche existante, et le rapprochement est audité. Une liaison à un compte existant exige une action authentifiée du titulaire confirmant une proposition faite à ce compte par un administrateur, ou une procédure de vérification d'identité par un administrateur associatif ; un compte et une personne ne peuvent être liés qu'une fois. L'accès au portail exige un compte lié : l'acceptation et le paiement ne créent pas de compte implicitement.

Transitions autorisées : `demande` → `refusee` ou `en_attente_paiement` à la décision du gestionnaire ; l'acceptation crée la cotisation exactement une fois. Lorsque le solde devient nul, l'adhésion passe à `active` si la période a commencé, sinon à `validee` jusqu'à son début. Une cotisation gratuite suit la même règle sans paiement. À la fin de la période, une adhésion validée ou active devient `expiree` ; l'état effectif est calculé à la lecture selon la date locale WordPress, sans dépendre de WP-Cron. Une adhésion en attente peut être `annulee` par le gestionnaire ; une demande refusée ou annulée ne peut être réactivée, une nouvelle demande est nécessaire.

La cotisation est `en_attente` si aucun paiement net, `partielle` si 0 < payé < attendu, `payee` si solde nul, `en_retard` si solde positif après l'échéance, `annulee` si l'adhésion en attente est annulée, et `remboursee` si tous les paiements précédemment confirmés sont remboursés. Priorité des statuts : `annulee`, `payee`, `remboursee`, `en_retard`, puis `partielle` ou `en_attente` ; une cotisation remboursée peut aussi être signalée en retard par un indicateur séparé. L'annulation est interdite tant qu'un paiement net existe : le rembourser d'abord. Un remboursement qui rouvre le solde fait repasser l'adhésion non expirée en `en_attente_paiement` ; il ne réactive pas une adhésion expirée. Pour une cotisation gratuite, `payee` prime sur `en_attente`. Le montant payé, le solde et ces statuts sont dérivés des paiements, pas saisis indépendamment.

Un paiement est autorisé uniquement sur une cotisation non annulée avec solde positif, y compris après échéance ou expiration ; régler une période expirée ne la réactive pas. Le renouvellement crée une nouvelle demande liée à la même personne, pour une période ultérieure sans chevauchement ; il ne modifie pas l'adhésion précédente. Les dates métier sont des dates locales sans heure : les deux bornes sont inclusives, l'échéance est le dernier jour de paiement sans retard. Les horodatages techniques sont en UTC. Les montants sont en centimes EUR entiers, sans flottant.

### 5.3. Tables et intégrité

Les noms ci-dessous sont logiques : utiliser `$wpdb->prefix`, `$wpdb` derrière des repositories et des migrations versionnées sous verrou. Les dates techniques `created_at`/`updated_at` sont UTC ; les clés sont des entiers stables. Les relations sont contrôlées par les services et repositories même si le moteur ne fournit pas de clés étrangères. Interdire les suppressions laissant des références orphelines ; archiver les types et conserver l'historique financier.

| Table | Colonnes principales et index/contraintes |
|---|---|
| Options API / `asm_settings` | Options simples via `SettingsManager` ; si des paramètres structurés nécessitent `asm_settings`, clé unique et valeur validée. Fiche association, exercice, devise, renouvellement et conservation. |
| `asm_people` | `id`, `member_number` unique, `wp_user_id` nullable et unique lorsqu'il est renseigné, identité, coordonnées, `created_at`, `updated_at` ; index de recherche sur nom et email. |
| `asm_membership_types` | `id`, `label`, `default_amount_cents`, `duration_months`, `active`, dates techniques ; index sur `active`. |
| `asm_memberships` | `id`, `person_id`, `type_id`, `start_date`, `end_date`, `status`, `decided_at`, dates techniques ; index `(person_id, start_date, end_date)` et `status`. Contrôle transactionnel des doublons et chevauchements par personne. |
| `asm_dues` | `id`, `membership_id` unique, `amount_cents`, `due_date`, dates techniques ; index `due_date`. Le statut et le solde sont calculés. |
| `asm_payments` | `id`, `due_id`, `amount_cents`, `method`, `payment_date`, `reference`, `status`, `refunded_at`, dates techniques ; index `(due_id, status)`. |
| `asm_operations` | `id`, `operation_key` unique, type, empreinte des paramètres validés, référence au résultat et date UTC. Chaque commande de décision, paiement ou remboursement fournit une clé ; une répétition identique renvoie le résultat initial, une clé réutilisée avec d'autres données est refusée. Ne pas conserver les données personnelles brutes dans l'empreinte. |
| `asm_audit_logs` | Champs et restrictions du [Core §13](specification-technique-core.md#13-journal-daudit) ; index sur ressource, acteur et date. Conservation configurable, accès réservé. |
| Tables noyau | `asm_modules`, `asm_migrations` et `asm_jobs` si nécessaire selon [Core §8](specification-technique-core.md#8-base-de-données). |

Les décisions, créations de cotisation, paiements et remboursements utilisent des transactions sur tables transactionnelles : verrouiller la personne ou la cotisation concernée, vérifier les invariants et la clé d'opération, écrire le résultat et l'audit avant validation atomique. Une panne ne doit pas laisser une décision sans cotisation ni un paiement sans audit. Les événements internes ne remplacent pas cette transaction. Une réémission d'une décision avec la même clé est idempotente ; une autre décision sur une demande déjà traitée est refusée.

### 5.4. Services et dépendances

| Service | Responsabilités |
|---|---|
| Configuration (ASM-01) | Assistant, validation de la fiche et des paramètres, état de configuration et tableau de bord limité aux données autorisées. Utilise `SettingsManager`. |
| Personnes (ASM-02) | Création, recherche, modification, rapprochement des doublons et liaison vérifiée au compte ; import/export CSV. |
| Adhésions (ASM-02/03) | Types, demande, décision, contrôle des périodes, statut effectif et renouvellement. Orchestre la création unique de cotisation. |
| Cotisations et paiements (ASM-03) | Calcul du solde et des statuts, saisie manuelle, remboursement, reçu et idempotence ; aucune dépendance à un prestataire externe. |
| Portail (ASM-05) | Résolution du compte lié, accès aux seules ressources de cette personne, modification des coordonnées et renouvellement. |
| Transverses Core | Autorisation, audit, migrations, stockage privé si un reçu est persisté, événements versionnés et repositories. Le domaine reste indépendant de WordPress ; les modules communiquent par contrats. |

### 5.5. Contrat REST

Toutes les routes sont relatives à `/wp-json/assomanager/v1`. Les droits abrégés renvoient à la matrice §5.6. Sauf demande publique, authentification WordPress obligatoire ; interfaces intégrées avec cookie et nonce REST. Chaque route possède un `permission_callback` et les services revérifient les droits et la ressource. Les identifiants des routes sont internes et ne confèrent aucun droit.

| Méthode et route | Usage et entrée principale | Droit |
|---|---|---|
| `GET/PATCH /settings` | Lire/modifier fiche association et paramètres de l'assistant ; validation des champs | Configurer |
| `GET /dashboard` | Comptages des demandes, adhésions et soldes, filtrés par droits | Voir membres ; soldes uniquement si paiements |
| `GET/POST /members` | Liste paginée/recherchable ou création d'une personne (identité, coordonnées) | Voir / créer membres |
| `GET/PATCH /members/{id}` | Lire/modifier une personne et son historique autorisé | Voir / modifier membres |
| `POST /members/{id}/account-link` | Demander/confirmer une liaison vérifiée à un compte | Politique de liaison §5.6 |
| `GET/POST /membership-types`, `PATCH /membership-types/{id}` | Lister, créer, modifier ou désactiver un type | Voir membres / gérer adhésions |
| `GET /public/membership-types` | Libellé, montant et durée des seuls types actifs pour le formulaire public | Public |
| `POST /membership-applications` | Demande publique : identité, coordonnées, type actif, période proposée ; réponse générique | Public |
| `GET /memberships`, `GET /memberships/{id}` | Liste filtrable par statut/personne et détail | Voir membres |
| `POST /memberships/{id}/person` | Rattacher une demande non décidée à une personne existante après vérification ; conserver la trace du rapprochement | Gérer adhésions et modifier membres |
| `POST /memberships/{id}/decision` | Accepter ou refuser une demande, avec clé d'opération ; acceptation fixe montant, échéance et période | Gérer adhésions |
| `POST /memberships/{id}/cancel` | Annuler une adhésion en attente sans paiement net | Gérer adhésions |
| `GET /dues`, `GET /dues/{id}` | Liste et détail avec montant attendu, payé, solde et statut | Gérer paiements |
| `POST /dues/{id}/payments` | Enregistrer montant, mode, date, référence et clé d'opération | Gérer paiements |
| `POST /payments/{id}/refund` | Rembourser intégralement un paiement confirmé, avec clé d'opération | Gérer paiements |
| `GET /payments/{id}/receipt` | Reçu simple du paiement confirmé, généré à la demande | Gérer paiements ou propriétaire |
| `GET/PATCH /me/profile` | Consulter son profil ou modifier ses seules coordonnées | Propriétaire lié |
| `GET /me/memberships`, `GET /me/dues` | Historique personnel, cotisations et paiements associés | Propriétaire lié |
| `GET /me/dues/{id}` | Détail personnel d'une cotisation avec solde et paiements, notamment avant paiement | Propriétaire lié |
| `POST /me/memberships/renew` | Demander un renouvellement : type actif et période proposée | Propriétaire lié |
| `POST /members/import`, `GET /members/export` | Import CSV et export CSV des personnes | Créer / voir membres |

Les listes acceptent `page`, `per_page` borné et filtres documentés dans leur schéma ; elles renvoient les métadonnées de pagination WordPress. Les dates sont au format `YYYY-MM-DD`, les montants des entiers en centimes ; les champs inconnus, dates invalides, périodes inversées et montants hors bornes sont refusés. Les réponses exposent uniquement les champs nécessaires au droit demandé. Succès : 200, ou 201 pour une création ; erreurs `WP_Error` : 400 validation, 401 non authentifié, 403 interdit, 404 ressource absente ou non accessible, 409 conflit de statut, période ou clé. Pas de détails personnels dans les erreurs.

La demande publique est limitée aux champs nécessaires, protégée contre les abus (limitation de débit et anti-CSRF adaptés au formulaire public), et ne donne aucun accès ultérieur par identifiant de demande. La politique de confidentialité et l'information sur le traitement sont affichées ; ne pas supposer que le consentement est toujours la base légale. L'authentification externe et les webhooks sont hors MVP.

### 5.6. Permissions

Refus par défaut. Les fonctions associatives ne sont pas des rôles WordPress ; les capabilities sont attribuées explicitement par un administrateur habilité. Le tableau décrit des profils types, pas des droits implicites attachés au titre de président, secrétaire ou trésorier.

| Action | Administrateur associatif | Gestionnaire habilité | Adhérent lié | Visiteur |
|---|---|---|---|---|
| Configurer : `asm_manage_settings` | Oui | Si capacité | Non | Non |
| Voir membres / export : `asm_view_members` | Si capacité | Si capacité | Sa fiche et son historique via `/me` seulement | Non |
| Créer/importer : `asm_create_members` ; modifier : `asm_edit_members` | Si capacité | Si capacité | Ses coordonnées via `/me` seulement | Demande publique uniquement |
| Décider, annuler, gérer types : `asm_manage_memberships` | Si capacité | Si capacité | Demander son renouvellement seulement | Non |
| Cotisations, paiements, remboursements : `asm_manage_payments` | Si capacité | Si capacité | Ses cotisations et reçus seulement | Non |
| Audit et attribution des capacités | Si `asm_manage_settings` | Non | Non | Non |

Un administrateur associatif doté de `asm_manage_settings` propose une liaison à un compte précis ou la crée après vérification d'identité. Seul le titulaire authentifié du compte destinataire peut confirmer la proposition ; une proposition non confirmée ne donne aucun accès. Le serveur refuse liaison déjà utilisée, substitution de compte et modification du lien par simple changement d'email. Un membre sans liaison n'a pas d'accès personnel. Les ressources d'autrui, exports et reçus sont refusés même si leur identifiant est connu ; contrôler aussi les accès directs aux services et téléchargements.

### 5.7. Interfaces et échanges

- **Installation et administration** : activation et assistant (identité, coordonnées, exercice, type et durée d'adhésion, responsables, vérification), fiche association, gestion des capacités, tableau de bord, listes paginées, recherche/filtres, fiches, décision, cotisations et paiements. Les actions et indicateurs reflètent les droits effectifs.
- **Formulaire public** : type actif, période proposée, identité et coordonnées ; validation, information de confidentialité et confirmation générique. Aucun accès au dossier depuis cette confirmation.
- **Portail responsive** : profil et coordonnées modifiables, statut et historique, solde et reçu personnel, demande de renouvellement ; gestion du mot de passe déléguée à WordPress. États vides, erreurs et absence de compte lié sont explicites ; accessibilité visée WCAG 2.2 AA.
- **CSV personnes** : UTF-8 avec en-têtes `member_number,first_name,last_name,email,phone,address` ; export limité aux champs autorisés, sans données financières ni comptes. Import réservé aux personnes : validation de chaque ligne, aperçu des erreurs et doublons par numéro/email avant confirmation, rapport des lignes créées ou rejetées, aucune liaison de compte ni adhésion implicite. Ne jamais écraser une personne existante sur la seule correspondance d'email. Neutraliser les formules de tableur à l'export ; limiter taille et types des fichiers, sans les exposer publiquement.
- **Reçu** : identité de l'association et de la personne, référence, date, mode et montant du paiement confirmé ; consultation ou téléchargement après contrôle d'identité et d'autorisation, sans URL publique permanente. Aucun reçu de paiement pour une cotisation gratuite ou un paiement remboursé.

### 5.8. Tests prévus

- **Unitaires PHPUnit** : transitions admises/refusées, chevauchements et bornes inclusives, renouvellement, gratuité, retard, paiement partiel, solde, remboursement, idempotence et autorisations.
- **Intégration PHPUnit/WordPress** : installation et migrations répétées/reprises, contraintes et transactions concurrentes, décision et paiement rejoués, audit atomique, routes et schémas, liaison vérifiée, CSV et conservation à la désactivation.
- **Interface Jest et parcours Playwright** : assistant, demande, acceptation/refus, paiement, portail et renouvellement ; erreurs de validation, affichage conditionné aux droits, CSV et reçu.
- **Sécurité** : visiteur, membre non lié, membre tentant d'accéder à une autre personne ou à son reçu, gestionnaire sans capacité, accès direct aux services, nonce absent/invalide, injection SQL/HTML, CSV à formule, requêtes répétées et demandes publiques abusives. Vérifier également l'absence de données personnelles ou secrets dans les erreurs et l'audit.

### 5.9. Critères d'acceptation

1. Sur une installation compatible vierge, le Core s'active sans Premium ; l'assistant enregistre la fiche et les paramètres, puis une réactivation conserve données et configuration.
2. Un visiteur soumet une demande ; un gestionnaire autorisé la retrouve et peut l'accepter ou la refuser. Un refus ne crée aucune cotisation ; une acceptation répétée ne crée qu'une cotisation.
3. Pour une cotisation de 2 000 centimes, un paiement de 500 puis un de 1 500 donnent successivement les soldes 1 500 puis 0 et les statuts partielle puis payée. Une répétition avec la même clé ne double pas le paiement ; un dépassement est refusé. Un remboursement rouvre le solde ; une cotisation gratuite est payée sans règlement.
4. Une adhésion payée devient active pendant sa période et expire après sa fin. Le renouvellement crée une nouvelle demande sans modifier l'historique ; une période chevauchante est refusée.
5. Après liaison vérifiée à son compte, l'adhérent voit uniquement ses données, ses cotisations et ses reçus, et peut modifier ses coordonnées et demander son renouvellement. Sans liaison ou avec l'identifiant d'autrui, aucun accès personnel n'est accordé.
6. Un gestionnaire autorisé importe et exporte les personnes en CSV ; les erreurs et doublons sont signalés sans écrasement silencieux. Un utilisateur non autorisé ne peut ni exporter ni télécharger un reçu privé.
7. Configuration, décisions, paiements, remboursements, liaisons et exports sont audités sans secrets ni copie excessive de données personnelles ; les droits sont vérifiés côté serveur.
8. Les tests critiques unitaires, intégration, parcours et sécurité ci-dessus réussissent sur la matrice de compatibilité retenue ; les critères du [Core §24](specification-technique-core.md#24-critères-dacceptation) restent satisfaits.

## 6. Phases ultérieures — ordre des modules

| Phase | Modules | Édition |
|---|---|---|
| 4 | ASM-06 Finances (comptes, mouvements, budgets, subventions) | FREE/PREMIUM |
| 5 | ASM-07 Comptabilité niveau 1 (FREE), niveaux 2-3 (PREMIUM) | Mixte |
| 6 | ASM-08 Événements, ASM-10 Documents | Mixte |
| 7 | ASM-04 Intranet, ASM-09 Communication | Mixte |
| 8 | ASM-11 Gouvernance, ASM-12 Bénévolat | PREMIUM |
| 9 | ASM-13 Automatisations, licences, paiement en ligne (HelloAsso prioritaire, sous réserve de faisabilité) | PREMIUM |

### 6.1. Proposition de spécification — ASM-08 et ASM-10

**Statut : spécification validée le 2026-12-31.** Le périmètre FREE est limité aux choix détaillés ci-dessous ; les fonctionnalités Premium restent dans le plugin séparé et ne doivent pas être simulées par une capacité utilisateur. Désactiver un module ou Premium ne supprime pas ses données.

#### ASM-08 — Événements et activités

- **Objectif et interface :** permettre à un gestionnaire de créer et modifier des événements, les retrouver dans une liste et un calendrier, consulter les inscrits et annuler un événement. Un utilisateur autorisé consulte les événements visibles et gère sa propre inscription. Les interfaces doivent être accessibles et ne présenter que les actions autorisées.
- **Fiche :** identifiant stable, titre, description, type, organisateur, début et fin avec fuseau, lieu, capacité facultative, tarif indicatif en centimes et devise, conditions, visibilité, état et documents associés. Le début et la fin sont stockés en UTC, affichés avec le fuseau choisi et la fin ne précède pas le début. Une capacité absente signifie illimitée ; une capacité renseignée est strictement positive.
- **Cycle validé :** brouillon → publié → annulé, avec annulation également possible depuis le brouillon. Une publication ne revient pas en brouillon et une annulation est terminale. Seul un événement publié est ouvert aux inscriptions ; un événement annulé reste consultable par ses gestionnaires et ses inscrits actifs. La suppression physique d'un événement ayant des inscriptions n'est pas proposée. L'annulation ne déclenche ni remboursement ni notification automatique.
- **Inscription simple :** un compte authentifié lié à une personne s'inscrit lui-même ou annule son inscription. Une seule inscription active par personne et événement ; une nouvelle demande identique ne crée pas de doublon. Le nombre d'inscriptions actives ne dépasse pas la capacité, y compris en cas de requêtes simultanées ; réduire la capacité sous ce nombre est refusé. Annuler une inscription libère sa place.
- **Visibilité validée :** une fiche publiée publique peut être consultée sans compte, sans liste de participants ni données personnelles ; une fiche privée est réservée aux gestionnaires habilités et aux comptes explicitement autorisés par un gestionnaire. Les inscrits actifs gardent accès à l'événement annulé. Les listes et le calendrier appliquent les mêmes filtres que le détail.
- **Hors périmètre FREE initial :** inscriptions sans liaison de compte, récurrence (simple ou avancée), encaissement, billetterie, liste d'attente, suivi des présences, QR codes et statistiques. Le tarif indicatif ne crée ni paiement ni réservation payante.

#### ASM-10 — Documents

- **Objectif et interface :** un gestionnaire habilité dépose, classe, recherche et consulte les métadonnées des documents, puis peut les rendre indisponibles. Un utilisateur autorisé voit et télécharge uniquement les documents auxquels il a accès. Un lien entre un document et un événement ne donne aucun droit supplémentaire sur le document ou sur la liste des participants.
- **Métadonnées :** identifiant stable, nom affiché, type MIME et taille vérifiés par le stockage, auteur, date de dépôt UTC, catégorie, dossier, module, projet et section facultatifs, niveau de confidentialité, destinataires autorisés et indication de conservation. Une première version est enregistrée ; historique de versions, commentaires, validation et archivage sont Premium. Les champs de classement ne constituent pas à eux seuls une autorisation.
- **Accès validé :** refus par défaut ; `asm_manage_documents` permet la gestion, et chaque téléchargement est aussi soumis à une politique de ressource. Un document personnel exige un propriétaire lié et n'est visible que par lui ; un document restreint destiné à d'autres utilisateurs exige une attribution explicite. Le classement par section ne donne aucun droit d'accès ; aucun document n'est publié aux visiteurs ni exposé par URL directe.
- **Stockage :** réutiliser `FileStorageInterface` pour valider et stocker les fichiers hors emplacement public, puis enregistrer un résolveur auprès de `FileAccessService` et une politique de ressource auprès du service d'autorisation pour la route authentifiée existante `/files/{type}/{id}`. Le client ne choisit jamais le chemin de stockage. Ne pas exposer ce chemin dans l'API ; un fichier absent ou non autorisé produit une réponse indistinguable. Si stockage et enregistrement des métadonnées échouent partiellement, nettoyer ou rendre récupérable le fichier orphelin sans rendre le document accessible.
- **Conservation :** l'indication de conservation n'entraîne pas de suppression automatique ni de promesse de conformité. Les durées, motifs, modalités de suppression et éventuelles obligations légales doivent être validés avant leur automatisation.

#### Conception et contrats proposés

- Créer des services et repositories distincts des contrôleurs WordPress, avec migrations versionnées pour `asm_events`, `asm_registrations`, `asm_documents` et les associations nécessaires. Indexer les recherches, la visibilité et les relations ; garantir l'unicité d'une inscription active et l'intégrité des références. Les changements de capacité et inscriptions doivent être atomiques sur des tables transactionnelles.
- Prévoir les routes authentifiées `/events`, `/events/{id}`, `/events/{id}/registrations`, `/documents` et `/documents/{id}` pour les listes, créations, détails et actions autorisées ; définir les méthodes, schémas, filtres et transitions exacts lors de la conception. Une route de lecture publique d'événements ne retourne que les champs explicitement publics. Pagination bornée, validation stricte, réponses minimales et erreurs génériques suivent les conventions du §5.5.
- Introduire une capacité explicite `asm_manage_events` plutôt que réutiliser un droit sans rapport ; vérifier les capacités et politiques dans les services, les routes et les interfaces. L'inscription personnelle repose sur la liaison vérifiée existante, jamais sur un identifiant de personne fourni comme preuve d'identité.
- Auditer les opérations sensibles et téléchargements sans contenu de fichier ni données personnelles superflues. Les événements internes éventuels sont versionnés et ne remplacent pas les transactions ; aucune livraison fiable ou notification n'est supposée du seul fait de leur émission.

#### Vérification

Les tests d'acceptation couvrent création et calendrier, visibilité publique/privée, inscription et annulation, doublons et dernière place concurrente, réduction de capacité, séparation des droits sur événements et documents, dépôt invalide, nettoyage après erreur, téléchargement autorisé ou refusé, absence d'URL publique, désactivation sans perte de données et audit. Vérifier également l'isolation des données personnelles et l'absence de régression du stockage privé et du portail existants. La date de conservation reste une métadonnée indicative : aucune suppression automatique ou règle juridique n'est déduite.

### 6.2. Spécification — ASM-04 et ASM-09

Voir [la spécification fonctionnelle ASM-04 / ASM-09](specification-asm-04-intranet-asm-09-communication.md). La première livraison FREE couvre les espaces privés aux adhérents actuels, les tâches et les annonces internes ; elle n'envoie pas de communications externes.

### 6.3. Étude préalable — vote électronique ASM-11

**Statut : étude préliminaire au 31 décembre 2026, non validée juridiquement.** Elle concerne le vote à distance par correspondance électronique pour les décisions d'associations françaises, dans le périmètre PREMIUM d'ASM-11. Elle ne constitue ni une consultation juridique, ni une autorisation de développer ou d'ouvrir un scrutin. Les sources officielles ci-dessous ont été consultées par leurs extraits indexés ; leurs textes complets et leur version en vigueur doivent être vérifiés avant toute décision. ASM-12 (bénévolat et ressources) ne dépend pas du vote électronique ; son périmètre reste à spécifier séparément.

#### Cadre associatif à vérifier pour chaque scrutin

La liberté d'organisation des associations ne dispense pas de respecter les textes applicables, les statuts et, le cas échéant, le règlement intérieur. Les régimes particuliers, notamment le droit local d'Alsace-Moselle, les associations agréées ou reconnues d'utilité publique et les textes propres à certains scrutins, peuvent imposer d'autres règles. L'association doit faire vérifier par un professionnel compétent que la réunion et le vote à distance sont permis et que leurs modalités sont compatibles avec ces règles ; si nécessaire, faire modifier les statuts ou le règlement selon la procédure applicable avant le scrutin. Ne pas supposer qu'une clause générique suffit ni que tous les scrutins associatifs suivent une règle unique ([Service public : statuts](https://www.service-public.gouv.fr/particuliers/vosdroits/F1120), [instances dirigeantes](https://www.service-public.gouv.fr/particuliers/vosdroits/F1121)).

Avant chaque scrutin, l'association doit arrêter et documenter l'organe compétent, l'ordre du jour, les convocations et délais, les personnes admises et leurs droits de vote, les procurations et leurs limites, le quorum, les majorités et le traitement des abstentions, votes blancs et nuls. Définir aussi les modalités de participation à distance, la période de vote, le dépouillement, la proclamation, le procès-verbal et les voies de contestation. Ces choix découlent du cadre applicable ; le logiciel ne les détermine pas et ne garantit pas la validité d'une décision.

#### Protection des données et sécurité

- L'association doit identifier le responsable de traitement, les éventuels sous-traitants et leurs obligations contractuelles, la finalité et la base juridique du traitement, les destinataires, les éventuels transferts hors EEE et les mesures de protection. Informer les personnes et organiser l'exercice de leurs droits selon le [RGPD](https://eur-lex.europa.eu/eli/reg/2016/679/oj?locale=fr) ; examiner séparément toute donnée sensible éventuellement révélée par le scrutin et, si l'article 9 s'applique, l'exception requise en plus de la base juridique. Voir le [guide CNIL pour les associations](https://www.cnil.fr/sites/cnil/files/atoms/files/cnil-guide_association.pdf).
- Documenter les données strictement nécessaires, les accès et les durées ou critères de conservation distincts des listes électorales, émargements, bulletins, journaux et procès-verbaux, ainsi que l'archivage, la suppression ou l'anonymisation. Les besoins de preuve et les délais de contestation doivent être vérifiés pour le scrutin concerné ; aucune durée universelle n'est fixée ici.
- Évaluer et documenter les risques pour les personnes avant traitement et réaliser une analyse d'impact relative à la protection des données (AIPD) lorsqu'elle est requise, notamment en cas de risque élevé au sens de l'article 35 du RGPD ou si le traitement figure sur la liste applicable de la CNIL. Prévoir la consultation préalable de la CNIL si un risque élevé résiduel subsiste malgré les mesures envisagées. Voir la [liste CNIL des traitements nécessitant une AIPD](https://www.legifrance.gouv.fr/jorf/id/JORFTEXT000037559521/).
- La [délibération CNIL n° 2019-053](https://www.legifrance.gouv.fr/cnil/id/CNILTEXT000038663650) est une recommandation pour le vote par correspondance électronique, notamment par Internet, et non une autorisation générale de voter. Elle distingue trois niveaux de risque et les objectifs de sécurité associés : le niveau doit être justifié pour chaque contexte, sans présumer qu'un scrutin associatif relève toujours du niveau le plus faible. Vérifier également les éventuelles obligations sectorielles.
- Pour un vote secret, préserver le secret et le caractère personnel et libre du vote, y compris face aux administrateurs et au prestataire ; séparer émargement et bulletin de façon à empêcher leur rapprochement. Pour tout scrutin, prévoir authentification et habilitation des électeurs, unicité du vote y compris en cas de procuration ou de canaux mixtes, intégrité de l'urne, confidentialité, disponibilité, contrôle du dépouillement et traçabilité sans exposer les choix individuels secrets. L'accusé de réception ne doit pas révéler le choix. Ne pas confondre vote nominatif et vote secret.
- La recommandation CNIL prévoit notamment une expertise indépendante de la solution, interne ou fournie par un prestataire, et des objectifs adaptés au niveau de risque. Définir les responsabilités, le contrôle du scrutin, les tests, la gestion d'incident, l'interruption ou reprise, les recours et une solution de repli compatible avec les règles applicables ; tenir compte de l'accessibilité et des personnes ne pouvant pas utiliser l'outil.

#### Décision et conditions de passage

**Décision : ne pas mettre en production de vote électronique sur la seule base de cette étude.** Avant conception détaillée puis livraison, obtenir une validation juridique du périmètre et des modalités types ; réaliser l'analyse de risques et, si nécessaire, l'AIPD ; choisir le niveau et satisfaire les objectifs applicables de la recommandation CNIL ; définir l'architecture et les procédures, puis obtenir une expertise indépendante et traiter ses conclusions. Faire valider les règles propres à chaque association avant chaque scrutin. Si une condition ne peut être démontrée, maintenir le vote électronique hors service et utiliser une autre modalité légalement admise.

La future validation devra notamment vérifier les droits et procurations, les cas de quorum et de majorité, l'unicité sur plusieurs canaux, le secret face aux rôles privilégiés, l'intégrité et le dépouillement, les incidents et reprises, l'accessibilité, les durées de conservation et l'exercice des droits. Ces critères restent à détailler avec la conception et ne valent pas certification de conformité.

## 7. Organisation du dépôt

```text
docs/        cahier des charges, spécifications, ADR, ce plan
assomanager/ plugin Core (à créer au Lot A, structure ST-CORE-001 §4)
```

Le plugin Premium aura son propre dépôt ou dossier dédié, créé en phase 9. La [spécification de la phase 9](specification-phase-9-premium.md), à valider, propose la politique d'expiration et les prérequis.

## 8. Suivi et workflow

- **Jalons GitHub** : un par phase (« P1 Core Lot A », …). **Issues** : un livrable `CORE-0xx` ou une user story par issue, étiquetées `module:ASM-xx`, `lot:A-D`, `edition:free|premium`, `type:spec|impl|test|doc`.
- **Branches** : `main` protégée ; branches `feat/<module>-<sujet>` ; PR obligatoire avec tests.
- **Décisions d'architecture** : ADR courts dans `docs/adr/` (ex. `0001-container-leger.md`).
- Modèle de spécification de module : objectifs, entités, tables, services, endpoints, permissions, interfaces, tests, critères d'acceptation.

## 9. Définition de « terminé »

- Spécification du périmètre validée, code dans le périmètre uniquement
- Autorisations vérifiées côté serveur (UI, service, REST, export, téléchargement), entrées validées, sorties échappées, SQL préparé
- Opérations sensibles auditées ; montants en centimes ; dates en UTC
- Tests unitaires/intégration/sécurité ajoutés, CI verte, standards de code respectés
- Documentation et notes de version mises à jour
- Aucune promesse de conformité juridique/comptable sans validation d'un professionnel

## 10. Risques

| Risque | Mitigation |
|---|---|
| Périmètre trop large | MVP strict ; modules Premium reportés |
| Conformité comptable/RGPD | Validation par un professionnel avant toute promesse |
| Migrations DDL non transactionnelles | Verrou, reprise testée, migrations idempotentes |
| Paiements dupliqués | Orchestration idempotente, outbox pour flux critiques |
| Couplage Core/Premium | Contrats et événements versionnés |
