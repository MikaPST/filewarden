<p align="center"><img src="assets/branding/filewarden-logo-512.png" alt="Logo FileWarden" width="128" /></p>

<h1 align="center">FileWarden</h1>
<p align="center"><strong>Your files. Your control.</strong><br />Bibliothèque documentaire privée et publication contrôlée pour WordPress.</p>

<p align="center">
  <a href="https://github.com/MikaPST/filewarden/actions/workflows/ci.yml"><img src="https://github.com/MikaPST/filewarden/actions/workflows/ci.yml/badge.svg?branch=main" alt="Contrôles qualité et sécurité GitHub Actions" /></a>
  <a href="LICENSE"><img src="https://img.shields.io/badge/License-GPL--2.0--or--later-1c2942" alt="Licence GPL-2.0-or-later" /></a>
  <img src="https://img.shields.io/badge/PHP-8.2%2B-777bb4" alt="PHP 8.2 minimum" />
  <img src="https://img.shields.io/badge/WordPress-6.8%2B-21759b" alt="WordPress 6.8 minimum" />
</p>

<p align="center"><strong>Français</strong> · <a href="https://github.com/MikaPST/filewarden/blob/v1.0.0-rc.3/README.en.md">English</a><br />
<a href="https://github.com/MikaPST/filewarden/releases/tag/v1.0.0-rc.3">Télécharger la RC3</a> · <a href="docs/README.md">Documentation</a> · <a href="docs/security-review-rc2.md">Rapport de tests</a> · <a href="https://github.com/MikaPST/filewarden/issues">Signaler un problème</a></p>

## Le projet

FileWarden permet d’organiser une bibliothèque de documents dans WordPress et de publier des dossiers dont l’accès dépend du visiteur. L’administration gère les fichiers, les droits, la corbeille, les sauvegardes et la présentation publique depuis une même extension.

Le projet est **gratuit, open source et sous GPL-2.0-or-later**. Il fonctionne sur une installation WordPress monosite et utilise un stockage local privé ; les aperçus ne sont pas envoyés à un service de visualisation tiers.

**Candidate en recette : 1.0.0-rc.3.** Cette version ajoute Send, Receive, les délégations par rôle et par utilisateur, ainsi que deux corrections de navigation. [Notes de la RC3](docs/releases/v1.0.0-rc.3.md). Cette préversion est destinée à la recette en préproduction. Le passage à la première stable dépend de la [liste de validation](docs/checklist-stable.md). Un numéro RC, des tests automatisés ou une publication GitHub ne constituent pas une certification de sécurité.

## En images

**Interface publique — documents en grille, navigation et accès contrôlés**

![Interface publique FileWarden avec trois documents de démonstration](docs/images/filewarden-frontend.png)

| Bibliothèque dans WordPress | Publication et apparence publique |
|---|---|
| ![Administration de la bibliothèque FileWarden](docs/images/filewarden-library.png) | ![Palettes et aperçu de la publication FileWarden](docs/images/filewarden-publication.png) |

Captures réelles de la RC2 sur une installation locale WordPress, avec des documents de démonstration. Cliquez sur une image pour l’agrandir.

## Fonctionnalités disponibles

| Domaine | Ce que FileWarden permet aujourd’hui |
|---|---|
| **Bibliothèque** | Dossiers imbriqués, imports depuis l’ordinateur ou la médiathèque, renommage direct et pictogrammes selon le format. |
| **Organisation** | Recherche autorisée par nom et description, filtres, tris sur les colonnes et actions sur une sélection de documents. |
| **Fiche document** | Informations du fichier, description privée facultative jusqu’à 400 caractères, aperçu et téléchargement protégé. |
| **Doublons** | Détection de contenu identique parmi les documents consultables ; confirmation avant création d’une copie indépendante, sans remplacement de l’original. |
| **Accès** | Accès public, utilisateurs connectés ou rôles sélectionnés ; application conjointe du fichier, de ses ancêtres et des restrictions conservées. Explication de l’accès effectif. |
| **Corbeille** | Mise à la corbeille, recherche, restauration et suppression définitive avec contrôles de droits et confirmations. |
| **Publication** | Code court pour WordPress et Elementor, affichages liste/grille, sous-dossiers, fil d’Ariane et présentations d’accès refusé. |
| **Personnalisation** | Apparence publique commune au site, cinq palettes prédéfinies dont FileWarden sombre et Terracotta, couleurs personnalisées, nom et logo PNG/JPEG. Aperçu ordinateur/mobile. |
| **Connexion** | Bouton de connexion WordPress, URL HTTP(S) personnalisée ou popup Elementor identifiée, avec repli WordPress. |
| **Diagnostic** | Vérification des prérequis, du stockage, du chiffrement, de la base et des capacités ; assistant volontaire pour les tables WordPress non transactionnelles. |
| **Audit** | Journal d’événements, filtres Action/Statut, exports CSV/TXT/JSONL, purge revue et collecte IP facultative avec expiration. |
| **Sauvegarde** | Export/import chiffré complet ou personnalisé, migration vers une autre installation, reprise des tâches et correspondances d’accès contrôlées. |
| **Langues** | Français et anglais, avec un choix de langue FileWarden indépendant de celui de WordPress. |

