# ADR 0012 — Outils de test

**Statut :** Accepté

## Contexte

Les fondations PHP, les interfaces JavaScript et les parcours complets nécessitent des tests à plusieurs niveaux.

## Décision

Retenir PHPUnit pour PHP, Jest pour JavaScript et Playwright pour les parcours de bout en bout, avec tests unitaires, d'intégration, fonctionnels et de sécurité adaptés au périmètre.

## Conséquences

Les tests critiques couvrent notamment migrations, permissions, REST et fichiers privés. Les versions, configurations et intégration CI seront définies lors de l'implémentation ; une validation exclusivement manuelle n'est pas retenue.
