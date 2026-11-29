# Changelog

## 1.0.0-rc.2 — local security review, 2026-11-29

- Roll back document/folder mutations and plugin setting changes if required audit writes fail; nested operations use savepoints instead of prematurely committing a selection.
- Clear option caches after completion or rollback; require InnoDB for the WordPress options table when changing settings, without automatic conversion.
- Add bounded offensive HTTP, tampered cryptographic-stream and real database fault-injection regressions. Preserve RC1 proof and package. No independent pentest certification or public release implied.

## 1.0.0-rc.1 — local preparation, 2026-11-29

- Refresh current guides, stable-readiness checklist, metadata and private GitHub security reporting; preserve historical guides and Beta proof.
- Accept a restricted static SVG subset and structurally bounded WDP images inside OOXML media paths. Standalone SVG, active content, macros, external relationships and archive limits retain their restrictions.
- Local preparation only; no RC release/tag or stable approval implied. See docs/releases/v1.0.0-rc.1.md.

## 0.1.19-beta.1 — candidat Bêta, corrections Plugin Check

- Corrige les dix points du rapport propriétaire : métadonnées readme, appel de traduction déconseillé et sept constructions SQL. Requêtes fixes, identifiants/valeurs préparés, mêmes limites, capacités et transactions ; aucun contrôle PCP ignoré.
- Préserve le choix de langue FileWarden indépendant de WordPress et les catalogues FR/EN embarqués. Aucun changement de schéma ni nouvelle fonctionnalité.
- Ajoute une recette SQL réelle et le contrôle officiel PCP du ZIP installé à la procédure de validation. Candidat local pour préproduction ; publication séparée après validation du propriétaire.

## 0.1.19-alpha.1 — première Alpha

- Regroupe les évolutions v18/v19 et leurs corrections validées en préproduction par le propriétaire : bibliothèque, fiche/descriptions, doublons exacts et copies indépendantes, accès expliqués, modales, Publication, sauvegarde/migration, Diagnostic et journal.
- Version, métadonnées, notes et paquet installable harmonisés ; recette GitHub actualisée pour les parcours Alpha, migrations depuis les anciennes releases, contrôles HTTP de sécurité, tests FR/EN et restauration sur une seconde installation.
- Schéma 9, stockage, permissions et pictogrammes inchangés depuis le dernier candidat validé. Préversion GitHub ; aucune publication dans l’annuaire WordPress.org. Le rapport Plugin Check est suivi dans le prochain lot.

## 0.1.19-dev — candidat local

- Compléments documentaires : fiche privée, descriptions de 400 caractères et recherche autorisée, doublons exacts à l’import avec confirmation par fichier, explication des accès et remplacement atomique des anciennes restrictions à l’enregistrement explicite des droits. Schéma 9 additif, anciennes archives compatibles.

- Corrections de préproduction du 28 novembre : chevron de tri unique, retrait du tri Type, tableau en liste et colonnes espacées ; Annuler centré dans les modales ; lien natif filewarden.org ; pictogrammes de sous-dossiers plus lisibles, pastille sombre représentative et marges communes aux trois styles d’accès refusé.

- Seize ajustements validés : menu contextuel stable, sélection intégrée, recherche compacte/tri/date d’arrivée, modales et lecteur, fil d’Ariane/crayon, Elementor, langue/navigation, palettes Sombre/Terracotta et métadonnées d’auteur.
- Sauvegarde complète ou personnalisée à huit composants ; configuration seule restaurable sans vider la bibliothèque. Mot de passe de sauvegarde explicite, anciens manifestes 1/2 importables, manifeste 3 pour les nouveaux exports.
- Schéma 8 additif ; anciennes dates inconnues laissées nulles, audit IP conservé sur schémas 7/8. Livraison ZIP locale sans publication GitHub.


## 0.1.18-dev — 2026-11-23 (local preproduction candidate)

