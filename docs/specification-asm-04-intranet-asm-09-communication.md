# ASM-04 — Intranet et ASM-09 — Communication

## Périmètre et édition

Cette livraison est intégralement **FREE**. Les espaces intranet et leurs contenus sont privés aux membres actuels de l’association. Une personne doit être liée à son compte WordPress et avoir une adhésion effective (`active`, ou `validee` dont la date de début est atteinte et la date de fin non dépassée). Un visiteur, un compte non lié, une demande en attente ou une adhésion expirée ne peut pas consulter ces contenus.

Les membres habilités sont des comptes de membre auxquels un administrateur a accordé les capacités dédiées `asm_manage_intranet` ou `asm_manage_communication`. Les capacités donnent accès aux opérations correspondantes, mais ne remplacent jamais le contrôle d’adhésion. L’octroi et le retrait des capacités restent soumis à `asm_manage_settings` et sont audités.

## ASM-04 — Intranet

- **Espaces** : un gestionnaire habilité crée, modifie et archive un espace avec un nom, une description et des membres autorisés. L’accès est limité aux membres habilités à consulter l’espace. Les espaces initiaux couvrent le bureau, le conseil d’administration, les commissions, les sections, les projets et les bénévoles ; aucune hiérarchie ni permission héritée n’est implicite.
- **Tâches** : les membres autorisés dans un espace peuvent consulter ses tâches. Seuls les gestionnaires intranet créent, modifient, affectent et clôturent les tâches. Une tâche contient titre, description, responsable, participants, échéance (date locale), priorité, statut et horodatages UTC. Les statuts sont `a_faire`, `en_cours`, `en_attente`, `terminee` et `annulee`. Les identifiants de responsable et de participants doivent être des membres actuels autorisés dans l’espace.
- **Cycle de vie** : archiver un espace le masque des listes actives sans supprimer ses tâches ni son historique. Les tâches terminées ou annulées sont conservées. Aucun effacement en cascade ni changement d’espace implicite.
- **Contenu lié** : les annonces sont gérées par ASM-09. Les documents joints et calendriers restent fournis par les modules Documents et Événements ; l’association d’un contenu ne contourne jamais leurs contrôles d’accès.

## ASM-09 — Communication

- **Annonces internes** : les membres habilités en communication créent, modifient, publient et retirent des annonces destinées à tous les membres ou à un espace donné. Une annonce comprend titre, contenu texte, auteur, audience, statut (`brouillon`, `publiee`, `retiree`) et dates UTC de création, publication et modification.
- **Lecture** : seuls les membres actuels peuvent lister et lire les annonces publiées qui leur sont destinées. Une annonce adressée à un espace n’est visible qu’aux membres ayant accès à cet espace. Les brouillons et annonces retirées ne sont visibles que des gestionnaires habilités en communication.
- **Canal** : la première livraison fournit uniquement des annonces consultables dans l’intranet. Elle n’envoie pas d’email, newsletter, message privé ou communication publique ; elle n’effectue aucune segmentation, automatisation ou notification externe. Ces canaux nécessitent une spécification distincte des préférences, oppositions, consentements, délivrabilité et anti-abus avant implémentation.
- **Pas de promesse de conformité** : l’outil ne qualifie pas les annonces comme communications promotionnelles ou transactionnelles et ne prétend pas garantir une conformité juridique.

## Contrats techniques et sécurité

- Services métiers et repositories distincts des contrôleurs REST ; migrations versionnées et non destructives pour les espaces, leurs accès, les tâches et les annonces.
- Routes authentifiées sous `/assomanager/v1/` : espaces, tâches et annonces, avec pagination bornée, validation stricte, réponses minimales et erreurs génériques. Les écritures vérifient les droits et l’appartenance dans le service, pas seulement dans le contrôleur.
- Refus par défaut. Résoudre le membre depuis le compte connecté ; ne jamais accepter un identifiant de personne fourni comme preuve d’identité. Les membres affectés ou destinataires sont revalidés côté serveur à chaque écriture et lecture.
- Auditer création, modification, publication, retrait, archivage et changements d’accès sans enregistrer le contenu des annonces, commentaires ou données personnelles superflues.
- Désactiver ou archiver une fonctionnalité ne supprime pas les données. Toutes les fonctions incluses sont accessibles sans licence Premium.

## Critères d’acceptation

1. Une personne liée avec adhésion effective consulte uniquement les espaces auxquels elle a accès et les annonces publiées qui la concernent.
2. Visiteur, compte non lié, adhésion en demande, validée à venir, expirée ou suspendue ne consulte ni ne modifie les contenus privés.
3. Un membre actuel sans capacité de gestion ne peut ni créer ou modifier d’espace/tâche, ni gérer ou publier une annonce, même en appelant directement l’API ou le service.
4. Un membre gestionnaire n’accède qu’aux espaces auxquels il est autorisé ; responsable et participants d’une tâche sont membres autorisés du même espace.
5. Seuls les gestionnaires en communication voient les brouillons et annonces retirées. Retirer une annonce la masque aux membres sans effacer son historique.
6. La révocation d’un accès d’espace ou l’expiration d’une adhésion retire immédiatement la lecture des espaces et annonces correspondants, sans effacer les données.
7. Les entrées invalides, identifiants d’autres associations/personnes, requêtes non authentifiées et dépassements de pagination sont refusés ; les opérations sensibles sont auditées.
8. Les tests couvrent les contrôles d’accès au service et REST, les transitions de statut, les affectations, l’audience des annonces, la conservation et l’absence de régression des modules existants.
