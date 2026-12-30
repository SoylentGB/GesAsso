# ADR 0010 — Stockage privé des fichiers

**Statut :** Accepté

## Contexte

Les documents associatifs peuvent contenir des données sensibles et ne doivent pas être accessibles par simple URL publique.

## Décision

Stocker les fichiers privés hors accès public ou derrière une protection vérifiable, via un contrat de stockage. Tout téléchargement vérifie authentification, identité, autorisation et état de la ressource.

## Conséquences

Contrôler MIME, extension et taille, générer les noms et empêcher la traversée de chemins. Le contrat définitif doit couvrir lecture, métadonnées et erreurs ; l'analyse antivirus reste optionnelle. Les uploads publics non protégés sont exclus pour les documents privés.
