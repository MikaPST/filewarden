# FileWarden — état courant

2 décembre 2026. RC3 destinée à la préproduction. Publication de la préversion et du tag autorisée par le mainteneur. Voir [les changements RC3](docs/releases/v1.0.0-rc.3.md).

## Autorisations et travail courant

Le propriétaire a demandé une liste de validation avant stable, la préparation RC et la remise au propre du projet/readme/documents. Les guides précédents sont conservés dans [l’archive documentaire](docs/history/README.md). Les fonctions différées ne sont pas annoncées disponibles.

Le propriétaire a ensuite signalé un import PPTX refusé et fourni le fichier original. Refus reproduit : SVG intégrés bloqués et WDP absents de la liste interne. Il a explicitement validé leur prise en charge contrôlée. Le correctif limite cette exception aux médias OOXML ; contrôles statiques SVG, structure/bornes WDP, macros/scripts/liens externes et budgets conservés. Aucun document personnel ni requête brute/nonce à versionner. Les tests utilisent des données synthétiques.

Le canal privé de sécurité GitHub a été choisi, activé et vérifié le 29 novembre : https://github.com/MikaPST/filewarden/security/advisories/new . Aucun signalement envoyé.

## Référence publique historique

Ancienne référence publique Bêta : [0.1.19-beta.1](https://github.com/MikaPST/filewarden/releases/tag/v0.1.19-beta.1), tag sur `ecaade2e2a2190fc4cc2d4f53d3e412463912963`. ZIP public : `build/github-filewarden-0.1.19-beta.1.zip`, SHA-256 `29dacec4d6f910670c6cca41d38bd957800d2af939cda6688f6f3fb847ed2415`.

Preuves Bêta conservées : `docs/validation/v0.1.19-beta.1-published.json` et `docs/validation/v0.1.19-beta.1-local.json`. CI source 21/21, publication 22/22 après reprise d’un incident externe d’installation WP-CLI. Ces résultats restent historiques et ne valident pas la RC.

## Vérifications et portes ouvertes

Résultats RC et SHA du paquet : `docs/validation/v1.0.0-rc.2-security.json` une fois les contrôles achevés. État de décision : [liste de validation stable](docs/checklist-stable.md). Revue indépendante, recette du propriétaire, hébergement, volumes, lecteur d’écran et CI RC restent distincts des contrôles locaux.

Le contrôle Performance PCP distant de la Bêta reste indéterminé (HTTP 400, corps 0 pour `enqueued_scripts_size`). Aucun nonce conservé. Les résultats CLI ne valident pas le coordinateur AJAX distant.

Laisser le dossier non suivi `site/` entièrement intact : travail distinct du propriétaire. Ne pas l’inclure dans les catalogues ou paquets.

## Règles durables

Intersection des droits fichier/ancêtres ; lecture globale distincte des mutations. Aucun effacement utilisateur sur désactivation/désinstallation. Sauvegarde indépendante avant migration ; aucun test destructif sur le site réel. Publication/tag de chaque version soumis à un accord explicite distinct. Voir [AGENTS.md](AGENTS.md), [index actuel](docs/README.md) et [état précédent conservé](docs/history/pre-rc-2026-11-29/SUIVI.md).

## Audit offensif local approuvé

Le propriétaire a demandé des essais offensifs et la correction des failles confirmées, sans module de scan externe. Périmètre : code et installations WordPress jetables en boucle locale uniquement ; aucun hébergement utilisateur ni service tiers testé. Une famille de défauts d’atomicité a été reproduite sur la RC1 : une panne de journal pouvait laisser une mutation appliquée malgré une réponse d’échec. Correctif transactionnel des opérations individuelles et réglages, savepoints pour les sélections, invalidation des caches d’options et nettoyage prudent des octets en cas de commit incertain. Le changement des réglages nécessite désormais la table options en InnoDB ; aucune conversion automatique. Résultats et limites : [audit local](docs/security-review-rc2.md). La RC1 et son ZIP antérieurs sont conservés ; le correctif sera livré dans un nouveau ZIP RC2 ; sa publication a depuis été autorisée par le propriétaire.

Résultats RC2 locaux : 153 tests PHP/631 assertions, 97 vérifications HTTP offensives, 13 scénarios de panne/intégrité sur WP 6.8 et 7.1.5, intégrations existantes et restauration chiffrée croisée réussies. Plugin Check final, empreinte du ZIP et nettoyage des services consignés dans le rapport structuré RC2. Ne pas reclasser cette revue locale comme indépendante. Aucun module externe utilisé.

## GO de publication du 29 novembre 2026

Le propriétaire autorise explicitement la RC2 GitHub, son tag et sa release, ainsi que le rapport remanié en compte rendu des tests effectués. Il demande aussi une présentation complète du dépôt et du README. Revue de confidentialité avant commit ; dossier site/ exclu. La CI de la révision à publier doit être vérifiée et le ZIP de la release promu depuis l’artifact installé/testé. Rapport local antérieur conservé ; nouvelles preuves de publication séparées.

## Prochain lot demandé pendant la publication

Send et une entrée « Soutenir FileWarden » en bas des Préférences sont demandés pour la prochaine version envisagée stable. Le propriétaire souhaite être accompagné pour choisir la plateforme de dons/sponsoring ; aucun fournisseur, compte ni lien de paiement n’est encore retenu. Voir la feuille de route. Ne pas ajouter ces fonctions à la RC2 publiée ; concevoir leurs parcours, confirmer le lot et valider une nouvelle candidate avant une décision stable.

## Publication vérifiée le 29 novembre 2026

- **RC1 historique** : https://github.com/MikaPST/filewarden/releases/tag/v1.0.0-rc.1 ; tag `4645564a80880f9886d058bd88e56c96e42beb34`. 23/23 contrôles sur la branche de préparation historique. Son POT de développement était encore étiqueté Bêta ; correction isolée sur `1afef7364f10ba1e891a41f826b35a3b88b64924`, sans modifier le tag ou les 388 fichiers distribués. ZIP SHA-256 `5adf4ec98c0df93d1105b68844cf226563e3dfc5ad8382998fe8cd74838a70cf`. Tous les membres sont identiques à l’archive RC1 locale historique ; l’empreinte globale diffère à cause des métadonnées ZIP de construction.
- **RC2 recommandée** : https://github.com/MikaPST/filewarden/releases/tag/v1.0.0-rc.2 ; tag sur `e3cb77a219cd3fd7afa1f38378123b5fa3bd3b15`. Source : [23/23 contrôles](https://github.com/MikaPST/filewarden/actions/runs/46276055661). Publication : [24/24 contrôles](https://github.com/MikaPST/filewarden/actions/runs/46276149536), tentative 2. ZIP SHA-256 `3b52c4ecace11e010c55f4b8de99a512a7d80a7e4de7529c170614d6f31dad2d` ; 392 fichiers, 71 SVG. Empreinte publique vérifiée et chaque membre comparé à son blob Git tagué.
- PCP a signalé le README anglais supplémentaire à la racine du premier paquet de publication RC2. Il reste dans le dépôt et est exclu du ZIP WordPress ; lien en ligne conservé. Correction d’emballage uniquement, PCP local et CI repassés. Le propriétaire a explicitement autorisé l’actualisation du tag RC2 préparatoire avant toute release ; l’ancien commit `47a8de55b76fc028212854e05d197317c0d2bc7a` reste dans l’historique. Aucun déplacement de tag après publication.
- Un délai d’attente réseau Firefox a expiré pendant une exécution ; relance ciblée sur le même commit, sans exclusion ni affaiblissement des assertions. La preuve publique conserve le numéro de tentative.
- README FR/EN et trois captures réelles de démonstration publiés ; rapport public présenté comme validation de développement avec limites explicites. Send et financement restent uniquement dans la feuille de route.
- Les preuves locales antérieures restent intactes. Nouvelles preuves : `docs/validation/v1.0.0-rc.1-published.json`, `docs/validation/v1.0.0-rc.2-published.json`. Les services locaux possédés ont été arrêtés ; fixtures conservées, dossier `site/` intact et non versionné.

## RC3 locale — 30 novembre 2026

Lot validé et développé : Send côté administrateur et destinataire, délégations par rôle et compte WordPress, modale de droits des dossiers, connexion depuis une publication vide. Installation et essais locaux sur WordPress 7.1.5. Recette de préproduction par le propriétaire à venir. La dernière publication GitHub est la RC2.

## Receive et ajustements Send

Receive permet aux administrateurs de créer, modifier, fermer et rouvrir des dépôts temporaires. Le lien accepte par défaut trois fichiers par envoi et 50 Mo cumulés. Les fichiers reçus sont privés, indépendants de la bibliothèque et de sa sauvegarde portable. La fermeture conserve les fichiers. ZIP et documents Office passent le contrôle strict même lorsque le mode tous formats est activé pour la bibliothèque. Send propose un aperçu privé en administration et une échéance explicite. Les nouveaux liens documentaires des administrateurs autorisent l’accès externe. Les délégations Send conservent les restrictions de lecture.
