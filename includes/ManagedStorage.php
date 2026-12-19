<?php
/**
 * Provision and verify encrypted storage on shared hosting.
 *
 * @package FileWarden
 */

namespace FileWarden;

/**
 * Managed storage and its independent database key.
 */
final class ManagedStorage {
	const DIRECTORY = 'filewarden';
	const LEGACY    = 'filewarden-storage';
	const OPTION    = 'filewarden_managed_key';

	/**
	 * Identity of the path and URL verified in this request.
	 *
	 * @var string|false
	 */
	private $verified = false;

	/** Destination whose backup routes passed verification for this request.
	 *
	 * @var string|false
	 */
	private $jobs_verified = false;
	/** Optional validator for storage outside the web root.
	 *
	 * @var StorageService|null
	 */
	private $private_root;

	/** Reuse the encryption format in a verified custom directory.
	 *
	 * @param StorageService|null $private_root Custom directory validator.
	 */
	public function __construct( ?StorageService $private_root = null ) {
		$this->private_root = $private_root;
	}

	/**
	 * Verify direct access against a public control and a protected witness.
	 *
	 * @return string Canonical storage directory.
	 * @throws StorageCheckFailed If provisioning or verification fails.
	 */
	public function root() {
		if ( ! function_exists( 'sodium_crypto_secretstream_xchacha20poly1305_init_push' ) ) {
			throw new StorageCheckFailed( 'sodium', esc_html__( 'Enable the PHP Sodium extension for this site, then reload this page.', 'filewarden' ) );
		}
		if ( $this->private_root ) {
			return $this->private_root->root();
		}
		$root = $this->destination();
		StorageMigration::ready( $root );
		$expected = get_option( 'filewarden_key_fingerprint', false );
		if ( false !== $expected && hash( 'sha256', (string) get_option( self::OPTION, '' ) ) !== $expected ) {
			throw new StorageCheckFailed( 'key', 'Encryption key mismatch.' );
		}
		return $root;
	}

	/** Resolve a local uploads workspace without using the date-based subdirectory.
	 *
	 * @return array Absolute path and configured URL.
	 * @throws StorageCheckFailed On invalid, remote or ambiguous storage.
	 */
	public static function location() {
		$uploads = wp_upload_dir( null, false );
		$base    = $uploads['basedir'] ?? '';
		$url     = $uploads['baseurl'] ?? '';
		if ( ! empty( $uploads['error'] ) || ! is_string( $base ) || ! is_string( $url ) || wp_is_stream( $base ) || ! path_is_absolute( str_replace( '/', DIRECTORY_SEPARATOR, $base ) ) || str_contains( wp_normalize_path( $base ) . '/', '/../' ) ) {
			throw new StorageCheckFailed( 'directory', 'Invalid uploads location.' );
		}
		return array( trailingslashit( $base ) . self::DIRECTORY, trailingslashit( $url ) . self::DIRECTORY . '/' );
	}

