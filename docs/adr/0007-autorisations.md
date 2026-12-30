# ADR 0007 — Capabilities et politiques métier

**Statut :** Accepté

## Contexte

Les rôles WordPress seuls ne décrivent pas les accès par ressource, propriétaire ou section associative.

## Décision

Combiner capabilities WordPress et politiques métier, avec refus par défaut et contrôles côté serveur dans les services, REST, exports et téléchargements.

## Conséquences

Les fonctions associatives restent distinctes des rôles WordPress ; les interfaces peuvent refléter les droits mais ne les imposent pas seules. Des contrôles fondés uniquement sur les rôles ou sur l'interface sont écartés.
