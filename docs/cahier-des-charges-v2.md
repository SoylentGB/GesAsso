# AssoManager — Cahier des charges fonctionnel et technique (Version 2.0)

Plugin WordPress freemium de gestion intégrale des associations françaises loi 1901.

| Paramètre | Décision |
|---|---|
| Public cible | Toutes les tailles d'associations |
| Installation | Une association par installation WordPress |
| Interface | Hybride : administration native + application moderne |
| Commercialisation | FREE + PREMIUM par abonnement annuel |
| Comptabilité | Simplifiée, partie double, avancée |
| Statut | Document de référence V2, à détailler avant développement |

## 1. Présentation générale

Les associations utilisent souvent des tableurs, messageries, outils de paiement et logiciels comptables distincts. AssoManager centralise les adhérents, cotisations, activités, bénévoles, finances, comptabilité, subventions, documents, communication et gouvernance dans WordPress.

- Centraliser les informations et réduire les doubles saisies
- Automatiser les tâches répétitives
- Faciliter la collaboration et le suivi financier
- Sécuriser les données et garantir leur exportabilité
- Permettre une progression fonctionnelle sans rupture

Principes : modularité, simplicité, évolutivité, sécurité, interopérabilité, pérennité. Les données restent accessibles et exportables après expiration de Premium.

## 2. Périmètre fonctionnel

| Code | Module | Priorité |
|---|---|---|
| ASM-01 | Administration générale | Critique |
| ASM-02 | Gestion des adhérents | Critique |
| ASM-03 | Cotisations et adhésions | Critique |
| ASM-04 | Intranet associatif | Haute |
| ASM-05 | Extranet adhérents | Critique |
| ASM-06 | Gestion financière | Haute |
| ASM-07 | Comptabilité associative | Haute |
| ASM-08 | Événements et activités | Moyenne |
| ASM-09 | Communication | Moyenne |
| ASM-10 | Gestion documentaire | Haute |
| ASM-11 | Gouvernance associative | Moyenne |
| ASM-12 | Bénévolat et ressources | Moyenne |
| ASM-13 | Automatisations et intégrations | Moyenne |

Chaque module dispose d'une configuration, de permissions, d'interfaces, de services métiers, d'une API, d'imports/exports pertinents et d'une journalisation. Ses dépendances sont explicites.

## 3. Architecture générale

### 3.1. Deux plugins

- **AssoManager Core** (`assomanager`) : noyau, administration, adhérents, cotisations essentielles, portail, comptabilité simplifiée, permissions, API et services partagés. Il fonctionne seul.
- **AssoManager Premium** (`assomanager-premium`) : comptabilité complète, automatisations, gouvernance et intégrations avancées, rapports, fonctionnalités payantes et licence. Sa désactivation ne supprime jamais les données.

### 3.2. Périmètre et couches

Une installation WordPress représente une association, pouvant avoir sections, commissions, antennes, activités, comptes bancaires, budgets et responsables. Plusieurs associations juridiquement indépendantes dans une installation sont exclues de V2.

- **Présentation** : wp-admin, application moderne, portail et formulaires publics
- **Application** : cas d'utilisation, orchestration et transactions
- **Domaine** : statuts, règles d'adhésion, financières, comptables et de gouvernance
- **Persistance** : repositories, tables, migrations et intégrité
- **Intégrations** : paiements, email, stockage et API partenaires

## 4. Interfaces utilisateurs

Administration WordPress : configuration, modules, licences, maintenance, permissions et intégrations. Application de gestion : navigation latérale, tableaux, filtres, formulaires, recherche globale, notifications et indicateurs. Portail frontend : accès sans wp-admin.

- **Président** : effectifs, évolution, synthèse financière, réunions, décisions
- **Trésorier** : trésorerie, cotisations, dépenses, budgets, rapprochements
- **Secrétaire** : demandes, convocations, documents, procès-verbaux
- **Adhérent** : statut, cotisation, documents personnels, événements

Les widgets sont conditionnés aux permissions effectives, non au seul titre associatif.

## 5. Gestion des adhérents

