# ADR 0003 — Persistance avec $wpdb et repositories

**Statut :** Accepté

## Contexte

Les données structurées du plugin doivent être persistées sans coupler les règles métier au stockage WordPress.

## Décision

Utiliser MySQL/MariaDB via `$wpdb` dans des repositories d'infrastructure, derrière des contrats consommés par l'application et le domaine. Employer des tables dédiées pour les données métiers volumineuses et l'Options API pour les options simples.

## Conséquences

Les tables utilisent `$wpdb->prefix`, jamais un préfixe codé en dur ; les requêtes sont préparées et les index, relations et contraintes documentés. Un ORM complet n'est pas retenu comme fondation.
