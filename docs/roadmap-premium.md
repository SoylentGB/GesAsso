# AssoManager Premium — Spécification de développement et roadmap par sprint

**Statut : roadmap validée le 2026-12-31 (version 1.0).** Aucun module Premium n'est implémenté avant la validation de sa spécification détaillée. Ce document complète la [phase 9 — Premium](specification-phase-9-premium.md) et le [plan de développement](plan-de-developpement.md). Les estimations ne constituent pas un engagement contractuel.

## 1. Contexte et périmètre

- Plugin : `assomanager-premium` ; dépendance : AssoManager Core ; une association par WordPress.
- Offre : abonnement annuel. Les données restent conservées et exportables après expiration.
- Domaines : adhérents avancés ; paiements et automatisations ; finances et comptabilité ; collaboration ; gouvernance ; bénévolat et ressources.

## Décisions de cadrage validées

- Licence : vérification quotidienne ; tolérance hors ligne de 14 jours au plus depuis la dernière réponse valide, jamais au-delà de l'expiration ; aucun délai de grâce ; préavis à 30 puis 7 jours. Le serveur dédié est exploité par l'éditeur et signe des JWS RS256, vérifiés avec les clés publiques embarquées dans le plugin.
- Premier lot d'automatisations : courriels modèles de bienvenue, confirmation de paiement, relance de cotisation et rappel d'événement. Convocations, pièces jointes et scénarios personnalisés sont différés.
- Source et livraison : dépôt privé dédié `assomanager-premium` ; archive ZIP et mises à jour HTTPS via le portail client officiel, après vérification de licence ; pas de publication sur WordPress.org.
- Paiement : HelloAsso est le premier prestataire. Ses webhooks documentent une signature HMAC-SHA-256 `x-ha-signature` ; vérifier cette signature, dédupliquer les notifications et confirmer le paiement par l'API avant imputation. L'accès aux identifiants API et à la clé de signature est requis avant activation. Les paiements fractionnés feront l'objet d'une spécification distincte avant leur sprint.

## 2. Architecture et conventions

- PHP orienté objet, Composer PSR-4, WordPress REST API, React, MySQL/MariaDB, repositories et services métiers.
- Les permissions utilisateur sont distinctes de la validité de la licence ; contrôles côté serveur.
- Montants en centimes (`BIGINT`), instants techniques en UTC, tables préfixées via `$wpdb->prefix`.
- Modules indépendants, migrations versionnées, audit, traitements idempotents, tests unitaires, d'intégration et E2E.
- Les tables Core ne sont pas dupliquées dans Premium ; les tables de ce fichier sont des extensions.

## 3. Modules

| Module | Contenu |
|---|---|
| ASM-P01 | Groupes familiaux/collectifs, champs personnalisés, workflows, statistiques |
| ASM-P02 | Prestataires de paiement, échéanciers, relances, notifications, scénarios |
| ASM-P03 | Budgets, subventions, rapprochement, partie double, analytique, immobilisations, fonds dédiés, rapports |
| ASM-P04 | Projets, tâches, espaces privés, approbations et versions documentaires |
| ASM-P05 | AG, procurations, quorum, votes (audit préalable), mandats |
| ASM-P06 | Bénévoles, heures, matériel, locaux et réservations |

## 4. Hypothèses de planification

16 sprints de 2 semaines, soit 32 semaines théoriques, hors dépendances Core non stabilisées. Chaque sprint inclut : conception, migrations, API, permissions, interface, tests, revue et documentation.

## 5. Roadmap détaillée

Durée indicative de chaque sprint : 2 semaines.

