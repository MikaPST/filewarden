<?php
/** Local HTTPS uploads endpoint for the two disposable integration sites. */
if ( '1' !== getenv( 'FILEWARDEN_TESTING' ) || ! defined( 'ABSPATH' )
	|| ! in_array( ABSPATH, array( '/tmp/fw-wordpress/', '/tmp/fw-restore/' ), true )
	|| '127.0.0.1' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	return;
}
$origin = 'https://127.0.0.1:8443/' . basename( ABSPATH );
add_filter( 'pre_option_upload_url_path', static fn() => $origin );
add_filter( 'http_allowed_safe_ports', static fn( $ports, $host ) => '127.0.0.1' === $host ? array_merge( $ports, array( 8443 ) ) : $ports, 10, 2 );
add_filter(
	'http_request_args',
	static function ( $args, $url ) use ( $origin ) {
		if ( str_starts_with( $url, $origin . '/filewarden/' ) ) {
			$args['sslcertificates'] = getenv( 'RUNNER_TEMP' ) . '/fw-uploads.crt';
		}
		return $args;
	},
	10,
	2
);