	/** Verify the target independently of the active store during an upgrade.
	 *
	 * @return string Canonical protected directory.
	 * @throws StorageCheckFailed On unsafe paths or inconclusive verification.
	 */
	public function destination() {
		list( $workspace, $url ) = self::location();
		$directory               = $workspace . '/private';
		$parts                   = wp_parse_url( $url );
		if ( 'https' !== ( $parts['scheme'] ?? '' ) || empty( $parts['host'] ) || array_intersect( array_keys( $parts ), array( 'user', 'pass', 'query', 'fragment' ) ) ) {
			throw new StorageCheckFailed( 'https', 'Managed storage requires a configured HTTPS uploads URL.' );
		}
		if ( is_link( $workspace ) || is_link( $directory ) || StorageService::within( $workspace, StorageMigration::legacy() ) ) {
			throw new StorageCheckFailed( 'directory', 'Invalid storage directory.' );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions -- Check actual write access for exclusive local streams.
		if ( ! FileIO::attempt( fn() => wp_mkdir_p( $directory ) && is_writable( $directory ) ) ) {
			throw new StorageCheckFailed( 'permissions', 'Private backup storage unavailable.' );
		}
		$root = realpath( $directory );
		$base = realpath( dirname( $workspace ) );
		if ( ! $root || ! $base || dirname( dirname( $root ) ) !== $base || is_link( $workspace ) || is_link( $directory ) ) {
			throw new StorageCheckFailed( 'directory', 'Managed storage directory is invalid.' );
		}
		$identity = hash( 'sha256', $root . "\0" . $url );
		if ( $identity !== $this->verified ) {
			$rules = $root . '/.htaccess';
			if ( is_link( $rules ) ) {
				throw new StorageCheckFailed( 'directory', 'Invalid storage rules.' );
			}
			if ( ! file_exists( $rules ) ) {
				$this->write( $rules, "Require all denied\n" );
			}
			$this->probe( $root, $url );
			$this->verified = $identity;
		}
		return $root;
	}

	/**
	 * Create an exclusive fixture or server rule without replacing existing files.
	 *
	 * @param string $path Destination.
	 * @param string $bytes File content.
	 * @throws StorageCheckFailed If creation or writing fails.
	 */
	private function write( $path, $bytes ) {
		// phpcs:disable WordPress.WP.AlternativeFunctions -- Exclusive local file creation and cleanup.
		$handle = FileIO::attempt( fn() => fopen( $path, 'xb' ) );
		if ( false === $handle ) {
			throw new StorageCheckFailed( 'permissions', 'Managed storage cannot create a verification file or protection rule.' );
		}
		$written = FileIO::attempt( fn() => fwrite( $handle, $bytes ) );
		fclose( $handle );
		if ( strlen( $bytes ) !== $written ) {
			FileIO::attempt( fn() => unlink( $path ) );
			throw new StorageCheckFailed( 'permissions', 'Managed storage could not write its verification file.' );
		}
		// phpcs:enable WordPress.WP.AlternativeFunctions
	}

	/** Send an anonymous, size-limited request to a configured HTTPS location.
	 *
	 * @param string $url Witness URL.
	 */
	private function request( $url ) {
		return wp_safe_remote_get(
			$url,
			array(
				'redirection'         => 0,
				'timeout'             => 4,
				'limit_response_size' => 65536,
				'headers'             => array( 'Cache-Control' => 'no-cache' ),
			)
		);
	}

	/** Check a protected witness, including denials which incorrectly echo its contents.
	 *
	 * @param string $path Witness path.
	 * @param string $url Corresponding URL.
	 * @throws StorageCheckFailed On disclosure, unknown status or cleanup failure.
	 */
	private function denied( $path, $url ) {
		$secret = bin2hex( random_bytes( 32 ) );
		$this->write( $path, $secret );
		try {
			$private = $this->request( $url );
			if ( ! in_array( wp_remote_retrieve_response_code( $private ), array( 403, 404 ), true )
				|| str_contains( wp_remote_retrieve_body( $private ), $secret ) ) {
				throw new StorageCheckFailed( 'https', 'HTTP verification failed. The public witness must be readable and the protected witness denied.' );
			}
		} finally {
			// phpcs:ignore WordPress.WP.AlternativeFunctions -- Remove this request's exclusive witness.
			if ( ! FileIO::attempt( fn() => unlink( $path ) ) ) {
				throw new StorageCheckFailed( 'permissions', 'Cannot remove storage witness.' );
			}
		}
	}

	/** Check anonymous HTTPS responses without following redirects.
	 *
	 * @param string $root Verified directory path.
	 * @param string $base Configured uploads workspace URL.
	 * @throws StorageCheckFailed If either result is inconclusive.
	 */
	private function probe( $root, $base ) {
		$name    = bin2hex( random_bytes( 32 ) ) . '.bin';
		$token   = bin2hex( random_bytes( 32 ) );
		$control = dirname( $root ) . '/' . $name;
		$this->write( $control, $token );
		try {
			$public = $this->request( $base . $name );
			if ( 200 !== wp_remote_retrieve_response_code( $public ) || wp_remote_retrieve_body( $public ) !== $token ) {
				throw new StorageCheckFailed( 'https', 'HTTP verification failed. The public witness must be readable and the protected witness denied.' );
			}
			$this->denied( $root . '/' . $name, $base . 'private/' . $name );
		} finally {
			// phpcs:ignore WordPress.WP.AlternativeFunctions -- Remove this request's exclusive witness.
			if ( ! FileIO::attempt( fn() => unlink( $control ) ) ) {
				throw new StorageCheckFailed( 'permissions', 'Cannot remove public witness.' );
			}
		}
	}

	/** Check each job format: some servers deny only .bin files.
	 *
	 * @param string $root Previously verified uploads directory.
	 * @throws StorageCheckFailed If the route or directory cannot be verified.
	 */
	public function verify_backups( $root ) {
		list( $workspace, $url ) = self::location();
		$dir                     = $root . '/backups';
		if ( hash( 'sha256', $root . "\0" . $url ) !== $this->verified || realpath( $workspace . '/private' ) !== $root || is_link( $dir )
			|| ( ! is_dir( $dir ) && ! FileIO::attempt( fn() => wp_mkdir_p( $dir ) ) ) || dirname( (string) realpath( $dir ) ) !== $root ) {
			throw new StorageCheckFailed( 'directory', 'Private backup storage unavailable.' );
		}
		if ( $this->jobs_verified !== $this->verified ) {
			foreach ( array( 'fwbackup', 'state', 'tmp' ) as $extension ) {
				$name = bin2hex( random_bytes( 16 ) ) . '.' . $extension;
				$this->denied( $dir . '/' . $name, $url . 'private/backups/' . $name );
			}
			$this->jobs_verified = $this->verified;
		}
	}

	/**
	 * Derive a per-file key from the site's independent random master key.
	 *
	 * @param string $id Opaque file identifier.
	 * @param bool   $create Whether to initialize an unused store.
	 * @return string File key.
	 * @throws StorageCheckFailed If the master key is unavailable.
	 */
	public function key( $id, $create = false ) {
		$value = get_option( self::OPTION, false );
		if ( false === $value && $create && false === get_option( 'filewarden_key_fingerprint', false ) ) {
			$files = glob( $this->root() . '/*.bin' );
			if ( array() === $files ) {
				add_option( self::OPTION, bin2hex( sodium_crypto_secretstream_xchacha20poly1305_keygen() ), '', false );
				$value = get_option( self::OPTION, false );
			}
		}
		if ( ! is_string( $value ) || ! preg_match( '/^[a-f0-9]{64}$/D', $value ) ) {
			throw new StorageCheckFailed( 'key', 'Managed storage key is missing or invalid.' );
		}
		$check = hash( 'sha256', $value );
		$saved = get_option( 'filewarden_key_fingerprint', false );
		if ( false === $saved && $create ) {
			add_option( 'filewarden_key_fingerprint', $check, '', false );
			$saved = get_option( 'filewarden_key_fingerprint', false );
		}
		if ( ( false !== $saved || $create ) && $check !== $saved ) {
			throw new StorageCheckFailed( 'key', 'Encryption key mismatch.' );
		}
		return sodium_crypto_generichash( 'FileWarden:v1:' . $id, hex2bin( $value ), 32 );
	}
}
