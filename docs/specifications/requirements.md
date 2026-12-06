# Périmètre de la première stable

Le lot complémentaire validé pour la RC3 couvre Send, les délégations individuelles et par rôle, la modale des droits des dossiers et la connexion dans les vues vides. [Notes de la RC3](../releases/v1.0.0-rc.3.md).

Référence historique pour la préparation **1.0.0-rc.2**, gelée sur les fonctionnalités de la Bêta publiée. L’ancienne vision générale est archivée ; une fonctionnalité envisagée n’est pas présentée comme livrée. Le passage en stable exige encore la [liste de validation](../checklist-stable.md).

## Inclus

- WordPress monosite, logiciel gratuit/open source GPL-2.0-or-later, interfaces FR/EN.
- Dossiers imbriqués, imports ordinateur/médiathèque, renommage et description facultative de 400 caractères ; copies indépendantes, déplacements, sélection revue, corbeille/restauration et conservation configurable.
- Recherche autorisée par nom et description dans le dossier ou la bibliothèque, filtres et tris. Métadonnées privées, pas de recherche plein texte dans le contenu des documents.
- Détection de doublons par taille/SHA-256 serveur puis comparaison des octets consultables ; confirmation d’une copie à nom libre sans écrasement ni déduplication physique silencieuse.
- Intersection de toutes les règles applicables, capacité explicite de lecture globale administrateur, capacités de mutation séparées, nonces et autorisations serveur.
- Documents à classer non publiables, restrictions conservées après récupération/déplacement ; remplacement lors d’un enregistrement explicite des droits, pas lors d’un simple déplacement.
- Publication par code court, liste/grille, dossiers et fil d’Ariane, recherche de noms autorisés du dossier publié, lecteur PDF/JPEG/PNG local et téléchargements protégés.
- Apparence commune au site : palettes FileWarden, Neutre, Nature, Sombre, Terracotta, Personnalisé ; nom/logo PNG/JPEG publics, aperçus de présentation et contraste de texte.
- Connexion WordPress, URL HTTP(S) ou popup Elementor identifiée, avec repli WordPress. Utilisation dans les blocs/widgets Code court existants, sans widget natif spécifique.
- Réglages, Diagnostic, journal d’audit et exports, collecte IP optionnelle expirante, sauvegardes chiffrées complètes/personnalisées et import sur une autre installation.

## Défauts et limites à annoncer

Upload 50 Mo par défaut, borné par PHP et la configuration ; corbeille 30 jours ; audit 365 jours ; IP 30 jours lorsqu’activées, sans dépasser l’audit ; notifications 10 secondes. Les bornes configurables sont définies dans le serveur, pas garanties par l’hébergeur.

Sauvegarde : 10 000 lignes par table, manifeste 4 Mio, 256 Mio par document, tâche d’une heure et limite d’envoi PHP pour l’import. Ces limites ne prouvent pas des performances à ces volumes. La restauration de bibliothèque exige une destination vide, corbeille comprise ; configuration seule possible sur destination existante. Sans reprise des droits, le contenu est privé et réservé à l’administration. Aucun compte ni privilège WordPress source n’est créé.

Le dossier privé personnalisé est chiffré par défaut avec Sodium. Les fichiers RC4 en clair restent lisibles et peuvent être convertis depuis « Examiner le stockage ». Seule une double confirmation de l’administrateur autorise les nouvelles écritures en clair dans ce dossier. Les paquets portables sont chiffrés dans les deux modes. Les prérequis de protection de l’hébergement et de capacité restent à valider. Une médiathèque source ou un logo public ne devient pas privé par la copie FileWarden.

## Différé, non annoncé comme disponible

Versions des fichiers, historique individuel, Send/liens temporaires, catégories/étiquettes, recherche plein texte, widgets/blocs natifs, téléversement public délégué, importeur Shared Files dédié, statistiques avancées, explorateur supplémentaire, ZIP multiples, S3/MinIO et multisite. Les éventuels contrats futurs de conservation de versions ne sont pas des réglages actifs.

## Conservation et distribution

Liens logiques et octets conservés lors des mises à jour et déplacements selon les services ; copies avec nouvelles identités et clés. Aucun document supprimé automatiquement à la désactivation/désinstallation. Mise à jour du code et sauvegarde des données sont deux opérations distinctes. Le ZIP publié vient de la recette de la même révision et porte une empreinte vérifiée.

La publication GitHub de la RC2 est explicitement autorisée le 29 novembre 2026 ; une stable et une soumission WordPress.org demandent des accords distincts. Le canal privé de sécurité GitHub a été choisi et activé ; les conditions de stabilité ne sont pas assimilées à une certification absolue. [Sécurité](../security.md) · [Feuille de route](../roadmap.md).
