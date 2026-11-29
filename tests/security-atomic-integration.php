<?php
/** Fault injection on explicitly disposable loopback WordPress fixtures only. */
require __DIR__ . '/acceptance-path.php';

use FileWarden\{Repository, PermissionService, StorageService, DocumentService, AuditService, Lifecycle, LibraryActions, PublicationLogin, FrontendAppearance, SettingsConsole};

global $wpdb, $results;
wp_set_current_user(1);
$repo = new Repository();
$storage = new StorageService(FILEWARDEN_STORAGE_DIR, [ABSPATH], true);
$service = new DocumentService($repo, new PermissionService([$repo, 'folder']), $storage, new AuditService());
$lifecycle = new Lifecycle($service);
$results = [];
function fws_assert($condition, $why) { if (!$condition) throw new RuntimeException($why); }
function fws_fault($event, callable $operation, callable $verify, $nth = 1) {
    global $wpdb, $results;
    $seen = 0;
    $filter = static function ($sql) use ($event, $nth, &$seen, $wpdb) {
        if (str_starts_with($sql, 'INSERT INTO `' . $wpdb->prefix . 'filewarden_audit_logs`') && str_contains($sql, "'" . $event . "'") && ++$seen === $nth) return 'FILEWARDEN_TEST_AUDIT_FAILURE';
        return $sql;
    };
    $old = $wpdb->suppress_errors(true);
    add_filter('query', $filter);
    $failed = false;
    try { $operation(); } catch (Throwable $e) { $failed = true; }
    finally { remove_filter('query', $filter); $wpdb->suppress_errors($old); }
    fws_assert($failed && $seen === $nth, 'Fault injection did not run: ' . $event);
    fws_assert($verify(), 'Mutation survived failed audit: ' . $event);
    $results[] = $event . ($nth > 1 ? ':late-bulk' : '');
}
$folder = $service->create_folder('Security source ' . wp_generate_uuid4(), 0, ['type'=>'public']);
$destination = $service->create_folder('Security destination ' . wp_generate_uuid4(), 0, ['type'=>'public']);
$bytes = 'Synthetic atomic test ' . wp_generate_uuid4();
$media = wp_upload_bits('security-' . wp_generate_uuid4() . '.txt', null, $bytes);
fws_assert(empty($media['error']), 'Synthetic media creation failed');
$mediaId = wp_insert_attachment(['post_title'=>'Synthetic security fixture','post_mime_type'=>'text/plain','post_status'=>'inherit'], $media['file']);
$document = $service->import_media($mediaId, $folder, ['type'=>'public']);
$uuid = $document['id'];
$tables = static fn($kind) => (int)$wpdb->get_var('SELECT COUNT(*) FROM ' . $wpdb->prefix . 'filewarden_' . $kind);
$folderCount = $tables('folders');
fws_fault('folder_created', fn()=>$service->create_folder('Must rollback ' . wp_generate_uuid4(), 0, ['type'=>'public']), fn()=>$tables('folders')===$folderCount);
$plan = $lifecycle->plan($uuid, $destination);
fws_fault('document_move_completed', fn()=>$lifecycle->transfer('move',$uuid,$destination,$document['name'],$plan['proof']), fn()=>(int)$repo->document($uuid)['folder_id']===$folder);
$documentCount = $tables('documents');
$filesBefore = glob(FILEWARDEN_STORAGE_DIR . '/*'); sort($filesBefore);
fws_fault('document_copy_completed', fn()=>$lifecycle->transfer('copy',$uuid,$destination,'copy-fixture.txt',$plan['proof']), fn()=>$tables('documents')===$documentCount);
$filesAfter = glob(FILEWARDEN_STORAGE_DIR . '/*'); sort($filesAfter);
fws_assert($filesBefore===$filesAfter,'Failed copy left private staging bytes');
fws_fault('document_trashed', fn()=>$lifecycle->trash($uuid), fn()=>empty($repo->document($uuid,true)['trashed_at']));
$lifecycle->trash($uuid);
fws_fault('document_restored', fn()=>$lifecycle->trash($uuid,true), fn()=>!empty($repo->document($uuid,true)['trashed_at']));
$lifecycle->trash($uuid,true);
$media2 = wp_upload_bits('security-' . wp_generate_uuid4() . '.txt', null, 'Synthetic second fixture ' . wp_generate_uuid4());
fws_assert(empty($media2['error']), 'Second synthetic media creation failed');
$mediaId2 = wp_insert_attachment(['post_title'=>'Second synthetic security fixture','post_mime_type'=>'text/plain','post_status'=>'inherit'], $media2['file']);
fws_fault('document_uploaded', fn()=>$service->import_media($mediaId2,$folder,['type'=>'public']), fn()=>$tables('documents')===$documentCount);
$filesAfter = glob(FILEWARDEN_STORAGE_DIR . '/*'); sort($filesAfter);
fws_assert($filesBefore===$filesAfter,'Failed import left private staging bytes');
$extra = $service->import_media($mediaId2,$folder,['type'=>'public']);
$ids = [$uuid,$extra['id']];
$review = LibraryActions::review($service,$ids,'trash',0);
fws_fault('document_trashed', fn()=>LibraryActions::bulk($service,$ids,'trash',0,$review['proof']), fn()=>empty($repo->document($uuid,true)['trashed_at']) && empty($repo->document($extra['id'],true)['trashed_at']), 2);

