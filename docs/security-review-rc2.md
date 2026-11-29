# FileWarden 1.0.0-rc.2 — compte rendu de validation

**Date de la campagne locale : 29 novembre 2026.** Ce document présente les tests automatisés et les vérifications de sécurité réalisés pendant le développement de la RC2, leurs résultats et leurs limites. Il accompagne une version candidate destinée à la recette en préproduction.

Les essais ont été exécutés sur des installations WordPress jetables avec des données synthétiques. Il ne s’agit pas d’un audit réalisé par un organisme indépendant, d’une campagne Red Team couvrant l’organisation ou d’une certification de sécurité.

## Périmètre et environnements

| Élément | Portée de la campagne locale |
|---|---|
| Version examinée | RC1 comme référence avant correctif ; RC2 pour les vérifications du correctif. |
| WordPress | 6.8 et 7.1.5. Les environnements sont distingués par scénario ci-dessous. |
| PHP et base | PHP 8.2.35, MariaDB 10.11.11. |
| Cibles | Code FileWarden et installations locales jetables en boucle locale. |
| Acteurs | Visiteur, abonné sans capacité FileWarden, gestionnaire limité et administrateur. |
| Données | Documents, comptes et événements synthétiques ; aucun document personnel versionné. |
| Hors périmètre | Hébergement de l’utilisateur, CDN, autres extensions, comptes réels et infrastructure de production. |

