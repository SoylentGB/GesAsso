# ADR 0014 — Montants en centimes entiers

**Statut :** Accepté

## Contexte

Les calculs financiers ne doivent pas subir les erreurs de représentation des nombres flottants.

## Décision

Représenter les montants en centimes entiers, jamais en `float` : 15,00 € est stocké sous la valeur `1500`.

## Conséquences

La devise et les règles de conversion et d'arrondi doivent être explicites aux frontières du système ; les devises sans centimes ou avec une autre précision nécessitent une décision complémentaire avant prise en charge. Les montants financiers flottants sont écartés.
