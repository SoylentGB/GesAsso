# Phase 9 — Premium, licences, ASM-13 et paiement en ligne

**Statut : spécification proposée, à valider avant implémentation.** Aucune fonction Premium, licence, automatisation ou intégration de paiement n'est livrée par ce document. Il précise le [cahier des charges](cahier-des-charges-v2.md#18-freemium-licences-et-abonnements) (§18-19), la [spécification du Core](specification-technique-core.md#18-compatibilité-premium) (§15 et §18) et les ADR [0011](adr/0011-taches-planifiees.md), [0013](adr/0013-premium-independant.md) et [0016](adr/0016-core-autonome.md). Les valeurs marquées *(proposé)* sont des arbitrages à confirmer.

## Périmètre

| Lot | Contenu |
|---|---|
| Socle Premium | Plugin `assomanager-premium` séparé, contrôle de la présence et de la version du Core, licence |
| ASM-13 | Automatisations sur les événements et échéances |
| Paiement en ligne | Règlement d'une cotisation via HelloAsso, sous réserve de faisabilité |

Sont exclus : facturation des abonnements Premium (infrastructure commerciale distincte), autres prestataires, fractionnement, prélèvement récurrent et webhooks sortants vers des tiers.

Le Core ne dépend jamais de Premium. Le plugin Premium utilise des contrats publics versionnés, possède ses propres tables et migrations, et ne modifie ni les classes ni les permissions du Core. La disponibilité d'une fonction (licence) et le droit de l'utilisateur (capacité) sont deux contrôles distincts, tous deux nécessaires côté serveur.

## Licence

Données : identifiant, clé ou jeton, offre, statut, date de début, date d'expiration, domaine et activation. La clé est un secret : jamais journalisée, renvoyée par REST ni affichée en entier.

- Une licence autorise une seule installation WordPress à la fois, tests compris. Le transfert exige de désactiver l'ancienne activation ; la récupération d'une installation perdue passe par le portail client.
- Le serveur de licences renvoie une réponse signée, vérifiée par le plugin avec une clé publique. Dates en UTC.
- Vérification quotidienne *(proposé)*. Aucune donnée d'adhérent n'est transmise au serveur de licences.

| État | Condition | Fonctions Premium |
|---|---|---|
| `non_activee` | Aucune activation | Restreintes |
| `active` | Réponse signée valide, avant expiration | Disponibles |
| `verification_impossible` | Serveur injoignable ; dernière réponse `active` datant de 14 jours au plus *(proposé)* | Disponibles, avec avertissement, jamais au-delà de l'expiration connue |
| `expiree` | Date d'expiration dépassée | Restreintes |
| `suspendue` | Révocation, activation transférée ou tolérance de vérification épuisée | Restreintes |

## Politique d'expiration

Elle s'applique dès l'expiration, sans délai de grâce *(proposé)*, et de la même façon aux états `suspendue` et `non_activee`. Un avertissement aux administrateurs précède l'échéance de 30 puis 7 jours *(proposé)*.

| Élément | Après expiration |
|---|---|
| Plugin Core et fonctions FREE | Inchangés |
| Données Core et Premium, réglages, documents | Conservés ; aucune purge automatique |
| Données Premium existantes, dont les écritures | Consultables en lecture seule, selon les capacités habituelles |
| Création et modification Premium | Refusées côté serveur (interface, REST et tâches) |
| Exports Core et Premium | Maintenus, selon les capacités habituelles |
| Automatisations | Suspendues ; aucune nouvelle exécution |
| Nouveaux paiements en ligne | Impossibles ; la saisie manuelle du Core reste disponible |
| Paiements en ligne déjà initiés | Notifications et vérifications toujours traitées, pour ne perdre aucun encaissement |
| Opposition ou désinscription d'un destinataire | Toujours prise en compte |

**Renouvellement :** les fonctions sont rétablies sans migration ni ressaisie. Les automatisations reprennent pour les nouveaux événements et les échéances futures ; les exécutions manquées sont marquées `ignorée` et ne sont pas rejouées en masse.

**Désactivation ou désinstallation de Premium :** les données et réglages sont conservés et le Core continue de fonctionner. La consultation et l'export des données propres à Premium nécessitent que le plugin soit installé et actif, même sans licence valide.

## Export maintenu

Les exports ci-dessous appartiennent au Core. Ils ne consultent aucune licence et ne nécessitent pas Premium.

| Export | Route sous `/wp-json/assomanager/v1` | Capacité | Contenu |
|---|---|---|---|
| Personnes (CSV) | `GET /members/export` | `asm_view_members` | Fiches, sans données financières ni liaison de compte |
| Mouvements d'une année civile (CSV) | `GET /finance/annual-export?year=YYYY` | `asm_manage_payments` | Mouvements financiers |

