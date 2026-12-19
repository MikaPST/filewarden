# Sauvegarde et migration

Les archives temporaires et les points de reprise chiffrés sont stockés sous `filewarden/private/backups` dans les téléversements WordPress, y compris avec un dossier documentaire personnalisé. Le contrôle HTTPS du stockage géré doit réussir. Pour une mise à jour, consultez la [procédure de migration](setup.md#mise-à-jour-dun-stockage-existant). Les anciennes copies conservées hors de l’espace actif ne sont pas concernées par le nettoyage automatique.


Guide courant pour la préparation 1.0.0-rc.2, basé sur le protocole validé de la Bêta. Les résultats RC restent à distinguer des preuves historiques. Aucun compte, mot de passe WordPress, clé de stockage source, chemin physique, état de vérification ou jeton de session n’est importé. Les versions de fichiers et leurs historiques restent hors périmètre.

## Utilisation

Dans **Réglages → Sauvegarde et migration → Sauvegarder**, choisissez **Sauvegarde complète** ou **Sauvegarde personnalisée**. Saisissez et confirmez un **mot de passe de sauvegarde d’au moins 16 caractères**, ou générez un mot de passe fort. Conservez-le séparément avant de confirmer. Le téléchargement `.fwbackup` apparaît seulement après préparation et authentification serveur. Sans ce mot de passe, FileWarden ne peut pas récupérer la sauvegarde.

Sur la destination, installez le plugin et vérifiez son stockage. Dans **Restaurer**, envoyez le paquet, fournissez son mot de passe puis attendez son analyse complète. Une restauration contenant bibliothèque, arborescence, corbeille ou historique demande une bibliothèque vide, y compris les documents à classer. Un paquet contenant uniquement des réglages et/ou une apparence peut être restauré sur une bibliothèque non vide : vérifier et confirmer les paramètres remplacés ; ses documents, dossiers et droits restent conservés.

Après authentification, choisissez les composants disponibles à reprendre. Les rôles ne sont demandés que si vous reprenez les droits source. Les références utilisées uniquement par un historique ignoré ne sont pas exigées. Par défaut, les éléments sont attribués au compte restaurateur ; l’attribution par créateur source reste disponible si incluse. Aucun compte ou privilège WordPress n’est créé. Les UUID et les octets des documents restaurés restent préservés.

Le logo reste un PNG/JPEG public validé ; sa restauration demande aussi la capacité média WordPress. Les événements importés distinguent leurs acteurs du site source ; un ancien ID ne devient jamais l’identité d’un compte actuel. Les références d’audit aux ressources connues sont liées à leur UUID afin de conserver les contrôles d’accès actuels après migration.

Si les réglages fonctionnels sont repris, la collecte IP, l’exception tous formats et la connexion personnalisée sont réinitialisées par sécurité ; revérifiez-les volontairement. La langue, la durée des notifications et les limites/conservations sont alors reprises. Si les réglages ou l’apparence sont exclus ou ignorés à la restauration, ceux de la destination sont conservés. Le stockage géré par défaut rechiffre avec la clé propre à la destination ; une configuration explicite hors racine web conserve le format de ce backend existant. Les UUID et codes courts restent utilisables ; les anciennes URL absolues d’un autre domaine nécessitent une redirection gérée par le propriétaire du site.

## Choix du contenu et restauration privée

**Sauvegarde complète**, sélectionnée par défaut, inclut tous les composants et masque les cases. **Sauvegarde personnalisée** propose huit composants regroupés : documents, arborescence, corbeille ; droits et références des créateurs ; réglages et apparence ; journal d’audit. Un résumé présente la sélection. Les documents actifs et la corbeille sont sélectionnables séparément ; l’inclusion de l’un ou de l’autre inclut leurs dossiers. L’arborescence peut aussi être exportée seule. Les choix non pertinents de droits et créateurs sont masqués. Au moins un composant de données est requis.

Pour répliquer uniquement les paramètres, décocher documents, corbeille, arborescence et journal, et conserver les réglages et/ou l’apparence. Les confirmations de restauration précisent que ces paramètres seront remplacés sur la destination.

Les composants exclus sont retirés du manifeste et du flux de fichiers avant chiffrement. Exclure la corbeille retire aussi ses fichiers ; exclure le logo retire ses octets ; exclure les créateurs retire leurs références d’attribution ; le journal conservé garde ses acteurs historiques source et ses IP non expirées, même si les créateurs des documents ne sont pas repris. Les données du journal sont donc une option distincte, explicitement décrite.

Si les droits source ne sont pas inclus, ou si vous choisissez de les ignorer lors de la restauration d’un paquet complet, **tous les dossiers et documents reçoivent une règle privée réservée au rôle administrateur**, sans anciennes règles héritées supplémentaires. Les privilèges explicites de lecture globale existants restent applicables. Les visiteurs et utilisateurs ordinaires ne voient pas ces contenus. Configurez ensuite volontairement les accès ; aucun rôle manquant n’est silencieusement transformé en accès public.

La restauration peut ignorer les droits, réglages, apparence ou historique disponibles dans le paquet. Elle ne peut pas activer un composant absent. Les correspondances de créateurs n’apparaissent qu’en attribution individuelle ; les rôles ne sont demandés que pour les droits réellement conservés. Un paquet complet existant demeure lisible et peut aussi être restauré en mode privé. La bibliothèque de destination doit être vide pour les paquets contenant des données de bibliothèque ou un historique ; les paquets de configuration seule préservent la bibliothèque existante.

Le manifeste logique **version 3** porte les huit indicateurs authentifiés avec les données. Les anciens manifestes version 1 complets et version 2 à six composants restent lisibles. Le conteneur chiffré demeure `FWBACK01`. Un nouveau paquet v3 demande ce candidat ou une version ultérieure compatible. Le schéma SQL 8 ajoute la date d’arrivée dans un dossier, nullable pour les anciens documents ; les anciennes sauvegardes n’inventent pas cette date à l’import.

## Compatibilité et diagnostic du candidat corrigé

Les archives de schémas 6, 7 et 8 sont acceptées. Le schéma 7 fournit les champs réseau du journal et le schéma 8 la date d’arrivée ; la mise à jour diffère la migration lorsqu'une tâche de sauvegarde/restauration ou de réparation précédente est encore verrouillée, afin de préserver sa reprise. La collecte IP est désactivée sur la destination ; sa durée est reprise, avec 30 jours pour les anciennes archives. Les IP expirées ne sont pas réaffichées.

L’extension PHP **native Sodium** est nécessaire ; les fonctions de compatibilité fournies par WordPress ne prouvent pas sa présence. Le Diagnostic distingue un module absent, une API native incomplète et un test effectif en échec, et conseille l’activation dans les réglages PHP de l’hébergement ou le recours à l’hébergeur.  mbstring n'est pas nécessaire pour valider le mot de passe. Les erreurs affichent désormais une référence fixe et une action adaptée. Un espace impossible à mesurer reste un blocage, distinct d'un espace mesuré insuffisant. Aucun contrôle d'intégrité, d'autorisation ou d'isolation du stockage n'est désactivé.

En cas d'échec dès la création, lancer **Réglages → Diagnostic** et consulter les contrôles bloquants ou non vérifiés. Le rapport téléchargeable exclut clés, mots de passe, chemins physiques, noms de documents, IP et identités. Il ne modifie pas les documents et ne répare pas les tables. Les 128 Mo d'envoi de l'hébergement concernent une restauration ; ce plafond ne suffit pas à expliquer l'échec d'un export. Le propriétaire a confirmé une sauvegarde réussie après activation de Sodium et conversion manuelle des tables WordPress ; cela ne constitue pas une validation complète de PHP 8.5/LiteSpeed.

## Autorisations et limites

Les capacités `filewarden_export_library` et `filewarden_restore_library` sont distinctes, attribuées aux administrateurs lors de l’installation/mise à niveau. La simple lecture globale, les paramètres ou la consultation du journal ne suffisent pas. Chaque opération, état, confirmation et téléchargement vérifie le propriétaire, la capacité et un nonce.

Limites initiales : 10 000 lignes par table FileWarden, manifeste de 4 Mio, fichier de 256 Mio, tâche d’une heure et taille d’envoi limitée par PHP sur la destination. Ces plafonds sont vérifiés ; ils ne constituent pas un benchmark des grands volumes. Un fichier est traité par requête avec des buffers binaires de 64 Kio. Une sauvegarde contenant des données incohérentes ou une purge inachevée est refusée plutôt que partiellement exportée.

L’espace disque disponible est vérifié, puis les erreurs réelles d’écriture sont contrôlées. Les tables FileWarden doivent être transactionnelles. La restauration vérifie aussi `options`, `posts` et `postmeta` de WordPress pour protéger l’activation des réglages et du logo. Aucune conversion de table WordPress n’est automatique. Dans **Réglages → Diagnostic → Base de données**, vérifiez les prérequis puis confirmez la conversion de chaque table admissible. L’outil traite uniquement la table sélectionnée parmi `options`, `posts` et `postmeta`. Avant chaque opération, conservez une sauvegarde indépendante complète et arrêtez les écritures, tâches WordPress et écritures externes. Il contrôle leur contenu, colonnes, index, collation et prochain identifiant ; une interruption conserve un point de reprise et suspend les écritures FileWarden. Une modification concurrente détectée empêche la reprise. Les écritures externes ne sont pas arrêtées automatiquement. Les DDL ne constituent pas une transaction globale annulable. L’assistant est borné à 200 000 lignes et 64 Mio par table ; au-delà, ou si les droits/espace SQL ne peuvent pas être établis, demander l’intervention de l’hébergeur. Une mesure locale de disque n’est retenue que pour une connexion SQL locale dont le nom d’hôte et le répertoire de données sont vérifiés ; sinon une confirmation de l’hébergeur est requise. Les permissions WordPress `manage_options` et FileWarden de gestion des réglages sont toutes deux nécessaires. Le Diagnostic relance ses contrôles après chaque conversion. Lorsque les capacités transactionnelles ne peuvent pas être vérifiées, la restauration est bloquée.

### Conversion avancée de postmeta

Lorsque `postmeta` dépasse 200 000 lignes ou 64 Mio, **Diagnostic → Base de données** précise les seuils dépassés. La conversion avancée accepte une table WordPress standard de 1 000 000 de lignes et 512 Mio au maximum. La table `options` doit déjà utiliser InnoDB.

1. Sélectionnez **Préparer la conversion avancée** et vérifiez les prérequis. Conservez une sauvegarde indépendante complète de la base et suspendez les écritures, y compris les tâches planifiées et les accès externes. Faites confirmer l’espace SQL nécessaire si FileWarden ne peut pas le mesurer.
2. Cochez les confirmations puis sélectionnez **Convertir postmeta en InnoDB**. Le navigateur envoie une requête authentifiée à WordPress. Le lancement direct ne nécessite ni tâche cron ni accès à la ligne de commande. Gardez cet onglet ouvert pour suivre le résultat.
3. En cas de coupure, relancez le Diagnostic avant toute autre action. La mise en file ne vaut pas confirmation de réussite. Maintenez la maintenance jusqu’à la vérification du contenu et du moteur. La restauration reste bloquée pendant l’opération et tant que les trois tables nécessaires ne sont pas validées.

**Secours WP-CLI.** Si le démarrage direct n’est pas confirmé sous 20 secondes, le Diagnostic propose `wp filewarden postmeta-worker` pour la demande en attente. L’autorisation expire trois minutes après sa création si la conversion n’a pas démarré. Une opération interrompue nécessite une nouvelle vérification et une nouvelle confirmation avant reprise.

Si l’hébergement interrompt les requêtes longues, définissez `FILEWARDEN_CLI_PHP` à `false` dans `wp-config.php` pour désactiver le lancement direct. Les anciens chemins vers un binaire PHP ne sont plus utilisés. Exécutez la commande WP-CLI depuis le dossier WordPress, relancez le Diagnostic dans les trois minutes, puis répétez la commande après confirmation. Si vous ne disposez pas de WP-CLI, utilisez **Copier les informations pour l’hébergeur**.


Les écritures FileWarden et les purges sont suspendues pendant la préparation ou la restauration. **Continuer / actualiser l’état** reprend au dernier fichier confirmé. Les changements d’onglet suspendent le lancement des requêtes suivantes ; ils ne simulent pas de progression. Une interruption d’activation est résolue par un marqueur transactionnel : activation confirmée, ou retour à la revue sans activation partielle. En cas d’incertitude de base, conserver le verrou et les fichiers privés plutôt que supprimer des données pouvant être actives.

**Annuler et nettoyer** supprime uniquement les objets temporaires enregistrés dans le point de reprise. Les fichiers d’une restauration déjà validée et son logo public restent conservés. Les tâches expirées sont nettoyées à la prochaine vérification ou par WP-Cron ; WP-Cron dépend du trafic et n’est pas un minuteur temps réel. Les fichiers et secrets de tâche restent privés et chiffrés entre les requêtes. Ne supprimez pas la clé de tâche stockée dans la base tant que des tâches existent.

## Format et sécurité

Format binaire versionné `FWBACK01` : sel aléatoire, paramètres Argon2id bornés, en-tête Sodium secretstream, trames de taille limitée et terminaison authentifiée obligatoire. XChaCha20-Poly1305 protège le contenu et l’ordre des trames. Les paramètres reçus ne peuvent pas augmenter le coût mémoire de dérivation. Le manifeste JSON et les fichiers sont chiffrés ; aucune requête SQL, extraction d’archive ou désérialisation PHP n’est exécutée.

L’export visite les fichiers directement en mémoire bornée avant chiffrement du paquet, sans copie temporaire en clair. L’analyse vérifie tout le paquet, son graphe, les tailles, les condensats et les types d’aperçu avant de proposer l’activation. Le stockage privé de destination prépare les objets avec des clés indépendantes. Les checkpoints sont authentifiés et chiffrés sous une clé propre au site. Le protocole coordonne fichiers privés, transaction SQL, marqueur d’activation et nettoyage ; une transaction SQL seule ne serait pas un rollback du système de fichiers.

## Recette locale et limites de preuve

Voir le [guide de validation](testing.md), la [liste stable](checklist-stable.md) et les résultats versionnés dans le dépôt source ; les preuves des précédents ZIP restent historiques. La migration entre deux WordPress locaux avec préfixes, domaines, clés et IDs différents est indispensable ; un export seul n’est pas une preuve de restauration. La vérification HTTPS du stockage sur l’hébergement réel reste distincte de la recette locale d’un moteur de chiffrement dans une fixture contrôlée.

## Descriptions (schéma 9)

Les descriptions de 400 caractères font partie des métadonnées des documents et de la corbeille lorsque ces composants sont inclus. Elles sont chiffrées dans le paquet et conservées lors de la restauration. Une ancienne archive sans description reste compatible ; le champ est alors vide. Les nouveaux exports indiquent le schéma 9 (manifeste 3 inchangé) et demandent un lecteur compatible. Une ancienne tâche de schéma 8 se termine avant la migration. Ni les comptes ni les identités WordPress ne sont créés par ce lot.