- Owner-approved acceptance batch: shared rounded search/filter components for Documents and Trash, grouped advanced filters/chips, mobile trash cards and neutral full-width public empty states. Normalize file-extension case. Add confirmed atomic bulk trash without a destination and centered, keyboard-accessible action dialogs retaining native server forms and two-stage move review; read-only dialog loading can be cancelled. Improve destination spacing and backup actions.
- Add authenticated manifest v2 component flags for complete/simplified exports; physically omit excluded trash, access references, creator attribution, settings, appearance/logo or audit history. Preserve manifest v1 imports. Restore omitted rights as administration-only private policies, and offer global creator attribution by default in the UI; source historical audit actors remain distinct. Preserve destination settings/appearance when omitted.
- Diagnose missing native Sodium separately from WordPress polyfills and runtime/KDF failures. Link table anomalies to Storage and security. Add explicit administrator-only conversion of the exact current-site options/posts/postmeta tables after independent backup and maintenance confirmation: bounded fingerprints, real SQL exclusion, one ALTER per request, resumable verified checkpoints and no global DDL rollback promise. Never infer remote SQL capacity from a local PHP disk.


- Implement the seven owner-approved axes in docs/lot-v0.1.18-dev.md: actual eight-pair AA/AAA text readability, direct rename, reviewed atomic multi-selection, combined name/date/size/type filters and sorts, authorized library search with locations, latest owner-provided icons and encrypted full-library migration.
- Preserve document/folder UUIDs, source assets and inherited access checks; rename preserves extensions and physical keys. Selection conflicts roll the whole metadata/audit operation back.
- Owner-approved complements: add bounded real diagnostics and redacted reports, explicit Elementor popup sign-in with WordPress fallback, opt-in sensitive-event IP capture/expiry, vertically stacked action/status filters and a full-width compact shortcode band. Keep technical event codes; version audit exports as schema 3.
- Apply additive schema 7 network fields while preserving existing rows/settings and revoked audit-management capabilities; defer migration during legacy backup/repair recovery. Accept legacy schema 6 archives and reset IP capture off on restoration.
- Remove optional mbstring dependency from backup phrase validation and provide fixed safe failure references without weakening encryption, storage or integrity guards. The owner confirmed successful backup creation after enabling native Sodium and preparing InnoDB tables; complete PHP 8.5/LiteSpeed compatibility remains outside local evidence.
- Add owner/capability/nonce-bound resumable backup jobs, bounded authenticated streams, a private encrypted checkpoint, write barrier, strict manifest, explicit cross-site mappings, transactional activation/recovery and cleanup. Never export source master keys or WordPress accounts. Restore resets sensitive all-format/login options.
- Local ZIP delivery only; no GitHub push/tag/release authorized for this candidate. See docs/releases/v0.1.18-dev.md for evidence and limits.

## 0.1.17-dev — 2026-11-22 (development prerelease)

- Final owner-approved preproduction corrections, 2026-11-22: move Publication tabs above both cards; show integration options by preview context while retaining choices; rename Color palette and update FR/EN help; move Shortcode into a compact card above Preview with WordPress/Elementor guidance; use shared amber tokens for retained-access information and document the semantic colors. Preserve schema, existing settings/documents and authorization. See docs/corrections-finales-v0.1.17-dev.md.
- Update Nature background to #EDF3EE. Existing saved appearances remain unchanged until an explicit palette selection and save. The AA/AAA text-readability indicator is planned for 0.1.18-dev, not implemented in this release.

