# Langues et catalogues

Le choix de Réglages → Général concerne les textes produits par FileWarden : administration, publications, lecteur et notifications. Il reste indépendant de WordPress et des autres extensions. La médiathèque native conserve sa langue WordPress ; noms de documents/utilisateurs et clés techniques d’audit ne sont pas traduits.

`auto` suit la langue persistée du site (`WPLANG`), pas la langue personnelle de l’administrateur. Les variantes françaises utilisent le catalogue fr_FR ; les langues non prises en charge se replient sur en_US. Les choix explicites sont fr_FR et en_US. Le registre fixe empêche des chemins de catalogue fournis par une requête. Le chargement à init et les filtres de fichiers ne visent que le domaine filewarden ; aucun filtre global de langue n’est ajouté.

Après l’enregistrement, la redirection recharge PHP/JS/cadres avec le choix enregistré. Un test de changement de catalogue dans un même processus doit décharger réellement les traductions : un simple déchargement « reloadable » peut conserver les fichiers en mémoire dans WordPress récent.

## Maintenir une traduction

```sh
wp i18n make-pot . languages/filewarden.pot --exclude=.tools,build,vendor,tests,assets/pdfjs,site --skip-js --skip-audit
wp i18n update-po languages/filewarden.pot languages/filewarden-fr_FR.po
# Relire/traduire les nouvelles entrées et supprimer les fuzzy après vérification.
python3 tools/translation-catalogs.py
python3 tools/translation-catalogs.py --check
```

Utiliser des chaînes littérales, commentaires de traduction, placeholders et pluriels natifs. Le JS reçoit ses textes localisés ; pas de labels anglais codés en dur. Le compilateur PO/MO de développement utilise Python standard, ne traduit pas automatiquement et n’ajoute pas de dépendance runtime. Le catalogue anglais est généré par identité.

Toute nouvelle langue nécessite un catalogue relu, son endonyme et locale dans Language::LANGUAGES, son inclusion dans le ZIP et les vérifications, ainsi que ses pluriels/replis, retours à la ligne et, si nécessaire, le sens RTL. Aucun drapeau ou catalogue supplémentaire n’est ajouté par cette préparation RC.
