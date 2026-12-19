<?php
/** Real ZIP-to-ZIP upgrade acceptance on the disposable installation only. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || '1' !== getenv( 'FILEWARDEN_TESTING' ) ) { exit( 1 ); }
$upgrade_file = getenv( 'FILEWARDEN_UPGRADE_FIXTURE' );
if ( ! $upgrade_file ) { throw new RuntimeException( 'Explicit upgrade fixture path required.' ); }
wp_set_current_user( 1 );
$repo = new FileWarden\Repository();
$permissions = new FileWarden\PermissionService( array( $repo, 'folder' ) );
$storage = class_exists( FileWarden\PrivateStorage::class )
    ? new FileWarden\PrivateStorage( FILEWARDEN_STORAGE_DIR, array( ABSPATH ), true )
    : new FileWarden\StorageService( FILEWARDEN_STORAGE_DIR, array( ABSPATH ), true );
$service = new FileWarden\DocumentService( $repo, $permissions, $storage, new FileWarden\AuditService() );
if ( 'before' === getenv( 'FILEWARDEN_UPGRADE_STAGE' ) ) {
    if ( getenv('FILEWARDEN_PREVIOUS_SCHEMA') !== get_option( 'filewarden_schema' ) || getenv('FILEWARDEN_PREVIOUS_VERSION') !== FILEWARDEN_VERSION ) { throw new RuntimeException( 'Previous ZIP did not activate the expected version and schema.' ); }
    $settings = array('filewarden_upload_mb'=>41,'filewarden_trash_days'=>17,'filewarden_audit_days'=>256,'filewarden_notification_seconds'=>20);
    if (class_exists(FileWarden\FrontendAppearance::class)) {
        $upgrade_appearance=FileWarden\FrontendAppearance::defaults();$upgrade_appearance['preset']='nature';$upgrade_appearance['colors']=FileWarden\FrontendAppearance::presets()['nature'];$upgrade_appearance['name']='Upgrade public identity';
        $settings[FileWarden\FrontendAppearance::OPTION]=$upgrade_appearance;
        $settings['filewarden_language']='fr_FR';
    }
    foreach($settings as $key=>$value) update_option($key,$value);
    $folder = $service->create_folder( 'Upgrade fixture', 0, array( 'type' => 'authenticated' ) );
    $bytes = "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\n%%EOF\n";
    $temp = tempnam( sys_get_temp_dir(), 'fw-upgrade-' ); file_put_contents( $temp, $bytes );
    $uuid = wp_generate_uuid4();
    $repo->insert( 'documents', array( 'uuid' => $uuid, 'folder_id' => $folder, 'name' => 'upgrade-fixture.pdf', 'storage_key' => $storage->put( $temp, strlen( $bytes ) ), 'mime' => 'application/pdf', 'size' => strlen( $bytes ), 'sha256' => hash( 'sha256', $bytes ), 'policy' => array( 'type' => 'inherit' ) ) );
    if ( version_compare( FILEWARDEN_VERSION, '1.0.0-rc.5', '>=' ) ) {
        $row = $repo->document( $uuid );
        if ( ! str_ends_with( $storage->path( $row['storage_key'] ), '.bin' ) ) { throw new RuntimeException( 'The upgrade fixture must use encrypted custom storage from RC5 onwards.' ); }
    }
    unlink( $temp );
    $service->audit->record('upgrade_history_fixture');
    global $wpdb;
    $audit = $wpdb->get_results("SELECT * FROM {$wpdb->prefix}filewarden_audit_logs ORDER BY id",ARRAY_A);
    file_put_contents( $upgrade_file, wp_json_encode( array( 'document' => $repo->document( $uuid ), 'folder' => $repo->folder( $folder ), 'bytes_sha256' => hash( 'sha256', $bytes ), 'settings'=>$settings, 'audit'=>$audit ) ) );
    if('MyISAM'===getenv('FILEWARDEN_PREVIOUS_ENGINE')){
        foreach(array('documents','folders','audit_logs')as$kind){if(false===$wpdb->query($wpdb->prepare('ALTER TABLE %i ENGINE=MyISAM',$wpdb->prefix.'filewarden_'.$kind)))throw new RuntimeException('Previous-release MyISAM fixture failed.');}
    }
    WP_CLI::success( 'Previous release ZIP activated and persistent upgrade fixture saved.' );
} else {
    $before = json_decode( file_get_contents( $upgrade_file ), true );
    if ( FileWarden\Installer::SCHEMA !== get_option( 'filewarden_schema' ) || ( getenv( 'FILEWARDEN_TARGET_VERSION' ) ?: '1.0.0-rc.2' ) !== FILEWARDEN_VERSION ) { throw new RuntimeException( 'ZIP update did not install the target version and declared schema.' ); }
    if (20 !== FileWarden\Notice::duration()) { throw new RuntimeException('ZIP update did not preserve the notification preference.'); }
    // Numeric options become strings when read back in a fresh WordPress process.
    foreach($before['settings'] as $key=>$value) { $saved=get_option($key);if(is_array($value)?$saved!==$value:(string)$saved!==(string)$value) throw new RuntimeException('ZIP upgrade reset an existing setting: '.$key); }
    global $wpdb;
    foreach($before['audit'] as $row) {
        $saved = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}filewarden_audit_logs WHERE id = %d",$row['id']),ARRAY_A);
        foreach($row as $key=>$value) { if($saved[$key]!==$value) throw new RuntimeException('ZIP upgrade changed existing audit history.'); }
    }
    $after = $repo->document( $before['document']['uuid'] );
    foreach ( $before['document'] as $key => $value ) { if ( $after[$key] !== $value ) { throw new RuntimeException( 'ZIP upgrade changed existing document field: ' . $key ); } }
    if ( $repo->folder( (int) $before['folder']['id'] ) !== $before['folder'] ) { throw new RuntimeException( 'ZIP upgrade changed an existing folder.' ); }
    $stream = $storage->open( $after['storage_key'], (int) $after['size'] );
    $hash = hash( 'sha256', stream_get_contents( $stream ) ); fclose( $stream );
    if ( $hash !== $before['bytes_sha256'] ) { throw new RuntimeException( 'ZIP upgrade damaged document bytes.' ); }
    if (isset($before['settings'][FileWarden\FrontendAppearance::OPTION])) {
        if(FileWarden\FrontendAppearance::current()!==$before['settings'][FileWarden\FrontendAppearance::OPTION])throw new RuntimeException('Corrective ZIP lost the existing public identity or palette.');
        update_option(FileWarden\FrontendAppearance::OPTION,FileWarden\FrontendAppearance::defaults());delete_option('filewarden_language');
        WP_CLI::success('Corrective ZIP preserved the existing custom public name/palette and language preference.');
    }
    FileWarden\Installer::migrate();
    if ( $repo->document( $after['uuid'] ) !== $after ) { throw new RuntimeException( 'Repeated upgrade changed data.' ); }
    if('MyISAM'===getenv('FILEWARDEN_PREVIOUS_ENGINE')){
        if('incompatible'!==FileWarden\DatabaseUpgrade::status()['state'])throw new RuntimeException('ZIP update silently converted the legacy MyISAM tables.');
        FileWarden\DatabaseUpgrade::repair(true);
        if('ready'!==FileWarden\DatabaseUpgrade::status()['state']||$repo->document($after['uuid'])!==$after)throw new RuntimeException('Explicit post-upgrade repair lost document metadata.');
        $stream=$storage->open($after['storage_key'],(int)$after['size']);$converted_hash=hash('sha256',stream_get_contents($stream));fclose($stream);
        if($converted_hash!==$before['bytes_sha256'])throw new RuntimeException('Post-upgrade MyISAM repair changed document bytes.');
        WP_CLI::success('Actual old-release MyISAM ZIP upgrade preserved engines until explicit repair, then verified InnoDB and preserved existing bytes and references.');
    }
    ob_start();
    (new FileWarden\AdminWorkspace($service,new FileWarden\AdminController($service)))->render();
    $empty_workspace = ob_get_clean();
    if (str_contains($empty_workspace, 'fw-recovery-count')) { throw new RuntimeException('Empty installed recovery collection must not show a zero badge.'); }
    WP_CLI::success( 'Actual ZIP upgrade preserved document bytes, UUID, policies, folders and storage keys.' );
}
