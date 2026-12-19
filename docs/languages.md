# Langues et catalogues

Le choix de Réglages → Général concerne les textes produits par FileWarden : administration, publications, lecteur et notifications. Il reste indépendant de WordPress et des autres extensions. La médiathèque native conserve sa langue WordPress ; noms de documents/utilisateurs et clés techniques d’audit ne sont pas traduits.

`auto` suit la langue persistée du site (`WPLANG`), pas la langue personnelle de l’administrateur. Les variantes françaises utilisent le catalogue fr_FR ; les langues non prises en charge se replient sur en_US. Les choix explicites sont fr_FR et en_US. Le registre fixe empêche des chemins de catalogue fournis par une requête. Le chargement à init et les filtres de fichiers ne visent que le domaine filewarden ; aucun filtre global de langue n’est ajouté.

Après l’enregistrement, la redirection recharge PHP/JS/cadres avec le choix enregistré. Un test de changement de catalogue dans un même processus doit décharger réellement les traductions : un simple déchargement « reloadable » peut conserver les fichiers en mémoire dans WordPress récent.

## Deux modes de distribution

Le domaine `filewarden` utilise d’abord le paquet installé par WordPress dans `WP_LANG_DIR/plugins`. WordPress choisit le format natif `.l10n.php` ou `.mo`. À défaut, l’archive autonome contient les catalogues du projet. Sans catalogue exploitable, les chaînes sources et la langue déclarée reviennent à l’anglais. Le choix sauvegardé ne change pas. Une nouvelle requête prend en compte un paquet installé entre-temps. Aucun téléchargement n’est lancé par FileWarden.

L’archive pour WordPress.org se construit avec `php tools/build.php vVERSION --wordpress-org` en remplaçant VERSION par la version du plugin. Elle ne contient aucun catalogue ni guide de développement. Vérifier les traductions sur translate.wordpress.org après admission et proposer le français à la validation communautaire. La présence ultérieure d’un paquet dépend du processus WordPress.org. Le ZIP autonome se construit sans le dernier argument.

## Maintenir une traduction

```sh
wp i18n make-pot . languages/filewarden.pot --exclude=.tools,build,vendor,tests,assets/pdfjs,site --skip-js --skip-audit
wp i18n update-po languages/filewarden.pot languages/filewarden-fr_FR.po
# Relire/traduire les nouvelles entrées et supprimer les fuzzy après vérification.
python3 tools/translation-catalogs.py
python3 tools/translation-catalogs.py --check
```

Utiliser des chaînes littérales, commentaires de traduction, placeholders et pluriels natifs. Le JS reçoit ses textes localisés ; pas de labels anglais codés en dur. Le compilateur PO/MO de développement utilise Python standard, ne traduit pas automatiquement et n’ajoute pas de dépendance runtime. Le catalogue anglais est généré par identité.

Pour étendre la liste des langues proposées, ajouter la locale et son endonyme dans Language::LANGUAGES, puis vérifier les pluriels, le repli, les retours à la ligne et le sens de lecture. Prévoir un catalogue relu pour le paquet autonome.