- Add contextual upload and subfolder forms below the unchanged search position; keep full source/access controls and bind contextual uploads to the open folder. Integrate root/first-folder creation with explicit access choices and open the created folder only after server confirmation. Keep legacy task URLs while simplifying navigation to Documents/Trash.
- Add authorized ancestor breadcrumbs, wider compact guided folders, restored official header-logo proportions and secondary controls matching audit exports independently of WordPress profile colors.
- Replace duplicated recovery banners with accessible per-file retained-rule information; preserve all access restrictions. Add trash type icons, explicit combined name/folder filtering, authorized result counts/reset and configured retention information without changing purge scope.
- Add one saved public appearance for the site: FileWarden/Neutral/Nature palettes, strictly validated color tokens and text contrast, plain public name, local PNG/JPEG logo, visibility controls, live draft previews and explicit save/reset. Preserve administration identity, authorization, protected downloads and original file-type assets.
- Apply public tokens to list/grid, unavailable states and the detail viewer using a CSP nonce. Corrective decision: natural-height grid cards with 16px padding, horizontally centered identity and aligned bottom actions, without the original upper spacer.
- Correct the retained-rule note position; introduce two persistent publication tabs, four compact palettes with bordered color capsules and a live Custom card, the standard upload icon and inline visibility choices. Compact preview switches and add functional public button icons, bounded subfolder links and a more legible breadcrumb.
- Add a site-wide visitor sign-in destination: native WordPress filters/return by default or a validated literal HTTP(S) URL, with separate settings capability, nonce, audit and isolated draft preview. Existing shortcodes and access policies are preserved.
- Extend installed-ZIP functional, security, FR/EN and browser acceptance; retain schema 6. Owner-authorized publication: 17/17 source checks and 18/18 release checks passed, including 12 ZIP upgrades, three PHP unit versions and both browser engines. Published ZIP verified against the exact tested artifact and all 317 tagged runtime files; SHA-256 attached. Initial CI harness corrections and public verification are recorded in docs/validation/v0.1.17-dev-*.json. No user-site deployment performed.

## 0.1.16-dev — 2026-11-20

- Add global FileWarden language selection: site language by default, French/English catalogs and English fallback, without changing WordPress or other translation domains. Translate PHP, localized JavaScript, public library and viewer; preserve resource names and technical export keys.
- Add an explicit confirmed and audited all-format import opt-in, disabled by default. Refused content becomes an opaque protected attachment without inline preview; retain provenance, path, size, authorization, encryption and integrity checks. Re-read the persisted setting under the write gate.
- Align the official logo and wordmark above the unchanged page title; add a collapsed integrated formats notice, refined preview/download icons, turquoise navigation/search/media controls and quiet direct export controls.
- Replace the recovery count parentheses with a nonzero solid badge; exclude the current move destination and hide redundant classify-later controls in recovery. Show a useful empty-destination state.
- Keep active task underlines and settings selections Navy, isolate mouse states from WordPress profile colors and preserve visible keyboard focus. Move healthy database information into health details, retaining visible anomaly warnings and explicit repair.
- Extend installed-ZIP security, locale, mobile, color-profile, HTTP and real multi-upload tests; check complete bundled translation catalogs and upgrade from five published versions. Preserve schema 6 and existing data.


## 0.1.15-dev — 2026-11-15

- Require explicit InnoDB for newly created tables; provide a capability/nonce/backup-confirmed repair for existing MyISAM tables, with exact content/schema/index/collation/next-ID verification and resumable checkpoints. Never silently convert live tables on update.
- Drain plugin writers through a reentrant connection gate during repair; keep partial repairs fail-closed and preserve transactional folder recovery and inherited restrictions. Record repair requests and verified completions separately.
- Display the supplied PNG welcome illustration, unchanged official header logo, source icons, compact underlined task navigation and native-color outline folder-lock menu icon.
- Add semantic categories and icons only to simplified audit records; retain technical details, authorization, filtering and versioned export formats. Harmonize purge buttons with white trash-2 icons.
- Replace the large health card with a compact summary and keyboard-operable details; keep blocked storage and import warnings visible outside collapsed details.
- Add real MyISAM/partial-failure/concurrent-gate tests and installed-ZIP UI/repair acceptance; extend the CI upgrade matrix to 0.1.14-dev and bound browser navigation checks.


## 0.1.14-dev — 2026-11-14 (local candidate, publication pending)

