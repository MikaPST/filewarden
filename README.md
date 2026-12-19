<p align="center"><img src="assets/branding/filewarden-logo-512.png" alt="Logo FileWarden" width="128" /></p>

<h1 align="center">FileWarden</h1>
<p align="center"><strong>Your files. Your control.</strong><br />Bibliothèque documentaire privée et publication contrôlée pour WordPress.</p>

<p align="center">
  <a href="https://github.com/MikaPST/filewarden/actions/workflows/ci.yml"><img src="https://github.com/MikaPST/filewarden/actions/workflows/ci.yml/badge.svg?branch=main" alt="Contrôles qualité et sécurité GitHub Actions" /></a>
  <a href="LICENSE"><img src="https://img.shields.io/badge/License-GPL--2.0--or--later-1c2942" alt="Licence GPL-2.0-or-later" /></a>
  <img src="https://img.shields.io/badge/PHP-8.2%2B-777bb4" alt="PHP 8.2 minimum" />
  <img src="https://img.shields.io/badge/WordPress-6.8%2B-21759b" alt="WordPress 6.8 minimum" />
</p>

<p align="center"><strong>Français</strong> · <a href="https://github.com/MikaPST/filewarden/blob/main/README.en.md">English</a><br />
<a href="https://github.com/MikaPST/filewarden/releases/latest">Télécharger la version stable</a> · <a href="https://filewarden.org/docs/index.html">Documentation</a> · <a href="docs/validation/v1.1.0.md">Rapport de tests</a> · <a href="https://github.com/MikaPST/filewarden/issues">Signaler un problème</a></p>

FileWarden est une extension WordPress libre qui permet de classer des documents privés, de publier un dossier sur une page, d’envoyer un fichier par lien temporaire ou d’en recevoir d’un partenaire. Les fichiers sont hébergés sur votre serveur. Vous choisissez qui peut les consulter.