Distinguer personne physique, compte utilisateur WordPress et adhésion périodique. Une personne peut ne pas avoir de compte, avoir plusieurs adhésions successives ou être bénévole sans être adhérente.

- **Fiche** : identifiant, numéro, identité, coordonnées, données facultatives, catégorie, section, fonctions et historique
- **Informations financières** : cotisations, paiements, soldes et justificatifs
- **Cycle** : prospect, demande, validation, actif, renouvellement, expiré, ancien, refusé, suspendu
- **FREE** : création, import/export CSV, recherche, filtres, formulaire, validation manuelle et portail
- **PREMIUM** : champs avancés, familles, adhésions collectives, automatisation, segmentation et rapports

Une expiration ne supprime pas automatiquement la personne. Les transitions de statut doivent être contrôlées.

## 6. Cotisations et paiements

- **Types** : fixe, libre, annuelle, mensuelle, trimestrielle, familiale, réduite, soutien et gratuite
- **Cotisation** : adhérent, type, période, montant attendu/payé, solde, échéance et statut
- **Statuts** : attente, partiellement payé, payé, retard, annulé, remboursé
- **FREE** : espèces, chèque, virement, saisie manuelle, historique, reçu simple
- **PREMIUM** : paiement en ligne, fractionnement, relances, notifications et rapprochement

Un paiement confirmé met à jour solde, cotisation et éventuellement adhésion, mouvement financier, écriture comptable si activée et confirmation. L'orchestration doit être fiable et idempotente, sans doublons.

## 7. Intranet associatif

- **Espaces** : bureau, CA, commissions, sections, projets et bénévoles, chacun avec permissions
- **Collaboration** : actualités, discussions, documents, calendrier, tâches, notifications, décisions
- **Tâche** : titre, description, responsable, participants, échéance, priorité, statut, pièces et commentaires
- **Statuts de tâche** : à faire, en cours, en attente, terminée, annulée

## 8. Extranet et portail adhérent

- **Profil** : consultation, coordonnées, préférences, mot de passe via WordPress
- **Adhésion** : statut, historique, renouvellement, justificatifs et carte numérique
- **Activités** : calendrier, inscription, annulation et historique
- **Documents** : accès personnel et documents autorisés
- **Communication** : notifications, annonces, messages et contact

Contraintes : responsive, permissions, personnalisation visuelle, compatibilité thèmes, isolation CSS/JS et accessibilité.

## 9. Gestion financière

- **Comptes** : banque, caisse, paiement, compte interne — identifiant, libellé, type, devise, solde initial/calculé et statut
- **Mouvement** : date, référence, libellé, montant, sens, compte, catégorie, projet, section, justificatif, rapprochement
- **Budgets** : annuels, projets, activités, sections, prévu, engagé si pertinent, réalisé, écart et consommation
- **Subventions** : financeur, projet, demande, attribution, décisions, versements, dépenses affectées, justificatifs, échéances et état

## 10. Comptabilité associative

### 10.1. Trois niveaux

- **Niveau 1 — FREE** : recettes/dépenses, catégories, pièces, synthèse annuelle et CSV
- **Niveau 2 — PREMIUM** : partie double, plan, journaux, écritures, débit/crédit, grand livre, balance, auxiliaires, rapprochement, clôture et reports
- **Niveau 3 — PREMIUM** : analytique, fonds dédiés, subventions affectées, contributions volontaires, immobilisations, amortissements, comptes annuels, annexes et exports expert-comptable

Règle : pour toute écriture validée, total débits = total crédits. Les écritures validées ne sont pas modifiables sans traçabilité et mécanisme de correction approprié.

### 10.2. Objets et migration

Distinguer document source, opération financière et écriture comptable. Le passage du niveau simplifié à la partie double exige contrôle des données, date de transition, soldes d'ouverture, prévention des doublons, rapport et validation. Ne pas inventer d'écritures historiques.

La conformité doit être vérifiée selon les obligations de chaque association, notamment l'applicabilité du règlement ANC 2018-06, les subventions et les obligations fiscales. Validation par un professionnel compétent avant toute promesse commerciale de conformité.

## 11. Événements et activités

