<?php
/** Build an explicit runtime allowlist; never package development tools or secrets. */
$root = dirname( __DIR__ );
$entrypoint = file_get_contents( $root . '/filewarden.php' );
if ( ! is_string( $entrypoint ) || ! preg_match( '/^ \* Version: ([0-9]+\.[0-9]+\.[0-9]+(?:-[a-zA-Z0-9]+(?:[.-][a-zA-Z0-9]+)*)?)\s*$/m', $entrypoint, $matches ) ) {
	throw new RuntimeException( 'Invalid plugin version.' );
}
$version = $matches[1];
if ( ! str_contains( $entrypoint, "define( 'FILEWARDEN_VERSION', '$version' );" ) ) {
	throw new RuntimeException( 'Plugin header and runtime versions differ.' );
}
if ( isset( $argv[1] ) && 'v' . $version !== $argv[1] ) {
	throw new RuntimeException( 'Git tag must match the plugin version: v' . $version );
}
$directory = isset( $argv[2] ) && '--wordpress-org' === $argv[2];
if ( ( isset( $argv[2] ) && ! $directory ) || isset( $argv[3] ) ) {
	throw new RuntimeException( 'Usage: php tools/build.php vVERSION [--wordpress-org]' );
}
$archive = 'filewarden-' . $version . '.zip';
$output = getenv( 'FILEWARDEN_BUILD_DIR' ) ?: $root . ( $directory ? '/build/wordpress-org' : '/build' );
if ( ! is_dir( $output ) && ! mkdir( $output, 0755 ) ) {
	throw new RuntimeException( 'Cannot create build directory.' );
}
$zip = new ZipArchive();
if ( true !== $zip->open( $output . '/' . $archive, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
	throw new RuntimeException( 'Cannot create ZIP.' );
}
$files = array( 'filewarden.php', 'uninstall.php', 'readme.txt', 'LICENSE', 'docs/LICENSING.md', 'docs/COPYRIGHT.md', 'docs/TRADEMARKS.md', 'assets/publication-frame.js', 'assets/publication.css', 'assets/media.js', 'assets/admin.js', 'assets/admin.css', 'assets/admin-controls.css', 'assets/workspace.js', 'assets/notices.js', 'assets/settings.js', 'assets/upload-queue.js', 'assets/publisher.js', 'assets/preview.js', 'assets/viewer.mjs', 'assets/viewer.css' );
foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root . '/assets/pdfjs', FilesystemIterator::SKIP_DOTS ) ) as $file ) {
	if ( $file->isFile() && ! $file->isLink() ) {
		$files[] = str_replace( '\\', '/', substr( $file->getPathname(), strlen( $root ) + 1 ) );
	}
}
foreach ( glob( $root . '/assets/icons/*.svg' ) as $file ) {
$files[] = 'assets/icons/' . basename( $file );
}
$files[] = 'assets/icons/LICENSE-lucide.txt';
$files[] = 'assets/setup.js';
$files[] = 'assets/setup.css';
$files[] = 'assets/send.js';
$files[] = 'assets/send-text.js';
$files[] = 'assets/receive.js';
$files[] = 'assets/recipient.js';
$files[] = 'assets/appearance.js';
$files[] = 'assets/library.js';
$files[] = 'assets/action-dialog.js';
$files[] = 'assets/backup.js';
$files[] = 'assets/diagnostic.js';
$files[] = 'assets/wordpress-tables.js';
$files[] = 'assets/audit-filters.js';
// The standalone download also ships manuals and offline translation catalogs.
if ( ! $directory ) {
	$files = array_merge( $files, array( 'README.md', 'docs/setup.md', 'docs/deployment.md', 'languages/filewarden-fr_FR.mo', 'languages/filewarden-fr_FR.po', 'languages/filewarden-en_US.mo', 'languages/filewarden-en_US.po' ) );
	$files[] = 'docs/backup.md';
	$files[] = 'docs/validation/v1.0.0.md';
	$files[] = 'docs/validation/v1.0.1.md';
	$files[] = 'docs/validation/v1.1.0.md';
	foreach ( array( 'frontend', 'library', 'publication' ) as $screen ) {
	    $files[] = 'docs/images/filewarden-' . $screen . '.png';
	}
	foreach ( array( 'SECURITY.md', 'CONTRIBUTING.md', 'docs/GOVERNANCE.md', 'docs/README.md', 'docs/checklist-stable.md', 'docs/security-review-rc2.md', 'docs/architecture.md', 'docs/permissions.md', 'docs/security.md', 'docs/roadmap.md', 'docs/testing.md', 'docs/languages.md', 'docs/specifications/requirements.md' ) as $guide ) {
	    $files[] = $guide;
	}
	$files[] = 'docs/releases/v' . $version . '.md';
	foreach ( array( '1.0.0-rc.2', '1.0.0-rc.3', '1.0.0-rc.4', '1.0.0-rc.5' ) as $previous_version ) {
		if ( $previous_version !== $version ) {
			$files[] = 'docs/releases/v' . $previous_version . '.md';
		}
	}
}
$files[] = 'assets/illustrations/folder-welcome.png';
$files[] = 'assets/branding/filewarden-menu-bouclier-cadenas.svg';
$files[] = 'assets/branding/filewarden-logo-512.png';
foreach ( glob( $root . '/includes/*.php' ) as $file ) {
	$files[] = 'includes/' . basename( $file );
}
foreach ( $files as $file ) {
	if ( is_link( $root . '/' . $file ) || ! is_file( $root . '/' . $file ) || ! $zip->addFile( $root . '/' . $file, 'filewarden/' . $file ) ) {
		throw new RuntimeException( 'Missing or unreadable runtime file: ' . $file );
	}
}
if ( ! $zip->close() ) {
	throw new RuntimeException( 'ZIP finalization failed.' );
}
echo "Created $output/$archive\n";
