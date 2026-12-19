<?php
/** Synthetic authorized and restricted resources on a disposable loopback installation. */
use FileWarden\{AuditService, DocumentService, FolderReference, PermissionService, Repository, StorageService};

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || '1' !== getenv( 'FILEWARDEN_TESTING' )
	|| '127.0.0.1' !== wp_parse_url( home_url(), PHP_URL_HOST ) || ! str_contains( DB_NAME, 'assets' )
	|| realpath( ABSPATH . '..' ) !== realpath( getenv( 'FW_TEST_ROOT' ) ) ) {
	exit( 1 );
}
wp_set_current_user( 1 );
$repository = new Repository();
$storage    = new StorageService( FILEWARDEN_STORAGE_DIR, array( ABSPATH ), true );
$service    = new DocumentService( $repository, new PermissionService( array( $repository, 'folder' ) ), $storage, new AuditService() );
$public     = $service->create_folder( 'FileWarden Demo', 0, array( 'type' => 'public' ) );
$restricted = $service->create_folder( 'Internal', 0, array( 'type' => 'roles', 'roles' => array( 'administrator' ) ) );
$ids        = array( 'public_folder_id' => $public, 'folder' => FolderReference::uuid( $public ), 'private' => FolderReference::uuid( $restricted ) );
$pdf        = "%PDF-1.4\n";
$offsets    = array();
$stream     = "0.1 0.2 0.4 rg 50 700 400 40 re f\n";
foreach ( array(
	'<< /Type /Catalog /Pages 2 0 R >>',
	'<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
	'<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << >> /Contents 4 0 R >>',
	'<< /Length ' . strlen( $stream ) . " >>\nstream\n" . $stream . 'endstream',
) as $i => $object ) {
	$offsets[] = strlen( $pdf );
	$pdf      .= ( $i + 1 ) . " 0 obj\n" . $object . "\nendobj\n";
}
$xref = strlen( $pdf );
$pdf .= "xref\n0 5\n0000000000 65535 f \n";
foreach ( $offsets as $offset ) {
	$pdf .= sprintf( "%010d 00000 n \n", $offset );
}
$pdf .= "trailer\n<< /Size 5 /Root 1 0 R >>\nstartxref\n" . $xref . "\n%%EOF\n";
$png = base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=', true );
foreach ( array( 'pdf' => $pdf, 'png' => $png ) as $ext => $bytes ) {
	$path = wp_tempnam();
	file_put_contents( $path, $bytes );
	$key = $storage->put( $path, strlen( $bytes ) );
	unlink( $path );
	$ids[ $ext ] = wp_generate_uuid4();
	$repository->insert( 'documents', array(
		'uuid' => $ids[ $ext ], 'name' => ( 'pdf' === $ext ? 'browser-guide.pdf' : 'demo.png' ),
		'folder_id' => $public, 'storage_key' => $key, 'policy' => array( 'type' => 'inherit' ),
		'size' => strlen( $bytes ), 'mime' => 'pdf' === $ext ? 'application/pdf' : 'image/png', 'sha256' => hash( 'sha256', $bytes ),
	) );
}
$shortcode = '[filewarden folder="' . $ids['folder'] . '"]';
$ids['page'] = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Publications', 'post_content' => $shortcode . "\n\n" . $shortcode ) );
if ( ! $ids['page'] || ! file_put_contents( getenv( 'FILEWARDEN_FIXTURES' ), wp_json_encode( $ids ) ) ) {
	throw new RuntimeException( 'Cannot prepare local fixture.' );
}