- **Types** : réunions, formations, AG, activités récurrentes, manifestations, sorties, événements publics/privés
- **Fiche** : titre, description, organisateur, dates, lieu, capacité, tarifs, conditions, documents et participants
- **FREE** : création, calendrier, inscription simple, liste des participants
- **PREMIUM** : paiement, billetterie, liste d'attente, récurrence avancée, présence, QR codes et statistiques

## 12. Communication

- **Canaux** : notifications, emails, newsletters, messages privés, annonces et communication publique
- **Segments** : catégorie, statut, section, participation, fonction et préférences
- **Automatisations** : bienvenue, paiement, cotisation, convocation, événement et document

Respecter les règles applicables aux communications promotionnelles, consentements et oppositions.

## 13. Gestion documentaire

- **Classement** : catégorie, dossier, module, projet, section, confidentialité
- **Métadonnées** : identifiant, nom, type, taille, auteur, date, version, droits et conservation
- Documents privés servis uniquement après vérification des autorisations
- **PREMIUM** : versionnement, commentaires, validation et archivage

## 14. Gouvernance associative

- **AG** : création, ordre du jour, convocation, pièces, présence, procurations, quorum, votes, résultats et PV
- **Votes** : simple, choix multiples, nominatif, secret sous dispositif adapté, procuration
- **Mandats** : fonctions, titulaires, début, fin, historique et alertes

Quorum, majorités et procurations doivent être paramétrables selon les statuts. Le vote électronique nécessite une étude juridique et technique préalable.

## 15. Bénévolat et ressources

- **Bénévoles** : compétences, disponibilités, missions, affectations, heures, historique et attestations
- **Matériel** : inventaire, catégories, emplacements, responsables, prêts, retours, maintenance
- **Locaux** : salles, capacités, calendriers, réservations, conflits et responsables

## 16. Modèle de données proposé

Tables dédiées avec préfixe réel WordPress. Utiliser les tables natives pour l'authentification. Le modèle physique sera validé après conception des relations.

| Table logique | Fonction |
|---|---|
| `asm_settings` | Configuration |
| `asm_people` | Personnes |
| `asm_memberships` | Adhésions |
| `asm_membership_types` | Types d'adhésion |
| `asm_sections` | Sections |
| `asm_person_sections` | Affectations |
| `asm_roles` | Fonctions |
| `asm_person_roles` | Mandats |
| `asm_dues` | Cotisations |
| `asm_payment_requests` | Demandes de paiement |
| `asm_payments` | Paiements |
| `asm_financial_accounts` | Comptes financiers |
| `asm_transactions` | Mouvements |
| `asm_budgets` | Budgets |
| `asm_budget_lines` | Lignes budgétaires |
| `asm_grants` | Subventions |
| `asm_accounting_accounts` | Plan comptable |
| `asm_accounting_journals` | Journaux |
| `asm_accounting_entries` | Écritures |
| `asm_accounting_lines` | Lignes débit/crédit |
| `asm_fiscal_years` | Exercices |
| `asm_events` | Événements |
| `asm_registrations` | Inscriptions |
| `asm_documents` | Documents |
| `asm_tasks` | Tâches |
| `asm_notifications` | Notifications |
| `asm_audit_logs` | Audit |

Exigences : clés primaires, identifiants stables, index, unicité, dates, relations, transactions, migrations versionnées, suppression compatible avec conservation et intégrité comptable.

## 17. Rôles et permissions

| Rôle | Accès principal |
|---|---|
| Administrateur technique | Configuration WordPress |
| Administrateur associatif | Paramétrage métier |
| Président | Supervision et gouvernance |
| Trésorier | Finances et comptabilité |
| Secrétaire | Adhérents et administration |
| Responsable de section | Périmètre de sa section |
| Gestionnaire d'adhésions | Adhésions et cotisations |
| Bénévole | Missions autorisées |
| Adhérent | Données personnelles |
| Visiteur | Contenus publics |

Les fonctions associatives sont distinctes des capacités techniques. Vérifier les permissions dans l'interface, les services, REST, les téléchargements et les exports, avec périmètre de section si applicable.

