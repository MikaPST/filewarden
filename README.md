<p align="center"><img src="assets/branding/filewarden-logo-512.png" alt="FileWarden" width="160" /></p>

# FileWarden

**Your files. Your control.** Gestion documentaire privée et publication de dossiers pour WordPress, gratuite et open source, sous GPL-2.0-or-later.

**Préparation locale : 1.0.0-rc.1.** Cette version candidate n’est ni une stable ni une release publiée. La dernière version publique est la [Bêta 0.1.19-beta.1](https://github.com/MikaPST/filewarden/releases/tag/v0.1.19-beta.1). Le passage en stable dépend de la [liste de validation](docs/checklist-stable.md), pas seulement du numéro de version.

## Fonctions disponibles

- Bibliothèque de dossiers imbriqués, imports depuis l’ordinateur ou la médiathèque, renommage et actions sur une sélection.
- Recherche autorisée par nom/description, filtres, tris, corbeille et restauration ; liens logiques conservés lors des déplacements.
- Fiche document, description privée facultative de 400 caractères, détection de contenu identique avec confirmation d’une copie indépendante.
- Accès public, utilisateurs connectés ou rôles sélectionnés ; règles du fichier, des dossiers parents et restrictions conservées appliquées ensemble.
- Aperçu PDF/JPEG/PNG avec lecteur local, téléchargements protégés et pictogrammes par type de fichier.
- Publication par code court WordPress, utilisable dans les blocs/widgets Code court de WordPress et Elementor ; liste/grille, six palettes, nom/logo public et aperçu.
- Diagnostic, journal d’audit, collecte IP facultative, sauvegarde et migration chiffrées complètes ou personnalisées.
- Interfaces françaises et anglaises, langue FileWarden indépendante de celle de WordPress.

L’historique des versions, Send (partage temporaire), les widgets/blocs natifs, le téléversement délégué en frontend, les catégories/étiquettes, les téléchargements ZIP multiples et S3/MinIO restent hors du périmètre de cette première stable. Voir le [périmètre précis](docs/specifications/requirements.md).

## Installation et mise à jour

1. Préparer un WordPress **monosite** de préproduction, WordPress 6.8+, PHP 8.2+, HTTPS et une base transactionnelle. Le stockage géré et les sauvegardes nécessitent le module PHP natif Sodium. Les formats Office/ZIP demandent aussi les modules ZIP/XML adaptés.
2. Installer le ZIP FileWarden joint à la release choisie, depuis Extensions → Ajouter → Téléverser. Utiliser le ZIP installable, pas l’archive automatique Source code.
3. Ouvrir Réglages → Diagnostic, vérifier le stockage et les prérequis, puis créer un dossier et importer un document de test.
4. Vérifier l’aperçu avec un compte autorisé et le refus avec un visiteur/compte non autorisé ; publier ensuite le code généré dans Publication.

Pour une mise à jour, conserver une sauvegarde indépendante puis remplacer l’extension avec son ZIP ; ne pas désinstaller pour mettre à jour. Les documents sont séparés du code. [Installation](docs/setup.md) · [Déploiement](docs/deployment.md) · [Sauvegarde et récupération](docs/backup.md).

## Protection et limites

Le mode géré chiffre les documents et vérifie le refus d’accès Web au stockage. Le mode avancé explicitement configuré hors racine Web conserve son backend historique ; être hors du Web ne signifie pas que les octets sont chiffrés au repos. Les paquets de sauvegarde portables sont chiffrés dans les deux modes.

Un accès autorisé permet de récupérer les octets ; l’aperçu n’est pas un mécanisme DRM. Les descriptions restent privées et les logos publics. Une note de contraste AA/AAA concerne les paires de couleurs testées, pas la conformité complète de l’interface. Les limites et les conditions d’hébergement sont décrites dans les guides, sans promesse de sécurité absolue.

## Validation et support

La Bêta publiée a passé ses [contrôles GitHub](https://github.com/MikaPST/filewarden/actions/runs/46173467467). Ces résultats sont une référence historique et ne valident pas automatiquement la RC. Son état courant et les validations humaines restantes sont dans la [liste vers la stable](docs/checklist-stable.md) et le [guide de tests](docs/testing.md).

Le contrôle Performance `enqueued_scripts_size` de l’interface PCP s’est interrompu sur la préproduction avec HTTP 400 / `0` ; le [signalement PCP #1445](https://github.com/WordPress/plugin-check/issues/1445) décrit une séquence correspondante. Ce contrôle reste indéterminé, distinct des résultats CLI locaux.

- Documentation : [index](docs/README.md).
- Bugs et suggestions sans données privées : [GitHub Issues](https://github.com/MikaPST/filewarden/issues).
- Faille de sécurité : [signalement privé GitHub](https://github.com/MikaPST/filewarden/security/advisories/new), voir [SECURITY.md](SECURITY.md).
- Contributions : [CONTRIBUTING.md](CONTRIBUTING.md). Auteur : [Michaël PASTOR](https://michael-pastor.fr). Projet : [filewarden.org](https://filewarden.org).
