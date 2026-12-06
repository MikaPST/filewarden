# RC5 — préproduction locale

Assistant, lot visuel 4 : fermeture et confirmation du stockage en clair, chevrons de Publication et bouton de relance avec flèche circulaire dans les réglages.

Assistant, lot visuel 3 : parcours vertical guidé, largeur plafonnée, canaux distincts, pictogrammes du récapitulatif et confirmation bleu ardoise.

Assistant, lot visuel 2 : présentation compacte sur ordinateur, nom FileWarden WordPress et pastilles liées à la sélection.

Assistant, lot visuel 1 : en-tête officiel, navigation dans les dossiers, vérification conditionnelle du chemin, descriptifs, pastilles et action de test e-mail.

Assistant à huit étapes, relance depuis Stockage et sécurité, chiffrement par défaut et conversion vérifiée des fichiers RC4. [Notes RC5](docs/releases/v1.0.0-rc.5.md).

# FileWarden â€” Ã©tat courant

2 dÃ©cembre 2026. RC3 destinÃ©e Ã  la prÃ©production. Publication de la prÃ©version et du tag autorisÃ©e par le mainteneur. Voir [les changements RC3](docs/releases/v1.0.0-rc.3.md).

## Publication de la RC4

Le propriétaire a validé le lot 6 et autorisé la publication GitHub de la préversion et du tag v1.0.0-rc.4 le 5 décembre 2026.

Lot 6 de préproduction : bouton de confirmation du sélecteur Send espacé de 12 px et affiché en bleu navy après sélection.

Lot 5 de préproduction : en-têtes Send et Receive, premier affichage Send, navigation dans les dossiers et aperçu de notification pleine largeur.

Lot 4 de préproduction : formulaires Receive élargis avec actions visibles, espacements des réglages de sécurité et refus expliqué sous le fichier dans Send.

Correctif e-mail du lot 3 : centrage vertical du nom à côté du logo dans les notifications et leur aperçu.

Lot 3 de préproduction : Send personnel, permission de partage depuis la bibliothèque, destinataire propre à chaque dépôt Receive, réglages de sécurité et actions des dépôts.

Lot préproduction : quota cumulé de fichiers par dépôt, sélecteur Send, corbeille, présentation des e-mails, pictogrammes et réglages de sécurité. Pour les anciens dépôts, le compteur démarre avec les fichiers encore présents lors de la reprise.

Lot du 5 décembre 2026 pour la préproduction. Réglages regroupés, actions compactes au premier affichage, pages destinataire Send et Receive, nouvelle saisie après erreur et reprise après blocage temporaire.

Protection temporaire par IP sur Send, Receive et les lectures documentaires. Réglage réservé aux administrateurs, désactivé lors de la mise à jour. Harmonisation des actions, échéances et compteurs Send/Receive.

Lot du 4 dÃ©cembre : actions directes Send et Receive, modale des fichiers reÃ§us, jauge de mot de passe, aperÃ§u des confirmations et prÃ©fÃ©rences dâ€™accessibilitÃ©.

Passe de prÃ©production du 2 dÃ©cembre : prÃ©sentation des e-mails, personnalisation, canaux, focus et actions Send/Receive.

DeuxiÃ¨me passe autorisÃ©e : dÃ©lÃ©gation Receive, canaux e-mail et webhook, personnalisation des notifications, ajustements du menu et du reÃ§u public. Livrable local de prÃ©production.


Lot Receive, Send et harmonisation des modales autorisÃ© pour dÃ©veloppement et recette locale. Voir [les changements RC4](docs/releases/v1.0.0-rc.4.md).

## Autorisations et travail courant

Le propriÃ©taire a demandÃ© une liste de validation avant stable, la prÃ©paration RC et la remise au propre du projet/readme/documents. Les guides prÃ©cÃ©dents sont conservÃ©s dans [lâ€™archive documentaire](docs/history/README.md). Les fonctions diffÃ©rÃ©es ne sont pas annoncÃ©es disponibles.

Le propriÃ©taire a ensuite signalÃ© un import PPTX refusÃ© et fourni le fichier original. Refus reproduit : SVG intÃ©grÃ©s bloquÃ©s et WDP absents de la liste interne. Il a explicitement validÃ© leur prise en charge contrÃ´lÃ©e. Le correctif limite cette exception aux mÃ©dias OOXML ; contrÃ´les statiques SVG, structure/bornes WDP, macros/scripts/liens externes et budgets conservÃ©s. Aucun document personnel ni requÃªte brute/nonce Ã  versionner. Les tests utilisent des donnÃ©es synthÃ©tiques.

Le canal privÃ© de sÃ©curitÃ© GitHub a Ã©tÃ© choisi, activÃ© et vÃ©rifiÃ© le 29 novembre : https://github.com/MikaPST/filewarden/security/advisories/new . Aucun signalement envoyÃ©.

## RÃ©fÃ©rence publique historique