Capacités proposées : `asm_view_members`, `asm_create_members`, `asm_edit_members`, `asm_manage_memberships`, `asm_manage_payments`, `asm_view_finances`, `asm_manage_finances`, `asm_manage_accounting`, `asm_close_fiscal_year`, `asm_manage_documents`, `asm_manage_governance`, `asm_manage_settings`.

## 18. Freemium, licences et abonnements

### 18.1. FREE et PREMIUM

- **FREE** : administration, adhérents illimités, adhésions simples, cotisations manuelles, portail, comptabilité simplifiée, événements simples, documents essentiels et exports CSV.
- **PREMIUM annuel** : paiements en ligne, automatisations, gestion avancée, comptabilité complète, budgets, subventions, gouvernance, communication, bénévolat, ressources, intégrations et rapports.

### 18.2. Licence et expiration

- Licence : identifiant, clé/jeton, statut, début, expiration, domaine, activation et offre
- Une licence Premium autorise une seule activation WordPress à la fois, y compris les environnements de test ; la désactiver avant de la transférer vers une autre installation. Elle ne limite pas le Core gratuit.
- À expiration : FREE actif, données conservées, fonctions Premium limitées selon politique documentée, export maintenu
- Les écritures existantes restent consultables dans des conditions à fixer
- Le renouvellement rétablit les fonctions

Infrastructure commerciale distincte : site, abonnements, paiements, facturation, portail client, activations, renouvellements et mises à jour Premium.

## 19. API et intégrations

Préfixe REST proposé : `/wp-json/assomanager/v1/`. Endpoints : `/members`, `/memberships`, `/dues`, `/payments`, `/transactions`, `/accounting/entries`, `/events` et `/documents`.

Définir méthodes, schémas, validation, authentification, autorisation, erreurs, pagination et journalisation. HelloAsso est le premier prestataire de paiement en ligne à étudier pour Premium après le MVP ; Stripe, PayPal, SMTP, newsletters, WooCommerce et stockage externe restent des intégrations ultérieures à étudier.

Webhooks : création d'adhérent, validation, paiement, expiration, inscription et validation documentaire. Signature, anti-rejeu et idempotence obligatoires.

## 20. Sécurité et RGPD

- **Sécurité** : capacités, validation, échappement, SQL préparé, CSRF, uploads, secrets, audit, erreurs sans fuite
- **RGPD** : minimisation, information, bases légales, consentement si requis, export, rectification, effacement applicable, conservation et restrictions
- **Sauvegardes** : tables, fichiers, restauration, sécurité et tests documentés

## 21. Exigences non fonctionnelles

- **Compatibilité** : matrice WordPress/PHP/MySQL-MariaDB définie au §21.1 ci-dessous
- **Performance** : pagination, index, lazy loading, asynchrone, cache et imports par lots
- **Accessibilité** : viser WCAG 2.2 AA
- **Langue** : français initial, internationalisation WordPress
- **Maintenabilité** : standards, tests, documentation, versionnement, migrations et publications

### 21.1. Matrice de compatibilité

Décision du 30 décembre 2026, applicable au Core et au Premium dès leur première implémentation. Ces versions sont les cibles de développement ; aucune compatibilité testée n'est revendiquée avant l'exécution des tests.

| Composant | Minimum requis | Branches ciblées | Recommandation de production |
|---|---|---|---|
| WordPress | 7.0 | 7.0.x, 7.1.x | 7.1.x |
| PHP | 8.3 | 8.3.x, 8.4.x, 8.5.x | 8.5.x |
| MySQL | 8.4 | 8.4.x (LTS) | 8.4.x |
| MariaDB (alternative à MySQL) | 10.11 | 10.11.x (LTS) | 10.11.x |

Utiliser le dernier correctif disponible de chaque branche. Les minima ne constituent pas une promesse de compatibilité avec toutes les versions supérieures : seules les branches listées sont ciblées. MySQL et MariaDB sont deux alternatives, pas deux dépendances cumulatives. Ce socle privilégie des versions maintenues plutôt que les minima historiques de WordPress.

Prérequis complémentaires : PHP 64 bits (montants entiers), extension `mysqli`, tables métier InnoDB, encodage `utf8mb4` et accès HTTPS. Le schéma et les requêtes doivent fonctionner sur les deux moteurs, sans dépendance à leurs fonctionnalités exclusives.

