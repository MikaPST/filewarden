<?php
/** WP-CLI eval-file against disposable RC4 and RC5 installs. */
if ( '1' !== getenv( 'FILEWARDEN_TESTING' ) ) {
	throw new RuntimeException( 'Disposable fixture required.' );
}
$hooks = $GLOBALS['wp_filter']['admin_post_filewarden_admin']->callbacks[10];
$controller = reset( $hooks )['function'][0];
$service = ( new ReflectionProperty( $controller, 'service' ) )->getValue( $controller );
$storage = $service->storage;
$fixture = getenv( 'FW_TEST_ROOT' );
$phase = getenv( 'FW_TEST_PHASE' );
$payload = str_repeat( 'FileWarden migration RC4 ', 7222 );
$size = strlen( $payload );
$assert = static function ( $ok, $why ) {
	if ( ! $ok ) {
		throw new RuntimeException( $why );
	}
};
if ( 'rc4' === $phase ) {
	file_put_contents( $fixture . '/fixture.txt', $payload );
	$ids = array();
	for ( $i = 0; $i < 6; ++$i ) {
		$id = $storage->put( $fixture . '/fixture.txt', $size );
		$assert( file_get_contents( $storage->path( $id ) ) === $payload, 'RC4 stock bytes' );
		$ids[] = $id;
	}
	$managed = new FileWarden\ManagedStorage();
	// The hosting HTTPS probe is covered separately; this fixture verifies RC4 object-format compatibility.
	( new ReflectionProperty( $managed, 'verified' ) )->setValue( $managed, true );
	$backend = new FileWarden\StorageService( '', array( ABSPATH ), false, $managed );
	update_option( 'fw_fixture_managed', $backend->put( $fixture . '/fixture.txt', $size ) );
	update_option( 'fw_fixture_ids', $ids );
	update_option( 'filewarden_grants_role_editor', array( 'send', 'receive' ) );
} else {
	$assert( ! get_option( 'filewarden_first_setup' ), 'Existing site redirected' );
	$managed = new FileWarden\ManagedStorage();
	$backend = new FileWarden\StorageService( '', array( ABSPATH ), false, $managed );
	if ( class_exists( FileWarden\StorageMigration::class ) ) {
		wp_set_current_user( 1 );
		$assert( FileWarden\StorageMigration::pending(), 'Managed migration not detected' );
		FileWarden\StorageMigration::advance( $backend );
		$assert( ! FileWarden\StorageMigration::pending(), 'Managed migration incomplete' );
	} else {
		( new ReflectionProperty( $managed, 'verified' ) )->setValue( $managed, true );
	}
	$managed_id = get_option( 'fw_fixture_managed' );
	$handle = $backend->open( $managed_id, $size );
	$assert( stream_get_contents( $handle ) === $payload, 'Existing managed ciphertext changed' );
	fclose( $handle );
	$backend->remove( $managed_id );
	$ids = get_option( 'fw_fixture_ids' );
	$check = static function ( $id ) use ( $storage, $assert, $size, $payload ) {
		$in = $storage->open( $id, $size );
		$assert( stream_get_contents( $in ) === $payload, 'Content mismatch' );
		fclose( $in );
	};
	foreach ( $ids as $id ) {
		$check( $id );
	}
	$new = $storage->put( $fixture . '/fixture.txt', $size );
	$assert( str_ends_with( $storage->path( $new ), '.bin' ) && ! str_contains( file_get_contents( $storage->path( $new ) ), 'FileWarden migration' ), 'Plaintext new file' );
	$check( $new );
	// Verify interrupted conversion retains the original when the replacement is damaged.
	$first = $storage->legacy( 1 )[0];
	$legacy = $storage->root() . '/' . $first;
	file_put_contents( $legacy . '.bin', 'invalid staging bytes' );
	try {
		$storage->migrate_batch();
		throw new LogicException( 'Damaged replacement accepted' );
	} catch ( RuntimeException $error ) {
		$assert( file_get_contents( $legacy ) === $payload, 'Original lost during failed conversion' );
	}
	unlink( $legacy . '.bin' );
	$storage->migrate_batch();
	$assert( 1 === count( $storage->legacy() ), 'Bounded migration' );
	$storage->migrate_batch();
	$storage->migrate_batch();
	foreach ( $ids as $id ) {
		$check( $id );
		$assert( ! file_exists( $storage->root() . '/' . $id ), 'Legacy copy retained' );
	}
	update_option( 'filewarden_clear_path', $storage->root() );
	$raw = $storage->put( $fixture . '/fixture.txt', $size );
	$assert( file_get_contents( $storage->path( $raw ) ) === $payload, 'Explicit exception' );
	$check( $new );
	delete_option( 'filewarden_clear_path' );
	$storage->remove( $raw );
	foreach ( array_merge( $ids, array( $new ) ) as $id ) {
		$storage->remove( $id );
	}
	$assert( get_option( 'filewarden_grants_role_editor' ) === array( 'send', 'receive' ), 'Role regression' );
}
echo "PASS $phase storage on installed WordPress\n";
