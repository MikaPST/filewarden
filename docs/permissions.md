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
