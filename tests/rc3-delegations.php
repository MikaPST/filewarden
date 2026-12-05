<?php
/** Run only in a disposable RC3 WordPress installation. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || '1' !== getenv( 'FILEWARDEN_TESTING' ) || ! str_contains( DB_NAME, 'rc3' ) ) {
	exit( 1 );
}
function fw_rc3_expect( $condition, $message ) {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}
wp_set_current_user( 1 );
$repo = new FileWarden\Repository();
$permissions = new FileWarden\PermissionService( array( $repo, 'folder' ) );
$storage = new FileWarden\StorageService( FILEWARDEN_STORAGE_DIR, array( ABSPATH ), true );
$service = new FileWarden\DocumentService( $repo, $permissions, $storage, new FileWarden\AuditService() );
$suffix = wp_generate_password( 6, false );
$folder = $service->create_folder( 'RC3 private ' . $suffix, 0, array( 'type' => 'roles', 'roles' => array( 'administrator' ) ) );
$public = $service->create_folder( 'RC3 shared ' . $suffix, 0, array( 'type' => 'public' ) );
$id = wp_insert_user( array( 'user_login' => 'rc3_' . wp_generate_password( 12, false ), 'user_pass' => wp_generate_password(), 'role' => 'subscriber' ) );
fw_rc3_expect( ! is_wp_error( $id ), 'Fixture user creation failed.' );
$bytes = 'FileWarden RC3 acceptance';
$temp = wp_tempnam();
file_put_contents( $temp, $bytes );
$key = $storage->put( $temp, strlen( $bytes ) );
unlink( $temp );
$uuid = wp_generate_uuid4();
$repo->insert( 'documents', array( 'uuid' => $uuid, 'name' => 'rc3.txt', 'folder_id' => $folder, 'policy' => array( 'type' => 'inherit' ), 'storage_key' => $key, 'size' => strlen( $bytes ), 'mime' => 'text/plain', 'sha256' => hash( 'sha256', $bytes ) ) );
wp_set_current_user( $id );
fw_rc3_expect( ! FileWarden\Delegations::admin(), 'Subscriber acquired Send administration.' );
update_option( 'filewarden_grants_role_subscriber', array( 'deposit' ), false );
fw_rc3_expect( FileWarden\Delegations::allows( 'deposit' ) && ! FileWarden\Delegations::allows( 'library' ), 'Deposit-only isolation failed.' );
update_option( 'filewarden_grants_user_' . $id, array( 'library', 'edit' ), false );
fw_rc3_expect( FileWarden\Delegations::allows( 'edit' ) && ! FileWarden\Delegations::allows( 'move' ), 'Individual permissions leaked.' );
fw_rc3_expect( ! $permissions->can_read( $repo->document( $uuid ), wp_get_current_user() ), 'Editing grant widened reading scope.' );
update_option( 'filewarden_grants_user_' . $id, array( 'library', 'edit', 'move', 'read_all' ), false );
FileWarden\LibraryActions::rename( $service, 'document', $uuid, 'renamed.txt' );
fw_rc3_expect( ! current_user_can( 'filewarden_manage_permissions' ), 'Edit grant gave permission management.' );
$lifecycle = new FileWarden\Lifecycle( $service );
$plan = $lifecycle->plan( $uuid, $public );
$lifecycle->transfer( 'move', $uuid, $public, 'renamed.txt', $plan['proof'] );
fw_rc3_expect( ! $permissions->can_read( $repo->document( $uuid ), new WP_User( 0 ) ), 'Moving to a public folder widened access.' );
delete_option( 'filewarden_grants_user_' . $id );
fw_rc3_expect( ! FileWarden\Delegations::allows( 'edit' ) && FileWarden\Delegations::allows( 'deposit' ), 'Revocation removed inherited rights or kept individual rights.' );
delete_option( 'filewarden_grants_role_subscriber' );
fw_rc3_expect( FileWarden\Delegations::allows( 'send' ) && ! FileWarden\Send::library_allowed() && ! FileWarden\Receive::can_manage(), 'Default permissions incorrect.' );
update_option( 'filewarden_grants_user_' . $id, array( 'send_library' ), false );
fw_rc3_expect( FileWarden\Send::library_allowed() && ! $permissions->can_read( $repo->document( $uuid ), wp_get_current_user() ), 'Library selection bypassed reading rights.' );
update_option( 'filewarden_grants_user_' . $id, array( 'send_library', 'send_off' ), false );
fw_rc3_expect( ! FileWarden\Send::allowed() && ! FileWarden\Send::library_allowed(), 'Library selection allowed without Send.' );
delete_option( 'filewarden_grants_user_' . $id );
wp_set_current_user( 0 );
fw_rc3_expect( ! FileWarden\Delegations::allows( 'deposit' ), 'Anonymous deposit granted.' );
if ( ! username_exists( 'rc3_portal_member' ) ) {
	wp_insert_user( array( 'user_login' => 'rc3_portal_member', 'user_pass' => 'disposable-rc3-local', 'role' => 'subscriber' ) );
}
wp_set_current_user( 1 );
$sample = wp_tempnam();
file_put_contents( $sample, $bytes );
$sample_key = $storage->put( $sample, strlen( $bytes ) );
unlink( $sample );
$repo->insert( 'documents', array( 'uuid' => wp_generate_uuid4(), 'name' => 'member-readable.txt', 'folder_id' => $public, 'policy' => array( 'type' => 'roles', 'roles' => array( 'subscriber' ) ), 'storage_key' => $sample_key, 'size' => strlen( $bytes ), 'mime' => 'text/plain', 'sha256' => hash( 'sha256', $bytes ) ) );
WP_CLI::success( 'Delegated permissions, inherited rights, restricted transfer and revocation verified.' );
