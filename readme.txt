=== FileWarden ===
Contributors: mikapst
Tags: documents, file management, access control
Requires at least: 6.8
Tested up to: 7.2
Stable tag: 1.0.1
Requires PHP: 8.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Private document management, inherited access rules and encrypted library migration.

== Description ==

FileWarden provides a private document library and shortcode folder publication for single-site WordPress.

* First-install setup wizard, resumable from Storage and security. New objects in verified custom private folders are encrypted by default.
* Nested folders, authorized search, sorting, rename and reviewed multi-selection actions.
* Document details, optional private descriptions (400 characters), exact-content duplicate review and independent copies.
* File and ancestor access rules applied together; public file rules never override a restricted folder. Administrator global reading does not grant modification rights.
* Trash and restoration, audit history, optional expiring IP capture and Diagnostics.
* Site-wide public palettes, public name/logo and shortcode display in existing WordPress or Elementor shortcode blocks/widgets.
* Encrypted backup and migration with selective contents. No WordPress accounts, account passwords or source encryption keys are exported.
* French and English interfaces, protected PDF/image previews and local PDF.js.

The RC also corrects Office imports containing validated static SVG and WDP media. Standalone SVG imports, active scripts, macros and external Office relationships remain refused by default. RC3 adds temporary Send links and role/account library delegation. File version history, native editor widgets, delegated frontend uploads, multisite and external object storage are future scope.

== Installation ==

1. Back up your preproduction site, database and storage keys independently.
2. Install the supplied ZIP through Plugins > Add New > Upload Plugin, or replace the existing plugin through WordPress.
3. Open Settings > Storage and security, then Diagnostics. Verify actual hosting protection before using confidential documents.
4. Create a folder, import a test document and check access with a separate account.
5. Use Publication to copy the generated shortcode into a WordPress Shortcode block or an Elementor Shortcode widget.

PHP 8.2+, Fileinfo and a single-site WordPress 6.8+ installation are required. PHP Sodium is required for managed encrypted storage and portable backups. ZIP and DOM/XML support are required to inspect Office/archive files. Imagick is not required. See the included docs/setup.md, docs/deployment.md and docs/backup.md.

== Frequently Asked Questions ==

= Are all storage modes encrypted at rest? =
Managed storage encrypts documents and requires verified anonymous HTTPS denial. Custom storage outside the web root encrypts new files by default. Existing unencrypted files can be reviewed and converted in Settings. Portable backup packages are encrypted in both modes. A public Media Library source remains public after FileWarden imports a private copy.

= Can preview prevent saving a document? =
No. Viewing and downloading share the read permission. Preview is not DRM.

= What happens when access rules are excluded from a backup? =
Restored content becomes private and reserved to administration, subject to the explicit global-read capability. No source user accounts or WordPress role privileges are created. Review the selected contents and destination before restoring.

= Is the release production-certified? =
No. Follow docs/checklist-stable.md. Automated checks do not replace hosting, security, accessibility and recovery acceptance. The owner's remote Plugin Check Performance GUI returned HTTP 400 with body 0; that observation is indeterminate, not a passing performance test. Local CLI results are tracked separately.

= How do I report a security issue? =
Use private GitHub vulnerability reporting at https://github.com/MikaPST/filewarden/security/advisories/new . Do not post sensitive documents or exploitation details in a public issue. See SECURITY.md.

== Changelog ==

= 1.0.1 =
* Library: accessible subfolder cards, a parent folder link, and faster folder listings and searches.
* Viewer: shared toolbar for admin previews and standalone views, a single close button, and faster PDF startup.
* Publication and Send: less background browser work and cancellation of obsolete document-picker requests.
* Settings: clearer layout for temporary IP blocking. Removed the development notice from the Library.

= 1.0.0 =
* First stable release based on RC5, with guided setup and encryption by default in custom private storage.

= 1.0.0-rc.4 =
* Receive document transfer and deletion controls, clearer receipts and consistent management dialogs.

= 1.0.0-rc.3 =
* Temporary document and text shares, individual and role-based delegation, folder permissions dialog and sign-in for anonymous empty-folder views.

= 1.0.0-rc.2 =
* Release Candidate: current documentation, stable checklist and metadata.
* Restricted static SVG and bounded WDP support inside Office media paths, with security regressions.
* No stable or publication approval implied. See docs/releases/v1.0.0-rc.2.md.

= 0.1.19-beta.1 =
* Plugin Check metadata, SQL and localization corrections; published Beta baseline.

= 0.1.19-alpha.1 =
* First public Alpha of the document library, publication, audit and encrypted migration features.

== Upgrade Notice ==

= 1.0.1 =
Back up the WordPress database and storage together before updating. This release improves Library navigation, previews and performance.

= 1.0.0 =
Back up the WordPress database and storage together. Existing RC5 settings and stored documents are retained.

= 1.0.0-rc.2 =
Preproduction candidate. Preserve storage and keys, back up independently and follow the included validation checklist. No document deletion on deactivation or uninstall.
