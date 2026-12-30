# ADR 0001 — Architecture modulaire en couches

**Statut :** Accepté

## Contexte

Le Core doit accueillir des modules métiers indépendants et rester testable hors de WordPress.

## Décision

Adopter les couches Presentation, Application, Domain, Infrastructure et Integration. Le domaine ne dépend pas de WordPress ; l'application dépend de contrats et l'infrastructure les implémente. Les modules communiquent par contrats ou événements documentés.

## Conséquences

Les dépendances et cycles entre modules doivent être validés ; seuls les modules du MVP sont implémentés initialement. Une architecture directement couplée aux hooks et aux API WordPress dans le domaine est écartée.
