<?php
/** WP-CLI integration on disposable sites, including a real upgrade from the previous package. */
use FileWarden\{BackupJobs, BackupService, ManagedStorage, StorageMigration, StorageService, PrivateStorage, Lifecycle, Send, Receive};

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || '1' !== getenv( 'FILEWARDEN_TESTING' ) || '127.0.0.1' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit( 1 );
}
wp_set_current_user( 1 );
$phase = getenv( 'FW_TEST_PHASE' );
$hooks = $GLOBALS['wp_filter']['admin_post_filewarden_admin']->callbacks[10];
$controller = reset( $hooks )['function'][0];
$service = ( new ReflectionProperty( $controller, 'service' ) )->getValue( $controller );
$storage = $service->storage;
$fixture = getenv( 'FW_TEST_ROOT' );
$target = wp_upload_dir( null, false )['basedir'] . '/filewarden/private';
$old = $storage instanceof PrivateStorage ? FILEWARDEN_STORAGE_DIR : WP_CONTENT_DIR . '/filewarden-storage';
$check = static function ( $ok, $why ) {
	if ( ! $ok ) {
		throw new LogicException( $why );
	}
};
$reject = static function ( $work, $why ) {
	try {
		$work();
	} catch ( RuntimeException | DomainException $e ) {
		return;
	}
	throw new LogicException( $why );
};
$payload = "%PDF-1.4\n" . str_repeat( 'FileWarden Demo document ', 6101 ) . "\n%%EOF\n";
$source = $fixture . '/fixture.pdf';
file_put_contents( $source, $payload );
$size = strlen( $payload );
if ( 'fresh' === $phase ) {
	foreach ( array( 'missing', 'leak', 'redirect' ) as $mode ) {
		file_put_contents( $fixture . '/webmode', $mode );
		$reject( fn() => $storage->put( $source, $size ), 'Accepted bad HTTPS response ' . $mode );
		$check( ! get_option( ManagedStorage::OPTION ) && ! glob( $target . '/*.bin' ) && ! glob( dirname( $target ) . '/*.bin' ), 'Leaked witness or generated a key' );
	}
	unlink( $fixture . '/webmode' );
	$invalid = static function ( $uploads ) {
		$uploads['baseurl'] = 'http://example.test/media';
		return $uploads;
	};
	add_filter( 'upload_dir', $invalid, 99 );
	$reject( fn() => $storage->root(), 'Unsafe protocol' );
	remove_filter( 'upload_dir', $invalid, 99 );
	$key = $storage->put( $source, $size );
	$check( realpath( $target ) === $storage->root() && ! file_exists( $old ), 'Wrong storage root' );
	$check( ! str_contains( file_get_contents( $storage->path( $key ) ), 'Demo document' ), 'Clear stored bytes' );
	$check( stream_get_contents( $storage->open( $key, $size ) ) === $payload && StorageMigration::occupied(), 'Fresh read or path guard' );
	file_put_contents( $fixture . '/webmode', 'archives' );
	$reject( fn() => $storage->workspace(), 'Backup route public despite bin denial' );
	unlink( $fixture . '/webmode' );
	$check( realpath( $target ) === $storage->workspace(), 'Archive route verification' );
	$master = get_option( ManagedStorage::OPTION );
	delete_option( ManagedStorage::OPTION );
	$reject( fn() => $storage->put( $source, $size ), 'Lost encryption key replaced' );
	$check( false === get_option( ManagedStorage::OPTION ), 'Created a different key' );
	add_option( ManagedStorage::OPTION, $master, '', false );
	rename( $target, $target . '-held' );
	$reject( fn() => ( new ManagedStorage() )->root(), 'Blank root accepted after move' );
	$check( is_file( $target . '-held/' . $key . '.bin' ), 'Source damaged' );
	WP_CLI::success( 'Fresh filtered media root, encrypted read, configuration guards, HTTPS failures, key loss and missing store.' );
	return;
}
if ( 'original' === $phase ) {
	delete_option( 'filewarden_first_setup' );
	$folder = $service->create_folder( 'Restricted', 0, array( 'type' => 'authenticated' ) );
	$objects = array();
	for ( $i = 0; $i < 25; ++$i ) {
		$key = $storage->put( $source, $size );
		$check( realpath( $old ) === $storage->root(), 'Not a legacy installation' );
		$objects[ $key ] = hash_file( 'sha256', $storage->path( $key ) );
		if ( $i < 2 ) {
			$uuid = wp_generate_uuid4();
			$service->repository->insert( 'documents', array( 'uuid' => $uuid, 'folder_id' => $folder, 'name' => "test-$i.pdf", 'storage_key' => $key, 'mime' => 'application/pdf', 'size' => $size, 'sha256' => hash( 'sha256', $payload ), 'policy' => array( 'type' => 'inherit' ) ) );
			if ( $i ) {
				( new Lifecycle( $service ) )->trash( $uuid );
			}
		} elseif ( 2 === $i ) {
			add_option( Send::PREFIX . wp_generate_uuid4(), wp_json_encode( array( 'upload' => array( 'storage_key' => $key, 'size' => $size ) ) ), '', false );
		} elseif ( 3 === $i ) {
			add_option( Receive::PREFIX . wp_generate_uuid4(), wp_json_encode( array( 'files' => array( array( 'key' => $key, 'size' => $size ) ) ) ), '', false );
		}
	}
	$job = BackupService::start( $service, 'backup', bin2hex( random_bytes( 20 ) ) );
	update_option( 'fw_test_before', array( $objects, hash( 'sha256', get_option( ManagedStorage::OPTION ) ), $job['id'] ), false );
	WP_CLI::success( 'Original encrypted objects, trash, Send and Receive references, interrupted backup.' );
	return;
}
list( $objects, $fingerprint, $job ) = get_option( 'fw_test_before' );
if ( 'migrate' === $phase || 'custom' === $phase ) {
	$reject( fn() => $storage->workspace(), 'Initial automatic switchover' );
	wp_set_current_user( 0 );
	$reject( fn() => StorageMigration::advance( $storage ), 'Anonymous migration' );
	$member = wp_insert_user( array( 'user_login' => 'filewarden_member_' . wp_rand(), 'user_pass' => wp_generate_password(), 'role' => 'subscriber' ) );
	$check( ! is_wp_error( $member ), 'Test user creation' );
	wp_set_current_user( $member );
	$reject( fn() => StorageMigration::advance( $storage ), 'Subscriber migration' );
	wp_get_current_user()->add_cap( 'filewarden_manage_settings' );
	$reject( fn() => StorageMigration::advance( $storage ), 'Settings delegation without WordPress administration' );
	wp_set_current_user( 1 );
	WP_CLI::success( 'Anonymous, subscriber and settings-only migration refused.' );
	if ( 'migrate' === $phase ) {
		$master = get_option( ManagedStorage::OPTION );
		delete_option( ManagedStorage::OPTION );
		$reject( fn() => $storage->put( $source, $size ), 'Lost key replaced during upgrade' );
		$check( ! get_option( ManagedStorage::OPTION ), 'Generated key' );
		$reject( fn() => StorageMigration::advance( $storage ), 'Migration without key' );
		add_option( ManagedStorage::OPTION, bin2hex( random_bytes( 32 ) ), '', false );
		$reject( fn() => StorageMigration::advance( $storage ), 'Migration with different key' );
		$check( false === get_option( StorageMigration::OPTION ), 'Invalid key pinned' );
		update_option( ManagedStorage::OPTION, $master, false );
		$missing = $old . '/' . array_keys( $objects )[3] . '.bin';
		rename( $missing, $fixture . '/held' );
		$reject( fn() => StorageMigration::advance( $storage ), 'Missing Receive object accepted' );
		rename( $fixture . '/held', $missing );
		$conflict = $target . '/' . array_key_first( $objects ) . '.bin';
		file_put_contents( $conflict, 'collision' );
		$reject( fn() => StorageMigration::advance( $storage ), 'Conflict accepted' );
		$check( 'collision' === file_get_contents( $conflict ), 'Collision overwritten' );
		unlink( $conflict );
	}
	$progress = StorageMigration::advance( $storage );
	if ( 'migrate' === $phase ) {
		$check( 'copy' === $progress['phase'], 'Unbounded batch' );
		$reject( fn() => $storage->root(), 'Partial migration exposed' );
		$state = get_option( StorageMigration::OPTION );
		$first = glob( $target . '/*.bin' )[0];
		$mtime = filemtime( $first );
		touch( $first, $mtime - 60 );
		clearstatcache();
		$reject( fn() => StorageMigration::advance( $storage ), 'Changed checkpoint prefix accepted' );
		touch( $first, $mtime );
		clearstatcache();
		file_put_contents( $target . '/.filewarden-' . $state['id'] . '.part.bin', 'simulated crash' );
	}
	while ( 'copy' === $progress['phase'] ) {
		$progress = StorageMigration::advance( $storage );
	}
	$reject( fn() => StorageMigration::advance( $storage ), 'Replay' );
	WP_CLI::success( 'Protected migration, resume and replay guards.' );
	return;
}
if ( 'verify' !== $phase ) {
	throw new LogicException( 'Unknown phase.' );
}
$check( realpath( $target ) === $storage->workspace(), 'Workspace mismatch' );
$check( $fingerprint === hash( 'sha256', get_option( ManagedStorage::OPTION ) ), 'Key replaced' );
foreach ( $objects as $key => $hash ) {
	$check( $hash === hash_file( 'sha256', $old . '/' . $key . '.bin' ) && $hash === hash_file( 'sha256', $storage->path( $key ) ), 'Ciphertext changed' );
	$check( $payload === stream_get_contents( $storage->open( $key, $size ) ), 'Plaintext changed' );
}
$check( realpath( $storage instanceof PrivateStorage ? $old : $target ) === $storage->root(), 'Document root mismatch' );
$check( 'working' === BackupJobs::load( $service, $job )['status'], 'Missing backup' );
do {
	$status = BackupService::tick( $service, $job );
} while ( 'working' === $status['status'] );
$check( 'ready' === $status['status'], 'Job recovery' );
$new = $storage->put( $source, $size );
$check( stream_get_contents( $storage->open( $new, $size ) ) === $payload, 'Post-migration upload' );
if ( ! ( $storage instanceof PrivateStorage ) ) {
	$check( ! file_exists( $old . '/' . $new . '.bin' ), 'New write into old root' );
	$last = array_key_last( $objects );
	$storage->remove( $last );
	$reject( fn() => $storage->open( $last, $size ), 'Resurrected deleted object from old root' );
	$check( file_exists( $old . '/' . $last . '.bin' ), 'Original removed' );
}
WP_CLI::success( 'All 25 originals and ciphertexts identical, reads authenticated, master key unchanged, interrupted backup completed.' );
