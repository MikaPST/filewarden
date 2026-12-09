<p align="center"><img src="assets/branding/filewarden-logo-512.png" alt="FileWarden logo" width="128" /></p>

<h1 align="center">FileWarden</h1>
<p align="center"><strong>Your files. Your control.</strong><br />Private document management and controlled folder publishing for WordPress.</p>

<p align="center"><a href="README.md">Français</a> · <strong>English</strong><br />
<a href="https://github.com/MikaPST/filewarden/releases/tag/v1.0.0">Download the stable release</a> · <a href="https://filewarden.org/docs/index.en.html">Documentation</a> · <a href="docs/validation/v1.0.0.md">Validation report</a></p>

FileWarden is an open-source WordPress plugin for organizing private documents, publishing a folder on a page, sharing files through temporary links and collecting files from partners. The files stay on your server. You decide who can read them.

**[Download the installable 1.0.0 ZIP](https://github.com/MikaPST/filewarden/releases/download/v1.0.0/filewarden-1.0.0.zip)** · [Release notes and SHA-256 checksum](https://github.com/MikaPST/filewarden/releases/tag/v1.0.0) · [Project guides](https://filewarden.org/docs/index.en.html)

## What you can do

| Task | Where to go in FileWarden |
|---|---|
| Organize and find documents | **Library** stores files in folders and subfolders. Search for a document, preview a PDF, JPEG or PNG, or recover an item from the trash. |
| Display a folder on a WordPress page | **Publication** generates a shortcode. Paste it into the **Shortcode** block in Gutenberg or the **Shortcode** widget in Elementor. The list or grid shows the documents each visitor can read. |
| Share a file or text | **Send** creates a temporary link with an expiry date, an access limit and an optional password. Share a file from your computer, text or, with the additional permission, a document from your library. |
| Collect files from a partner | **Receive** creates a private upload link. Set a storage capacity, file count and expiry date. The file count is cumulative over the lifetime of the deposit, even after you move files into the library. |

## FileWarden in action

![Slideshow — Document library, Published folder, Download with Send, Upload with Receive](https://raw.githubusercontent.com/MikaPST/filewarden/main/docs/images/tour/filewarden-en.gif)

Open a full-size screenshot · [Document library](https://github.com/MikaPST/filewarden/blob/main/docs/images/tour/library-en.png) · [Published folder](https://github.com/MikaPST/filewarden/blob/main/docs/images/tour/publication-en.png) · [Download with Send](https://github.com/MikaPST/filewarden/blob/main/docs/images/tour/send-en.png) · [Upload with Receive](https://github.com/MikaPST/filewarden/blob/main/docs/images/tour/receive-en.png)

## Install and configure

1. Use a **single-site WordPress installation running 6.8 or later**, with **PHP 8.2 or later** and HTTPS. Download the installable ZIP above.
2. In **Plugins → Add Plugin → Upload Plugin**, select the ZIP, install it and activate FileWarden.
3. In the setup wizard, select managed storage or a private directory outside the web root. Choose the features, permissions and notifications for your site. You can reopen the wizard under **FileWarden → Settings → Storage and security**.
4. Check storage in **Diagnostics**. Upload a first document and open its page as an authorized user and then as a visitor to check the effective permissions.

To **update** an installation, back up the database, storage directory and WordPress configuration together. Upload the official ZIP and confirm replacement of the installed plugin. [Installation guide](docs/setup.md) · [Deployment guide](docs/deployment.md)

## Storage, permissions and backups

- **Encryption.** Both storage modes encrypt new files by default. Managed storage checks its isolation over HTTPS. Administrators can explicitly allow unencrypted writes in a custom private directory. Back up the database containing the key along with the files.
- **Permissions.** Ordinary access to a document depends on its rules and those of every parent folder. A file marked public inside a restricted folder inherits that restriction. Send and Receive permissions can be delegated by role or by member. [Permissions guide](docs/permissions.md)
- **Notifications and audit.** Choose events independently for email and signed HTTPS webhooks. Use the audit log to review recorded operations. [Project security](docs/security.md)
- **Restore.** A portable backup containing library data requires an empty destination library, including the trash. An archive containing only settings or appearance can be restored to an existing library. Portable backups exclude Send links and Receive deposits. [Backup and restore guide](docs/backup.md)

## Contribute and get help

Read the [contribution guidelines](CONTRIBUTING.md), [testing guide](docs/testing.md) and [continuous integration results](https://github.com/MikaPST/filewarden/actions/workflows/ci.yml). For a reproducible problem, [open an issue](https://github.com/MikaPST/filewarden/issues). For a vulnerability, use [private reporting](https://github.com/MikaPST/filewarden/security/advisories/new). [Security policy](SECURITY.md)

FileWarden is free, maintained by **Michaël PASTOR** and distributed under [GPL-2.0-or-later](LICENSE). [Project website](https://filewarden.org) · [Governance](docs/GOVERNANCE.md) · [Credits and third-party licenses](docs/LICENSING.md) · [Support the project](https://github.com/sponsors/MikaPST)
