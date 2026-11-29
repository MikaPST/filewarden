# Feuille de route

État au 29 novembre 2026 : Bêta publique 0.1.19-beta.1, publication RC2 autorisée, après validation de sa révision. Aucune date de stable engagée. Les anciennes séquences de versions sont des archives, pas le plan courant.

| Étape | Objectif | Condition de sortie |
|---|---|---|
| Bêta publiée | Tester le socle documentaire, publication et migration | Retours propriétaire, erreurs bloquantes traitées et preuves versionnées |
| RC en préparation | Geler le périmètre, documentation cohérente, recette reproductible | Vérifications propres au ZIP RC et accord de publication séparé |
| RC publique | Recueillir les derniers retours sans nouvelles fonctions | Zéro défaut critique ouvert et portes stables validées explicitement |
| 1.0.0 stable | Distribuer le périmètre convenu et maintenable | Décision du propriétaire fondée sur la liste de validation et l’archive exacte |
| WordPress.org | Soumettre un paquet complet avec support/licences/documents | Accord distinct, revue des exigences de l’annuaire et de son équipe |

La [liste de validation](checklist-stable.md) est la source de décision. Des tests verts d’une Bêta ou un nombre de jours écoulés ne suffisent pas pour cocher les validations RC/hébergement/revue indépendante.

## Hors du périmètre gelé

Send et liens temporaires, versions/historique individuel, widgets natifs Gutenberg/Elementor, téléversement délégué en frontend, catégories/étiquettes, vues explorateur supplémentaires, importeur Shared Files dédié, statistiques avancées, ZIP multiples et S3/MinIO restent dans des lots futurs à concevoir/valider. Le code court reste l’intégration fournie pour WordPress et Elementor.

Un bug de droits, d’intégrité, de chiffrement, de reprise ou une incompatibilité empêchant les usages annoncés est traité avant la stable. Une évolution fonctionnelle est planifiée séparément et ne doit pas se glisser dans le nettoyage documentaire RC. [Périmètre](specifications/requirements.md).
