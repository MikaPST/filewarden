<p align="center"><img src="assets/branding/filewarden-logo-512.png" alt="FileWarden logo" width="128" /></p>

<h1 align="center">FileWarden</h1>
<p align="center"><strong>Your files. Your control.</strong><br />Private document management and controlled folder publishing for WordPress.</p>

<p align="center"><a href="README.md">Français</a> · <strong>English</strong><br />
<a href="https://github.com/MikaPST/filewarden/releases/tag/v1.0.0-rc.3">Download RC3</a> · <a href="docs/README.md">Documentation</a> · <a href="docs/security-review-rc2.md">Validation report</a></p>

## About the project

FileWarden is a **free, open-source, GPL-2.0-or-later** WordPress plugin for organising private document libraries and publishing folders according to visitor permissions. It uses local private storage and a bundled viewer, without sending documents to a third-party preview service.

**Current candidate: 1.0.0-rc.3.** This prerelease is intended for preproduction acceptance. It is not a stable release or an independent security certification. Follow the [stable-readiness checklist](docs/checklist-stable.md).

## Screenshots

**Public interface — document grid, navigation and controlled access**

![FileWarden public interface with three demonstration documents](docs/images/filewarden-frontend.png)

| Library in WordPress | Publication and public appearance |
|---|---|
| ![FileWarden library administration](docs/images/filewarden-library.png) | ![FileWarden palettes and live preview](docs/images/filewarden-publication.png) |

Actual RC2 screenshots from a local WordPress installation using demonstration documents. Click an image to enlarge it.

## Available features

| Area | Included functionality |
|---|---|
| Library | Nested folders, local uploads and Media Library copies, direct rename, type icons and reviewed bulk actions. |
| Search | Authorised name/description search, filters and column sorting. |
| Document details | Private optional descriptions up to 400 Unicode characters, metadata, preview and protected download. |
| Duplicates | Exact-content detection among readable documents, followed by confirmation of an independent copy; no replacement of the original. |
| Permissions | Public, signed-in or selected-role policies; intersection of file, ancestor and retained restrictions, with effective-access explanations. |
| Trash | Retention, search, restore and reviewed permanent deletion. |
| Publication | Shortcodes in existing WordPress/Elementor shortcode blocks/widgets, list/grid views, breadcrumbs and denied-access layouts. |
| Public appearance | Five preset palettes including dark and Terracotta, custom colours, public name and PNG/JPEG logo, desktop/mobile preview. |
| Sign-in | Native WordPress login, a custom HTTP(S) URL or an identified Elementor popup with WordPress fallback. |
| Audit and diagnostics | Event filters/exports, optional expiring IP collection, storage/crypto/database checks and voluntary table conversion assistance. |
| Backup | Authenticated encrypted full/custom exports, cross-installation restore, selected components and controlled identity/access mappings. |
| Languages | French and English interfaces with an independent plugin language setting. |

Logical links survive rename and move. Copies receive independent identities and storage. File icon availability does not expand the strict import allowlist.

## Security model

Access checks run on the server for content, metadata and mutations. A public file policy never bypasses a restricted ancestor. Global reading and modification capabilities are separate.

Managed storage uses Sodium authenticated encryption, a key kept separately from document files, and verified anonymous HTTPS denial. An explicitly configured outside-webroot backend keeps its existing format: being outside the web root does not itself encrypt stored bytes. Portable backups are encrypted in both modes using Argon2id and Sodium secretstream.

Imports check extension, MIME, size, provenance and content. ZIP/Office inspections are bounded; macros and active content remain restricted. Validated static SVG and structurally bounded WDP images are permitted only inside Office media paths. Transactional mutations coordinate required audit writes; settings require a transactional WordPress options table. No automatic table conversion is performed.

Preview is not DRM. An authorised reader can save bytes. Public Media Library originals remain public after a private copy is imported. Read the [security model](docs/security.md), [permissions guide](docs/permissions.md) and [security policy](SECURITY.md).

## Requirements and installation

- Single-site WordPress **6.8+**, PHP **8.2+** and Fileinfo.
- Native PHP Sodium for managed encrypted storage and portable backups; ZIP/DOM/XML for relevant archive formats. Imagick is not required.
- MySQL 8 / MariaDB 10.11 targets; InnoDB for FileWarden tables and the WordPress options table when changing settings. Restore checks additional required tables.
- HTTPS, protected storage and temporary files, actual hosting/cache/alias verification.
- Elementor is optional; Elementor Pro must be available on the containing page for popup sign-in.

