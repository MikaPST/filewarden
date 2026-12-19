=== FileWarden ===
Contributors: mikatchu
Tags: documents, file management, access control
Requires at least: 6.8
Tested up to: 7.2
Stable tag: 1.1.0
Requires PHP: 8.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Private document management, inherited access rules and encrypted library migration.

== Description ==

FileWarden provides a private document library and shortcode folder publication for single-site WordPress.

* Optional first-install setup wizard, resumable from Storage and security. New objects in verified custom private folders are encrypted by default.
* Nested folders, authorized search, sorting, rename and reviewed multi-selection actions.
* Document details, optional private descriptions (400 characters), exact-content duplicate review and independent copies.
* File and ancestor access rules applied together; public file rules never override a restricted folder. Administrator global reading does not grant modification rights.
* Trash and restoration, audit history, optional expiring IP capture and Diagnostics.
* Site-wide public palettes, public name/logo and shortcode display in existing WordPress or Elementor shortcode blocks/widgets.
* Encrypted backup and migration with selective contents. No WordPress accounts, account passwords or source encryption keys are exported.
* French and English interfaces, protected PDF/image previews and local PDF.js.

Office imports support validated static SVG and WDP media embedded in documents. Standalone SVG imports, active scripts, macros and external Office relationships remain refused by default. Share a file or text with Send, collect uploads with Receive and delegate access by role or user. File version history, native editor widgets, delegated frontend uploads, multisite and external object storage are future scope.

== Installation ==

1. Test on a staging site first. Back up your database, stored files and encryption keys together, independently of FileWarden.
2. Install the supplied ZIP through Plugins > Add New > Upload Plugin, or replace the existing plugin through WordPress.
3. Activate FileWarden. On the Plugins screen, choose Set up FileWarden or Later. You can reopen setup from FileWarden > Settings > Storage and security. Run Diagnostic before storing confidential documents.
4. Create a folder, import a test document and check access with a separate account.
5. Use Publication to copy the generated shortcode into a WordPress Shortcode block or an Elementor Shortcode widget.

Use single-site WordPress 6.8+, PHP 8.2+ with Fileinfo, and MySQL or MariaDB with InnoDB and named locks. We target MySQL 8.0+ and MariaDB 10.11+. SQLite is unsupported. If FileWarden is paused, check the Plugins screen for instructions. PHP Sodium is required for managed encrypted storage and portable backups. ZIP and DOM/XML support are required to inspect Office/archive files. Imagick is not required. Managed storage requires an HTTPS uploads URL and a web server that denies direct requests to the protected folder. The same check applies to the managed workspace for portable backups.

== Privacy and external services ==

Storage checks send anonymous HTTPS requests to the site's configured uploads URL, which may be on a separate media host. FileWarden uses temporary probe files for these checks. Configure private media delivery before importing documents.

Optional notifications use WordPress mail or an HTTPS webhook endpoint selected by the administrator. Check the recipients, endpoint and their privacy terms before enabling delivery. The included PDF viewer runs locally.

== Source code ==

FileWarden source and guides: https://github.com/MikaPST/filewarden
The viewer uses the local PDF.js 6.5.438 distribution from Mozilla. Upstream source: https://github.com/mozilla/pdf.js/tree/v6.5.438
The packaged assets/pdfjs/README.md lists the distribution archive, integrity value and build files. See docs/LICENSING.md for component notices.

== Frequently Asked Questions ==

= How do I update a site with an existing managed library? =
Keep the database, encryption keys and original files together. Pause writes, check free space for a second copy, and open Settings > Storage and security. If prompted, use Copy and verify files. Wait for verification, reload and test access before resuming writes. Keep the original folder protected. It is not kept in sync after migration. Custom document folders remain in place.

= How do I change the interface language? =
Choose Automatic, French or English under Settings > General. Automatic follows the site language. The directory package uses WordPress language packs. If the French pack is missing, English remains available. Check Dashboard > Updates for translations.

= Are all storage modes encrypted at rest? =
Managed storage encrypts documents and requires verified anonymous HTTPS denial. Custom storage outside the web root encrypts new files by default. Existing unencrypted files can be reviewed and converted in Settings. Portable backup packages are encrypted in both modes. A public Media Library source remains public after FileWarden imports a private copy.

= Can preview prevent saving a document? =
No. Viewing and downloading share the read permission. Preview is not DRM.

= What happens when access rules are excluded from a backup? =
Restored content becomes private and reserved to administration, subject to the explicit global-read capability. No source user accounts or WordPress role privileges are created. Review the selected contents and destination before restoring.

= Is the release production-certified? =
No. Automated checks do not replace hosting, security, accessibility and recovery acceptance. Test on a staging site and verify that you can restore a backup before using confidential documents.

= How do I report a security issue? =
Use private GitHub vulnerability reporting at https://github.com/MikaPST/filewarden/security/advisories/new . Do not post sensitive documents or exploitation details in a public issue.

== Changelog ==

= 1.1.0 =
* Verify database requirements in the setup wizard. Review and convert eligible WordPress tables individually in Diagnostic.
* Move existing managed files into protected WordPress uploads with an administrator-confirmed, resumable copy and verification.
* Improve activation checks, temporary sharing links, request validation, translation loading and page-specific scripts and styles.

= 1.0.1 =
* Library: accessible subfolder cards, a parent folder link, and faster folder listings and searches.
* Viewer: shared toolbar for admin previews and standalone views, a single close button, and faster PDF startup.
* Publication and Send: less background browser work and cancellation of obsolete document-picker requests.
* Settings: clearer layout for temporary IP blocking. Removed the development notice from the Library.

= 1.0.0 =
* First stable release based on RC5, with guided setup and encryption by default in custom private storage.

== Upgrade Notice ==

= 1.1.0 =
Back up the database, keys and files together. Pause writes, allow space for a second copy, and complete any managed storage migration in Settings > Storage and security.

= 1.0.1 =
Back up the WordPress database and storage together before updating. This release improves Library navigation, previews and performance.

= 1.0.0 =
Back up the WordPress database and storage together. Existing RC5 settings and stored documents are retained.