$beforeLogin = get_option(PublicationLogin::OPTION);
fws_fault('settings_changed', fn()=>PublicationLogin::save(['mode'=>'custom','url'=>'https://example.test/atomic'], $service->audit), fn()=>get_option(PublicationLogin::OPTION)===$beforeLogin);
$beforeAppearance = get_option(FrontendAppearance::OPTION);
$appearance = FrontendAppearance::current(); $appearance['name']='Must rollback';
fws_fault('settings_changed', fn()=>FrontendAppearance::save($appearance,$service->audit), fn()=>get_option(FrontendAppearance::OPTION)===$beforeAppearance);
update_option('filewarden_allow_all_types','0');
fws_fault('all_file_types_enabled', fn()=>SettingsConsole::save(['allow_all_types'=>'1','all_types_confirmed'=>'1'],$service->audit), fn()=>!FileWarden\ImportPolicy::unrestricted(true) && !FileWarden\ImportPolicy::unrestricted());

// A caught inner failure must roll back its savepoint without committing the outer scope.
$beforeName = $repo->document($uuid)['name'];
LibraryActions::transaction(static function() use($repo,$uuid) {
    try {
        LibraryActions::transaction(static function() use($repo,$uuid) {
            $repo->update_document((int)$repo->document($uuid)['id'],['name'=>'must-rollback.txt']);
            throw new RuntimeException('Synthetic nested failure');
        });
    } catch (RuntimeException $expected) {}
});
fws_assert($repo->document($uuid)['name']===$beforeName,'Nested savepoint was not rolled back');
$results[]='nested-savepoint';
$recoveryPlan=$lifecycle->plan($uuid,0);
$lifecycle->transfer('move',$uuid,0,$document['name'],$recoveryPlan['proof']);
$recovered=$repo->document($uuid);
fws_assert(0===(int)$recovered['folder_id']&&!empty($recovered['retained_rules']),'Recovery move lost retained restrictions');
$returnPlan=$lifecycle->plan($uuid,$folder);
$lifecycle->transfer('move',$uuid,$folder,$document['name'],$returnPlan['proof']);
$results[]='recovery-move-preserves-retained-rules';
// Conversion here touches only the guarded disposable site's options table.
$oldSetting = get_option('filewarden_notification_seconds');
$refused = false;
try {
    fws_assert(false!==$wpdb->query('ALTER TABLE `'.$wpdb->options.'` ENGINE=MyISAM'),'Disposable options conversion failed');
    try { SettingsConsole::save(['notification_seconds'=>'15'],$service->audit); }
    catch (RuntimeException $expected) { $refused=$expected->getMessage()==='Transactional WordPress options required.'; }
    fws_assert($refused && get_option('filewarden_notification_seconds')===$oldSetting,'Nontransactional settings were changed');
} finally {
    fws_assert(false!==$wpdb->query('ALTER TABLE `'.$wpdb->options.'` ENGINE=InnoDB'),'Disposable options engine was not restored');
}
$results[]='myisam-options-fail-closed';
file_put_contents(fw_acceptance_path('security-atomic-result.json'),wp_json_encode(['passed'=>$results,'count'=>count($results),'wordpress'=>get_bloginfo('version'),'candidate'=>FILEWARDEN_VERSION]));
WP_CLI::success('Security fault injection passed: '.count($results).' scenarios, no failed mutation published, no staged-byte leak or stale option cache.');
