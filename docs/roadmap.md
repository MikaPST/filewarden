# Feuille de route

État au 29 novembre 2026 : RC1 historique et RC2 recommandée publiées en préversions GitHub, avec leurs tags, ZIP testés et preuves de publication. Aucune date de stable engagée. Les anciennes séquences de versions sont des archives, pas le plan courant.

| Étape | Objectif | Condition de sortie |
|---|---|---|
| Bêta publiée | Tester le socle documentaire, publication et migration | Retours propriétaire, erreurs bloquantes traitées et preuves versionnées |
| RC en préparation | Geler le périmètre, documentation cohérente, recette reproductible | Vérifications propres au ZIP RC et accord de publication séparé |
| RC publique | Recueillir les derniers retours sans nouvelles fonctions | Zéro défaut critique ouvert et portes stables validées explicitement |
| 1.0.0 stable | Distribuer le périmètre convenu et maintenable | Décision du propriétaire fondée sur la liste de validation et l’archive exacte |
| WordPress.org | Soumettre un paquet complet avec support/licences/documents | Accord distinct, revue des exigences de l’annuaire et de son équipe |

La [liste de validation](checklist-stable.md) est la source de décision. Des tests verts d’une Bêta ou un nombre de jours écoulés ne suffisent pas pour cocher les validations RC/hébergement/revue indépendante.

## Hors du périmètre gelé

### Prochain lot demandé par le propriétaire — 29 novembre 2026

Le propriétaire demande de concevoir, intégrer et valider **Send** avant la prochaine version qu’il envisage stable, ainsi qu’une entrée **« Soutenir FileWarden »** tout en bas du menu Préférences. Ce lot est distinct de la publication RC2 ; aucune de ces deux fonctions n’est livrée dans la RC2.

- **Send / liens de partage temporaires** : définir ensemble les parcours et limites, l’autorisation de création et de révocation, l’expiration, la protection du jeton, la confidentialité des réponses, l’audit et les tests positifs/négatifs. Une validation d’une nouvelle candidate sera nécessaire avant la stable si ce périmètre est ajouté.
- **Dons et sponsoring** : bouton ouvrant une interface de soutien pour particuliers, petites structures et entreprises. Le choix du prestataire, de l’URL, des modalités ponctuelles/récurrentes et des éventuelles contreparties reste à décider avec le propriétaire. Aucune plateforme ni URL de paiement n’est activée pour l’instant.

Piste de conception à discuter : une page de soutien sur le site du projet, qui pourra orienter vers une plateforme de dons et de sponsoring choisie. Ne pas publier un compte ou un lien de collecte avant leur validation.

Send et liens temporaires, versions/historique individuel, widgets natifs Gutenberg/Elementor, téléversement délégué en frontend, catégories/étiquettes, vues explorateur supplémentaires, importeur Shared Files dédié, statistiques avancées, ZIP multiples et S3/MinIO restent dans des lots futurs à concevoir/valider. Le code court reste l’intégration fournie pour WordPress et Elementor.

Un bug de droits, d’intégrité, de chiffrement, de reprise ou une incompatibilité empêchant les usages annoncés est traité avant la stable. Une évolution fonctionnelle est planifiée séparément et ne doit pas se glisser dans le nettoyage documentaire RC. [Périmètre](specifications/requirements.md).
