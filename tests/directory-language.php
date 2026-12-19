<?php
/** Run through wp eval-file on a disposable site with the specified language packs.
 *
 * @package FileWarden
 */

use FileWarden\Language;

if ( 'cli' !== PHP_SAPI || '1' !== getenv( 'FILEWARDEN_TESTING' ) || '127.0.0.1' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	throw new RuntimeException( 'Isolated test installation required.' );
}

$site       = getenv( 'FW_SITE' );
$choice     = getenv( 'FW_CHOICE' );
$expected   = match ( getenv( 'FW_LANG' ) ) {
	'en_US' => 'General',
	'fr_FR' => 'Catalogue prioritaire' === getenv( 'FW_EXPECTED' ) ? 'Catalogue prioritaire' : 'Général',
	default => throw new RuntimeException( 'Invalid expected locale.' ),
};
$previous   = get_option( 'filewarden_language', null );
// Simulate different site preferences without installing core translations or changing the request locale.
$site_language = static fn() => $site;
$core       = __( 'Settings' );
$controller = WP_Translation_Controller::get_instance();
$locale     = $controller->get_locale();

try {
	add_filter( 'pre_option_WPLANG', $site_language );
	update_option( 'filewarden_language', $choice );
	unload_textdomain( 'filewarden', false );
	Language::register();
	if ( $expected !== __( 'General', 'filewarden' ) || getenv( 'FW_LANG' ) !== Language::locale()
		|| str_replace( '_', '-', getenv( 'FW_LANG' ) ) !== Language::html() || $choice !== get_option( 'filewarden_language' ) ) {
		throw new RuntimeException( 'Unexpected language or preference. Active ' . Language::locale() . ', rendered ' . __( 'General', 'filewarden' ) );
	}
	if ( $core !== __( 'Settings' ) || $controller->get_locale() !== $locale || '/unchanged.mo' !== Language::catalog( '/unchanged.mo', 'other-domain' ) ) {
		throw new RuntimeException( 'Other domains or request locale affected.' );
	}
	echo "PASS language $site / $choice -> " . Language::html() . "\n";
} finally {
	remove_filter( 'pre_option_WPLANG', $site_language );
	if ( null === $previous ) {
		delete_option( 'filewarden_language' );
	} else {
		update_option( 'filewarden_language', $previous );
	}
}