**Validation à mettre en place avec le Core :**

- Tester le produit cartésien WordPress {7.0.x, 7.1.x} × PHP {8.3.x, 8.4.x, 8.5.x} × base {MySQL 8.4.x, MariaDB 10.11.x}, soit 12 combinaisons utilisant les derniers correctifs.
- Couvrir sur chaque combinaison l'installation vierge, l'activation idempotente, les migrations et leur reprise, les opérations de persistance et les tests critiques du §23.
- Déclarer `Requires at least: 7.0` et `Requires PHP: 8.3` dans les métadonnées des plugins ; aligner Composer et la CI sur cette matrice lors de leur création. Contrôler les prérequis, y compris le moteur et sa version, avant toute création de table ou migration ; en cas d'incompatibilité, arrêter l'opération avec un message explicite, sans altérer les données.

**Maintenance :** réexaminer la matrice avant chaque publication et à chaque fin de support de sécurité d'une branche. Toute nouvelle branche WordPress, PHP ou base nécessite une mise à jour explicite de cette section et des tests avant d'être annoncée compatible. Tout relèvement d'un minimum est annoncé dans les notes de version avec une procédure de mise à niveau ; aucune branche en fin de support de sécurité ne reste recommandée.

Références : [compatibilité serveur WordPress 7.1](https://make.wordpress.org/hosting/handbook/compatibility/version/7-1/), [compatibilité WordPress/PHP](https://make.wordpress.org/core/handbook/references/php-compatibility-and-wordpress-versions/), [support des versions PHP](https://www.php.net/supported-versions.php).

## 22. MVP : première version exploitable

Périmètre : installation, assistant, fiche association, permissions, personnes, adhésions, cotisations, paiements manuels, portail, tableau de bord, CSV et audit minimal.

Parcours : formulaire visiteur → demande → validation → cotisation → paiement manuel → activation → accès au portail → justificatifs → renouvellement.

### Critères d'acceptation

- Configuration de l'association et dépôt d'une demande
- Acceptation/refus par gestionnaire
- Cotisation créée, paiement enregistré et solde exact
- Adhésion mise à jour et portail accessible
- Isolation des données personnelles
- Exports disponibles et opérations sensibles auditées
- Tests automatisés critiques réussis

## 23. Stratégie de tests

- **Unitaires** : cotisations, statuts, permissions, calculs, équilibrage, transitions
- **Intégration** : données, REST, authentification, paiements, événements et migrations
- **Fonctionnels** : adhésion, renouvellement, partiel, annulation, remboursement, événement, clôture
- **Sécurité** : autorisations, documents, injections, CSRF, fichiers, API et non-régression

## 24. Roadmap de développement

| Phase | Livrable |
|---|---|
| 0 | Architecture et spécifications validées |
| 1 | Noyau WordPress installable |
| 2 | MVP adhérents et cotisations |
| 3 | Portail adhérent |
| 4 | Trésorerie et budgets |
| 5 | Comptabilité simplifiée et complète |
| 6 | Événements et documents |
| 7 | Intranet et communication |
| 8 | Gouvernance et bénévolat |
| 9 | Premium et licences |
| 10 | Stabilisation et production |

Durées et charges à estimer après la conception détaillée du MVP.

## 25. Organisation du développement avec l'IA

Chaque module suit six étapes : spécification (besoins, règles, données, permissions, acceptation), conception (classes, services, tables, API), implémentation limitée au périmètre validé, tests, validation, puis documentation et notes de version.

## 26. Prompt directeur V2

Texte à copier dans l'IA de développement :

> **RÔLE** : Tu es l'architecte logiciel principal du projet AssoManager, expert WordPress, PHP, React, MySQL/MariaDB, REST, sécurité, RGPD, freemium, gestion associative et comptabilité française.
>
> **CONTEXTE** : ERP associatif modulaire destiné aux associations françaises loi 1901.
>
> **DÉCISIONS VALIDÉES** : toutes tailles d'associations ; une association par WordPress ; interface hybride ; FREE et PREMIUM annuel ; comptabilité simplifiée, partie double et avancée.
>
> **ARCHITECTURE** : deux plugins `assomanager` et `assomanager-premium`. Core fonctionne seul. Désactiver Premium ne supprime jamais les données. Noyau, services métiers, repositories, REST, tables dédiées, permissions, événements, migrations, audit et tests.
>
> **EXIGENCES** : standards WordPress ; ne pas employer wp_posts/wp_postmeta comme stockage universel ; séparer présentation, application, domaine, persistance et intégrations ; utiliser les API natives si pertinent ; vérifier toute permission.
>
> **MODULES** : ASM-01 Administration ; ASM-02 Adhérents ; ASM-03 Cotisations ; ASM-04 Intranet ; ASM-05 Extranet ; ASM-06 Finances ; ASM-07 Comptabilité ; ASM-08 Événements ; ASM-09 Communication ; ASM-10 Documents ; ASM-11 Gouvernance ; ASM-12 Bénévolat ; ASM-13 Automatisations.
>
> **MÉTHODE** : ne pas tout développer simultanément. Commencer par architecture du noyau, données MVP, permissions, services, adhérents/cotisations et portail. Pour chaque module : objectifs, entités, tables, services, endpoints, permissions, interfaces, tests et critères d'acceptation. Implémenter après validation.
>
> **CONTRAINTES** : sécurité, maintenabilité, modularité, performance, accessibilité, extensibilité, documentation, testabilité. Ne pas promettre de conformité juridique ou comptable sans validation.
>
> **LIVRABLE INITIAL** : architecture technique détaillée du Core avec arborescence, namespaces, classes, interfaces, services, repositories, système de modules, permissions, migrations, REST, événements et tests. Ne pas générer le code complet avant validation.

## 27. Arbitrages produit

| Sujet | Décision |
|---|---|
| Nom | **AssoManager** est le nom du produit ; GesAsso reste le nom du dépôt. La disponibilité du nom doit être vérifiée avant commercialisation. |
| Public, installation, interface, abonnement, comptabilité | Validés |
| Core + extension Premium | Core autonome et extension Premium séparée (voir [ADR 0013](adr/0013-premium-independant.md) et [ADR 0016](adr/0016-core-autonome.md)). |
| Distribution FREE sur WordPress.org | Publication du plugin gratuit visée sur WordPress.org, sous réserve d'acceptation et de respect de ses règles ; Premium est distribué séparément. |
| Paiement prioritaire | HelloAsso en premier pour les associations françaises, sous réserve de faisabilité et d'accès à son API ; Stripe ensuite. Le MVP conserve les paiements manuels et n'attend aucune de ces intégrations. |
| Licence Premium | Une activation à la fois par licence et par installation WordPress ; une autre installation, même de test, nécessite une autre licence ou le transfert de l'activation. |
| Hébergement | Chez l'association, recommandé |
| Multisite WordPress | Hors périmètre et non pris en charge pour la première version, que l'activation soit réseau ou sur un site ; réévaluation ultérieure. Ne pas annoncer sa compatibilité sans conception et tests dédiés. |
| Application mobile | Pas de PWA dans le MVP ; envisager une PWA ultérieurement après spécification, sans échéance engagée. |

La licence Premium concerne l'activation du produit, distincte de la licence du code. Les modalités techniques d'activation, de transfert et de récupération restent à spécifier avant la phase 9. L'intégration HelloAsso concerne les paiements des associations, non la facturation des abonnements Premium.

## 28. Conclusion et évolutions de V1 à V2

AssoManager doit être conçu comme un logiciel métier, pas comme une accumulation de fonctionnalités WordPress. Les trois piliers sont un modèle de données cohérent (personnes, adhésions, paiements, finances, écritures), un Core autonome et un MVP fiable.

Cette V2 intègre les cinq décisions validées, définit Core/Premium, propose les tables et permissions, formalise le parcours MVP et ses critères d'acceptation, précise les tests et fournit un prompt directeur. Prochaine étape : spécification technique détaillée du noyau Core avant génération de code (voir [specification-technique-core.md](specification-technique-core.md)).
