# ADR 0004 — Conteneur léger

**Statut :** Accepté

## Contexte

Les services et modules ont besoin de dépendances explicites sans créer un framework complet.

## Décision

Utiliser un conteneur léger pour assembler les services, avec injection des dépendances par constructeur.

## Conséquences

Les services restent testables avec des substituts ; ni service locator universel ni singleton métier ne sont retenus. Le détail de l'implémentation reste à définir au Lot A.