| Sprint | Thème | Travaux | Livrable / acceptation |
|---|---|---|---|
| 1 | Architecture du plugin | [Spécification PREM-S1 (proposition à valider)](specification-prem-s1-architecture.md) : créer le plugin `assomanager-premium`, Composer/PSR-4, bootstrap, vérification du Core, conteneur, registre des modules et CI | Plugin activable, tests d'activation, aucune suppression de données |
| 2 | Licences et FeatureGate | `LicenseService`, `LicenseClient`, cache, vérification, expiration, indisponibilité réseau, écran d'activation et audit | Fonctions payantes protégées ; Core utilisable sans licence |
| 3 | Familles et collectifs | Groupes, membres, contact principal, adhésions collectives, cotisation commune, API REST et interface React | Plusieurs personnes reliées à un groupe sans perdre leur historique |
| 4 | Champs personnalisés et workflows | Définitions/valeurs de champs, validation, permissions, formulaires dynamiques, instances de workflow, transitions et historique | Un gestionnaire configure un champ et un circuit d'approbation sans coder |
| 5 | Paiements en ligne | `PaymentGatewayInterface`, registre, premier adaptateur, sessions, webhooks signés, idempotence et synchronisation des cotisations | Une confirmation répétée ne crée jamais de double encaissement |
| 6 | Paiements fractionnés | Plans et échéances, calculs en centimes, paiements partiels, annulations, soldes, écrans et notifications | La somme des échéances égale le total dû, sans erreur d'arrondi |
| 7 | Relances et notifications | Règles de relance, modèles, planificateur, historique, préférences, arrêt après paiement et gestion des échecs | Aucune relance d'impayé après règlement intégral |
| 8 | Automatisations | Déclencheurs, conditions, actions autorisées, exécution asynchrone, journal, reprises et interface de scénarios | Un scénario est créé, déclenché, exécuté et audité ; jalon pilote commercial |
| 9 | Budgets et subventions | Budgets, révisions, écarts prévu/réalisé, subventions, versements, affectations, échéances et rapports | Chiffres conformes aux mouvements sources, sans double comptage |
| 10 | Rapprochement bancaire | Imports, lignes bancaires, empreintes anti-doublon, propositions de correspondance, validation et annulation contrôlée | Une ligne ne peut être rapprochée de façon incohérente plusieurs fois |
| 11 | Comptabilité en partie double | Intégrer plan, journaux, écritures et lignes du Core, numérotation, validation débit = crédit, corrections, grand livre et balance | Écritures équilibrées, états cohérents et corrections traçables |
| 12 | Comptabilité avancée | Analytique, immobilisations, amortissements, fonds dédiés, rapports et exports ; revue comptable spécialisée | Rapports reproductibles ; conformité à valider séparément |
| 13 | Collaboration avancée | Projets, jalons, tâches, affectations, espaces privés, permissions, versions documentaires et approbations | Aucun accès non autorisé aux espaces et documents |
| 14 | Gouvernance | AG, ordres du jour, présences, procurations, quorum, résolutions et mandats ; cadrer séparément le vote électronique | Quorum et procurations suivent les règles configurées ; vote non déclaré prêt |
| 15 | Bénévolat et ressources | Disponibilités, plannings, heures, inventaire, mouvements de matériel, maintenance et réservations de salles | Conflits de créneaux détectés et heures correctement totalisées |
| 16 | Stabilisation et publication | Tests sécurité, intégration, performance, migrations, licences expirées, conservation, documentation, packaging et corrections | Version candidate ; publier seulement les modules ayant passé leurs critères |

## 6. Jalons

| Jalon | Sprint | Objet |
|---|---|---|
| J1 | 2 | Infrastructure et licences |
| J2 | 4 | Adhérents avancés |
| J3 | 8 | Paiements et automatisations, pilote |
| J4 | 10 | Finances et rapprochement |
| J5 | 12 | Comptabilité avancée |
| J6 | 14 | Collaboration et gouvernance |
| J7 | 15 | Ressources |
| J8 | 16 | Version candidate à la production |

## 7. Définition de terminé (tous sprints)

- Code intégré, revu et documenté.
- Migrations testées sur installation neuve et existante.
- Permissions et sécurité vérifiées côté serveur.
- Tests unitaires et d'intégration critiques réussis.
- Aucune perte de données lors de la désactivation.
- Démonstration et critères d'acceptation validés.

## 8. Risques et conditions de mise en production

- Figer les contrats Core (personnes, adhésions, paiements, finances, écritures).
- Faire valider les règles de comptabilité associative par un professionnel compétent.
- Le vote électronique requiert une conception et un audit juridique/sécurité distincts.
- Vérifier l'accès aux identifiants API et à la clé de signature HelloAsso pour chaque association avant activation.
- Appliquer la politique de licence hors ligne et après expiration définie dans la spécification de phase 9.

## 9. Schéma SQL intégral

