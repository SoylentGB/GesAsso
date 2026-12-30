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
- [ ] Spécifier détaillément le MVP (entités, tables, endpoints, permissions, critères d'acceptation)
- [ ] Choisir licence du code et conventions (PHPCS WordPress, PHPStan, ESLint)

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
