# Architecture courante

Référence de préparation 1.0.0-rc.2 ; la logique fonctionnelle reste celle de la Bêta publiée, avec le correctif approuvé des images SVG statiques et WDP intégrées aux conteneurs Office. Schéma SQL 9, manifeste de sauvegarde 3. Les migrations et formats historiques restent documentés dans les sources et preuves de version.

## Services et frontières

| Domaine | Services principaux | Responsabilité |
|---|---|---|
| Démarrage | Plugin, Installer | Hooks, capacités, migrations additives et reprise différée |
| Données | Repository, LibraryQuery, DocumentCollection | Accès aux tables et collections filtrées avant affichage/comptage |
| Droits | Policy, PermissionService | Intersection fichier/ancêtres, restrictions conservées et exception de lecture explicite |
| Documents | DocumentService, Lifecycle, LibraryActions, FolderLifecycle | Imports, copies indépendantes, déplacement, corbeille, actions revues |
| Stockage | StorageService, ManagedStorage, FileIO | Octets privés, chiffrement du mode géré, flux temporaires bornés et nettoyage |
| Métadonnées | DocumentDescription, ContentDuplicates | Texte privé validé, comparaison exacte des octets et confirmation de doublon |
| Publication | Publication, Publisher, Viewer, FrontendAppearance | Cadres autorisés, code court, thème partagé et lecteur local PDF.js |
| Audit | AuditService, AuditHistory, AuditEvents, AuditIp | Traces, filtres, exports/purge revus et réseau facultatif expirant |
| Migration | BackupManifest, BackupArchive, BackupJobs, BackupService, BackupRestore | Export authentifié, graphe validé, staging privé et activation coordonnée |
| Santé | Diagnostics, WordPressTables | Observations bornées ; réparation distincte volontaire des trois tables WordPress |
| Langues | Language et catalogues embarqués | Domaine FileWarden seulement, choix FR/EN indépendant |

## Invariants

Les identifiants permanents sont logiques. Un UUID n’est jamais une autorisation. Les contrôles sont refaits sur les surfaces de lecture et de mutation, pas uniquement lors de la création du lien. Les capacités d’écriture restent distinctes de la lecture globale.

Les mutations utilisent les verrous prévus, une revue de destination/sélection lorsque requise et une transaction auditée. Une opération ne devient pas réussie parce qu’un transfert réseau s’est terminé. Les droits conservés sont maintenus lors d’un déplacement ; leur remplacement relève d’un enregistrement explicite de la règle du fichier.

AuditHistory utilise des prédicats fixes et des valeurs préparées identiques pour lecture, revue et purge. Les codes CSV Action/Statut viennent du catalogue fixe ; les inconnus/casses et acteurs importés gardent leur distinction. Les dates vides passent par NULLIF pour MySQL strict. BackupManifest sélectionne des colonnes explicites compatibles avec le schéma et des périmètres actifs/corbeille paramétrés.

Le chiffrement des sauvegardes et les transactions SQL ne rendent pas les fichiers et la base atomiques par magie : le protocole utilise un staging, des checkpoints et un marqueur d’activation pour reprendre ou préserver l’état incertain. Le dossier personnalisé hors racine utilise le même format chiffré que le stockage géré. Le lecteur distingue les objets historiques en clair des objets chiffrés. La conversion conserve les identifiants, authentifie les octets et compare leur empreinte avant de retirer la copie en clair.

Le JS améliore les formulaires et interfaces existants ; le serveur reste autoritaire. Les routes REST utilisent `filewarden/v1` et les contenus passent par des routes protégées. Les fenêtres et cadres ne transmettent pas les documents à un service de visualisation externe.

## Maintenir cette référence

Ne pas transformer une préparation documentaire en refactorisation des droits, du stockage ou de la migration. Toute évolution fonctionnelle suit un lot approuvé et sa recette. [Périmètre](specifications/requirements.md) · [Permissions](permissions.md) · [Sécurité](security.md) · [Tests](testing.md).
