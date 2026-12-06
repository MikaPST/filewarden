# Droits et accès effectif

Un document ordinaire est accessible seulement si la règle du fichier et toutes les règles applicables de ses dossiers/ancêtres sont satisfaites. Une règle Public n’annule pas une restriction ailleurs dans cette chaîne. Un ancêtre manquant ou un cycle provoque un refus.

## Règles documentaires

| Règle | Signification |
|---|---|
| Public | N’ajoute pas de restriction à ce niveau |
| Utilisateurs connectés | Exige une session authentifiée |
| Rôles autorisés | Exige un utilisateur connecté possédant l’un des rôles choisis |
| Hériter du dossier | Pour le fichier, n’ajoute pas de règle propre ; le dossier continue de gouverner l’accès |

Les administrateurs reçoivent par défaut une capacité explicite de lecture globale. Elle ne donne pas automatiquement les capacités de modifier les documents, gérer les droits ou les réglages. Documents à classer reste une collection de gestion non publiable, même si une règle de fichier est Public. La corbeille et les objets en purge ne sont pas des contenus actifs accessibles.

## Restrictions conservées et pastille d’information

Une récupération depuis un dossier supprimé ou un déplacement peut conserver des restrictions antérieures. La pastille ambrée identifie cette situation pour le fichier concerné. Un déplacement seul les conserve. Enregistrer explicitement les droits du fichier remplace aussi ces anciennes restrictions dans une transaction auditée ; la pastille disparaît après succès. Les règles du dossier actuel et de ses ancêtres continuent de s’appliquer.

La fiche et « Comprendre l’accès » expliquent la même chaîne que les contrôles serveur. Ce n’est pas un second calcul indépendant de permissions côté navigateur.

## Capacités de gestion

| Capacité | Usage |
|---|---|
| `filewarden_read_all_files` | Exception explicite de lecture globale |
| `filewarden_upload_files` | Import, avec lecture de la destination et droits supplémentaires selon la règle choisie |
| `filewarden_edit_files` | Renommage, description et modifications autorisées |
| `filewarden_delete_files` | Corbeille et gestion des suppressions selon les vérifications de l’opération |
| `filewarden_manage_permissions` | Gestion des règles et opérations de dossiers prévues |
| `filewarden_manage_settings` | Accès de gestion/configuration, indépendamment du contenu |
| `filewarden_view_audit` | Consultation autorisée du journal |
| `filewarden_manage_audit` | Revue et purge du journal |
| `filewarden_export_library` | Sauvegarde chiffrée |
| `filewarden_restore_library` | Analyse/activation d’une restauration |

Les capacités nécessaires sont contrôlées par chaque service, avec la lecture des ressources et les nonces requis. Un nonce protège contre la falsification de requête ; il ne remplace pas une autorisation. Aucun compte/rôle WordPress n’est créé lors d’une restauration.

Les confirmations de sélection sont liées à leur périmètre et revérifiées avant activation. Une modification de droits peut invalider une revue. Les recherches, compteurs, noms de doublons et exports ne doivent pas révéler des ressources non consultables. Les événements importés ne deviennent pas l’identité d’un utilisateur du site de destination ayant le même numéro.

La délégation de téléversement sur l’interface publique et une interface d’attribution des rôles WordPress ne sont pas livrées dans ce périmètre. [Sécurité](security.md) · [Sauvegarde](backup.md).

## Délégations RC3

Dans Réglages → Rôles et accès, les administrateurs attribuent des autorisations supplémentaires à un rôle ou à un compte. Le dépôt dans Documents à classer fonctionne seul. Les autres actions nécessitent l’ouverture de la bibliothèque. Un déplacement délégué sans gestion des permissions conserve les restrictions de départ. Le retrait d’une délégation personnelle laisse les autorisations du rôle applicables. Les capacités WordPress préexistantes restent prises en compte.

Send permet aux membres WordPress de partager leurs fichiers personnels et du texte. Les rôles déjà configurés gardent leurs choix. Une dérogation individuelle permet de désactiver le Send hérité. Le retrait d’une dérogation rétablit les droits du rôle.

Le droit supplémentaire de partager un document de la bibliothèque est désactivé par défaut pour les membres délégués. Il exige le droit Send et la lecture effective du document. Les nouveaux liens permettent le téléchargement externe, sous réserve du mot de passe, de l’échéance et du plafond d’accès. FileWarden revérifie les droits du créateur à l’ouverture. Les anciens liens internes conservent leur règle de lecture côté destinataire.

## Receive
Le droit Receive peut être délégué seul. Le gestionnaire accède aux dépôts dont il est propriétaire. Un administrateur gère tous les dépôts, y compris les anciens sans propriétaire. Le retrait du droit désactive les liens de dépôt de ce compte. Le transfert requiert le droit d’ajouter des fichiers dans la destination, avec contrôle des droits du dossier.

Receive reste réservé par défaut aux administrateurs et conserve les délégations existantes. Les notifications utilisent l’adresse du créateur, sauf remplacement explicite au niveau du dépôt.

## Assistant de configuration

Seul l’administrateur WordPress disposant du droit de gérer les réglages FileWarden peut parcourir le serveur, créer un dossier, appliquer la configuration du site ou convertir le stockage. Les droits individuels restent gérés dans « Rôles et accès ».