- Add the essential Documents welcome and guided folder hierarchy with independently operable disclosure controls and a spaced secondary creation button.
- Replace FileWarden feedback with reusable four-type cards, independent synchronized countdowns, combined reading pauses, persistent intervention messages and accessible overflow.
- Add a validated General/Notifications duration preference (5/10/15/20/30 seconds, default 10), preserving other settings and upgrades.
- Bind successful redirect feedback to actual server outcomes and the current WordPress user; surface late failures from overflow and retain a safe non-JavaScript fallback.
- Isolate notifications from generic WordPress notice collectors and workspace clipping; float above the interface below the admin bar, including the native preview dialog. Identify admin asset contents in their URLs when replacing a ZIP with the same development version.
- Contain long document and folder names, compact the guided hierarchy and replace the oversized welcome outline with an 80-pixel filled folder illustration.
- Add a compact vertical settings rail with descriptions in the right-hand panel and an extensible category registry; retain local switching and unsaved form values.
- Verify transaction support using exact table-level metadata when information_schema is unavailable; keep unverifiable/nontransactional engines fail-closed and show explicit folder deletion/recovery outcomes.
- Expand installed-ZIP settings/security, timing, keyboard, responsive, EN/FR and upgrade coverage. Publication requires separate owner approval; see docs/lot-v0.1.14-dev.md for actual evidence.

## 0.1.13-dev — 2026-11-14

- Publish the validated 0.1.12-dev.1 corrective candidate under a distinct development version, with all ten original evolutions.
- Preserve schema 6, existing documents, permissions, settings and audit history; no functional change from the validated candidate.
- Publish the exact archive installed by the WordPress acceptance tests, with French release notes and SHA-256.
- See docs/lot-v0.1.13-dev.md and the retained candidate acceptance matrix.

## 0.1.12-dev.1 — corrective candidate, not released

- Restore the original ten-evolution specification supplied by the owner; the previous 0.1.12-dev report used an incorrect scope.
- Count authorized unpublished documents, excluding trash; add reviewed moves into Documents to classify with stable identities and retained restrictions.
- Preserve approved folder action colors; modernize creation and multi-file/drop uploads with per-file feedback.
- Add TXT/CSV, macro-free Office documents and bounded, inspected ZIP attachment storage without automatic extraction.
- Preserve original trash paths through folder removal, restore to an explicit authorized replacement destination, and require reviewed confirmation for permanent individual/global disposal.
- Keep folder deletion transactional and show useful failures; add dismissible, accessible notifications with a 12-second minimum for temporary success feedback.
- Add authorized/denied publication modes, bounded real preview, five settings categories, measured storage health and partial saves that preserve other values.
- Distinguish WordPress users, anonymous visitors, system actions and unknown legacy actors; retain ACL-protected resource snapshots and export schema 2 with UTC ISO 8601 timestamps.
- Exercise the installed ZIP after an upgrade from the published 0.1.11-dev archive. See docs/lot-v0.1.12-dev.1.md for test evidence and limits.

## 0.1.12-dev — 2026-11-13

- Capture WordPress login identifiers alongside actor IDs in audit records; migrate schema 4 safely to schema 5.
- Add simplified and technical audit views, expandable event details, readable event labels, resource names where available, and filtering by WordPress login.
- Add direct JSONL audit downloads and dedicated CSV/TXT/JSONL controls; keep every export aligned with applied filters and independent of pagination or display mode.
- Preserve authorization checks, reviewed purge semantics, purge traces, and legacy audit history.

## 0.1.11-dev — unreleased

- Navigate authorized subfolders with a bounded breadcrumb and dynamic inheritance.
- Replace root publishing with the management-only Documents to classify collection. Existing root publications stop serving files until reclassification.
- Confirm deletion of leaf folders, preserving document identities and ancestor restrictions during recovery. Folders containing subfolders cannot be deleted.
- Refresh folder icons, file inspector, Publication and Settings. Live shortcode, copy feedback, list/grid selection and three access-denied layouts.
- Add filtered audit console, CSV/TXT exports and separately authorized, reviewed manual purge with retained trace.
- Schema 4 adds retained rules; no live deployment or release publication as part of this batch.

## 0.1.10-dev

- Task tabs, collapsible folder tree, searchable document table and contextual rights/action inspector.
- Distinguish explicit file rules from effective access; explain public-file restrictions under private folders.
- Confirmed move/copy with destination-policy review, stable move URLs and independent verified copy storage.
- Recoverable trash, duplicate-safe restoration and retry-safe scheduled cleanup (30 days, configurable).
- Repeatable schema 3 migration preserving existing documents and permissions; French workspace translations.
- WordPress/browser regression tests for transfers, trash, restoration, public warnings and responsive navigation.

