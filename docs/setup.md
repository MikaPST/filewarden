# Installation et premier démarrage

Ce guide présente l’installation de FileWarden, la configuration du stockage et la publication d’un premier dossier.

## Prérequis

| Élément | Condition |
|---|---|
| WordPress | Installation monosite, version 6.8 ou supérieure |
| PHP | Version 8.2 ou supérieure |
| Base | Cibles MySQL 8.0+ ou MariaDB 10.11+, avec InnoDB et verrous nommés. SQLite non pris en charge |
| Modules | `fileinfo` pour les formats ; Sodium natif pour stockage géré/sauvegardes ; ZIP/XML pour les formats qui les utilisent |
| Serveur | HTTPS, répertoires privés inscriptibles, espace temporaire suffisant, URL de contenu joignable par le site |

L’extension Imagick n’est pas nécessaire aux aperçus PDF. La présence d’une API de compatibilité Sodium WordPress ne prouve pas que le module natif est actif. Les limites mémoire, disque, durée d’exécution et envoi PHP dépendent de l’hébergement ; le Diagnostic ne les transforme pas en capacités garanties.

## Installer le paquet

1. Télécharger le ZIP installable `filewarden-<version>.zip` dans les fichiers de la [dernière version stable](https://github.com/MikaPST/filewarden/releases/latest). Comparer son empreinte SHA-256 à celle fournie avec le ZIP.
2. Dans **Extensions → Ajouter une extension → Téléverser une extension**, choisir le ZIP, puis installer et activer FileWarden.
3. Sur la page **Extensions**, sélectionner **Configurer FileWarden** ou **Plus tard**. Ce choix ferme l’invitation du site. L’assistant reste disponible dans **FileWarden → Réglages → Stockage et sécurité**.

Dans **Réglages → Général**, FileWarden suit par défaut la langue du site. Le paquet français installé par WordPress est prioritaire. Le ZIP autonome inclut une traduction de secours. Sans catalogue français, l’interface utilise l’anglais et conserve votre préférence. Vérifiez les traductions dans **Tableau de bord → Mises à jour**.

Si WordPress affiche FileWarden comme actif mais que la page **Extensions** signale une mise en pause, les fonctions documentaires restent indisponibles. Sur SQLite, FileWarden ne crée aucune table et ne tente aucune conversion. Utiliser un site MySQL ou MariaDB compatible. Si le module PHP Fileinfo manque, le faire activer. Après correction, désactiver puis réactiver FileWarden. Une erreur de création de tables nécessite aussi de vérifier les droits SQL, InnoDB et les verrous nommés. Les tables WordPress en MyISAM peuvent être examinées après l’installation.

Pour mettre à jour une installation existante, sauvegarder ensemble la base WordPress, le stockage FileWarden et la configuration du site. Téléverser ensuite le ZIP de la nouvelle version et confirmer le remplacement de l’extension. [Guide de mise à jour et de déploiement](deployment.md)

## Utiliser l’assistant de première configuration

Après avoir choisi **FileWarden WordPress**, l’assistant vérifie les prérequis de la base de données. Si la table des options utilise MyISAM et que votre compte peut effectuer la conversion, cliquez sur **Préparer la conversion vers InnoDB**. Le panneau prépare la conversion de la seule table `options` et affiche les contrôles à effectuer avant de confirmer l’opération. L’assistant vérifie la base à nouveau après la conversion. Si votre hébergeur intervient, utilisez **Vérifier à nouveau** à son retour.

Le **Diagnostic → Base de données** présente les tables nécessaires à la restauration une par une. Pour une table MyISAM éligible, utilisez **Préparer la conversion vers InnoDB**, vérifiez les prérequis, puis confirmez la sauvegarde indépendante et l’arrêt des écritures pendant la maintenance. Si l’espace SQL est inconnu, faites-le confirmer par votre hébergeur. Le Diagnostic se relance après la conversion. Au-delà de 200 000 lignes ou 64 Mio, seule la table postmeta peut bénéficier de la [conversion avancée](backup.md) si les prérequis sont réunis. Pour les autres tables ou au-delà des limites avancées, solliciter votre hébergeur. Les autres tables éligibles peuvent être traitées séparément. La restauration FileWarden reste bloquée tant que `options`, `posts` et `postmeta` ne sont pas toutes en InnoDB.

Si **Vérifier les prérequis de conversion** affiche un blocage, transmettez le motif et la référence `FWDB_…` à votre hébergeur. Ce contrôle ne lance aucune conversion. Si le serveur ne permet pas de mesurer l’espace libre de la base, faites confirmer l’espace disponible avant de lancer l’opération.

Si une erreur apparaît après **Appliquer la configuration**, le récapitulatif indique la rubrique concernée lorsqu’elle a pu être identifiée. Son bouton **Modifier** ramène au réglage à vérifier, avec les autres choix conservés.

1. Ouvrir l’assistant avec un compte administrateur disposant du droit de gérer les réglages FileWarden.
2. Choisir le stockage géré ou un dossier privé hors de la racine Web. Les deux modes chiffrent les nouveaux fichiers par défaut. Les conditions propres à chaque mode sont décrites ci-dessous.
3. Sélectionner les usages du site, puis vérifier les droits et les notifications. Relire le récapitulatif et appliquer la configuration.
4. Ouvrir **FileWarden → Réglages → Diagnostic** et résoudre les contrôles bloquants avant d’importer des documents confidentiels.

L’assistant peut être relancé depuis **FileWarden → Réglages → Stockage et sécurité**.

## Stockage géré, mode standard

FileWarden utilise le dossier de téléversement configuré par WordPress. Le sous-dossier `filewarden/private` contient les objets chiffrés et `filewarden/private/backups` les archives de travail et les points de reprise. Le dossier ne dépend pas du mois de téléversement. La clé de chiffrement est séparée des documents dans la base WordPress. Le stockage n’est pas une sous-arborescence portant les noms des dossiers de la bibliothèque.

Le site doit réussir deux vérifications HTTPS : un témoin public lisible et un témoin du stockage refusé. Une règle `.htaccess` seule ne suffit pas. Sur Nginx ou en présence d’alias, de CDN ou de domaines alternatifs, vérifier aussi la configuration réelle avec l’hébergeur. En cas d’incertitude, FileWarden bloque les opérations concernées.

Protéger ensemble la base et le stockage chiffré dans les sauvegardes du site. Ne pas supprimer ou remplacer la clé si des documents existent. Une archive portable FileWarden constitue un mécanisme distinct ; voir [Sauvegarde](backup.md).

### Mise à jour d’un stockage existant

1. Avant la mise à jour, terminez les sauvegardes et restaurations en cours. Sauvegardez ensemble la base, les fichiers et la configuration. Vérifiez la restauration sur une copie de test. Conservez une copie indépendante hors du serveur.
2. Prévoyez assez d’espace pour la seconde copie et suspendez les écritures, y compris les tâches planifiées. Maintenez la protection de l’ancien répertoire `filewarden-storage` à la racine du contenu WordPress.
3. Dans **FileWarden → Réglages → Stockage et sécurité**, confirmez ces précautions et cliquez sur **Copier et vérifier les fichiers**. Les opérations sur les fichiers gérés restent suspendues jusqu’à la fin. Si la connexion est interrompue, rechargez la page, vérifiez l’avancement et relancez la copie.
4. Si la vérification échoue, gardez la maintenance et les originaux. Vérifiez l’URL HTTPS des téléversements, la règle de refus du sous-dossier privé, l’espace, les droits et la correspondance entre base et fichiers. Ne remplacez jamais la clé et ne fusionnez pas manuellement les répertoires.
5. Après la confirmation, rechargez les réglages, lancez le Diagnostic et testez l’ouverture, les droits, la corbeille, les partages et les sauvegardes. Incluez les fichiers cachés dans votre prochaine sauvegarde complète, notamment le marqueur d’identité du dossier. Conservez les originaux protégés jusqu’à validation, puis appliquez votre politique de conservation aux anciennes copies.

Le changement ne supprime aucun original. Après la reprise des écritures, l’ancien dossier ne contient plus l’état courant. Pour revenir en arrière, restaurez une copie cohérente du code, de la base et des fichiers, en tenant compte des nouvelles écritures.

## Mode avancé hors racine Web

Les documents personnalisés restent dans leur dossier. Les fichiers de travail des sauvegardes et le test d’écriture du Diagnostic utilisent le dossier protégé des téléversements WordPress. Ces fonctions nécessitent donc aussi une URL HTTPS vérifiable. Si des archives temporaires subsistent dans l’ancien dossier, utilisez la même commande de migration pour ces seuls fichiers.

Une installation qui définit déjà `FILEWARDEN_STORAGE_DIR` conserve son mode. Exemple de configuration serveur : un stockage dans `/home/compte/filewarden-private`, hors de toutes les racines Web, avec propriétaire adapté au processus PHP et permissions restrictives (répertoire 0700, fichiers 0600, ou ACL équivalentes).

`FILEWARDEN_STORAGE_VERIFIED` relève de l’administration serveur et doit correspondre à une isolation vérifiée sur l’hébergement. Le dossier privé personnalisé est chiffré par défaut avec Sodium. Si le stockage contient encore des fichiers en clair, ils restent lisibles et peuvent être convertis depuis **Examiner le stockage**. Seule une double confirmation de l’administrateur autorise les nouvelles écritures en clair dans ce dossier. Sur une bibliothèque existante, préparer et valider la migration avant de modifier ces constantes.

## Premier dossier et publication

1. Dans Bibliothèque, créer le premier dossier et choisir ses droits. Documents à classer est une collection de gestion non publiable.
2. Importer un document depuis l’ordinateur ou la médiathèque ; dans ce second cas, FileWarden crée une copie protégée et l’original peut rester public dans WordPress.
3. Tester la fiche, l’aperçu et le téléchargement avec un compte autorisé, puis leur refus avec un compte non autorisé et un visiteur.
4. Dans Publication, choisir le dossier, la présentation et l’apparence ; copier le code généré dans un bloc Code court WordPress ou un widget Code court Elementor.
5. Exclure les réponses protégées et les routes dynamiques FileWarden du cache public/CDN. Vérifier que les publications et leur cadre restent sur l’origine attendue.

La connexion utilise WordPress, une URL HTTP(S) explicite ou une popup Elementor identifiée. Elementor Pro doit être disponible sur la page pour la popup ; le lien WordPress reste le repli. [Permissions](permissions.md) · [Mises à jour](deployment.md).
