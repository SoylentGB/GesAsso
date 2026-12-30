# ADR 0015 — Horodatages techniques en UTC

**Statut :** Accepté

## Contexte

Les horodatages doivent être comparables malgré les fuseaux et changements d'heure.

## Décision

Stocker les horodatages techniques en UTC et les afficher selon le fuseau WordPress. Définir explicitement les bornes des périodes métier.

## Conséquences

Les conversions ont lieu aux frontières de saisie et d'affichage ; une date métier sans heure ne doit pas être assimilée automatiquement à un instant UTC. Le stockage d'horodatages techniques en heure locale est écarté.