Le Core n'exporte pas aujourd'hui les adhésions, cotisations, paiements, événements, documents ou contenus d'intranet sous forme de fichier global : « export maintenu » ne doit pas être présenté comme un export intégral. Chaque fonction Premium qui crée des données doit livrer son export en même temps qu'elle, et cet export ne doit jamais dépendre de l'état de la licence.

## ASM-13 — Automatisations

Une règle associe un déclencheur (événement ou échéance), des conditions et une action. La première version *(proposé)* se limite à l'envoi de courriels à partir de modèles : bienvenue, confirmation de paiement, relance de cotisation et rappel d'événement. Les convocations et documents sont à spécifier ensuite.

- Les règles sont désactivées par défaut et gérées avec `asm_manage_settings` ; un aperçu des destinataires précède l'activation.
- Les tâches suivent l'ADR 0011 : identifiant, échéance, statut, tentatives, dernière erreur, verrou et reprises bornées. WP-Cron est l'adaptateur initial ; il n'assure pas une heure d'exécution exacte.
- Une même règle n'agit qu'une fois par ressource et échéance. La licence, les conditions et l'opposition du destinataire sont revérifiées à l'exécution.
- Créations, modifications et exécutions sont auditées sans contenu des messages. Base légale, information et conservation sont à valider par l'association.

## Paiement en ligne — HelloAsso

Chaque association utilise son propre compte HelloAsso ; les fonds ne transitent pas par AssoManager. Les identifiants d'API sont des secrets. Aucune donnée bancaire n'est saisie ni stockée dans WordPress.

1. L'adhérent choisit une cotisation qui lui appartient ; le serveur fixe le montant à partir du solde, en centimes EUR.
2. Le serveur crée une intention de paiement (`POST /organizations/{slug}/checkout-intents`) et redirige vers HelloAsso.
3. Le retour du navigateur est informatif : il ne confirme jamais un paiement.
4. À réception d'une notification, le serveur interroge l'API et enregistre le paiement seulement si son état, son montant et la cotisation concordent.
5. L'enregistrement est idempotent (identifiant HelloAsso unique) et alimente les finances du Core dans la même transaction. Une réconciliation planifiée rattrape les notifications perdues.

Un encaissement qui ne peut pas être imputé (solde déjà réglé, cotisation annulée) reste visible dans une file à traiter ; il n'est ni ignoré ni imputé au-delà du solde. Un remboursement enregistré dans le Core ne rembourse pas chez HelloAsso : l'interface doit le signaler, et un remboursement constaté chez HelloAsso doit être rapproché.

### Faisabilité à confirmer

- La [documentation de l'API](https://dev.helloasso.com/docs/api-overview) décrit un parcours de paiement et un environnement de test (consultée via des extraits indexés, au 31 décembre 2026).
- La [signature des notifications](https://dev.helloasso.com/docs/secure-webhook) est annoncée comme réservée aux partenaires, alors que le cahier §19 impose signature, anti-rejeu et idempotence. Décider entre un partenariat et une dérogation explicite au cahier ; dans le second cas, la notification n'est qu'un signal et seule la vérification par l'API fait foi.
- Vérifier l'accès API d'une association, les limites d'appel, le renouvellement des jetons, les frais et contributions affichés au payeur, les conditions d'utilisation et les obligations RGPD.

## Prérequis dans le Core

Ces contrats publics manquent et doivent être livrés et testés avant Premium :

- émission des événements métier (`member.created`, `membership.approved`, `payment.recorded`, etc.) : seuls `core.initialized` et `module.activated`/`deactivated` sont émis ;
- enregistrement d'un paiement vérifié par un service système : le service actuel exige un utilisateur disposant de `asm_manage_payments` et n'accepte que espèces, chèque et virement ;
- version publique du Core et accès aux services nécessaires, sans dépendance aux classes internes.

L'abstraction de tâches de l'ADR 0011 n'est pas encore implémentée. `FeatureManagerInterface` est un contrat public du Core ; Premium en fournit l'implémentation avec la licence.

## Critères d'acceptation

1. Le Core fonctionne et exporte sans Premium, avec Premium désactivé et avec une licence expirée.
2. Chaque ligne de la politique d'expiration est vérifiée par un test, y compris le refus serveur des écritures Premium et le maintien des exports aux seuls utilisateurs autorisés.
3. Le renouvellement rétablit les fonctions sans perte ni envoi rétroactif en masse.
4. Une seconde activation simultanée est refusée ; une réponse de licence falsifiée ou périmée n'active rien.
5. Une notification répétée, falsifiée ou concurrente ne crée ni double paiement ni paiement non vérifié, y compris après expiration.

## Décisions ouvertes

- Valider les valeurs *(proposé)* : fréquence et tolérance de vérification, délai de grâce, préavis et premier lot d'automatisations.
- Choisir le serveur de licences, le format de signature et la gestion des clés.
- Choisir le dépôt ou dossier du plugin Premium et son mode de distribution.
- Trancher la faisabilité HelloAsso et la question de la signature.
