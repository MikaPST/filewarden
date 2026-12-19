<?php
/** Disposable WordPress integration checks. Run with FILEWARDEN_TESTING=1.
 *
 * @package FileWarden
 */

use FileWarden\Delegations;
use FileWarden\Notifications;
use FileWarden\Receive;

if ( 'cli' !== PHP_SAPI || '1' !== getenv( 'FILEWARDEN_TESTING' ) ) {
	exit( 2 );
}
require getenv( 'FILEWARDEN_WP_LOAD' );
if ( '127.0.0.1' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit( 2 );
}
/** Require a verified condition even when PHP assertions are disabled.
 *
 * @param bool $ok Checked result.
 * @throws RuntimeException For broken behavior.
 */
function fw_notification_require( $ok ) {
	if ( ! $ok ) {
		throw new RuntimeException( 'Notification integration assertion failed at line ' . wp_debug_backtrace_summary() );
	}
}

$admin = get_user_by( 'login', 'fw_admin' );
wp_set_current_user( $admin->ID );
$id = wp_generate_uuid4();
$value = array( 'owner' => $admin->ID, 'notify' => true, 'title' => 'Private deposit' );
$option = Receive::PREFIX . $id;
$config = get_option( Notifications::OPTION, null );
$sub_id = wp_insert_user( array( 'user_login' => 'fw_rc4_' . wp_rand(), 'user_pass' => wp_generate_password(), 'role' => 'subscriber' ) );
$grant = 'filewarden_grants_user_' . $sub_id;
try {
	add_option( $option, wp_json_encode( $value ), '', false );
	wp_set_current_user( $sub_id );
	fw_notification_require( ! Receive::can_manage() );
	update_option( $grant, array( 'receive' ) );
	fw_notification_require( Receive::can_manage() && ! Receive::can_manage( $value ) && ! Receive::can_manage( array() ) );
	fw_notification_require( Receive::can_manage( array( 'owner' => $sub_id ) ) && ! isset( Receive::boxes()[ $id ] ) );
	delete_option( $grant );
	fw_notification_require( ! Receive::owner_active( array( 'owner' => $sub_id ) ) );
	wp_set_current_user( $admin->ID );
	$settings = Notifications::config();
	$settings['webhook'] = true;
	$settings['url'] = 'https://192.0.2.1/notify';
	$settings['secret'] = 'c2FtcGxl';
	$settings['routes']['receive.files_received'] = array( 'email', 'webhook' );
	update_option( Notifications::OPTION, $settings, false );
	$jobs = array();
	add_filter( 'pre_schedule_event', static function ( $pre, $event ) use ( &$jobs ) {
		if ( Notifications::HOOK === $event->hook ) {
			$jobs[] = $event->args;
			return true;
		}
		return $pre;
	}, 10, 2 );
	Notifications::queue( 'receive.files_received', $id, $value, 3 );
	fw_notification_require( 2 === count( $jobs ) && $jobs[0][0]['id'] === $jobs[1][0]['id'] );
	$mail = null;
	add_filter( 'pre_wp_mail', static function ( $pre, $args ) use ( &$mail ) {
		$mail = $args;
		return true;
	}, 10, 2 );
	Notifications::deliver( ...$jobs[0] );
	fw_notification_require( str_starts_with( $mail['subject'], '[' . wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) . '] ' ) );
	fw_notification_require( $admin->user_email === $mail['to'] && str_contains( $mail['message'], 'Private deposit' ) );
	$value['notify_email'] = 'receive-test@example.org';
	update_option( $option, wp_json_encode( $value ) );
	Notifications::deliver( ...$jobs[0] );
	fw_notification_require( 'receive-test@example.org' === $mail['to'] );
	unset( $value['notify_email'] );
	update_option( $option, wp_json_encode( $value ) );
	Notifications::deliver( ...$jobs[0] );
	fw_notification_require( $admin->user_email === $mail['to'] );
	$catalog = new MO();
	fw_notification_require( $catalog->import_from_file( is_readable( WP_LANG_DIR . '/plugins/filewarden-fr_FR.mo' ) ? WP_LANG_DIR . '/plugins/filewarden-fr_FR.mo' : FILEWARDEN_PATH . 'languages/filewarden-fr_FR.mo' ) );
	fw_notification_require( 'Consulter les fichiers reçus' === $catalog->translate( 'View received files' ) );
	// Permit only the reserved test endpoint; pre_http_request intercepts its transport.
	add_filter( 'http_request_host_is_external', static fn( $allowed, $host ) => '192.0.2.1' === $host || $allowed, 10, 2 );
	$status = 503;
	$calls = 0;
	add_filter( 'pre_http_request', static function ( $pre, $args, $url ) use ( &$status, &$calls, $settings ) {
		fw_notification_require( $settings['url'] === $url );
		++$calls;
		$h = $args['headers'];
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- Independent verification of the signed wire format.
		$sig = 'v1,' . base64_encode( hash_hmac( 'sha256', $h['webhook-id'] . '.' . $h['webhook-timestamp'] . '.' . $args['body'], 'sample', true ) );
		fw_notification_require( $sig === $h['webhook-signature'] && ! str_contains( $args['body'], 'Private deposit' ) );
		return array( 'response' => array( 'code' => $status ) );
	}, 10, 3 );
	Notifications::deliver( ...$jobs[1] );
	fw_notification_require( 1 === $calls && 3 === count( $jobs ) && $jobs[2][0] === $jobs[1][0] );
	$status = 204;
	Notifications::deliver( ...$jobs[2] );
	fw_notification_require( 2 === $calls && 3 === count( $jobs ) );
	Notifications::queue( 'receive.files_received', $id, array_merge( $value, array( 'notify' => false ) ), 1 );
	fw_notification_require( 4 === count( $jobs ) && 'webhook' === $jobs[3][1] );
	echo "PASS delegated ownership, withdrawal, per-deposit opt-in, HTML email, signed webhook, retry and deduplication ID.\n";
} finally {
	delete_option( $option );
	delete_option( $grant );
	if ( null === $config ) {
		delete_option( Notifications::OPTION );
	} else {
		update_option( Notifications::OPTION, $config, false );
	}
	require_once ABSPATH . 'wp-admin/includes/user.php';
	wp_delete_user( $sub_id );
}
