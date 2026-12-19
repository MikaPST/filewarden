# Modèle de sécurité et limites

Cette référence décrit les protections implémentées, pas une certification de déploiement ni un audit indépendant. La préparation RC garde les invariants de la Bêta ; les validations restantes sont dans la [liste stable](checklist-stable.md). Pour une faille : [signalement privé](../SECURITY.md).

## Refus par défaut et stockage

Si le stockage, l’intégrité ou l’autorisation ne peuvent pas être établis, les opérations concernées sont refusées. Le mode géré exige Sodium natif, sépare la clé dans la base et vérifie un témoin HTTPS public ainsi que le refus du témoin privé. Les alias, domaines alternatifs, caches et configurations de serveur restent à vérifier sur l’hébergement réel. Une seule règle Apache n’est pas une preuve d’isolation.

Le dossier et son URL viennent de `wp_upload_dir(null, false)`. Le contrôle utilise l’URL HTTPS configurée, y compris sur un domaine de médias distinct, et les vérifications de l’API HTTP sûre de WordPress. Un témoin public aléatoire sous `filewarden/` doit répondre 200 avec les octets attendus. Un second témoin indépendant sous `filewarden/private/` doit répondre 403 ou 404 sans divulguer sa valeur. Les redirections ne sont pas suivies. Les routes de sauvegarde font aussi l’objet de tests de refus pour les extensions `.fwbackup`, `.state` et `.tmp`. Interdisez tout accès HTTP et HTTPS au sous-dossier privé et à ses descendants, y compris les sauvegardes, par toutes les origines. Excluez ces chemins des caches et des copies publiques de médias. Une URL HTTP seule, un stockage distant sans fichiers locaux ou un cache qui ne permet pas la vérification ne conviennent pas.

La migration est réservée à l’administrateur disposant des droits de réglage WordPress et FileWarden. Elle conserve les identifiants, les octets chiffrés et les clés. Elle compare les empreintes des copies et authentifie les objets avec Sodium, sans écrire de copie en clair. Les empreintes de la bibliothèque sont également contrôlées. Les points de reprise sont authentifiés séparément. La copie d’une archive chiffrée à l’identique ne remplace pas un essai de restauration avec sa phrase secrète. Les originaux ne sont ni suivis comme source de secours ni purgés automatiquement après la bascule.

Une copie des fichiers chiffrés seule n’est pas suffisante pour restaurer le mode géré : la clé d’origine et la base sont indispensables à une sauvegarde du site cohérente. L’accès simultané à la clé et aux fichiers permet leur déchiffrement. Un compte administrateur ou serveur compromis dépasse les garanties d’une simple restriction documentaire.

Le dossier privé personnalisé est chiffré par défaut avec Sodium. Les fichiers RC4 en clair restent lisibles et peuvent être convertis depuis « Examiner le stockage ». Seule une double confirmation de l’administrateur autorise les nouvelles écritures en clair dans ce dossier. Les fichiers et répertoires temporaires doivent être privés et disposer de capacités suffisantes. Les réponses privées sont sans cache public, les noms/chemins physiques et les clés ne sont pas des métadonnées à exposer.

## Imports et contenus actifs

Le réglage strict est activé par défaut : validation serveur d’extension/MIME/contenu et limites. Formats pris en charge : PDF, JPEG/PNG, TXT/CSV, DOCX/XLSX/PPTX, ODT/ODS/ODP et ZIP inspectés. Office/ZIP sont téléchargés comme pièces jointes, sans extraction automatique en documents ni exécution. Les packages actifs, macros, relations externes et contenus ambigus sont refusés selon les validateurs.

Les inspections ZIP/Office sont bornées : 1 000 entrées, 100 Mio cumulés décompressés, 50 Mio par membre, ratio 100:1. Traversée de chemins, liens symboliques, membres chiffrés et archives imbriquées non autorisées sont refusés ; les flux doivent respecter longueurs/CRC et les XML n’autorisent pas la résolution externe. Un module ZIP/XML ou espace privé invérifiable bloque les imports concernés.

L’exception avancée « tous formats » exige une activation explicite confirmée et auditée ; elle est désactivée par défaut. Le contenu normalement refusé devient seulement une pièce jointe opaque `application/octet-stream`, sans aperçu actif. Provenance, taille, chemins, stockage, droits et intégrité restent obligatoires. Les logos PNG/JPEG gardent leurs propres validations strictes, même dans ce mode.

## Lecture et données privées