Les liens logiques des documents sont conservés lors d’un déplacement ou d’un renommage. Les copies ont leur propre identité et leur propre stockage. La disponibilité d’un pictogramme ne signifie pas que son format est autorisé à l’import strict.

## Une sécurité appliquée côté serveur

- **Droits hérités stricts.** Un fichier Public ne contourne jamais un dossier restreint. Les métadonnées, recherches, aperçus, téléchargements et mutations ont leurs propres contrôles serveur.
- **Lecture et administration distinctes.** La capacité de lecture globale accordée par défaut aux administrateurs ne dispense pas des capacités d’écriture, de suppression ou de gestion des droits.
- **Stockage géré chiffré.** Chiffrement authentifié avec Sodium, clé séparée des documents et vérification du refus d’accès Web au stockage. Une isolation impossible à vérifier bloque les opérations concernées.
- **Imports contrôlés.** Extension, MIME, contenu, taille et provenance sont vérifiés. Inspection bornée des ZIP/Office, refus des macros et contenus actifs ; les SVG statiques et WDP intégrés aux conteneurs Office ont leurs contrôles dédiés.
- **Mutations et audit coordonnés.** Transactions et points de sauvegarde SQL protègent l’annulation des modifications lorsque le journal obligatoire échoue. Les réglages exigent aussi la table options en InnoDB.
- **Sauvegardes authentifiées.** Argon2id et Sodium secretstream, validation du paquet avant activation, sans export des comptes/mots de passe WordPress ni de la clé du stockage source.

Le dossier privé personnalisé est chiffré par défaut avec Sodium. Les fichiers RC4 en clair restent lisibles et peuvent être convertis depuis « Examiner le stockage ». Seule une double confirmation de l’administrateur autorise les nouvelles écritures en clair dans ce dossier. Les sauvegardes portables sont chiffrées dans les deux modes.

Un utilisateur autorisé peut récupérer les octets d’un fichier : l’aperçu n’est pas un DRM. Une source déjà publique dans la médiathèque ne devient pas privée parce qu’une copie a été importée. Les logos publics et les descriptions privées ont des périmètres distincts. [Modèle de sécurité et limites](docs/security.md) · [Règles d’accès](docs/permissions.md).

## Prérequis

| Élément | Exigence ou portée |
|---|---|
| WordPress | 6.8 minimum, installation **monosite**. |
| PHP | 8.2 minimum, Fileinfo ; ZIP et DOM/XML pour les conteneurs concernés. |
| Sodium natif | Nécessaire au stockage géré chiffré et aux sauvegardes portables. |
| Base de données | Cibles MySQL 8 / MariaDB 10.11 ; tables FileWarden en InnoDB, table options transactionnelle pour les réglages. Les tables requises pour une restauration sont contrôlées séparément. |
| Hébergement | HTTPS, stockage et répertoires temporaires privés, vérification réelle des URL directes, alias et caches. |
| Elementor | Facultatif pour le code court ; Elementor Pro doit être disponible sur la page pour une popup de connexion. |

Imagick n’est pas nécessaire. Les exigences complètes et les causes de blocage sont dans le [guide d’installation](docs/setup.md).

## Installation en quelques étapes

