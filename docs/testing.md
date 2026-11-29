# Validation et preuves

La liste [vers la stable](checklist-stable.md) porte la décision de sortie. Ce guide indique comment produire des preuves ; il ne transforme pas une procédure écrite en test réussi.

## Référence publiée

La Bêta 0.1.19-beta.1 a passé 122 tests unitaires / 436 assertions, huit tests de transport JS, ses recettes FR/EN et mises à jour/restaurations, puis [21 contrôles du commit](https://github.com/MikaPST/filewarden/actions/runs/46172981654) et [22 étapes tag/publication](https://github.com/MikaPST/filewarden/actions/runs/46173467467). MySQL strict a révélé un défaut de borne vide, corrigé par NULLIF avant le tag. Une installation WP-CLI défaillante sur les runners a nécessité une relance. Ces résultats concernent la Bêta exacte, pas une RC reconstruite.

Les JSON dans `docs/validation` et les notes de release restent attachés à leur version. Les anciens comptes rendus textuels ont été archivés ; aucune empreinte historique n’est réutilisée pour identifier un nouveau ZIP.

## Contrôles de sources

Depuis la racine du dépôt, avec PHP 8.2+ et les outils de développement appropriés :

```sh
composer install --no-interaction --prefer-dist --no-plugins
composer validate --strict
composer lint
composer test
composer audit
node --test tests/admin.test.cjs
python3 tools/translation-catalogs.py --check
python3 tools/check-release-docs.py
php tools/build.php v1.0.0-rc.1
```

Vérifier aussi la syntaxe des fichiers PHP/JS modifiés. Le contrôle documentaire valide les liens locaux des guides courants et la cohérence version/en-têtes/notes ; il ne vérifie ni les liens Web distants, ni les résultats humains de la liste.

## Recette installée

Les scénarios d’intégration exigent FILEWARDEN_TESTING=1 et des installations explicitement jetables sur loopback. Ne jamais exécuter les scripts de fixtures contre un site réel. Ils créent des comptes, documents et événements synthétiques et peuvent modifier les tables de leur environnement de test.

La CI définit les installations neuves et mises à jour, WordPress 6.8/latest, PHP 8.2/8.3/8.4, MySQL 8, catalogues, contrôle officiel PCP 2.2.0, SQL/filtres/purge/reprise, HTTP/ACL/CSRF, imports, aperçus et restaurations. Les suites navigateur couvrent Chromium/Firefox EN/FR, ordinateur/mobile. Les anciennes suites conservent parfois leur nom de lot, mais la version réellement installée et l’archive testée font foi.

PCP en CLI doit être chargé avant WordPress via son `cli.php` pour inclure les contrôles d’exécution. Utiliser le plugin officiel, sans exclusions destinées à masquer un problème, puis `tools/check-pcp-result.py` pour interpréter son rapport strict. Un HTTP 400 / corps 0 de l’interface PCP est un transport interrompu, pas un avertissement de performance réussi.

## Recette d’hébergement et reprise

Sur une préproduction représentative : Diagnostic, refus des URL physiques et alias, cache/CDN, utilisateurs autorisés/non autorisés, mise à jour avec bibliothèque existante, tâches interrompues, archive altérée/mauvais mot de passe et restauration sur un second site. Comparer les UUID, droits, descriptions et empreintes des octets. Un export téléchargé seul ne prouve pas qu’il est restaurable.

Le stockage des fixtures locales ne certifie pas l’isolation HTTPS de l’hébergement. Les seuils de performance, revue indépendante, clavier/lecteur d’écran et conditions serveur doivent être documentés avec leurs résultats et limites. [Plan de validation](checklist-stable.md).

## Préparation RC du 29 novembre 2026

Les résultats locaux de cette révision sont consignés dans `docs/validation/v1.0.0-rc.1-preparation.json` : 151 tests PHP / 496 assertions, 8 tests JavaScript, 809 entrées FR/EN, normes/syntaxe, contrôles de métadonnées/liens et PCP officiel en CLI. Installation neuve sur WP 6.8 et mise à jour réelle du ZIP Bêta vers RC sur WP 7.1.5, avec données conservées. L’original PPTX fourni par le propriétaire passe le validateur puis l’envoi multipart et le téléchargement exacts, sans être versionné.

La recette HTTP passe les imports, droits, CSRF, Range, sorties publiques et octets opaques. Le dernier contrôle de cache a d’abord échoué parce que le lanceur local n’avait pas renseigné `FILEWARDEN_TARGET_VERSION` ; il attendait sa valeur historique 0.1.17-dev. Ce seul contrôle a été relancé avec 1.0.0-rc.1 et a réussi, sans modifier l’assertion ni le code du produit.

Ces contrôles ciblés ne constituent pas une nouvelle exécution de toute la matrice Bêta, des parcours visuels multi-navigateurs ou des restaurations chiffrées croisées. Les validations correspondantes restent ouvertes pour la campagne RC et la décision stable.
