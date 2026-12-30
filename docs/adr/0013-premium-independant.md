# ADR 0013 — Premium indépendant

**Statut :** Accepté

## Contexte

Les fonctionnalités Premium doivent étendre le Core sans en modifier les classes internes ni contourner ses permissions.

## Décision

Distribuer Premium comme plugin séparé utilisant les interfaces, événements et points d'extension publics versionnés du Core. La licence et la commercialisation restent dans Premium.

## Conséquences

Premium vérifie la présence, l'activation et la compatibilité du Core. La disponibilité d'une fonctionnalité ne vaut pas autorisation ; à expiration, les données et l'export restent accessibles et les restrictions Premium sont documentées. Un fork ou une modification interne du Core est écarté.
