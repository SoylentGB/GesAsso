# ADR 0006 — API REST native WordPress

**Statut :** Accepté

## Contexte

Les interfaces et intégrations ont besoin d'un accès cohérent aux cas d'utilisation du Core.

## Décision

Utiliser l'API REST WordPress sous le namespace `assomanager/v1`, avec contrôleurs dédiés, schémas, validation, pagination et erreurs `WP_Error`. Chaque route définit un `permission_callback` ; les services vérifient également les autorisations.

## Conséquences

Les interfaces intégrées utilisent sessions, cookies et nonces REST WordPress ; un nonce ne suffit pas à autoriser une action. L'authentification des intégrations externes reste à définir. Une API HTTP parallèle propre au plugin n'est pas retenue.
