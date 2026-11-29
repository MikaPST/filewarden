# FileWarden — état courant

Mise à jour : 29 novembre 2026. **Publication GitHub de 1.0.0-rc.2 explicitement autorisée**, avec tag/release, rapport de validation public et présentation du dépôt/readme. Schéma 9, manifeste 3. Aucune soumission WordPress.org ou stable autorisée.

## Autorisations et travail courant

Le propriétaire a demandé une liste de validation avant stable, la préparation RC et la remise au propre du projet/readme/documents. Les guides précédents sont conservés dans [l’archive documentaire](docs/history/README.md). Les fonctions différées ne sont pas annoncées disponibles.

Le propriétaire a ensuite signalé un import PPTX refusé et fourni le fichier original. Refus reproduit : SVG intégrés bloqués et WDP absents de la liste interne. Il a explicitement validé leur prise en charge contrôlée. Le correctif limite cette exception aux médias OOXML ; contrôles statiques SVG, structure/bornes WDP, macros/scripts/liens externes et budgets conservés. Aucun document personnel ni requête brute/nonce à versionner. Les tests utilisent des données synthétiques.

Le canal privé de sécurité GitHub a été choisi, activé et vérifié le 29 novembre : https://github.com/MikaPST/filewarden/security/advisories/new . Aucun signalement envoyé.

## Référence publique historique

Dernière release publique : [0.1.19-beta.1](https://github.com/MikaPST/filewarden/releases/tag/v0.1.19-beta.1), tag sur `ecaade2e2a2190fc4cc2d4f53d3e412463912963`. ZIP public : `build/github-filewarden-0.1.19-beta.1.zip`, SHA-256 `29dacec4d6f910670c6cca41d38bd957800d2af939cda6688f6f3fb847ed2415`.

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
