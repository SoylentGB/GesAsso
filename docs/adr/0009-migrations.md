# ADR 0009 — Migrations versionnées

**Statut :** Accepté

## Contexte

Les installations et mises à jour doivent faire évoluer le schéma sans perte silencieuse de données.

## Décision

Appliquer les migrations versionnées non exécutées dans l'ordre, sous verrou, avec historique des résultats et signalement des échecs. Prévoir une procédure spécifique pour les migrations destructives.

## Conséquences

Les interruptions et reprises sont testées en tenant compte des limites transactionnelles du DDL MySQL/MariaDB ; `down()` n'est pas un rollback automatique de production. `dbDelta()` reste à évaluer pour les changements compatibles ; les modifications manuelles non suivies ne sont pas retenues.
