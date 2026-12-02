# Validation et preuves

## À chaque version

Depuis la racine du projet, exécuter `.\tools\test-release.ps1` sous Windows ou `python3 tools/test-release.py` sous Linux et macOS. Installer au préalable les dépendances de développement avec `composer install`. La suite utilise Python 3, Node.js et PHP 8.2 ou supérieur avec les extensions nécessaires au projet, dont Sodium et ZIP.

Le lanceur exécute les tests JavaScript et PHPUnit, vérifie la syntaxe, les standards WordPress, les traductions et la documentation, puis construit une archive dans un répertoire propre à cette exécution. Il compare ses fichiers avec les sources et contrôle les liens des guides à l'intérieur du ZIP. Le rapport `build/test-runs/<exécution>/report.json` donne le résultat de chaque étape et l’empreinte du paquet contrôlé. Un échec rend un code de sortie non nul. Le ZIP de préproduction en cours de recette reste disponible à son emplacement habituel.

Les contrôles WordPress avec base de données, navigateur et deux installations distinctes pour la restauration s’exécutent dans GitHub Actions. La tâche « Quality and security checks » peut aussi être lancée manuellement sur une branche. Avant publication, vérifier le succès de toutes ses tâches pour le commit candidat et effectuer la recette visuelle sur la préproduction.

Pour chaque anomalie corrigée, ajouter un cas qui distingue le comportement attendu de la régression dans la suite concernée. Les tests de droits couvrent notamment l’héritage, les délégations individuelles et leur révocation. Les scénarios Send couvrent le mot de passe, les documents restreints et la limite de téléchargements.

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
php tools/build.php v1.0.0-rc.2
```

Vérifier aussi la syntaxe des fichiers PHP/JS modifiés. Le contrôle documentaire valide les liens locaux des guides courants et la cohérence version/en-têtes/notes ; il ne vérifie ni les liens Web distants, ni les résultats humains de la liste.

## Recette installée

Les scénarios d’intégration exigent FILEWARDEN_TESTING=1 et des installations explicitement jetables sur loopback. Ne jamais exécuter les scripts de fixtures contre un site réel. Ils créent des comptes, documents et événements synthétiques et peuvent modifier les tables de leur environnement de test.

La CI définit les installations neuves et mises à jour, WordPress 6.8/latest, PHP 8.2/8.3/8.4, MySQL 8, catalogues, contrôle officiel PCP 2.2.0, SQL/filtres/purge/reprise, HTTP/ACL/CSRF, imports, aperçus et restaurations. Les suites navigateur couvrent Chromium/Firefox EN/FR, ordinateur/mobile. Les anciennes suites conservent parfois leur nom de lot, mais la version réellement installée et l’archive testée font foi.

PCP en CLI doit être chargé avant WordPress via son `cli.php` pour inclure les contrôles d’exécution. Utiliser le plugin officiel, sans exclusions destinées à masquer un problème, puis `tools/check-pcp-result.py` pour interpréter son rapport strict. Un HTTP 400 / corps 0 de l’interface PCP est un transport interrompu, pas un avertissement de performance réussi.

## Recette d’hébergement et reprise

Sur une préproduction représentative : Diagnostic, refus des URL physiques et alias, cache/CDN, utilisateurs autorisés/non autorisés, mise à jour avec bibliothèque existante, tâches interrompues, archive altérée/mauvais mot de passe et restauration sur un second site. Comparer les UUID, droits, descriptions et empreintes des octets. Un export téléchargé seul ne prouve pas qu’il est restaurable.

Le stockage des fixtures locales ne certifie pas l’isolation HTTPS de l’hébergement. Les seuils de performance, revue indépendante, clavier/lecteur d’écran et conditions serveur doivent être documentés avec leurs résultats et limites. [Plan de validation](checklist-stable.md).

## Préparation RC1 historique du 29 novembre 2026

Les résultats propres à la RC1 restent dans `docs/validation/v1.0.0-rc.1-preparation.json` : 151 tests PHP / 496 assertions, 8 tests JavaScript, 809 entrées FR/EN, contrôles de métadonnées/liens, mise à jour Bêta et PCP CLI. Le test de cache HTTP a nécessité de renseigner correctement la version cible RC1 dans le lanceur, sans affaiblir l’assertion. La présentation personnelle fournie avait été vérifiée sans être versionnée.

## Campagne offensive locale RC2

Voir le [rapport RC2](security-review-rc2.md) et `docs/validation/v1.0.0-rc.2-security.json` pour les résultats exacts : 153 tests PHP / 631 assertions, 97 vérifications HTTP offensives, 13 scénarios d’intégrité et de panne sur WP 6.8 et 7.1.5, tests HTTP existants, mise à jour RC1 → RC2 et export/restauration chiffrée entre installations jetables. PHP local 8.2.35, MariaDB 10.11.11 ; la matrice RC GitHub reste non exécutée.

Les assertions de deux anciens tests de réglages comparent désormais les valeurs décimales exactes sous forme de chaînes : l’invalidation du cache transactionnel fait relire la base, dont WordPress retourne normalement les scalaires comme chaînes. Aucun contrôle de valeur ni de droits n’est retiré. Voir [get_option dans la documentation WordPress](https://developer.wordpress.org/reference/functions/get_option/).

Les tests de pannes utilisent `tests/security-atomic-integration.php`. Les essais HTTP utilisent `tests/security-http-setup.php`, puis `FILEWARDEN_SECURITY_FIXTURE` pointant vers la fixture synthétique et `tests/security-http.py`. Ils exigent une cible jetable en boucle locale. La CI inclut ces régressions sans publier ni certifier le candidat.

Pas de nouvelle campagne visuelle multi-navigateurs ou de lecteur d’écran, de charge distribuée, de cache Redis/Memcached, ni de vérification de l’hébergement réel. Les validations correspondantes restent ouvertes avant stable.

## Publication RC vérifiée le 29 novembre 2026

La RC1 historique a passé [23 contrôles](https://github.com/MikaPST/filewarden/actions/runs/46275403891) après correction de son seul POT de développement. Le ZIP public conserve les 388 membres originaux et son tag historique. La RC2 a passé [23 contrôles source](https://github.com/MikaPST/filewarden/actions/runs/46276055661), puis [24 contrôles de publication](https://github.com/MikaPST/filewarden/actions/runs/46276149536) après relance d’un délai réseau Firefox, sur le même commit. Aucun contrôle exclu. Le rapport PCP strict est conservé en artefact GitHub ; aucun résultat n’a été filtré pour masquer un signalement.

Les deux ZIP publics ont été téléchargés, leurs SHA-256 vérifiés et chaque fichier comparé à son blob Git tagué. Résultats structurés : [preuve RC1](https://github.com/MikaPST/filewarden/blob/main/docs/validation/v1.0.0-rc.1-published.json) et [preuve RC2](https://github.com/MikaPST/filewarden/blob/main/docs/validation/v1.0.0-rc.2-published.json). La [recette humaine et d’hébergement](checklist-stable.md) reste distincte des résultats automatisés.
