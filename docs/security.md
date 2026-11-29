# ModÃ¨le de sÃ©curitÃ© et limites

Cette rÃ©fÃ©rence dÃ©crit les protections implÃ©mentÃ©es, pas une certification de dÃ©ploiement ni un audit indÃ©pendant. La prÃ©paration RC garde les invariants de la BÃªta ; les validations restantes sont dans la [liste stable](checklist-stable.md). Pour une faille : [signalement privÃ©](../SECURITY.md).

## Refus par dÃ©faut et stockage

Si le stockage, lâ€™intÃ©gritÃ© ou lâ€™autorisation ne peuvent pas Ãªtre Ã©tablis, les opÃ©rations concernÃ©es sont refusÃ©es. Le mode gÃ©rÃ© exige Sodium natif, sÃ©pare la clÃ© dans la base et vÃ©rifie un tÃ©moin HTTPS public ainsi que le refus du tÃ©moin privÃ©. Les alias, domaines alternatifs, caches et configurations de serveur restent Ã  vÃ©rifier sur lâ€™hÃ©bergement rÃ©el. Une seule rÃ¨gle Apache nâ€™est pas une preuve dâ€™isolation.

Une copie des fichiers chiffrÃ©s seule nâ€™est pas suffisante pour restaurer le mode gÃ©rÃ© : la clÃ© dâ€™origine et la base sont indispensables Ã  une sauvegarde du site cohÃ©rente. Lâ€™accÃ¨s simultanÃ© Ã  la clÃ© et aux fichiers permet leur dÃ©chiffrement. Un compte administrateur ou serveur compromis dÃ©passe les garanties dâ€™une simple restriction documentaire.

Un stockage explicitement hors racine Web conserve son format historique ; lâ€™absence dâ€™URL publique nâ€™est pas un chiffrement au repos. Les fichiers et rÃ©pertoires temporaires doivent Ãªtre privÃ©s et disposer de capacitÃ©s suffisantes. Les rÃ©ponses privÃ©es sont sans cache public, les noms/chemins physiques et les clÃ©s ne sont pas des mÃ©tadonnÃ©es Ã  exposer.

## Imports et contenus actifs

Le rÃ©glage strict est activÃ© par dÃ©faut : validation serveur dâ€™extension/MIME/contenu et limites. Formats pris en charge : PDF, JPEG/PNG, TXT/CSV, DOCX/XLSX/PPTX, ODT/ODS/ODP et ZIP inspectÃ©s. Office/ZIP sont tÃ©lÃ©chargÃ©s comme piÃ¨ces jointes, sans extraction automatique en documents ni exÃ©cution. Les packages actifs, macros, relations externes et contenus ambigus sont refusÃ©s selon les validateurs.

Les inspections ZIP/Office sont bornÃ©es : 1 000 entrÃ©es, 100 Mio cumulÃ©s dÃ©compressÃ©s, 50 Mio par membre, ratio 100:1. TraversÃ©e de chemins, liens symboliques, membres chiffrÃ©s et archives imbriquÃ©es non autorisÃ©es sont refusÃ©s ; les flux doivent respecter longueurs/CRC et les XML nâ€™autorisent pas la rÃ©solution externe. Un module ZIP/XML ou espace privÃ© invÃ©rifiable bloque les imports concernÃ©s.

Lâ€™exception avancÃ©e Â« tous formats Â» exige une activation explicite confirmÃ©e et auditÃ©e ; elle est dÃ©sactivÃ©e par dÃ©faut. Le contenu normalement refusÃ© devient seulement une piÃ¨ce jointe opaque `application/octet-stream`, sans aperÃ§u actif. Provenance, taille, chemins, stockage, droits et intÃ©gritÃ© restent obligatoires. Les logos PNG/JPEG gardent leurs propres validations strictes, mÃªme dans ce mode.

## Lecture et donnÃ©es privÃ©es

Les accÃ¨s sont rÃ©Ã©valuÃ©s Ã  chaque lecture de contenu et de mÃ©tadonnÃ©es. Les UUID ne sont pas des secrets dâ€™accÃ¨s. Les recherches/comptages filtrent les droits avant leurs rÃ©sultats. Un hash Ã©gal ne suffit pas Ã  confirmer un doublon : une comparaison privÃ©e des octets est requise et seuls les documents consultables peuvent Ãªtre signalÃ©s.

Les descriptions sont des mÃ©tadonnÃ©es privÃ©es en texte simple, limitÃ©es Ã  400 caractÃ¨res Unicode. Elles ne deviennent pas du HTML exÃ©cutable ou un champ de recherche public. Le lecteur utilise PDF.js local avec scripting/XFA/Ã©valuation dÃ©sactivÃ©s selon sa configuration ; aucun envoi Ã  un lecteur tiers. Les octets restent rÃ©cupÃ©rables par un utilisateur autorisÃ© : ce nâ€™est pas du DRM.

## Journal et sauvegardes

Les capacitÃ©s de journal, export, purge et restauration sont distinctes. Les sÃ©lections revues et leurs limites sont recontrÃ´lÃ©es sous verrou. Lâ€™Ã©chec dâ€™une trace requise doit empÃªcher la rÃ©ussite dâ€™une mutation. La collecte IP est facultative et dÃ©sactivÃ©e par dÃ©faut ; expiration distincte, jamais au-delÃ  de la conservation dâ€™audit. Lâ€™adresse serveur fait foi sauf proxys explicitement dÃ©clarÃ©s par lâ€™opÃ©rateur, avec une chaÃ®ne valide bornÃ©e. Une IP ne prouve pas une identitÃ©.

Les sauvegardes portables utilisent Argon2id et Sodium secretstream avec paramÃ¨tres bornÃ©s, trames authentifiÃ©es et terminaison obligatoire. Le paquet ne transporte ni comptes/mots de passe WordPress ni clÃ© du stockage source. La restauration vÃ©rifie graphe, tailles, types et intÃ©gritÃ© avant activation ; aucun SQL reÃ§u ou contenu PHP sÃ©rialisÃ© nâ€™est exÃ©cutÃ©. [ProcÃ©dure de sauvegarde et reprise](backup.md).

## Limites de validation

Les tests locaux et GitHub ne certifient pas tous les hÃ©bergements. Le Diagnostic observe des contrÃ´les bornÃ©s pour une requÃªte ; il nâ€™est pas un audit de sÃ©curitÃ© complet. Une note AA/AAA de contraste nâ€™est pas une certification WCAG globale. PCP ne remplace pas une revue manuelle ; son contrÃ´le Performance interrompu sur la prÃ©production reste indÃ©terminÃ©. Une revue indÃ©pendante, des essais de charge et une recette de reprise sont encore des portes vers la stable.

## Images intégrées Office — correctif RC approuvé

Dans les seuls chemins média des conteneurs DOCX/XLSX/PPTX, un sous-ensemble statique SVG est inspecté : XML sans DTD/entités, éléments et attributs limités, styles de couleurs simples sans ressources externes, échappements, scripts ou animation. Limite dédiée : 2 Mio par SVG. Les WDP exigent une signature JPEG XR, un répertoire et des plans aux bornes vérifiées, sans décodage ni rendu serveur. Cette validation de structure n’est pas un antivirus ou une certification du codec du poste client. Les membres restent privés, contrôlés par CRC et soumis aux limites de décompression communes. Aucun SVG/WDP autonome, aperçu intégré ni extraction publique n’est ajouté. Le document Office original conserve ses octets.