1. Back up your preproduction site, database, configuration and storage keys independently.
2. Download the installable **filewarden ZIP attached to the release**, rather than GitHub's automatic source-code archive.
3. Install through WordPress **Plugins → Add New → Upload Plugin** and activate.
4. Run **Settings → Diagnostics**, create a folder and import a synthetic test document.
5. Verify access with authorised and unauthorised accounts, then copy the generated shortcode from **Publication** into an existing WordPress/Elementor shortcode block or widget.

For upgrades, replace the plugin through WordPress without uninstalling it. Code and persistent documents are separate. A code downgrade alone is not a complete rollback strategy. [Setup](docs/setup.md) · [Deployment](docs/deployment.md) · [Backup and recovery](docs/backup.md). The detailed guides are currently primarily in French.

## Formats and limits

Strict imports support PDF, JPEG/JPG, PNG, TXT, CSV, inspected ZIPs and DOCX/XLSX/PPTX/ODT/ODS/ODP. Integrated previews support PDF/JPEG/PNG. Other documents are protected attachments. The advanced all-format exception is off by default and requires audited confirmation; refused content becomes an opaque attachment without active preview.

Defaults: 50 MB per import, 30-day trash retention, 365-day audit retention and IP collection disabled. If enabled, IP retention defaults to 30 days. Upload limits also depend on PHP/hosting. Portable backups have separate bounds: 10,000 rows per table, a 4 MiB manifest, 256 MiB per document and one-hour jobs. Library restoration requires an empty destination, including trash; configuration-only restore is separate.

## Validation and project structure

The [GitHub workflow](https://github.com/MikaPST/filewarden/actions/workflows/ci.yml) defines PHP 8.2/8.3/8.4, WordPress minimum/current, MySQL, unit/JS, installed-ZIP, browser and migration checks. Inspect the actual run and revision; a defined matrix is not proof it has passed.

Local RC2 results include **153 PHP tests / 631 assertions**, **8 JavaScript tests**, **97 offensive HTTP checks**, and **13 integrity/fault scenarios** on WordPress 6.8 and 7.1.5 for the latter. Encrypted cross-installation restoration verified descriptions and document bytes. Local Plugin Check CLI reported zero errors/warnings.

The [validation report](docs/security-review-rc2.md) records scope, environments, fixes and limitations. These are development tests, not an independent pentest. The remote PCP Performance GUI interruption remains indeterminate, separately from CLI results. Hosting acceptance, independent review and remaining [stable gates](docs/checklist-stable.md) still apply.

| Directory | Purpose |
|---|---|
| `includes/` | WordPress services, permissions, storage, audit, publication and migration. |
| `assets/` | Administration/public UI, approved artwork and bundled PDF.js. |
| `tests/` | Unit, disposable integration, HTTP, browser and adversarial regressions. |
| `tools/` | Package, translation and documentation verification tools. |
| `docs/` | User/developer guides, release notes and version-specific evidence. |
| `.github/` | Quality/release workflows and contribution templates. |

## Roadmap and contributions

The RC freezes delivered functionality for validation. File versions/history, dedicated native blocks/widgets, delegated public uploads, tags/categories, bulk ZIP downloads, S3/MinIO and multisite are future work without committed dates. See the [roadmap](docs/roadmap.md) and [scope](docs/specifications/requirements.md).

Use [GitHub Issues](https://github.com/MikaPST/filewarden/issues) for ordinary bugs and proposals, and read [CONTRIBUTING.md](CONTRIBUTING.md) before submitting a patch. Suspected vulnerabilities must use [private GitHub reporting](https://github.com/MikaPST/filewarden/security/advisories/new); never attach real private documents, credentials or exploit details to a public issue.

Created and maintained by **[Michaël PASTOR](https://michael-pastor.fr)**. Project website: **[filewarden.org](https://filewarden.org)**. [GPL-2.0-or-later](LICENSE); third-party notices are retained with their resources.

## Governance and support

Michaël PASTOR maintains FileWarden. All features, including security features, remain free to self-host. Donations are optional. The project is exploring professional services. RC3 introduces temporary Send links, Receive deposits and delegated access.

[Governance](docs/GOVERNANCE.md) · [Licensing and credits](docs/LICENSING.md) · [Project identity](docs/TRADEMARKS.md) · [GitHub Sponsors](https://github.com/sponsors/MikaPST) · [Ko-fi](https://ko-fi.com/filewarden)
