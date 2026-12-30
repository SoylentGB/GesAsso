# ADR 0011 — Abstraction des tâches planifiées

**Statut :** Accepté

## Contexte

Les traitements différés doivent rester supervisables sans dépendre directement d'un ordonnanceur particulier.

## Décision

Définir des contrats de dispatch, planification et traitement des tâches, avec WP-Cron comme adaptateur initial. Action Scheduler reste un adaptateur envisageable, non imposé.

## Conséquences

Prévoir identifiant, statut, échéance, tentatives et dernière erreur, ainsi qu'idempotence, verrouillage, reprises bornées et supervision. Le code métier directement couplé à WP-Cron est écarté.