Ancienne rÃ©fÃ©rence publique BÃªta : [0.1.19-beta.1](https://github.com/MikaPST/filewarden/releases/tag/v0.1.19-beta.1), tag sur `ecaade2e2a2190fc4cc2d4f53d3e412463912963`. ZIP public : `build/github-filewarden-0.1.19-beta.1.zip`, SHA-256 `29dacec4d6f910670c6cca41d38bd957800d2af939cda6688f6f3fb847ed2415`.

Preuves BÃªta conservÃ©es : `docs/validation/v0.1.19-beta.1-published.json` et `docs/validation/v0.1.19-beta.1-local.json`. CI source 21/21, publication 22/22 aprÃ¨s reprise dâ€™un incident externe dâ€™installation WP-CLI. Ces rÃ©sultats restent historiques et ne valident pas la RC.

## VÃ©rifications et portes ouvertes

RÃ©sultats RC et SHA du paquet : `docs/validation/v1.0.0-rc.2-security.json` une fois les contrÃ´les achevÃ©s. Ã‰tat de dÃ©cision : [liste de validation stable](docs/checklist-stable.md). Revue indÃ©pendante, recette du propriÃ©taire, hÃ©bergement, volumes, lecteur dâ€™Ã©cran et CI RC restent distincts des contrÃ´les locaux.

Le contrÃ´le Performance PCP distant de la BÃªta reste indÃ©terminÃ© (HTTP 400, corps 0 pour `enqueued_scripts_size`). Aucun nonce conservÃ©. Les rÃ©sultats CLI ne valident pas le coordinateur AJAX distant.

Laisser le dossier non suivi `site/` entiÃ¨rement intact : travail distinct du propriÃ©taire. Ne pas lâ€™inclure dans les catalogues ou paquets.

## RÃ¨gles durables

Intersection des droits fichier/ancÃªtres ; lecture globale distincte des mutations. Aucun effacement utilisateur sur dÃ©sactivation/dÃ©sinstallation. Sauvegarde indÃ©pendante avant migration ; aucun test destructif sur le site rÃ©el. Publication/tag de chaque version soumis Ã  un accord explicite distinct. Voir [AGENTS.md](AGENTS.md), [index actuel](docs/README.md) et [Ã©tat prÃ©cÃ©dent conservÃ©](docs/history/pre-rc-2026-11-29/SUIVI.md).

## Audit offensif local approuvÃ©

Le propriÃ©taire a demandÃ© des essais offensifs et la correction des failles confirmÃ©es, sans module de scan externe. PÃ©rimÃ¨tre : code et installations WordPress jetables en boucle locale uniquement ; aucun hÃ©bergement utilisateur ni service tiers testÃ©. Une famille de dÃ©fauts dâ€™atomicitÃ© a Ã©tÃ© reproduite sur la RC1 : une panne de journal pouvait laisser une mutation appliquÃ©e malgrÃ© une rÃ©ponse dâ€™Ã©chec. Correctif transactionnel des opÃ©rations individuelles et rÃ©glages, savepoints pour les sÃ©lections, invalidation des caches dâ€™options et nettoyage prudent des octets en cas de commit incertain. Le changement des rÃ©glages nÃ©cessite dÃ©sormais la table options en InnoDB ; aucune conversion automatique. RÃ©sultats et limites : [audit local](docs/security-review-rc2.md). La RC1 et son ZIP antÃ©rieurs sont conservÃ©s ; le correctif sera livrÃ© dans un nouveau ZIP RC2 ; sa publication a depuis Ã©tÃ© autorisÃ©e par le propriÃ©taire.

RÃ©sultats RC2 locaux : 153 tests PHP/631 assertions, 97 vÃ©rifications HTTP offensives, 13 scÃ©narios de panne/intÃ©gritÃ© sur WP 6.8 et 7.1.5, intÃ©grations existantes et restauration chiffrÃ©e croisÃ©e rÃ©ussies. Plugin Check final, empreinte du ZIP et nettoyage des services consignÃ©s dans le rapport structurÃ© RC2. Ne pas reclasser cette revue locale comme indÃ©pendante. Aucun module externe utilisÃ©.

## GO de publication du 29 novembre 2026

Le propriÃ©taire autorise explicitement la RC2 GitHub, son tag et sa release, ainsi que le rapport remaniÃ© en compte rendu des tests effectuÃ©s. Il demande aussi une prÃ©sentation complÃ¨te du dÃ©pÃ´t et du README. Revue de confidentialitÃ© avant commit ; dossier site/ exclu. La CI de la rÃ©vision Ã  publier doit Ãªtre vÃ©rifiÃ©e et le ZIP de la release promu depuis lâ€™artifact installÃ©/testÃ©. Rapport local antÃ©rieur conservÃ© ; nouvelles preuves de publication sÃ©parÃ©es.

## Prochain lot demandÃ© pendant la publication

Send et une entrÃ©e Â« Soutenir FileWarden Â» en bas des PrÃ©fÃ©rences sont demandÃ©s pour la prochaine version envisagÃ©e stable. Le propriÃ©taire souhaite Ãªtre accompagnÃ© pour choisir la plateforme de dons/sponsoring ; aucun fournisseur, compte ni lien de paiement nâ€™est encore retenu. Voir la feuille de route. Ne pas ajouter ces fonctions Ã  la RC2 publiÃ©e ; concevoir leurs parcours, confirmer le lot et valider une nouvelle candidate avant une dÃ©cision stable.

## Publication vÃ©rifiÃ©e le 29 novembre 2026

- **RC1 historique** : https://github.com/MikaPST/filewarden/releases/tag/v1.0.0-rc.1 ; tag `4645564a80880f9886d058bd88e56c96e42beb34`. 23/23 contrÃ´les sur la branche de prÃ©paration historique. Son POT de dÃ©veloppement Ã©tait encore Ã©tiquetÃ© BÃªta ; correction isolÃ©e sur `1afef7364f10ba1e891a41f826b35a3b88b64924`, sans modifier le tag ou les 388 fichiers distribuÃ©s. ZIP SHA-256 `5adf4ec98c0df93d1105b68844cf226563e3dfc5ad8382998fe8cd74838a70cf`. Tous les membres sont identiques Ã  lâ€™archive RC1 locale historique ; lâ€™empreinte globale diffÃ¨re Ã  cause des mÃ©tadonnÃ©es ZIP de construction.
- **RC2 recommandÃ©e** : https://github.com/MikaPST/filewarden/releases/tag/v1.0.0-rc.2 ; tag sur `e3cb77a219cd3fd7afa1f38378123b5fa3bd3b15`. Source : [23/23 contrÃ´les](https://github.com/MikaPST/filewarden/actions/runs/46276055661). Publication : [24/24 contrÃ´les](https://github.com/MikaPST/filewarden/actions/runs/46276149536), tentative 2. ZIP SHA-256 `3b52c4ecace11e010c55f4b8de99a512a7d80a7e4de7529c170614d6f31dad2d` ; 392 fichiers, 71 SVG. Empreinte publique vÃ©rifiÃ©e et chaque membre comparÃ© Ã  son blob Git taguÃ©.
- PCP a signalÃ© le README anglais supplÃ©mentaire Ã  la racine du premier paquet de publication RC2. Il reste dans le dÃ©pÃ´t et est exclu du ZIP WordPress ; lien en ligne conservÃ©. Correction dâ€™emballage uniquement, PCP local et CI repassÃ©s. Le propriÃ©taire a explicitement autorisÃ© lâ€™actualisation du tag RC2 prÃ©paratoire avant toute release ; lâ€™ancien commit `47a8de55b76fc028212854e05d197317c0d2bc7a` reste dans lâ€™historique. Aucun dÃ©placement de tag aprÃ¨s publication.
- Un dÃ©lai dâ€™attente rÃ©seau Firefox a expirÃ© pendant une exÃ©cution ; relance ciblÃ©e sur le mÃªme commit, sans exclusion ni affaiblissement des assertions. La preuve publique conserve le numÃ©ro de tentative.
- README FR/EN et trois captures rÃ©elles de dÃ©monstration publiÃ©s ; rapport public prÃ©sentÃ© comme validation de dÃ©veloppement avec limites explicites. Send et financement restent uniquement dans la feuille de route.
- Les preuves locales antÃ©rieures restent intactes. Nouvelles preuves : `docs/validation/v1.0.0-rc.1-published.json`, `docs/validation/v1.0.0-rc.2-published.json`. Les services locaux possÃ©dÃ©s ont Ã©tÃ© arrÃªtÃ©s ; fixtures conservÃ©es, dossier `site/` intact et non versionnÃ©.

## RC3 locale â€” 30 novembre 2026

Lot validÃ© et dÃ©veloppÃ© : Send cÃ´tÃ© administrateur et destinataire, dÃ©lÃ©gations par rÃ´le et compte WordPress, modale de droits des dossiers, connexion depuis une publication vide. Installation et essais locaux sur WordPress 7.1.5. Recette de prÃ©production par le propriÃ©taire Ã  venir. La derniÃ¨re publication GitHub est la RC2.

## Receive et ajustements Send

Receive permet aux administrateurs de crÃ©er, modifier, fermer et rouvrir des dÃ©pÃ´ts temporaires. Le lien accepte par dÃ©faut trois fichiers par envoi et 50 Mo cumulÃ©s. Les fichiers reÃ§us sont privÃ©s, indÃ©pendants de la bibliothÃ¨que et de sa sauvegarde portable. La fermeture conserve les fichiers. ZIP et documents Office passent le contrÃ´le strict mÃªme lorsque le mode tous formats est activÃ© pour la bibliothÃ¨que. Send propose un aperÃ§u privÃ© en administration et une Ã©chÃ©ance explicite. Les nouveaux liens documentaires des administrateurs autorisent lâ€™accÃ¨s externe. Les dÃ©lÃ©gations Send conservent les restrictions de lecture.

## RC4 — correctifs Send, Receive et préférences, 4 décembre 2026

Lot local de préproduction. Le transfert Receive utilise l’adresse du formulaire et présente les restrictions du dossier et le choix de règle aux gestionnaires habilités. Les tableaux distinguent échéance, quota et statut. Les parcours de test vérifient le transfert depuis la modale, la suppression avec reprise, les confirmations, le presse-papiers et les réglages de notification et d’accessibilité.
