# Spécification — Tables manquantes du modèle de données

**Statut : spécification proposée, à valider avant toute utilisation applicative.** Elle précise le [cahier §16](cahier-des-charges-v2.md#16-modèle-de-données-proposé) et [ST-CORE-001 §8](specification-technique-core.md#8-base-de-données). Les migrations livrées ne créent que les tables, sans service, REST ni interface.

Conventions communes : préfixe `$wpdb->prefix`, InnoDB, montants en centimes entiers, horodatages UTC (`datetime`), dates métier locales (`date`) avec bornes de début/fin explicites (`end_date` nul = en cours), identifiants `bigint unsigned`, codes en `ascii_bin`. Pas de clés étrangères physiques (cohérent avec les migrations existantes) : l'intégrité est assurée par les services. Aucune suppression physique des données métier ; `down()` est refusé.

## 1. Tables Core (migration `202701010009_CreateOrganizationJobsAndNotifications`)

| Table | Rôle | Colonnes principales | Index / unicité |
|---|---|---|---|
| `asm_sections` | Sections, commissions, antennes | `section_key`, `name`, `description`, `parent_id` (nul), `status` (`active`, `archivee`), dates UTC | unique `section_key` ; `(status, name)` ; `parent_id` |
| `asm_person_sections` | Affectations personne ↔ section | `person_id`, `section_id`, `start_date`, `end_date` | unique `(person_id, section_id, start_date)` ; `(section_id, start_date, end_date)` |
| `asm_roles` | Fonctions (président, trésorier…) | `role_key`, `label`, `scope` (`association`, `section`), `active`, dates UTC | unique `role_key` ; `(active, scope)` |
| `asm_person_roles` | Mandats | `person_id`, `role_id`, `section_id` (nul si fonction d'association), `start_date`, `end_date`, dates UTC | `(person_id, start_date, end_date)` ; `(role_id, start_date, end_date)` ; `section_id` |
| `asm_jobs` | Tâches asynchrones ([ADR 0011](adr/0011-taches-planifiees.md)) | `job_type`, `job_key` (nul, idempotence), `payload` (JSON), `status`, `run_at`, `attempts`, `max_attempts`, `locked_until`, `locked_by`, `last_error` | unique `job_key` ; `(status, run_at)` ; `(job_type, status)` |
| `asm_notifications` | Notifications internes | `recipient_user_id`, `notification_key` (nul, déduplication), `type`, `title`, `body`, `link`, `read_at`, `created_at` | unique `(recipient_user_id, notification_key)` ; `(recipient_user_id, read_at, created_at)` |

Règles : une affectation ou un mandat ne se chevauche pas pour un même triplet personne/section/fonction (contrôlé par le service, pas par la base) ; un mandat clos conserve l'historique ; les statuts de `asm_jobs` sont `en_attente`, `en_cours`, `terminee`, `echouee`, `ignoree` ; les tentatives sont bornées par `max_attempts`. Les fonctions associatives restent distinctes des capacités techniques (cahier §17).

## 2. Tables hors Core (non créées par cette livraison)

Le cahier classe en PREMIUM les budgets, subventions, comptabilité en partie double, rapprochement, paiement en ligne et notifications avancées ([spécification finances](specification-asm-06-finances.md), [Premium](specification-phase-9-premium.md)). Le plugin Premium possède ses propres tables et migrations (ADR 0013, 0016) ; le Core ne les crée donc pas :

`asm_budgets`, `asm_budget_lines`, `asm_grants`, `asm_fiscal_years`, `asm_accounting_accounts`, `asm_accounting_journals`, `asm_accounting_entries`, `asm_accounting_lines`, `asm_payment_requests`.

Leur schéma sera spécifié avec les phases 4, 5 et 9, avant implémentation.

## 3. Points à valider

- Rattachement du module Gouvernance (fonctions et mandats) au Core ou à Premium : les tables `asm_roles` et `asm_person_roles` sont créées dans le Core car la fiche personne mentionne les fonctions (cahier §9), les écrans de gouvernance restant à arbitrer.
- Valeurs exactes des statuts et durée de conservation des notifications et tâches terminées.
