# Installation et premier démarrage

Guide courant pour **1.0.0-rc.2 en préparation**. Commencer sur une préproduction distincte ; le passage en stable est conditionné à la [recette](checklist-stable.md).

## Prérequis

| Élément | Condition |
|---|---|
| WordPress | Monosite, version minimale 6.8 ; branche 7.1 testée dans la Bêta |
| PHP | Minimum 8.2 ; matrice Bêta 8.2/8.3/8.4, couverture RC à confirmer |
| Base | Cibles MySQL 8.0+ ou MariaDB 10.11+, tables nécessaires transactionnelles |
| Modules | `fileinfo` pour les formats ; Sodium natif pour stockage géré/sauvegardes ; ZIP/XML pour les formats qui les utilisent |
| Serveur | HTTPS, répertoires privés inscriptibles, espace temporaire suffisant, URL de contenu joignable par le site |

L’extension Imagick n’est pas nécessaire aux aperçus PDF. La présence d’une API de compatibilité Sodium WordPress ne prouve pas que le module natif est actif. Les limites mémoire, disque, durée d’exécution et envoi PHP dépendent de l’hébergement ; le Diagnostic ne les transforme pas en capacités garanties.

## Installer le paquet

Télécharger le ZIP installable dans les pièces jointes d’une release autorisée et vérifier son empreinte SHA-256 si disponible. Dans WordPress : Extensions → Ajouter → Téléverser une extension → Activer. Les archives Source code GitHub sont des sources, pas le paquet de distribution. La RC préparée localement n’est pas une release publique tant que son tag/release n’a pas été autorisé et publié.

Ouvrir FileWarden → Réglages → Diagnostic. Corriger les contrôles bloquants avant de poursuivre. Un résultat inconnu ne vaut pas un contrôle réussi.

## Stockage géré, mode standard

Sans configuration avancée, FileWarden prépare `wp-content/filewarden-storage`. La clé de chiffrement est séparée des documents dans la base WordPress. Le stockage n’est pas une sous-arborescence portant les noms des dossiers de la bibliothèque.

Le site doit réussir deux vérifications HTTPS : un témoin public lisible et un témoin du stockage refusé. Une règle `.htaccess` seule ne suffit pas. Sur Nginx ou en présence d’alias, de CDN ou de domaines alternatifs, vérifier aussi la configuration réelle avec l’hébergeur. En cas d’incertitude, FileWarden bloque les opérations concernées.

Protéger ensemble la base et le stockage chiffré dans les sauvegardes du site. Ne pas supprimer ou remplacer la clé si des documents existent. Une archive portable FileWarden constitue un mécanisme distinct ; voir [Sauvegarde](backup.md).

## Mode avancé hors racine Web

Une installation qui définit déjà `FILEWARDEN_STORAGE_DIR` conserve son mode. Exemple de configuration serveur : un stockage dans `/home/compte/filewarden-private`, hors de toutes les racines Web, avec propriétaire adapté au processus PHP et permissions restrictives (répertoire 0700, fichiers 0600, ou ACL équivalentes).

`FILEWARDEN_STORAGE_VERIFIED` relève de l’administration serveur et ne remplace pas une vérification réelle. Ne pas activer un simple contournement pour faire disparaître un blocage. Le dossier privé personnalisé est chiffré par défaut avec Sodium. Les fichiers RC4 en clair restent lisibles et peuvent être convertis depuis « Examiner le stockage ». Seule une double confirmation de l’administrateur autorise les nouvelles écritures en clair dans ce dossier. Ne pas changer ces constantes sur une bibliothèque existante sans migration conçue et validée.

## Premier dossier et publication

1. Dans Bibliothèque, créer le premier dossier et choisir ses droits. Documents à classer est une collection de gestion non publiable.
2. Importer un document depuis l’ordinateur ou la médiathèque ; dans ce second cas, FileWarden crée une copie protégée et l’original peut rester public dans WordPress.
3. Tester la fiche, l’aperçu et le téléchargement avec un compte autorisé, puis leur refus avec un compte non autorisé et un visiteur.
4. Dans Publication, choisir le dossier, la présentation et l’apparence ; copier le code généré dans un bloc Code court WordPress ou un widget Code court Elementor.
5. Exclure les réponses protégées et les routes dynamiques FileWarden du cache public/CDN. Vérifier que les publications et leur cadre restent sur l’origine attendue.

La connexion utilise WordPress, une URL HTTP(S) explicite ou une popup Elementor identifiée. Elementor Pro doit être disponible sur la page pour la popup ; le lien WordPress reste le repli. [Permissions](permissions.md) · [Mises à jour](deployment.md).
