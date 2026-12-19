<?php
/** After the HTTP replacement test on a temporary local site. */
use FileWarden\RecipientKeys;
use FileWarden\PublicationLogin;
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || '1' !== getenv( 'FILEWARDEN_TESTING' ) || '127.0.0.1' !== wp_parse_url( home_url(), PHP_URL_HOST ) || ! str_contains( ABSPATH, '.tools' ) ) {
	exit( 1 );
}
function filewarden_assert_lot3( $ok ) {
	if ( ! $ok ) {
		throw new RuntimeException( 'Credential invariant failed at ' . debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 1 )[0]['line'] );
	}
}
global $wpdb;
foreach ( array( 'send', 'receive' ) as $kind ) {
	$prefix = 'filewarden_' . $kind . '_';
	$records = $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value FROM $wpdb->options WHERE option_name LIKE %s ORDER BY option_id", $wpdb->esc_like( $prefix ) . '%' ) );
	filewarden_assert_lot3( 2 === count( $records ) );
	foreach ( $records as $i => $option ) {
		$id = substr( $option->option_name, strlen( $prefix ) );
		$row = json_decode( $option->option_value, true, 16, JSON_THROW_ON_ERROR );
		$old = hash_hmac( 'sha256', ( 'send' === $kind ? 'filewarden/send/link/' : 'filewarden/receive/' ) . $id, wp_salt( 'auth' ) );
		$key = RecipientKeys::token( $kind, $id, $row );
		filewarden_assert_lot3( ( 0 === $i ) === hash_equals( $old, $key ) );
		filewarden_assert_lot3( ! str_contains( $option->option_value, $key ) && ! str_contains( $option->option_value, 'texte' ) );
		if ( $i ) {
			filewarden_assert_lot3( ! hash_equals( $key, RecipientKeys::token( 'send' === $kind ? 'receive' : 'send', $id, $row ) ) );
			try {
				RecipientKeys::verify( $kind, $id, $row, $old );
				throw new RuntimeException( 'Legacy token accepted for new resource' );
			} catch ( DomainException $e ) {}
			$row['link_seed'] = null;
			filewarden_assert_lot3( '' === RecipientKeys::token( $kind, $id, $row ) );
		}
	}
}
// Legacy grants remain valid only for the old record and the original hash.
$id       = wp_generate_uuid4();
$until    = time() + 120;
$password = wp_hash_password( wp_generate_password( 25, true ) );
$grant    = array( 'password' => $password );
$cookie   = 'fw_unlock_' . $id;
$_COOKIE[ $cookie ] = $until . '.' . hash_hmac( 'sha256', "$id|$password|$until", wp_salt( 'auth' ) );
filewarden_assert_lot3( FileWarden\RecipientPage::grant( 'send', $id, $grant ) );
filewarden_assert_lot3( ! FileWarden\RecipientPage::grant( 'send', $id, $grant + array( 'link_seed' => RecipientKeys::generate() ) ) );
filewarden_assert_lot3( ! FileWarden\RecipientPage::grant( 'send', $id, array( 'password' => 'changed' ) ) );
unset( $_COOKIE[ $cookie ] );
$cookie = 'filewarden_unlock_receive_' . $id;
$_COOKIE[ $cookie ] = $until . '.' . wp_hash( "filewarden/unlock/receive/$id|$password|$until", 'nonce', 'sha256' );
filewarden_assert_lot3( FileWarden\RecipientPage::grant( 'receive', $id, $grant ) );
$_COOKIE[ 'filewarden_unlock_send_' . $id ] = $_COOKIE[ $cookie ];
filewarden_assert_lot3( ! FileWarden\RecipientPage::grant( 'send', $id, $grant ) );
unset( $_COOKIE[ $cookie ], $_COOKIE[ 'filewarden_unlock_send_' . $id ] );
wp_set_current_user( 1 );
filewarden_assert_lot3( false === get_user_option( 'fw_setup_draft' ) );
filewarden_assert_lot3( 2 === get_user_option( 'filewarden_setup_draft' )['step'] );
WP_CLI::success( 'Temporary grants, isolation and draft migration checked.' );
$audit = new FileWarden\AuditService();
$value = array( 'mode' => 'custom', 'url' => 'https://identity.example.test/login?client=site&return=%2Fdocuments#login' );
PublicationLogin::save( $value, $audit );
filewarden_assert_lot3( PublicationLogin::current() === $value );
WP_CLI::success( 'Old and new tokens, isolation, content confidentiality and login destination checked.' );
