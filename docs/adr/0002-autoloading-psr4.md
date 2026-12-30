# ADR 0002 — Autoloading PSR-4

**Statut :** Accepté

## Contexte

Les classes du Core et de ses modules doivent être chargées de façon prévisible.

## Décision

Utiliser l'autoloading Composer conforme à PSR-4, avec des namespaces et chemins déclarés dans le `composer.json` du plugin.

## Conséquences

La distribution devra inclure un autoloader fonctionnel et les dépendances nécessaires ; les versions et modalités de build restent à fixer. Les inclusions manuelles de chaque classe ne constituent pas le mécanisme principal.