Les accès sont réévalués à chaque lecture de contenu et de métadonnées. Les UUID ne sont pas des secrets d’accès. Les recherches/comptages filtrent les droits avant leurs résultats. Un hash égal ne suffit pas à confirmer un doublon : une comparaison privée des octets est requise et seuls les documents consultables peuvent être signalés.

Les descriptions sont des métadonnées privées en texte simple, limitées à 400 caractères Unicode. Elles ne deviennent pas du HTML exécutable ou un champ de recherche public. Le lecteur utilise PDF.js local avec scripting/XFA/évaluation désactivés selon sa configuration ; aucun envoi à un lecteur tiers. Les octets restent récupérables par un utilisateur autorisé : ce n’est pas du DRM.

## Journal et sauvegardes

Les capacités de journal, export, purge et restauration sont distinctes. Les sélections revues et leurs limites sont recontrôlées sous verrou. L’échec d’une trace requise doit empêcher la réussite d’une mutation. La collecte IP est facultative et désactivée par défaut ; expiration distincte, jamais au-delà de la conservation d’audit. L’adresse serveur fait foi sauf proxys explicitement déclarés par l’opérateur, avec une chaîne valide bornée. Une IP ne prouve pas une identité.

Les sauvegardes portables utilisent Argon2id et Sodium secretstream avec paramètres bornés, trames authentifiées et terminaison obligatoire. Le paquet ne transporte ni comptes/mots de passe WordPress ni clé du stockage source. La restauration vérifie graphe, tailles, types et intégrité avant activation ; aucun SQL reçu ou contenu PHP sérialisé n’est exécuté. [Procédure de sauvegarde et reprise](backup.md).

## Limites de validation

Les tests locaux et GitHub ne certifient pas tous les hébergements. Le Diagnostic observe des contrôles bornés pour une requête ; il n’est pas un audit de sécurité complet. Une note AA/AAA de contraste n’est pas une certification WCAG globale. PCP ne remplace pas une revue manuelle ; son contrôle Performance interrompu sur la préproduction reste indéterminé. Une revue indépendante, des essais de charge et une recette de reprise sont encore des portes vers la stable.

## Images intégrées Office — correctif RC approuvé

Dans les seuls chemins média des conteneurs DOCX/XLSX/PPTX, un sous-ensemble statique SVG est inspecté : XML sans DTD/entités, éléments et attributs limités, styles de couleurs simples sans ressources externes, échappements, scripts ou animation. Limite dédiée : 2 Mio par SVG. Les WDP exigent une signature JPEG XR, un répertoire et des plans aux bornes vérifiées, sans décodage ni rendu serveur. Cette validation de structure n’est pas un antivirus ou une certification du codec du poste client. Les membres restent privés, contrôlés par CRC et soumis aux limites de décompression communes. Aucun SVG/WDP autonome, aperçu intégré ni extraction publique n’est ajouté. Le document Office original conserve ses octets.

## Annulation et journalisation — RC2

Les mutations documentaires individuelles et les réglages sont liés à leur audit par transaction, avec points de sauvegarde pour les opérations imbriquées. Pour les réglages, la table options doit être en InnoDB ; aucune conversion automatique n’est exécutée. Les caches d’options sont invalidés après annulation. Le [rapport local RC2](security-review-rc2.md) détaille la reproduction, les corrections et les limites.


### Recipient links and recovery

New Send links and Receive deposits use an independent random secret for each resource. Keep the database and any copies of it private. Old links still require the original WordPress authentication keys and salts. Preserve all WordPress keys and salts in a protected site backup. Changing them can invalidate old links and prevent decryption of Send text (secure authentication material for earlier shares, nonce material for new shares). A portable library backup does not restore shares or deposits.

### Temporary origin blocking

Storage and security lets WordPress administrators opt in to a shared failure threshold for Send and Receive. Blocking starts disabled. The proposed rule is five failures in three minutes, followed by a fixed thirty-minute restriction. Incorrect passwords and invalid sharing keys count. A valid expired link, a document permission denial or a rejected file format does not. Existing per-link password limits also apply.

Content, folder publication, public document listings and recipient requests check the deadline before serving data. Administration remains available to lift a block. Counters use a site-keyed HMAC of the validated network address. Configure trusted proxies only for known infrastructure. Addresses are shown only when audit IP collection is enabled; otherwise a short reference identifies the block. Each visitor behind the same NAT shares the restriction. Deadlines apply immediately, and scheduled cleanup erases expired rows.