## 0.1.9-dev

- Edit folder/file access policies after creation, with permission checks, CSRF protection and audit events.
- New documents default to dynamic folder inheritance; existing policies remain unchanged.
- Explain that file and folder restrictions apply together; public files cannot bypass private folders.
- Test policy editing, immediate revocation, anonymous filtering and viewer/download authorization.

## 0.1.8-dev

- Permanent folder UUIDs in generated shortcodes and public navigation, with automatic repeatable schema upgrade and legacy numeric shortcode compatibility.
- Backend shows folder/file policies, inherited rules and document icons.
- Migration, UUID access denial, shortcode and browser regression tests.

## 0.1.7-dev

- Frontend document library: detailed list/grid, responsive cards, filename search with ACL-filtered pagination, date/size and preview/download buttons.
- Ten original folded-page SVG file-type icons, local French frontend translations and automatic shortcode frame height.
- Publication builder offers a default view; existing shortcodes remain compatible.
- Office icons are prepared; accepted upload formats remain PDF/JPEG/PNG.

## 0.1.6-dev — 2026-11-07

- Replace host-dependent PDF rasterization with bundled Mozilla PDF.js 6.5.438: all pages, page navigation, fit-width and zoom, without sending documents to third parties.
- Add a full-size administrator preview dialog with Escape/close and focus restoration; preserve new-tab links without JavaScript and from shortcode publications.
- Add a responsive image viewer with zoom and download/new-tab actions.
- Keep authorization on both viewer and binary requests, private cache headers and attachment-only raw PDFs. No PDF scripts, XFA forms or interactive annotations are executed by the viewer.
- Add Chromium/Firefox tests for actual browser upload, PDF rendering, navigation, zoom, dialog focus, image rendering and denied anonymous access.
- PDF/JPEG/PNG remain the accepted upload types. Office documents and other formats are not added by this release.

## 0.1.5-dev — 2026-11-07

- Fix direct browser uploads returning HTTP 404: the hidden WordPress `action` input shadowed `form.action`. Read the form's HTML action attribute to obtain the upload URL.
- Merge computer upload and Media Library import into one form with a source selector, one destination, one access policy and one submit button. Inactive source fields are excluded from the request.
- Preserve Media Library preselection and server-side capability, nonce, MIME and storage checks. Direct uploads remain private and do not create public Media Library attachments.
- Add dependency-free JavaScript regression tests for routing, source switching, duplicate submission, progress and failed responses. Extend WordPress HTTP checks for the unified form and invalid/unauthorized requests.

## 0.1.4-dev — 2026-11-07

- Fix encrypted uploads larger than 64 KiB when WordPress supplies Sodium compatibility functions without the native `TAG_MESSAGE` constant. The encrypted format is unchanged.
- Verify stored bytes and the database destination before confirming an upload; distinguish storage, database and audit failures.
- Use named folder selectors, a document table, preview/download links and a named destination confirmation.
- Show upload progress followed by a separate encryption/verification stage. Report unconfirmed HTTP/network responses without claiming success.
- Explain virtual folders and persistent encrypted storage outside the plugin directory.
- Add a regression check against WordPress's actual Sodium fallback, including frame boundaries and corrupted ciphertext.
- Publish visible GitHub releases with an installable ZIP and SHA-256 after CI succeeds; development versions remain prereleases.

Target-host check: synthetic PDF uploads of approximately 100 KB, 1 MB and 5 MB failed before the encryption correction and succeeded afterwards, with destination and byte verification. Test documents were removed. This is not full production/security acceptance.

## Earlier development foundation

- Added default encrypted shared-hosting storage with anonymous HTTPS verification and retained the explicit outside-webroot mode.

- Implemented 0.1.0-dev single-site foundation: schema/capabilities, private local storage, inherited policies, protected upload/download, minimal administration and audit retention.
- Added unit tests, disposable WordPress/HTTP integration workflow, dependency lockfile and runtime-only development ZIP builder.
- Added preproduction instructions. Full V1 features and target-host acceptance remain pending.
