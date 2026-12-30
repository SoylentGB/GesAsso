# AssoManager — Plan d'organisation du développement

Dérivé du [cahier des charges V2](cahier-des-charges-v2.md) (§22-25, 27) et de la [spécification technique du Core](specification-technique-core.md) (§23-27). Document vivant : les durées ne sont pas estimées avant la conception détaillée du MVP.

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
| 7 | Intranet et communication | À faire |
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

Prochaine étape immédiate : plan d'implémentation détaillé du **Lot A**.

Critères de sortie : ST-CORE-001 §24 (installation idempotente, migrations, cycles de dépendances refusés, REST et fichiers sécurisés, audit, désactivation sans perte, tests critiques verts).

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

## 7. Organisation du dépôt

```text
docs/        cahier des charges, spécifications, ADR, ce plan
assomanager/ plugin Core (à créer au Lot A, structure ST-CORE-001 §4)
```

Le plugin Premium aura son propre dépôt ou dossier dédié, créé en phase 9.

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
