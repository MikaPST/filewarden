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

### Cible RC6 — Assistant de première configuration du stockage

Évolution validée pour planification. Lors de la première installation, l’assistant proposera « Par défaut — Géré par FileWarden » (présélectionné) et « Dossier privé personnalisé ». Pour ce dernier, il vérifiera que le dossier se trouve hors des racines Web et que PHP peut y lire et écrire. Les deux emplacements utiliseront par défaut le chiffrement FileWarden au repos.

Seul un administrateur WordPress pourra demander explicitement un stockage en clair, pour l’un ou l’autre emplacement. Le parcours prévu comprend trois étapes :

1. Dans les options avancées, cocher « Stocker les documents sans chiffrement FileWarden », décoché par défaut. Expliquer immédiatement qu’une personne obtenant une copie des fichiers en clair pourra les lire sans la clé, même si les droits WordPress limitent leur consultation dans l’interface.
2. Afficher le dossier choisi et demander une seconde confirmation. Proposer « Conserver le chiffrement » par défaut et une action distincte « Confirmer le stockage sans chiffrement ».
3. Afficher « Chiffrement FileWarden désactivé » dans le récapitulatif et conserver cet avertissement dans « Stockage et sécurité ».

Si le chiffrement est demandé et que Sodium ou la clé est indisponible, le plugin devra refuser l’écriture. L’assistant concerne les installations neuves. Pour une bibliothèque existante, tout changement nécessitant de transformer les fichiers relèvera d’une migration explicite, avec vérification de chaque document avant le retrait de sa copie d’origine.

La RC3 intègre Send, Receive et les délégations. Les liens GitHub Sponsors et Ko-fi figurent dans le dépôt. Versions de fichiers, wiki Markdown et stockage S3/MinIO restent des évolutions envisagées.