La préparation de publication ajoute les contrôles GitHub Actions sur la révision distribuée. Leurs versions et résultats sont à lire dans [les exécutions du projet](https://github.com/MikaPST/filewarden/actions/workflows/ci.yml) et dans les preuves propres à cette publication ; ils ne sont pas assimilés aux résultats locaux.

## Résultats locaux

| Contrôle | Résultat | Environnement / précision |
|---|---|---|
| Tests unitaires PHP | **153 tests, 631 assertions réussis** | PHP 8.2.35 ; y compris les corpus d’altération du chiffrement et des conteneurs Office/ZIP. |
| Tests JavaScript | **8 tests réussis** | Transport des formulaires et traitement des réponses d’import. |
| Vérifications HTTP de sécurité | **97 assertions réussies** | WordPress 7.1.5 ; comptes à privilèges distincts. |
| Pannes et intégrité | **13 scénarios réussis sur chaque version** | WordPress 6.8 et 7.1.5 ; base, audit, options, sélections et reprise du classement. |
| Intégration existante | **Réussie** | WordPress 6.8 et 7.1.5 ; droits, migrations, diagnostics et réglages. |
| Mise à jour installable RC1 → RC2 | **Réussie** | WordPress 7.1.5 ; octets, UUID, règles, dossiers, clés et réglages conservés. |
| Export/restauration chiffrée | **Réussi** | Source WordPress 7.1.5, destination vide WordPress 6.8 ; descriptions et empreintes des octets vérifiées. |
| Régression PPTX | **Réussie** | Import HTTP réel et téléchargement aux octets identiques ; document fourni non inclus dans les sources. |
| Traductions | **809 entrées FR/EN vérifiées** | Couverture, paramètres et pluriels. |
| Qualité du code | **Vérifications réussies** | Syntaxe de 126 PHP, PHPCS et validation Composer. |
| Dépendances Composer | **Aucun avis ni paquet abandonné remonté** | Résultat de l’audit au moment de cette campagne. |
| Plugin Check officiel 2.2.0 | **0 erreur, 0 avertissement** | Mode CLI avec contrôles d’exécution, WordPress 7.1.5 ; aucune exclusion ajoutée. |

Les compteurs décrivent des assertions et des scénarios, pas un nombre de vulnérabilités. Les fichiers structurés `docs/validation/v1.0.0-rc.2-security.json` et ceux de la publication conservent les résultats et les empreintes propres à leurs archives. L’empreinte du ZIP public est fournie séparément dans la release ; elle peut différer de celle du paquet local préparé avant publication.

## Ce qui a été vérifié

**Autorisations et confidentialité.** Tentatives de lecture directe du contenu et des métadonnées, listes et recherche, aperçus et requêtes GET/HEAD/Range. Les assertions vérifient le refus et l’absence d’informations privées, et pas seulement le code HTTP.

**Protection des mutations.** Requêtes avec nonce absent, falsifié ou provenant d’un autre compte ; nonce valide sans capacité suffisante ; identifiants malformés et paramètres structurés. Un nonce ne remplace pas la vérification des droits.

**Échecs de journalisation.** Pannes contrôlées pendant la création de dossier, l’import, la copie, le déplacement, la corbeille/restauration et les réglages. Une panne tardive du second document vérifie l’annulation de la sélection entière. Les tests examinent les données persistées, les fichiers temporaires et les caches d’options.

**Chiffrement et restauration.** Bits modifiés, troncatures, données ajoutées, mauvaise clé et terminaison absente/altérée. Les tests sont complétés par une restauration chiffrée entre deux installations, avec comparaison des données et des octets.

**Formats importés.** Régressions ZIP/Office et SVG/WDP malformés : macros, scripts, relations externes, chemins dangereux et limites de décompression. Les essais sont bornés et n’utilisent aucun malware réel. Le contrôle WDP vérifie sa structure sans prétendre auditer le codec du poste client.

## Correctif de cohérence livré dans la RC2

Une panne contrôlée a mis en évidence une divergence sur la RC1 : une action de mise à la corbeille pouvait rester appliquée alors que l’échec d’écriture du journal faisait remonter une erreur à l’utilisateur. La revue a identifié le même découplage dans certaines autres mutations.

**Portée du constat : intégrité et traçabilité, importance modérée.** Aucun contournement d’authentification ni moyen de provoquer cette panne à distance sans privilège n’a été démontré par cette campagne. Aucun score CVSS ou numéro CVE n’est revendiqué.

La RC2 coordonne les modifications et leur journal obligatoire dans une transaction. Les points de sauvegarde SQL protègent les opérations imbriquées, les caches d’options sont invalidés après succès ou annulation et les fichiers potentiellement référencés sont conservés si le résultat d’un commit est incertain. Les tests de panne vérifient ces comportements après correction.

Les modifications de réglages nécessitent donc désormais une table WordPress `options` en InnoDB. Si le moteur ne permet pas de garantir l’annulation, l’écriture est refusée. Aucune conversion automatique n’est exécutée : utiliser le Diagnostic et l’assistant volontaire après une sauvegarde indépendante.

## Reproductibilité et références

Les scripts sont conservés dans le dépôt : `tests/security-atomic-integration.php`, `tests/security-http-setup.php`, `tests/security-http.py` et `tests/Unit/AdversarialCryptoTest.php`. Les scénarios d’intégration/HTTP exigent un environnement local explicitement jetable et créent leurs propres données ; ne pas les exécuter sur une bibliothèque réelle. Le [guide de tests](testing.md) décrit les prérequis et la lecture des résultats.

La méthode s’appuie notamment sur les principes [OWASP de contrôle des autorisations](https://wstg.owasp.org/stable/4-Web_Application_Security_Testing/05-Authorization_Testing/04-Testing_for_Insecure_Direct_Object_References/) et de [vérification des pannes de journal](https://cheatsheetseries.owasp.org/cheatsheets/Logging_Cheat_Sheet.html), sans revendiquer une conformité exhaustive à ces référentiels. Les avis publiés de Mozilla ont été consultés pour PDF.js 6.5.438 ; cette version est postérieure au correctif de [l’avis de juillet 2026](https://github.com/mozilla/pdf.js/security/advisories/GHSA-hq66-cqwq-w95j). Les protections du lecteur et la CSP restent actives ; cela ne garantit pas l’absence de vulnérabilité inconnue.

## Limites et validations restantes

- Pas de pentest indépendant, d’essais de saturation/DDoS, de phishing ou de test des comptes et de l’hébergement réels.
- Pas de nouvelle campagne complète au lecteur d’écran, de charge volumétrique ou de cache Redis/Memcached dans les résultats locaux décrits ici.
- Pas de preuve formelle du protocole cryptographique ni d’audit des codecs Office/PDF du poste client. Les applications clientes doivent rester à jour.
- Les effets externes déclenchés par des hooks d’autres extensions ne sont pas annulables par une transaction FileWarden.
- La croissance du journal sous trafic hostile reste à mesurer ; aucune protection anti-DDoS n’est revendiquée.
- Le contrôle Performance de l’interface web PCP interrompu sur la préproduction reste **indéterminé**. Le passage CLI ne résout pas cette observation.

Ces résultats ne ferment pas automatiquement les portes de la [liste avant stable](checklist-stable.md). La recette de l’hébergement réel et une revue indépendante restent nécessaires à la décision de diffusion stable. Pour signaler une nouvelle faiblesse, utiliser le [canal privé GitHub](../SECURITY.md).
