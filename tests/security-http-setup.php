<?php
/** Synthetic fixtures for authorized local security probing, never a live site. */
require __DIR__.'/acceptance-path.php';
use FileWarden\{Repository,PermissionService,StorageService,DocumentService,AuditService};
wp_set_current_user(1);
$repo=new Repository();$service=new DocumentService($repo,new PermissionService([$repo,'folder']),new StorageService(FILEWARDEN_STORAGE_DIR,[ABSPATH],true),new AuditService());
$role='fw_security_limited';
add_role($role,'Disposable limited manager',['read'=>true,'upload_files'=>true,'filewarden_manage_settings'=>true,'filewarden_upload_files'=>true,'filewarden_edit_files'=>true,'filewarden_manage_permissions'=>true,'filewarden_delete_files'=>true]);
$user=wp_create_user('fw_security_limited', 'disposable-test-password');
if(is_wp_error($user))$user=username_exists('fw_security_limited');
$account=new WP_User($user);$account->remove_all_caps();$account->set_role($role);
$viewer=wp_create_user('fw_security_subscriber','disposable-test-password');
if(is_wp_error($viewer))$viewer=username_exists('fw_security_subscriber');
$viewer=new WP_User($viewer);$viewer->remove_all_caps();$viewer->set_role('subscriber');
$private=$service->create_folder('Hidden security folder '.wp_generate_uuid4(),0,['type'=>'roles','roles'=>['administrator']]);
$public=$service->create_folder('Public security folder '.wp_generate_uuid4(),0,['type'=>'public']);
$add=static function($folder,$prefix)use($service){
 $name=$prefix.'-'.wp_generate_uuid4().'.txt';$bytes='Synthetic protected security contents '.wp_generate_uuid4();$media=wp_upload_bits($name,null,$bytes);
 if(!empty($media['error']))throw new RuntimeException('Fixture media unavailable');
 $id=wp_insert_attachment(['post_title'=>$name,'post_mime_type'=>'text/plain','post_status'=>'inherit'],$media['file']);
 $row=$service->import_media($id,$folder,['type'=>'public']);
 return ['uuid'=>$row['id'],'name'=>$row['name'],'sha256'=>hash('sha256',$bytes)];
};
$data=['private_folder'=>$private,'public_folder'=>$public,'private'=>$add($private,'hidden-security'),'public'=>$add($public,'public-security')];
file_put_contents(fw_acceptance_path('security-http-fixture.json'),wp_json_encode($data));
WP_CLI::success('Synthetic security HTTP fixtures and limited account ready.');