1. Préparer un site de préproduction et une sauvegarde indépendante de sa base, de son stockage et de sa configuration.
2. Télécharger **le ZIP installable joint à la release** depuis [GitHub Releases](https://github.com/MikaPST/filewarden/releases/tag/v1.0.0-rc.3). Les archives automatiques *Source code* ne remplacent pas ce paquet préparé.
3. Dans WordPress : **Extensions → Ajouter → Téléverser une extension**, puis activer FileWarden.
4. Ouvrir **Réglages → Diagnostic** et vérifier les prérequis ainsi que le stockage.
5. Créer un dossier, importer un document synthétique et tester l’accès avec un compte autorisé puis un visiteur ou un compte non autorisé.
6. Dans **Publication**, choisir le dossier et copier le code court dans le bloc **Code court** de WordPress ou le widget **Code court** d’Elementor.

Pour une mise à jour, utiliser le ZIP de remplacement sans désinstaller l’extension. Le code et les documents persistants sont séparés. Une ancienne version du code n’est pas une stratégie complète de retour arrière : conserver une sauvegarde cohérente, clés comprises.

[Installer](docs/setup.md) · [Mettre à jour](docs/deployment.md) · [Sauvegarder et restaurer](docs/backup.md).

## Formats et limites

Le mode strict accepte PDF, JPEG/JPG, PNG, TXT, CSV, ZIP inspectés et documents Office pris en charge : DOCX, XLSX, PPTX, ODT, ODS et ODP. Les aperçus intégrés concernent PDF, JPEG et PNG ; les autres formats restent des pièces jointes protégées.

| Réglage | Valeur par défaut |
|---|---|
| Taille d’un import | 50 Mo, configurable et bornée par PHP/hébergement. |
| Conservation en corbeille | 30 jours, configurable. |
| Conservation du journal | 365 jours, configurable. |
| Collecte d’adresses IP | Désactivée ; expiration par défaut à 30 jours si activée. |
| Description d’un document | 400 caractères Unicode au maximum. |

L’exception avancée « tous formats » est désactivée par défaut et nécessite une confirmation auditée. Un contenu refusé par le validateur strict devient une pièce jointe opaque sans aperçu actif ; les contrôles de taille, provenance, droits et stockage restent obligatoires. Les logos gardent leurs restrictions PNG/JPEG.

Les sauvegardes ont leurs propres bornes : 10 000 lignes par table, manifeste de 4 Mio, 256 Mio par document et tâches d’une heure. Une restauration de bibliothèque exige une destination vide, corbeille comprise ; une configuration seule peut être restaurée séparément. [Choix des composants et reprise](docs/backup.md).

## Tests et suivi de qualité

La [CI du dépôt](https://github.com/MikaPST/filewarden/actions/workflows/ci.yml) définit les contrôles PHP 8.2/8.3/8.4, WordPress minimum/courant, MySQL, installations et mises à jour, tests PHP/JS, catalogues, Plugin Check, parcours navigateur et restaurations. Consulter la révision et le résultat de chaque exécution ; une matrice définie n’est pas une matrice déjà réussie.

La préparation locale RC2 a passé **153 tests PHP / 631 assertions**, **8 tests JavaScript**, **97 vérifications HTTP de sécurité** et **13 scénarios de panne/intégrité** sur WordPress 6.8 et 7.1.5 pour ces derniers. Un export chiffré a été restauré sur une seconde installation, avec vérification des descriptions et des octets. Plugin Check CLI n’a remonté aucune erreur ni aucun avertissement.

Le [compte rendu de validation RC2](docs/security-review-rc2.md) détaille le périmètre, les environnements, le correctif et les limites. Il décrit des tests réalisés pendant le développement ; il ne remplace pas un pentest indépendant ou la recette de l’hébergement réel. Le contrôle Performance de l’interface web PCP interrompu sur la préproduction reste indéterminé, distinct des résultats CLI.

## Documentation du projet

| Besoin | Ressource |
|---|---|
| Commencer et retrouver un guide | [Index documentaire](docs/README.md) |
| Comprendre les droits | [Permissions et accès effectif](docs/permissions.md) |
| Déployer et récupérer les données | [Déploiement](docs/deployment.md) · [Sauvegarde et migration](docs/backup.md) |
| Comprendre le fonctionnement | [Architecture](docs/architecture.md) · [Périmètre](docs/specifications/requirements.md) |
| Contribuer et reproduire les contrôles | [Contributions](CONTRIBUTING.md) · [Guide de tests](docs/testing.md) |
| Préparer la stable | [Liste de validation](docs/checklist-stable.md) · [Feuille de route](docs/roadmap.md) |
| Consulter les résultats RC2 | [Compte rendu de tests](docs/security-review-rc2.md) · [Notes de release](docs/releases/v1.0.0-rc.2.md) |

Les notes et preuves de versions précédentes sont conservées dans le dépôt. Les guides remplacés sont archivés ; les fonctions prévues ne sont pas présentées comme déjà disponibles.

## Feuille de route

La priorité de cette RC est de stabiliser et vérifier le périmètre livré. Restent pour des lots futurs : versions des documents et historique individuel, widgets/blocs natifs, import public délégué, catégories/étiquettes, téléchargements ZIP multiples, stockage S3/MinIO et multisite. Aucune date de livraison n’est engagée. [Feuille de route détaillée](docs/roadmap.md).

## Contribuer, obtenir de l’aide et signaler une faille

- **Bug ou suggestion** : ouvrir une [GitHub Issue](https://github.com/MikaPST/filewarden/issues) avec la version, un exemple synthétique et des étapes reproductibles.
- **Vulnérabilité** : utiliser le [signalement privé GitHub](https://github.com/MikaPST/filewarden/security/advisories/new). Ne pas publier de document sensible, mot de passe, clé ou détail d’exploitation dans une issue publique. Voir [SECURITY.md](SECURITY.md).
- **Contribution** : lire [CONTRIBUTING.md](CONTRIBUTING.md), discuter les évolutions et joindre les validations pertinentes à la pull request.

Créé et maintenu par **[Michaël PASTOR](https://michael-pastor.fr)**. Site du projet : **[filewarden.org](https://filewarden.org)**. Code sous [GPL-2.0-or-later](LICENSE) ; les notices des dépendances et assets tiers sont conservées dans leurs répertoires.

## Gouvernance et soutien

Michaël PASTOR maintient FileWarden. Toutes les fonctionnalités, y compris celles de sécurité, restent gratuites en auto-hébergement. Les dons sont facultatifs. Des services professionnels sont envisagés.

[Gouvernance](docs/GOVERNANCE.md) · [Licences et crédits](docs/LICENSING.md) · [Identité du projet](docs/TRADEMARKS.md) · [GitHub Sponsors](https://github.com/sponsors/MikaPST) · [Ko-fi](https://ko-fi.com/filewarden)
