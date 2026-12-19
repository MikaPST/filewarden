# Mise à jour et déploiement

Le code se trouve dans `wp-content/plugins/filewarden`. En mode géré, les documents persistants se trouvent séparément sous `filewarden/private` dans le dossier de téléversement effectif et leur clé dans la base. Pour une installation utilisant encore `wp-content/filewarden-storage`, suivre la [procédure de copie vérifiée](setup.md#mise-à-jour-dun-stockage-existant) avant de rouvrir le site. Les dossiers de la bibliothèque sont virtuels.

## Avant une mise à jour

- Conserver une sauvegarde indépendante et vérifiée de la base, du stockage et de la configuration du site ; protéger les clés et mots de passe.
- Relever la version de départ, le Diagnostic, les éventuelles tâches en cours et les paramètres particuliers de l’hébergement.
- Tester le ZIP exact sur une copie de préproduction représentative. Les preuves d’une autre version ne valident pas automatiquement cette archive.

## Installer la nouvelle version

Dans Extensions → Ajouter → Téléverser une extension, utiliser le ZIP FileWarden joint à la release et confirmer le remplacement. Ne pas désinstaller pour mettre à jour. Une mise à jour standard ne demande pas de réécrire `wp-config.php` et ne remplace pas les documents par le contenu du ZIP.

Après activation, vérifier la version, le Diagnostic, les réglages, la fiche/description, les liens déjà publiés et les octets d’un document de test. Refaire les contrôles autorisé/non autorisé, un import, une mise en corbeille/restauration et une sauvegarde portable suivie d’un essai de restauration séparé. Vérifier les journaux PHP et les caches publics.

La préparation RC conserve le schéma 9 et le manifeste 3 de la Bêta ; elle n’introduit pas de migration fonctionnelle. Les tâches anciennes encore verrouillées peuvent différer une migration : terminer ou annuler depuis l’interface prévue avant d’intervenir sur des fichiers.

## En cas d’incident

Limiter les nouvelles écritures et identifier précisément l’erreur. Ne pas supprimer des clés, des fichiers privés ou un checkpoint pour tenter de débloquer le site. Consulter le Diagnostic et les journaux serveur en protégeant leurs données.

Une ancienne version du code ne constitue pas à elle seule une procédure de retour arrière : un schéma ou un état de tâche peut avoir évolué. Restaurer une sauvegarde indépendante cohérente base + stockage + configuration sur un environnement isolé, puis vérifier les droits et les octets avant bascule. La procédure réelle de reprise reste un point de [validation de la stable](checklist-stable.md).

## Nettoyage autorisé

Les outils, caches de tests et anciennes copies manuelles de développement ne sont pas des documents utilisateur. Inventorier chaque chemin avant d’archiver ou supprimer une copie. Ne jamais supprimer globalement des chemins portant le préfixe `filewarden` : cela pourrait englober le stockage. La désactivation et la désinstallation ne suppriment pas automatiquement les documents.

Les sauvegardes et outils d’intervention restent hors du Web. Une conversion MyISAM → InnoDB est volontaire, confirmée et bornée ; elle exige une sauvegarde indépendante et l’arrêt des écritures externes. Un ALTER TABLE n’offre pas un rollback global. Voir [Sauvegarde et migration](backup.md) et [Sécurité](security.md).
