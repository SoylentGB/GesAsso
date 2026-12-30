# ADR 0005 — Interface d'administration hybride

**Statut :** Accepté

## Contexte

L'administration doit s'intégrer à WordPress tout en permettant des interfaces interactives et accessibles.

## Décision

Combiner administration native WordPress et React sur des pages dédiées, avec les composants WordPress lorsque pertinents et l'API REST pour les échanges.

## Conséquences

Les ressources sont chargées selon le contexte et les formulaires restent accessibles. Le masquage d'une commande ne remplace jamais une autorisation côté serveur ; une application séparée obligatoire n'est pas retenue.
