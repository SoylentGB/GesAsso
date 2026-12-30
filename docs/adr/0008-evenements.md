# ADR 0008 — Dispatcher d'événements internes

**Statut :** Accepté

## Contexte

Les modules doivent réagir aux changements sans dépendre directement de leurs implémentations respectives.

## Décision

Utiliser un dispatcher et des événements internes documentés et versionnés, portant notamment identifiant, nom, date UTC, ressource, corrélation et données minimales.

## Conséquences

Les consommateurs sont idempotents et leurs erreurs surveillées. Une outbox transactionnelle reste à étudier pour les flux financiers critiques ; le dispatcher seul ne garantit pas une livraison transactionnelle. Le couplage direct systématique entre modules est écarté.
