# ASM-06 — Finances

## Périmètre et éditions

Le Core FREE gère les comptes, les recettes et dépenses simples, les mouvements et leurs catégories. Tout nouveau paiement de cotisation confirmé crée une recette financière dans le compte par défaut en EUR ; son remboursement crée une dépense compensatrice dans le compte ayant reçu le paiement, ou le compte par défaut pour un paiement antérieur à cette fonctionnalité. Les mouvements d’origine ne sont jamais supprimés ni modifiés. Les paiements antérieurs à cette migration ne sont pas convertis en mouvements historiques ; leur solde d’ouverture doit être établi par l’association.

Les fonctions suivantes sont réservées à PREMIUM : budgets prévisionnels, suivi avancé des subventions (dépenses affectées, échéances et pièces), rapprochement bancaire, comptabilité en partie double et analytique, grand livre, balance, fonds dédiés, immobilisations, amortissements et rapports comptables avancés. L’activation d’un module Premium ne doit pas être simulée par un simple droit utilisateur ; elle dépendra du mécanisme de licence du produit Premium.

La présente livraison du Core couvre les comptes et mouvements simples ainsi que leur alimentation automatique par les paiements de cotisations. Elle ne prétend pas fournir les fonctions Premium ni une conformité comptable ou réglementaire.

## ASM-07 — comptabilité simplifiée FREE

Le niveau FREE expose une synthèse par année civile des recettes et dépenses, répartie par devise et catégorie, ainsi qu'un export CSV des mouvements datés dans cette année. La synthèse ne mélange pas les devises. Les montants exportés sont en centimes ; les cellules textuelles sont neutralisées contre l'interprétation comme formule de tableur. Ces rapports utilisent les mouvements existants et ne créent pas d'écritures comptables.

Les routes authentifiées `GET /assomanager/v1/finance/annual-summary?year=YYYY` et `GET /assomanager/v1/finance/annual-export?year=YYYY` restent soumises à la capacité de gestion des paiements. La partie double, le grand livre, la balance et la migration vers une comptabilité Premium ne sont pas inclus. Aucun historique comptable n'est inventé et aucune conformité comptable ou réglementaire n'est revendiquée ; toute promesse de conformité nécessite la validation préalable d'un professionnel compétent.

## Proposition de règles métier — budgets

- Un budget est rattaché à un exercice (dates inclusives), et peut être annuel ou lié à un projet, une activité ou une section. Les bornes d’exercice doivent être valides et ne peuvent pas être modifiées après la première affectation de mouvements.
- Les prévisions distinguent recettes et dépenses et sont enregistrées en centimes entiers, par catégorie et période. Les sommes prévues restent des objectifs : elles ne créent ni mouvement ni engagement comptable.
- Le réalisé est calculé à partir des mouvements confirmés, non rapprochés ou rapprochés, datés dans l’exercice et affectés au budget ; les mouvements annulés/compensatoires sont traités comme des opérations distinctes. Les transferts entre comptes sont exclus des recettes et dépenses consolidées.
- L’écart est `réalisé - prévu` pour chaque sens ; la consommation des dépenses est `dépenses réalisées / dépenses prévues`, sans division par zéro. Une recette ne compense pas une dépense pour calculer son taux.
- Le suivi des engagements (commandes non payées), le dépassement prévisionnel, le gel après clôture et les rapports multi-exercices sont des fonctions PREMIUM à définir avant leur implémentation.

## Proposition de règles métier — subventions

- Une subvention suit un dossier identifié par financeur et projet, avec montants demandés, attribués et reçus distincts, tous positifs ou nuls et exprimés en centimes.
- États proposés : `brouillon` → `a_deposer` → `deposee` → `accordee` ou `refusee` ; une subvention accordée évolue vers `partiellement_versée`, `versée`, puis éventuellement `clôturée`. Une décision terminale n’est pas écrasée : une correction est historisée.
- Les versements sont des recettes réelles, datées et liées au compte et au dossier. Le total versé ne peut dépasser le montant attribué sans autorisation explicite et auditée. Les dépenses affectées sont des mouvements de dépenses réels, liés au dossier ; leur cumul ne peut excéder le montant reçu sans produire une alerte.
- Les échéances, documents justificatifs, affectations de dépenses, historique des décisions, alertes de dépassement et états d’avancement détaillés sont PREMIUM. Un dossier ou un montant demandé n’altère jamais le solde d’un compte.
- Les règles d’éligibilité, de reversement des reliquats et de justification dépendent du financeur et de la convention ; le logiciel ne les déduit pas et n’affirme aucune conformité juridique ou comptable.

## Données et invariants

- Un solde calculé est le solde d’ouverture plus les recettes moins les dépenses ; il n’est jamais une valeur saisie par l’utilisateur.
- Les montants sont des centimes entiers, la devise est un code ISO 4217 ; la conversion de devise et les frais de paiement ne sont pas inclus dans le solde sans mouvement explicite.
- Une écriture financière validée est immuable. Les corrections sont compensées par de nouveaux mouvements traçables.
- L’association correspond à l’installation WordPress. Les accès passent par les capacités Core et les services contrôlent aussi les droits côté serveur.
- Les imports bancaires et rapprochements sont différés à PREMIUM. Les documents joints doivent utiliser le stockage privé du Core.

## Validation avant extension

Avant de livrer budgets ou subventions, confirmer avec des trésoriers et un professionnel compétent les règles de report d’exercice, les fonds dédiés, les conventions de subvention et les obligations réglementaires applicables. Les tests devront couvrir les bornes de dates, les remboursements, l’idempotence, les soldes dérivés, les limites d’affectation, les transitions et les autorisations.
