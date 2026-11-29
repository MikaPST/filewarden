> Archive de développement — décisions et résultats propres au lot d’origine. Pour l’état courant, consulter la [documentation RC](README.md) et la [liste de validation](checklist-stable.md).

# Corrections de préproduction — 0.1.19-dev

GO reçu le 28 novembre 2026. Même version de développement ; livraison d’un ZIP de recette après contrôles locaux. Aucun accord de publication GitHub, tag ou Alpha.

- Tableau Documents conservé en liste : un seul petit chevron aligné au libellé, discret au repos et navy pour le tri actif, avec inversion du sens. Retrait du raccourci de tri Type, ordinateur et mobile ; le filtre par extension reste disponible. Largeurs rééquilibrées pour séparer accès effectif et actions, sans chevauchement. Les anciens liens de tri restent compatibles côté serveur.
- Modale des droits : Annuler centré sous Enregistrer les droits, marges suffisantes et absence de découpage par le défilement interne de l’ancien panneau latéral.
- Liste native des extensions : le lien du site FileWarden affiche filewarden.org ; nom d’auteur, lien personnel, version et liens des autres extensions conservés.
- Sous-dossiers publics : pictogrammes fonctionnels utilisant la couleur des liens de la palette, donc turquoise clair avec FileWarden sombre. Aucun changement des dessins/couleurs des icônes de types de fichiers.
- Accès refusé : mêmes marges latérales pour la marque, le séparateur et la carte dans les trois styles Compact, Carte centrée et Bandeau éditorial, ordinateur/mobile et toutes les palettes.
- Pastille FileWarden sombre : fond navy #101a2b, surface sombre #192840, accent turquoise #76d6ce, avec contour fin. Les couleurs de la palette et la pastille dynamique Personnalisé restent inchangées.

Aucune migration SQL, règle d’accès, opération de sauvegarde/restauration ou format de manifeste modifié par cette passe. Schéma 8, manifeste 3.