Modèle de conception, **non un script à lancer directement**. Remplacer `{prefix}` par `$wpdb->prefix` et `{charset_collate}` par `$wpdb->get_charset_collate()` dans les migrations PHP versionnées ; vérifier les dépendances et l'intégrité applicative. Pas de clés étrangères SQL dans cette version `dbDelta` : l'intégrité est vérifiée dans les services. Les tables Core (people, memberships, payments, accounting_*, budgets, grants, tasks, documents) sont des dépendances.

```sql
-- AssoManager Premium: schema de conception v1.0

CREATE TABLE {prefix}asm_groups (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  type VARCHAR(24) NOT NULL,
  name VARCHAR(190) NOT NULL,
  primary_contact_id BIGINT UNSIGNED NULL,
  status VARCHAR(24) NOT NULL DEFAULT 'active',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  KEY idx_primary_contact_id (primary_contact_id)
) ENGINE=InnoDB {charset_collate};

CREATE TABLE {prefix}asm_group_members (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  group_id BIGINT UNSIGNED NOT NULL,
  person_id BIGINT UNSIGNED NOT NULL,
  relationship_type VARCHAR(40) NULL,
  is_primary_contact TINYINT(1) NOT NULL DEFAULT 0,
  valid_from DATE NULL,
  valid_until DATE NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  KEY idx_person_id (person_id),
  UNIQUE KEY uq_group_id_person_id (group_id,person_id)
) ENGINE=InnoDB {charset_collate};

CREATE TABLE {prefix}asm_group_memberships (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  group_id BIGINT UNSIGNED NOT NULL,
  membership_id BIGINT UNSIGNED NOT NULL,
  status VARCHAR(24) NOT NULL DEFAULT 'active',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  KEY idx_membership_id (membership_id),
  UNIQUE KEY uq_group_id_membership_id (group_id,membership_id)
) ENGINE=InnoDB {charset_collate};

CREATE TABLE {prefix}asm_custom_fields (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  field_key VARCHAR(100) NOT NULL,
  label VARCHAR(190) NOT NULL,
  entity_type VARCHAR(40) NOT NULL DEFAULT 'person',
  field_type VARCHAR(30) NOT NULL,
  config_json LONGTEXT NULL,
  visibility VARCHAR(30) NOT NULL DEFAULT 'managers',
  is_required TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY uq_entity_type_field_key (entity_type,field_key)
) ENGINE=InnoDB {charset_collate};

CREATE TABLE {prefix}asm_custom_field_values (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  field_id BIGINT UNSIGNED NOT NULL,
  entity_id BIGINT UNSIGNED NOT NULL,
  value_json LONGTEXT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  KEY idx_entity_id (entity_id),
  UNIQUE KEY uq_field_id_entity_id (field_id,entity_id)
) ENGINE=InnoDB {charset_collate};

CREATE TABLE {prefix}asm_workflows (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  workflow_key VARCHAR(100) NOT NULL,
  name VARCHAR(190) NOT NULL,
  entity_type VARCHAR(40) NOT NULL,
  definition_json LONGTEXT NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY uq_workflow_key (workflow_key)
) ENGINE=InnoDB {charset_collate};

CREATE TABLE {prefix}asm_workflow_instances (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  workflow_id BIGINT UNSIGNED NOT NULL,
  entity_id BIGINT UNSIGNED NOT NULL,
  current_step VARCHAR(100) NOT NULL,
  status VARCHAR(24) NOT NULL DEFAULT 'active',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  KEY idx_entity_id (entity_id)
) ENGINE=InnoDB {charset_collate};

CREATE TABLE {prefix}asm_workflow_history (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  instance_id BIGINT UNSIGNED NOT NULL,
  from_step VARCHAR(100) NULL,
  to_step VARCHAR(100) NOT NULL,
  actor_user_id BIGINT UNSIGNED NULL,
  decision VARCHAR(30) NOT NULL,
  note TEXT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  KEY idx_actor_user_id (actor_user_id)
) ENGINE=InnoDB {charset_collate};

CREATE TABLE {prefix}asm_payment_providers (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  provider_key VARCHAR(60) NOT NULL,
  config_ref VARCHAR(190) NULL,
  is_enabled TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY uq_provider_key (provider_key)
) ENGINE=InnoDB {charset_collate};

CREATE TABLE {prefix}asm_payment_sessions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  provider_id BIGINT UNSIGNED NOT NULL,
  payment_request_id BIGINT UNSIGNED NOT NULL,
  external_reference VARCHAR(190) NULL,
  amount_minor BIGINT NOT NULL,
  currency CHAR(3) NOT NULL DEFAULT 'EUR',
  status VARCHAR(30) NOT NULL,
  idempotency_key VARCHAR(100) NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  KEY idx_payment_request_id (payment_request_id),
  UNIQUE KEY uq_idempotency_key (idempotency_key),
  UNIQUE KEY uq_provider_id_external_reference (provider_id,external_reference)
) ENGINE=InnoDB {charset_collate};

CREATE TABLE {prefix}asm_payment_webhook_events (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  provider_id BIGINT UNSIGNED NOT NULL,
  external_event_id VARCHAR(190) NOT NULL,
  payload_hash CHAR(64) NOT NULL,
  status VARCHAR(24) NOT NULL DEFAULT 'received',
  processed_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY uq_provider_id_external_event_id (provider_id,external_event_id)
) ENGINE=InnoDB {charset_collate};

CREATE TABLE {prefix}asm_payment_plans (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  payment_request_id BIGINT UNSIGNED NOT NULL,
  total_minor BIGINT NOT NULL,
  currency CHAR(3) NOT NULL DEFAULT 'EUR',
  status VARCHAR(24) NOT NULL DEFAULT 'active',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  KEY idx_payment_request_id (payment_request_id)
) ENGINE=InnoDB {charset_collate};

CREATE TABLE {prefix}asm_payment_installments (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  plan_id BIGINT UNSIGNED NOT NULL,
  sequence_no SMALLINT UNSIGNED NOT NULL,
  due_on DATE NOT NULL,
  amount_minor BIGINT NOT NULL,
  paid_minor BIGINT NOT NULL DEFAULT 0,
  status VARCHAR(24) NOT NULL DEFAULT 'pending',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  KEY idx_due_on (due_on),
  UNIQUE KEY uq_plan_id_sequence_no (plan_id,sequence_no)
) ENGINE=InnoDB {charset_collate};

CREATE TABLE {prefix}asm_reminder_rules (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  rule_key VARCHAR(100) NOT NULL,
  offset_days SMALLINT NOT NULL,
  max_sends SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  template_id BIGINT UNSIGNED NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY uq_rule_key (rule_key)
) ENGINE=InnoDB {charset_collate};

CREATE TABLE {prefix}asm_reminder_history (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  rule_id BIGINT UNSIGNED NOT NULL,
  payment_request_id BIGINT UNSIGNED NOT NULL,
  attempt_no SMALLINT UNSIGNED NOT NULL,
  status VARCHAR(24) NOT NULL,
  sent_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  KEY idx_payment_request_id (payment_request_id),
  UNIQUE KEY uq_rule_id_payment_request_id_attempt_no (rule_id,payment_request_id,attempt_no)
) ENGINE=InnoDB {charset_collate};

CREATE TABLE {prefix}asm_notification_templates (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  template_key VARCHAR(100) NOT NULL,
  channel VARCHAR(24) NOT NULL,
  subject TEXT NULL,
  body LONGTEXT NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY uq_template_key (template_key)
) ENGINE=InnoDB {charset_collate};

CREATE TABLE {prefix}asm_scheduled_notifications (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  template_id BIGINT UNSIGNED NOT NULL,
  recipient_person_id BIGINT UNSIGNED NOT NULL,
  scheduled_at DATETIME NOT NULL,
  status VARCHAR(24) NOT NULL DEFAULT 'pending',
  dedupe_key VARCHAR(190) NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  KEY idx_scheduled_at_status (scheduled_at,status),
  UNIQUE KEY uq_dedupe_key (dedupe_key)
) ENGINE=InnoDB {charset_collate};

CREATE TABLE {prefix}asm_automation_scenarios (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  scenario_key VARCHAR(100) NOT NULL,
  trigger_key VARCHAR(100) NOT NULL,
  definition_json LONGTEXT NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  KEY idx_trigger_key (trigger_key),
  UNIQUE KEY uq_scenario_key (scenario_key)
) ENGINE=InnoDB {charset_collate};

CREATE TABLE {prefix}asm_automation_executions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  scenario_id BIGINT UNSIGNED NOT NULL,
  source_event_id VARCHAR(100) NOT NULL,
  status VARCHAR(24) NOT NULL,
  attempt_count INT UNSIGNED NOT NULL DEFAULT 0,
  error_message TEXT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  KEY idx_status (status),
  UNIQUE KEY uq_scenario_id_source_event_id (scenario_id,source_event_id)
) ENGINE=InnoDB {charset_collate};

CREATE TABLE {prefix}asm_budget_revisions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  budget_id BIGINT UNSIGNED NOT NULL,
  revision_no INT UNSIGNED NOT NULL,
  snapshot_json LONGTEXT NOT NULL,
  actor_user_id BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY uq_budget_id_revision_no (budget_id,revision_no)
) ENGINE=InnoDB {charset_collate};

CREATE TABLE {prefix}asm_grant_payments (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  grant_id BIGINT UNSIGNED NOT NULL,
  transaction_id BIGINT UNSIGNED NULL,
  amount_minor BIGINT NOT NULL,
  received_on DATE NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  KEY idx_transaction_id (transaction_id)
) ENGINE=InnoDB {charset_collate};

CREATE TABLE {prefix}asm_grant_allocations (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  grant_id BIGINT UNSIGNED NOT NULL,
  transaction_id BIGINT UNSIGNED NOT NULL,
  amount_minor BIGINT NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  KEY idx_transaction_id (transaction_id),
  UNIQUE KEY uq_grant_id_transaction_id (grant_id,transaction_id)
) ENGINE=InnoDB {charset_collate};

CREATE TABLE {prefix}asm_grant_deadlines (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  grant_id BIGINT UNSIGNED NOT NULL,
  label VARCHAR(190) NOT NULL,
  due_on DATE NOT NULL,
  status VARCHAR(24) NOT NULL DEFAULT 'open',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  KEY idx_due_on (due_on)
) ENGINE=InnoDB {charset_collate};

CREATE TABLE {prefix}asm_bank_imports (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  financial_account_id BIGINT UNSIGNED NOT NULL,
  source_hash CHAR(64) NOT NULL,
  imported_by BIGINT UNSIGNED NOT NULL,
  status VARCHAR(24) NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY uq_financial_account_id_source_hash (financial_account_id,source_hash)
) ENGINE=InnoDB {charset_collate};

CREATE TABLE {prefix}asm_bank_statement_lines (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  import_id BIGINT UNSIGNED NOT NULL,
  line_no INT UNSIGNED NOT NULL,
  booked_on DATE NOT NULL,
  amount_minor BIGINT NOT NULL,
  reference VARCHAR(190) NULL,
  description TEXT NULL,
  fingerprint CHAR(64) NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  KEY idx_booked_on (booked_on),
  UNIQUE KEY uq_import_id_line_no (import_id,line_no),
  UNIQUE KEY uq_import_id_fingerprint (import_id,fingerprint)
) ENGINE=InnoDB {charset_collate};

CREATE TABLE {prefix}asm_reconciliation_matches (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  statement_line_id BIGINT UNSIGNED NOT NULL,
  transaction_id BIGINT UNSIGNED NOT NULL,
  matched_minor BIGINT NOT NULL,
  status VARCHAR(24) NOT NULL,
  approved_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  KEY idx_transaction_id (transaction_id),
  UNIQUE KEY uq_statement_line_id_transaction_id (statement_line_id,transaction_id)
) ENGINE=InnoDB {charset_collate};

CREATE TABLE {prefix}asm_analytic_axes (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  axis_key VARCHAR(100) NOT NULL,
  label VARCHAR(190) NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY uq_axis_key (axis_key)
) ENGINE=InnoDB {charset_collate};

CREATE TABLE {prefix}asm_analytic_values (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  axis_id BIGINT UNSIGNED NOT NULL,
  value_key VARCHAR(100) NOT NULL,
  label VARCHAR(190) NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY uq_axis_id_value_key (axis_id,value_key)
) ENGINE=InnoDB {charset_collate};

CREATE TABLE {prefix}asm_analytic_allocations (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  accounting_line_id BIGINT UNSIGNED NOT NULL,
  analytic_value_id BIGINT UNSIGNED NOT NULL,
  amount_minor BIGINT NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  KEY idx_analytic_value_id (analytic_value_id),
  UNIQUE KEY uq_accounting_line_id_analytic_value_id (accounting_line_id,analytic_value_id)
) ENGINE=InnoDB {charset_collate};

CREATE TABLE {prefix}asm_fixed_assets (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  asset_code VARCHAR(100) NOT NULL,
  name VARCHAR(190) NOT NULL,
  acquired_on DATE NOT NULL,
  cost_minor BIGINT NOT NULL,
  residual_minor BIGINT NOT NULL DEFAULT 0,
  useful_life_months INT UNSIGNED NOT NULL,
  status VARCHAR(24) NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY uq_asset_code (asset_code)
) ENGINE=InnoDB {charset_collate};

CREATE TABLE {prefix}asm_depreciation_entries (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  fixed_asset_id BIGINT UNSIGNED NOT NULL,
  period_end DATE NOT NULL,
  amount_minor BIGINT NOT NULL,
  accounting_entry_id BIGINT UNSIGNED NULL,
  status VARCHAR(24) NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  KEY idx_accounting_entry_id (accounting_entry_id),
  UNIQUE KEY uq_fixed_asset_id_period_end (fixed_asset_id,period_end)
) ENGINE=InnoDB {charset_collate};

CREATE TABLE {prefix}asm_dedicated_funds (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  fund_code VARCHAR(100) NOT NULL,
  project_id BIGINT UNSIGNED NULL,
  initial_minor BIGINT NOT NULL,
  status VARCHAR(24) NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  KEY idx_project_id (project_id),
  UNIQUE KEY uq_fund_code (fund_code)
) ENGINE=InnoDB {charset_collate};

CREATE TABLE {prefix}asm_dedicated_fund_movements (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  fund_id BIGINT UNSIGNED NOT NULL,
  accounting_entry_id BIGINT UNSIGNED NULL,
  amount_minor BIGINT NOT NULL,
  movement_type VARCHAR(24) NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  KEY idx_accounting_entry_id (accounting_entry_id)
) ENGINE=InnoDB {charset_collate};

CREATE TABLE {prefix}asm_projects (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(190) NOT NULL,
  owner_person_id BIGINT UNSIGNED NULL,
  section_id BIGINT UNSIGNED NULL,
  starts_on DATE NULL,
  ends_on DATE NULL,
  status VARCHAR(24) NOT NULL DEFAULT 'planned',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  KEY idx_owner_person_id (owner_person_id),
  KEY idx_section_id (section_id)
) ENGINE=InnoDB {charset_collate};

CREATE TABLE {prefix}asm_project_members (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  project_id BIGINT UNSIGNED NOT NULL,
  person_id BIGINT UNSIGNED NOT NULL,
  role VARCHAR(40) NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  KEY idx_person_id (person_id),
  UNIQUE KEY uq_project_id_person_id (project_id,person_id)
) ENGINE=InnoDB {charset_collate};

CREATE TABLE {prefix}asm_project_milestones (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  project_id BIGINT UNSIGNED NOT NULL,
  name VARCHAR(190) NOT NULL,
  due_on DATE NULL,
  status VARCHAR(24) NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  KEY idx_due_on (due_on)
) ENGINE=InnoDB {charset_collate};

CREATE TABLE {prefix}asm_task_assignments (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  task_id BIGINT UNSIGNED NOT NULL,
  person_id BIGINT UNSIGNED NOT NULL,
  assignment_role VARCHAR(40) NOT NULL DEFAULT 'assignee',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  KEY idx_person_id (person_id),
  UNIQUE KEY uq_task_id_person_id (task_id,person_id)
) ENGINE=InnoDB {charset_collate};

CREATE TABLE {prefix}asm_task_comments (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  task_id BIGINT UNSIGNED NOT NULL,
  author_user_id BIGINT UNSIGNED NOT NULL,
  body TEXT NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  KEY idx_author_user_id (author_user_id)
) ENGINE=InnoDB {charset_collate};

CREATE TABLE {prefix}asm_workspaces (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(190) NOT NULL,
  workspace_type VARCHAR(40) NOT NULL,
  visibility VARCHAR(24) NOT NULL DEFAULT 'private',
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id)
) ENGINE=InnoDB {charset_collate};

CREATE TABLE {prefix}asm_workspace_members (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  workspace_id BIGINT UNSIGNED NOT NULL,
  person_id BIGINT UNSIGNED NOT NULL,
  access_role VARCHAR(40) NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  KEY idx_person_id (person_id),
  UNIQUE KEY uq_workspace_id_person_id (workspace_id,person_id)
) ENGINE=InnoDB {charset_collate};

CREATE TABLE {prefix}asm_document_approvals (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  document_id BIGINT UNSIGNED NOT NULL,
  workflow_instance_id BIGINT UNSIGNED NULL,
  approver_user_id BIGINT UNSIGNED NOT NULL,
  decision VARCHAR(24) NOT NULL,
  decided_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  KEY idx_approver_user_id (approver_user_id)
) ENGINE=InnoDB {charset_collate};

CREATE TABLE {prefix}asm_document_versions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  document_id BIGINT UNSIGNED NOT NULL,
  version_no INT UNSIGNED NOT NULL,
  storage_key VARCHAR(190) NOT NULL,
  checksum CHAR(64) NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY uq_document_id_version_no (document_id,version_no)
) ENGINE=InnoDB {charset_collate};

CREATE TABLE {prefix}asm_assemblies (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  title VARCHAR(190) NOT NULL,
  held_at DATETIME NOT NULL,
  status VARCHAR(24) NOT NULL,
  quorum_rule_json LONGTEXT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  KEY idx_held_at (held_at)
) ENGINE=InnoDB {charset_collate};

CREATE TABLE {prefix}asm_assembly_attendees (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  assembly_id BIGINT UNSIGNED NOT NULL,
  person_id BIGINT UNSIGNED NOT NULL,
  attendance_type VARCHAR(24) NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  KEY idx_person_id (person_id),
  UNIQUE KEY uq_assembly_id_person_id (assembly_id,person_id)
) ENGINE=InnoDB {charset_collate};

CREATE TABLE {prefix}asm_assembly_resolutions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  assembly_id BIGINT UNSIGNED NOT NULL,
  resolution_no INT UNSIGNED NOT NULL,
  title VARCHAR(190) NOT NULL,
  status VARCHAR(24) NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY uq_assembly_id_resolution_no (assembly_id,resolution_no)
) ENGINE=InnoDB {charset_collate};

CREATE TABLE {prefix}asm_proxies (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  assembly_id BIGINT UNSIGNED NOT NULL,
  grantor_person_id BIGINT UNSIGNED NOT NULL,
  proxy_person_id BIGINT UNSIGNED NOT NULL,
  status VARCHAR(24) NOT NULL,
  revoked_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  KEY idx_proxy_person_id (proxy_person_id),
  UNIQUE KEY uq_assembly_id_grantor_person_id (assembly_id,grantor_person_id)
) ENGINE=InnoDB {charset_collate};

CREATE TABLE {prefix}asm_ballots (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  assembly_id BIGINT UNSIGNED NOT NULL,
  resolution_id BIGINT UNSIGNED NOT NULL,
  ballot_type VARCHAR(24) NOT NULL,
  status VARCHAR(24) NOT NULL,
  opens_at DATETIME NULL,
  closes_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  KEY idx_resolution_id (resolution_id)
) ENGINE=InnoDB {charset_collate};

CREATE TABLE {prefix}asm_ballot_options (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  ballot_id BIGINT UNSIGNED NOT NULL,
  option_key VARCHAR(100) NOT NULL,
  label VARCHAR(190) NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY uq_ballot_id_option_key (ballot_id,option_key)
) ENGINE=InnoDB {charset_collate};

CREATE TABLE {prefix}asm_voter_eligibility (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  ballot_id BIGINT UNSIGNED NOT NULL,
  person_id BIGINT UNSIGNED NOT NULL,
  voting_token_hash CHAR(64) NULL,
  has_voted TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  KEY idx_person_id (person_id),
  UNIQUE KEY uq_ballot_id_person_id (ballot_id,person_id)
) ENGINE=InnoDB {charset_collate};

CREATE TABLE {prefix}asm_vote_records (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  ballot_id BIGINT UNSIGNED NOT NULL,
  anonymous_receipt_hash CHAR(64) NOT NULL,
  encrypted_choice BLOB NOT NULL,
  cast_at DATETIME NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY uq_ballot_id_anonymous_receipt_hash (ballot_id,anonymous_receipt_hash)
) ENGINE=InnoDB {charset_collate};

CREATE TABLE {prefix}asm_mandates (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  person_id BIGINT UNSIGNED NOT NULL,
  role_key VARCHAR(100) NOT NULL,
  starts_on DATE NOT NULL,
  ends_on DATE NULL,
  status VARCHAR(24) NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  KEY idx_role_key (role_key)
) ENGINE=InnoDB {charset_collate};

CREATE TABLE {prefix}asm_volunteer_availability (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  person_id BIGINT UNSIGNED NOT NULL,
  starts_at DATETIME NOT NULL,
  ends_at DATETIME NOT NULL,
  availability_type VARCHAR(24) NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  KEY idx_starts_at (starts_at)
) ENGINE=InnoDB {charset_collate};

CREATE TABLE {prefix}asm_volunteer_shifts (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  project_id BIGINT UNSIGNED NULL,
  starts_at DATETIME NOT NULL,
  ends_at DATETIME NOT NULL,
  required_count SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  KEY idx_starts_at (starts_at)
) ENGINE=InnoDB {charset_collate};

CREATE TABLE {prefix}asm_volunteer_assignments (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  shift_id BIGINT UNSIGNED NOT NULL,
  person_id BIGINT UNSIGNED NOT NULL,
  status VARCHAR(24) NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  KEY idx_person_id (person_id),
  UNIQUE KEY uq_shift_id_person_id (shift_id,person_id)
) ENGINE=InnoDB {charset_collate};

CREATE TABLE {prefix}asm_volunteer_time_entries (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  person_id BIGINT UNSIGNED NOT NULL,
  shift_id BIGINT UNSIGNED NULL,
  starts_at DATETIME NOT NULL,
  ends_at DATETIME NOT NULL,
  duration_minutes INT UNSIGNED NOT NULL,
  status VARCHAR(24) NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  KEY idx_shift_id (shift_id)
) ENGINE=InnoDB {charset_collate};

CREATE TABLE {prefix}asm_assets (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  asset_code VARCHAR(100) NOT NULL,
  name VARCHAR(190) NOT NULL,
  location VARCHAR(190) NULL,
  condition_status VARCHAR(24) NOT NULL,
  responsible_person_id BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  KEY idx_responsible_person_id (responsible_person_id),
  UNIQUE KEY uq_asset_code (asset_code)
) ENGINE=InnoDB {charset_collate};

CREATE TABLE {prefix}asm_asset_movements (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  asset_id BIGINT UNSIGNED NOT NULL,
  person_id BIGINT UNSIGNED NULL,
  movement_type VARCHAR(24) NOT NULL,
  starts_at DATETIME NOT NULL,
  ends_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  KEY idx_person_id (person_id)
) ENGINE=InnoDB {charset_collate};

CREATE TABLE {prefix}asm_asset_maintenance (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  asset_id BIGINT UNSIGNED NOT NULL,
  planned_on DATE NULL,
  completed_on DATE NULL,
  description TEXT NOT NULL,
  status VARCHAR(24) NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  KEY idx_planned_on (planned_on)
) ENGINE=InnoDB {charset_collate};

CREATE TABLE {prefix}asm_rooms (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(190) NOT NULL,
  capacity INT UNSIGNED NULL,
  location VARCHAR(190) NULL,
  status VARCHAR(24) NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id)
) ENGINE=InnoDB {charset_collate};

CREATE TABLE {prefix}asm_room_reservations (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  room_id BIGINT UNSIGNED NOT NULL,
  person_id BIGINT UNSIGNED NOT NULL,
  starts_at DATETIME NOT NULL,
  ends_at DATETIME NOT NULL,
  status VARCHAR(24) NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  KEY idx_person_id (person_id),
  KEY idx_room_id_starts_at (room_id,starts_at)
) ENGINE=InnoDB {charset_collate};

CREATE TABLE {prefix}asm_premium_license_cache (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  license_fingerprint CHAR(64) NOT NULL,
  status VARCHAR(24) NOT NULL,
  checked_at DATETIME NOT NULL,
  expires_at DATETIME NULL,
  payload_json LONGTEXT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY uq_license_fingerprint (license_fingerprint)
) ENGINE=InnoDB {charset_collate};
```
