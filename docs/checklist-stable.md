# Validation avant version stable

État au 29 novembre 2026. Cible de cette campagne : **1.0.0-rc.2**, préversion. Cette liste distingue la préparation documentaire des validations du logiciel et de l’hébergement. Une preuve Bêta reste une preuve Bêta ; elle ne valide pas automatiquement le ZIP RC.

## Correctif PPTX vérifié localement

- [x] **PPTX refusé à l’import** : refus reproduit sur l’original fourni par le propriétaire (7 SVG et 4 WDP intégrés). Compatibilité limitée aux médias OOXML, sans activer les SVG autonomes ni les contenus actifs. Vérification de la présentation originale, envoi HTTP multipart réel puis téléchargement aux octets identiques sur WordPress 7.1.5. Régressions synthétiques positives et négatives ; aucun document personnel ni nonce conservé dans le dépôt. Confirmation en préproduction par le propriétaire encore attendue.

## Préparation et périmètre

- [x] Identifier la Bêta publique de référence et conserver ses preuves historiques.
- [x] Actualiser les guides principaux et préserver leur état précédent dans les archives documentaires.
- [x] Activer et vérifier le signalement privé des vulnérabilités sur GitHub, selon le choix du propriétaire.
- [x] Harmoniser les métadonnées, catalogues FR/EN, index et instructions de contribution de la préparation locale RC.
- [x] Vérifier les liens locaux des 18 guides du dépôt et des 17 guides du ZIP RC ; le README anglais reste disponible en ligne.
- [ ] Confirmer le périmètre gelé et traiter les anomalies bloquantes ouvertes. Les fonctions différées de la [feuille de route](roadmap.md) ne sont pas des validations manquantes du périmètre courant.

## Contrôles techniques sur la révision RC exacte

- [x] Contrôles locaux : Composer valide et audit sans avis, PHPCS, syntaxe de 126 PHP, 153 tests PHP / 631 assertions, 8 tests JavaScript et 809 entrées FR/EN.
- [x] Installation RC1 historique sur WordPress 6.8, RC2 sur destination vide et mise à jour RC1 → RC2 sur WordPress 7.1.5 ; octets, UUID, droits, arborescence, clés et réglages conservés dans les installations jetables locales (PHP 8.2.35 / MariaDB 10.11.11).
- [ ] Matrice PHP 8.2/8.3/8.4, WordPress minimum et courant, MySQL strict et MariaDB : consigner les versions et résultats réels.
- [ ] Imports ordinateur/médiathèque : formats autorisés, doublons confirmés, noms accentués, tailles limites et refus de contenu dangereux.
- [ ] Autorisations positives et négatives : utilisateur non connecté, rôles distincts, intersection des ancêtres, restrictions conservées, métadonnées et actions multiples. La lecture globale ne donne aucun droit d’écriture.
- [ ] Liens de lecture, aperçus, téléchargement et requêtes Range ; contrôle d’accès et absence de cache partagé inadapté.
- [ ] Sauvegarde/restauration chiffrée entre installations, périmètres complets/personnalisés/configuration seule et restauration privée sans droits source.
- [ ] Mauvais mot de passe, paquet altéré, interruption/reprise, destination invalide et capacité insuffisante : refus propre, aucun état partiel activé.
- [ ] Diagnostic : Sodium absent, tables non transactionnelles, stockage inaccessible ; conseils précis et migration volontaire uniquement.
- [x] Plugin Check officiel 2.2.0 en CLI sur le paquet installé (WordPress 7.1.5) : zéro erreur et zéro avertissement, aucune exclusion.
- [x] CI RC2 : 23/23 contrôles source et 24/24 publication, ZIP public comparé au tag et SHA-256 vérifié ; voir [les preuves RC2](https://github.com/MikaPST/filewarden/blob/main/docs/validation/v1.0.0-rc.2-published.json). Les résultats historiques ne sont pas réétiquetés.

## Recette humaine et hébergement

- [ ] Propriétaire : vérifier les parcours essentiels en préproduction avec la version et l’empreinte exactes du ZIP ; consigner chaque résultat et anomalie.
- [ ] Hébergement réel : protection HTTPS des chemins privés, alias, cache/CDN, clés et isolation du stockage. Le mode avancé hors racine ne garantit pas automatiquement le chiffrement au repos du mode géré.
- [ ] Revue indépendante de sécurité et résolution des constats bloquants ; aucune certification absolue revendiquée.
- [ ] Navigation clavier, focus visible, ouverture/fermeture des modales et retour du focus, lecteur d’écran, affichage mobile, FR/EN, palettes et contrastes. Le score de contraste ne certifie pas à lui seul l’accessibilité de l’interface.
- [ ] Performances : définir des objectifs mesurables et un environnement avec le propriétaire, puis mesurer des jeux représentatifs (par exemple 100, 1 000 et 5 000 documents dans les limites documentées). Relever temps, mémoire et erreurs ; aucune performance garantie avant mesure.
- [ ] Contrôle Performance PCP distant : **indéterminé** sur la Bêta (HTTP 400, réponse `0`). Refaire le contrôle ou documenter des mesures complémentaires ; ne pas le déclarer réussi sur la base du seul passage CLI.
- [ ] Exercice de récupération avec sauvegarde indépendante du site, de la base et des clés. Remplacer le code par une ancienne version n’est pas une stratégie complète de retour arrière.

Pour chaque campagne, conserver : version, révision, SHA-256 du ZIP, environnement, date, opérateur, étapes, résultat attendu/réel, verdict et preuve expurgée. Un test non exécuté reste ouvert ; un défaut corrigé nécessite un nouveau contrôle ciblé.

## Décision de distribution

- [ ] Licences, dépendances embarquées, identité du mainteneur, contact de sécurité et documentation relus.
- [x] Accord explicite du propriétaire et publication des RC1/RC2 GitHub ; tags, sources, ZIP testés et empreintes vérifiés. Cela ne vaut pas accord pour la stable.
- [ ] Après recette RC : aucun défaut bloquant ouvert, preuves examinées et accord explicite du propriétaire pour **1.0.0 stable**.
- [ ] Soumission WordPress.org : démarche et accord distincts, exigences de l’annuaire vérifiées au moment de la soumission. Une publication GitHub ne vaut pas acceptation dans l’annuaire.

Une durée de recette écoulée ou des tests automatiques verts ne ferment pas les contrôles humains et d’hébergement. [Index documentaire](README.md) · [Notes RC](releases/v1.0.0-rc.2.md).

## Complément de sécurité RC2

- [x] Campagne offensive locale et correctif de cohérence audit/mutations ; 97 vérifications HTTP et 13 scénarios de panne/intégrité sur les deux WordPress. Cela ne ferme pas la revue indépendante.
- [x] Export chiffré de la bibliothèque synthétique sur WP 7.1.5 puis restauration sur une installation vide WP 6.8, descriptions et octets vérifiés.
- [ ] Cache objet distribué, saturation du journal, infrastructure réelle et campagne indépendante restent à évaluer. Aucun test sur le site du propriétaire effectué.

Voir [le rapport et ses limites](security-review-rc2.md).