**[Télécharger le ZIP installable](https://github.com/MikaPST/filewarden/releases/latest)** · [Évolutions de la 1.1.0](docs/releases/v1.1.0.md) · [Guides du projet](https://filewarden.org/docs/index.html)

## Quatre usages

| Vous souhaitez… | Où aller dans FileWarden |
|---|---|
| Classer et retrouver des documents | **Bibliothèque** organise les fichiers en dossiers et sous-dossiers. Recherchez un document, ouvrez son aperçu PDF, JPEG ou PNG, ou restaurez un élément depuis la corbeille. |
| Afficher un dossier sur une page WordPress | **Publication** génère un code court à coller dans le bloc **Code court** de Gutenberg ou le widget **Code court** d’Elementor. La liste ou la grille affiche les documents que le visiteur est autorisé à lire. |
| Transmettre un fichier ou un texte | **Send** crée un lien temporaire avec une échéance, une limite d’accès et un mot de passe facultatif. Partagez un fichier de votre ordinateur, du texte ou, avec la permission supplémentaire, un document de votre bibliothèque. |
| Demander des pièces à un partenaire | **Receive** crée un lien de dépôt privé. Fixez la capacité, le nombre de fichiers et l’échéance. Le nombre de fichiers est cumulé sur la durée du dépôt, même si vous transférez ensuite les pièces vers la bibliothèque. |

## FileWarden en images

![Diaporama — Bibliothèque, Dossier publié, Télécharger avec Send, Déposer avec Receive](https://raw.githubusercontent.com/MikaPST/filewarden/main/docs/images/tour/filewarden-fr.gif)

Voir les captures en grand · [Bibliothèque](https://github.com/MikaPST/filewarden/blob/main/docs/images/tour/library-fr.png) · [Dossier publié](https://github.com/MikaPST/filewarden/blob/main/docs/images/tour/publication-fr.png) · [Télécharger avec Send](https://github.com/MikaPST/filewarden/blob/main/docs/images/tour/send-fr.png) · [Déposer avec Receive](https://github.com/MikaPST/filewarden/blob/main/docs/images/tour/receive-fr.png)

## Installer et configurer

1. Préparez un site **WordPress monosite 6.8 ou supérieur** sous HTTPS. Vérifiez que vous disposez de **PHP 8.2 ou supérieur**, du module Fileinfo et d’une base MySQL ou MariaDB avec InnoDB. SQLite n’est pas pris en charge. Téléchargez le ZIP installable ci-dessus.
2. Dans **Extensions → Ajouter une extension → Téléverser une extension**, choisissez le ZIP, installez-le puis activez FileWarden.
3. Dans **Extensions**, sélectionnez **Configurer FileWarden** ou **Plus tard**. Dans l’assistant, choisissez le stockage géré ou un dossier privé hors de la racine web. Sélectionnez les usages du site, les droits et les notifications. Vous pouvez relancer l’assistant depuis **FileWarden → Réglages → Stockage et sécurité**.
4. Vérifiez le stockage dans **Diagnostic**. Importez un premier fichier et ouvrez sa page avec un compte autorisé, puis comme visiteur, pour contrôler les droits appliqués.

Pour **mettre à jour** une installation, sauvegardez ensemble la base, le stockage et la configuration WordPress. Téléversez ensuite le ZIP officiel et confirmez le remplacement de l’extension. Si FileWarden détecte l’ancien stockage géré, suspendez les écritures et prévoyez la place pour une seconde copie. Dans **Réglages → Stockage et sécurité**, lancez la copie et la vérification. Les fichiers gérés restent indisponibles jusqu’à la fin de cette opération. Les documents des dossiers privés personnalisés restent à leur emplacement.

[Guide d’installation](docs/setup.md) · [Guide de déploiement](docs/deployment.md)

## Stockage, droits et sauvegardes

- **Chiffrement.** Les deux modes chiffrent les nouveaux fichiers par défaut. Le stockage géré vérifie son isolation par HTTPS. L’administrateur peut autoriser explicitement des écritures en clair dans un dossier privé personnalisé. Conservez une sauvegarde de la base contenant la clé avec celle des fichiers.
- **Permissions.** L’accès ordinaire à un document dépend de ses règles et de celles de tous ses dossiers parents. Un fichier marqué public dans un dossier restreint reste soumis à cette restriction. Les droits Send et Receive peuvent se déléguer par rôle ou par membre. [Comprendre les permissions](docs/permissions.md)
- **Notifications et audit.** Choisissez séparément les événements envoyés par e-mail ou par webhook HTTPS signé. Consultez le journal pour retrouver les opérations enregistrées. [Sécurité du projet](docs/security.md)
- **Restauration.** Une sauvegarde portable contenant la bibliothèque se restaure sur une destination vide, corbeille comprise. Une archive limitée aux réglages ou à l’apparence peut se restaurer sur une bibliothèque existante. Les liens Send et les dépôts Receive sont exclus de la sauvegarde portable. [Sauvegarde et restauration](docs/backup.md)

## Contribuer et obtenir de l’aide

Consultez les [instructions de contribution](CONTRIBUTING.md), le [guide des tests](docs/testing.md) et les [résultats de l’intégration continue](https://github.com/MikaPST/filewarden/actions/workflows/ci.yml). Pour un problème reproductible, [ouvrez une issue](https://github.com/MikaPST/filewarden/issues). Pour une vulnérabilité, utilisez le [signalement privé](https://github.com/MikaPST/filewarden/security/advisories/new). [Politique de sécurité](SECURITY.md)

FileWarden est gratuit, maintenu par **Michaël PASTOR** et distribué sous [GPL-2.0-or-later](LICENSE). [Site du projet](https://filewarden.org) · [Gouvernance](docs/GOVERNANCE.md) · [Crédits et licences tierces](docs/LICENSING.md) · [Soutenir le projet](https://github.com/sponsors/MikaPST)
