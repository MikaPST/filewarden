<?php
/** Migrate a legacy encrypted store without modifying the source.
 *
 * @package FileWarden
 */

namespace FileWarden;

// phpcs:disable WordPress.WP.AlternativeFunctions -- Exclusive local files, canonical paths and byte-exact authentication.
// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Read current inventory under the plugin writer gate.

/** The only commit point is activation of the verified destination identity. */
final class StorageMigration {
	const OPTION = 'filewarden_uploads_store';

	/** Reject unverifiable state without exposing paths.
	 *
	 * @param mixed  $condition Required invariant.
	 * @param string $reason Stable diagnostic.
	 * @throws StorageCheckFailed On failure.
	 */
	private static function require_check( $condition, $reason = 'migration' ) {
		if ( ! $condition ) {
			throw new StorageCheckFailed( sanitize_key( $reason ), 'Storage migration verification failed.' );
		}
	}

	/** Inspect an existing directory without ever provisioning it.
	 *
	 * @param string $path Directory.
	 * @return array Basenames.
	 */
	private static function entries( $path ) {
		self::require_check( ! is_link( $path ), 'directory' );
		if ( ! file_exists( $path ) ) {
			return array();
		}
		$list = FileIO::attempt( fn() => scandir( $path ) );
		self::require_check( is_array( $list ), 'directory' );
		return array_diff( $list, array( '.', '..' ) );
	}

	/** Read-only compatibility path. No new files are written in this directory. */
	public static function legacy() {
		return WP_CONTENT_DIR . '/' . ManagedStorage::LEGACY;
	}

	/** Check for legacy objects, including unfinished backup jobs in custom storage.
	 *
	 * @param string $custom Explicit private root or empty for managed.
	 */
	public static function pending( $custom = '' ) {
		$state = get_option( self::OPTION, false );
		if ( false !== $state ) {
			return 'copy' === ( $state['phase'] ?? '' );
		}
		$old = $custom ? $custom : self::legacy();
		return ( ! $custom && array_diff( self::entries( $old ), array( '.htaccess', 'backups' ) ) )
			|| (bool) self::entries( $old . '/backups' );
	}

	/** Check the active and historical roots before leaving managed mode.
	 *
	 * @return bool Whether switching is unsafe.
	 */
	public static function occupied() {
		list( $workspace ) = ManagedStorage::location();
		$root              = $workspace . '/private';
		self::require_check( ! is_link( $workspace ), 'directory' );
		$state = get_option( self::OPTION, false );
		if ( false !== $state ) {
			self::check_identity( $root, $state );
		}
		return self::pending() || self::references() || self::entries( $root . '/backups' )
			|| array_diff( self::entries( $root ), array( '.htaccess', 'backups', self::marker( $state ) ) );
	}

	/** Return sizes and optional digests for every object still required by the site.
	 *
	 * @return array Keyed by encrypted basename.
	 */
	private static function references() {
		global $wpdb;
		$refs = array();
		$docs = $wpdb->get_results( $wpdb->prepare( 'SELECT storage_key, size, sha256 FROM %i', $wpdb->prefix . 'filewarden_documents' ), ARRAY_A );
		self::require_check( is_array( $docs ) && ! $wpdb->last_error );
		foreach ( $docs as $doc ) {
			$refs[ $doc['storage_key'] . '.bin' ] = array( (int) $doc['size'], $doc['sha256'] );
		}
		foreach ( array( Send::PREFIX, Receive::PREFIX ) as $prefix ) {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT option_name, option_value FROM %i WHERE option_name LIKE %s', $wpdb->options, $wpdb->esc_like( $prefix ) . '%' ), ARRAY_A );
			self::require_check( is_array( $rows ) && ! $wpdb->last_error );
			foreach ( $rows as $item ) {
				if ( ! wp_is_uuid( substr( $item['option_name'], strlen( $prefix ) ) ) ) {
					continue;
				}
				$row = json_decode( $item['option_value'], true );
				self::require_check( is_array( $row ) );
				if ( isset( $row['upload'] ) ) {
					$refs[ $row['upload']['storage_key'] . '.bin' ] = array( (int) $row['upload']['size'], null );
				}
				foreach ( $row['files'] ?? array() as $file ) {
					$refs[ $file['key'] . '.bin' ] = array( (int) $file['size'], null );
				}
			}
		}
		ksort( $refs );
		return $refs;
	}

	/** Return the non-secret identity filename stored with a full site backup.
	 *
	 * @param array|false $state Stored progress.
	 */
	private static function marker( $state ) {
		return '.filewarden-' . ( $state['id'] ?? '' );
	}

	/** A missing directory, changed uploads root or lost database must not initialize a blank replacement.
	 *
	 * @param string $root Protected uploads directory.
	 * @param array  $state Recorded identity.
	 */
	private static function check_identity( $root, $state ) {
		$marker = $root . '/' . self::marker( $state );
		self::require_check( 'active' === ( $state['phase'] ?? '' ) && preg_match( '/^[a-f0-9]{32}$/D', $state['id'] ?? '' ) && ! is_link( $marker ) && is_file( $marker ), 'identity' );
	}

	/** Create a unique empty sentinel, never a secret or an executable file.
	 *
	 * @param string $root Protected directory.
	 * @param array  $state Recorded identity.
	 */
	private static function mark( $root, $state ) {
		$path = $root . '/' . self::marker( $state );
		self::require_check( ! is_link( $path ), 'directory' );
		if ( ! file_exists( $path ) ) {
			$stream = FileIO::attempt( fn() => fopen( $path, 'xb' ) );
			self::require_check( $stream, 'permissions' );
			fclose( $stream );
		}
		self::require_check( is_file( $path ), 'directory' );
	}

	/** Ensure only a fresh installation or a completed copy can use this root.
	 *
	 * @param string $root Verified destination.
	 * @param string $custom Private document directory, if any.
	 */
	public static function ready( $root, $custom = '' ) {
		$state = get_option( self::OPTION, false );
		if ( false === $state ) {
			self::require_check( ! self::pending( $custom ) );
			self::require_check( ! array_diff( self::entries( $root ), array( '.htaccess' ) ) && ! get_option( BackupJobs::BARRIER ) && ( $custom || ! self::references() ), 'identity' );
			$initial = array(
				'phase' => 'new',
				'id'    => bin2hex( random_bytes( 16 ) ),
			);
			add_option( self::OPTION, $initial, '', false );
			$state = get_option( self::OPTION, false );
		}
		self::require_check( 'copy' !== ( $state['phase'] ?? '' ) );
		if ( 'new' === ( $state['phase'] ?? '' ) ) {
			self::require_check( ! array_diff( self::entries( $root ), array( '.htaccess', self::marker( $state ) ) ), 'identity' );
			self::mark( $root, $state );
			$state['phase'] = 'active';
			update_option( self::OPTION, $state, false );
			$state = get_option( self::OPTION, false );
		}
		self::check_identity( $root, $state );
	}

	/** Collect only recognized encrypted object and job names. Reject links and unknown files.
	 *
	 * @param string $root Canonical source or destination.
	 * @param bool   $jobs_only Custom documents stay outside the web root.
	 * @param array  $state Copy state.
	 */
	private static function inventory( $root, $jobs_only, $state = array() ) {
		$files = array();
		foreach ( array( '', 'backups/' ) as $prefix ) {
			if ( $jobs_only && ! $prefix ) {
				continue;
			}
			foreach ( self::entries( $root . ( $prefix ? '/backups' : '' ) ) as $name ) {
				if ( ! $prefix && in_array( $name, array( '.htaccess', 'backups' ), true ) ) {
					continue;
				}
				if ( $state && ! $prefix && in_array( $name, array( self::marker( $state ), self::marker( $state ) . '.part.bin' ), true ) ) {
					continue;
				}
				self::require_check( preg_match( $prefix ? '/^[a-f0-9]{32}\.(state|fwbackup|tmp)$/D' : '/^[a-f0-9]{64}\.bin$/D', $name ) );
				$path = $root . '/' . $prefix . $name;
				self::require_check( ! is_link( $path ) && is_file( $path ) && is_readable( $path ) );
				$stat = stat( $path );
				self::require_check( $stat && $stat['nlink'] <= 1 );
				$files[ $prefix . $name ] = array( $stat['size'], $stat['mtime'], $stat['ino'] );
			}
		}
		ksort( $files );
		return $files;
	}

	/** Authenticate each object, including unreferenced objects, without staging any plaintext.
	 *
	 * @param string $path Copied ciphertext.
	 * @param string $name Relative filename.
	 * @param array  $refs Expected sizes and digests.
	 */
	private static function authenticate( $path, $name, $refs ) {
		if ( str_starts_with( $name, 'backups/' ) ) {
			if ( str_ends_with( $name, '.state' ) ) {
				BackupJobs::verify_checkpoint( $path, substr( basename( $name ), 0, 32 ) );
			}
			return;
		}
		$id       = substr( $name, 0, 64 );
		$framed   = filesize( $path ) - SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES;
		$overhead = SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES;
		$size     = $framed - (int) ceil( $framed / ( 65536 + $overhead ) ) * $overhead;
		self::require_check( $size > 0 && ( $refs[ $name ][0] ?? $size ) === $size );
		$storage = new StorageService( '', array(), false, new ManagedStorage() );
		$hash    = hash_init( 'sha256' );
		$input   = fopen( $path, 'rb' );
		self::require_check( $input );
		$storage->visit_stream( $id, $size, $input, static fn( $chunk ) => hash_update( $hash, $chunk ) );
		if ( isset( $refs[ $name ][1] ) ) {
			self::require_check( hash_equals( $refs[ $name ][1], hash_final( $hash ) ) );
		}
	}

	/** Copy to a request-independent staging file. A retry only adopts an exact, authenticated copy.
	 *
	 * @param string $source Source path.
	 * @param string $root Verified destination.
	 * @param string $name Validated relative filename.
	 * @param array  $state Progress.
	 * @param array  $refs Library expectations.
	 */
	private static function copy_one( $source, $root, $name, $state, $refs ) {
		$target = $root . '/' . $name;
		$tmp    = $root . '/' . self::marker( $state ) . '.part.bin';
		self::require_check( ! is_link( $tmp ) && ! is_link( $target ) && ! is_link( $source ) );
		$exists = file_exists( $target );
		if ( ! $exists ) {
			$in = fopen( $source, 'rb' );
			self::require_check( $in );
			try {
				$out = fopen( $tmp, 'xb' );
				self::require_check( $out, 'permissions' );
				try {
					self::require_check( chmod( $tmp, 0600 ) && stream_copy_to_stream( $in, $out ) === filesize( $source ) && fflush( $out ) && fsync( $out ), 'space' );
				} finally {
					fclose( $out );
				}
			} finally {
				fclose( $in );
			}
		}
		$candidate = $exists ? $target : $tmp;
		$digest    = hash_file( 'sha256', $source );
		self::require_check( is_string( $digest ) && hash_file( 'sha256', $candidate ) === $digest );
		self::authenticate( $candidate, $name, $refs );
		if ( ! $exists ) {
			self::require_check( ! file_exists( $target ) && ! is_link( $target ) && rename( $tmp, $target ) );
		}
	}

	/** Advance a bounded batch under the same gate as ordinary writes and backup recovery.
	 *
	 * @param StorageService $storage Configured service.
	 * @return array Safe progress.
	 * @throws \DomainException Without both administrative capabilities.
	 */
	public static function advance( StorageService $storage ) {
		if ( ! Delegations::admin() || ! current_user_can( 'manage_options' ) ) {
			throw new \DomainException( 'Access denied.' );
		}
		return BackupJobs::exclusive(
			static function () use ( $storage ) {
				$custom = $storage instanceof PrivateStorage ? $storage->root() : '';
				$from   = $custom ? $custom : self::legacy();
				self::require_check( self::pending( $custom ) && ! is_link( $from ) && is_dir( $from ) );
				$old     = realpath( $from );
				$backend = new ManagedStorage();
				$root    = $backend->destination();
				self::require_check( $old && ! StorageService::within( $old, $root ) && ! StorageService::within( $root, $old ) );
				$files = self::inventory( $old, (bool) $custom );
				$refs  = $custom ? array() : self::references();
				self::require_check( $files && ! array_diff_key( $refs, $files ) );
				$barrier = get_option( BackupJobs::BARRIER );
				if ( $barrier ) {
					$job = json_decode( $barrier, true );
					self::require_check( isset( $job['id'], $files[ 'backups/' . $job['id'] . '.state' ] ) );
				}
				$snapshot = hash( 'sha256', wp_json_encode( array( wp_normalize_path( $old ), wp_normalize_path( $root ), $files, $refs, $barrier, get_option( ManagedStorage::OPTION ), get_option( BackupJobs::KEY ) ), JSON_THROW_ON_ERROR ) );
				$state    = get_option( self::OPTION, false );
				if ( false === $state ) {
					self::require_check( ! self::inventory( $root, false ) );
					// Prove the old keys before binding a resumable snapshot to them.
					$object_checked = false;
					foreach ( array_keys( $files ) as $name ) {
						if ( str_ends_with( $name, '.state' ) ) {
							BackupJobs::verify_checkpoint( $old . '/' . $name, substr( basename( $name ), 0, 32 ) );
						} elseif ( ! $object_checked && str_ends_with( $name, '.bin' ) ) {
							self::authenticate( $old . '/' . $name, $name, $refs );
							$object_checked = true;
						}
					}
					$state = array(
						'id'       => bin2hex( random_bytes( 16 ) ),
						'phase'    => 'copy',
						'snapshot' => $snapshot,
						'cursor'   => 0,
						'total'    => count( $files ),
					);
					self::require_check( add_option( self::OPTION, $state, '', false ) );
				}
				self::require_check( 'copy' === $state['phase'] && $snapshot === $state['snapshot'] && preg_match( '/^[a-f0-9]{32}$/D', $state['id'] ) );
				$done   = self::inventory( $root, false, $state );
				$prefix = array_slice( $done, 0, $state['cursor'], true );
				self::require_check( count( $prefix ) === $state['cursor'] && ! array_diff_key( $done, array_slice( $files, 0, $state['cursor'] + 20, true ) ) );
				if ( $state['cursor'] ) {
					self::require_check( hash( 'sha256', wp_json_encode( $prefix ) ) === $state['checked'] );
				}
				$partial = $root . '/' . self::marker( $state ) . '.part.bin';
				if ( is_link( $partial ) || file_exists( $partial ) ) {
					self::require_check( ! is_link( $partial ) && is_file( $partial ) && unlink( $partial ) );
				}
				$free = disk_free_space( $root );
				self::require_check( false !== $free && $free >= 1048576 + array_sum( array_column( array_diff_key( $files, $done ), 0 ) ), 'space' );
				if ( is_dir( $old . '/backups' ) ) {
					$backend->verify_backups( $root );
				}
				$started = microtime( true );
				foreach ( array_slice( $files, $state['cursor'], 20, true ) as $name => $info ) {
					self::copy_one( $old . '/' . $name, $root, $name, $state, $refs );
					++$state['cursor'];
					if ( microtime( true ) - $started > 4 && $state['cursor'] >= count( $done ) ) {
						break;
					}
				}
				clearstatcache();
				$done = self::inventory( $root, false, $state );
				self::require_check( array_keys( $done ) === array_keys( array_slice( $files, 0, $state['cursor'], true ) ) && self::inventory( $old, (bool) $custom ) === $files );
				$state['checked'] = hash( 'sha256', wp_json_encode( $done ) );
				if ( $state['cursor'] === $state['total'] ) {
					if ( ! $custom && get_option( ManagedStorage::OPTION ) ) {
						( new ManagedStorage() )->key( str_repeat( '0', 64 ), true );
					}
					self::mark( $root, $state );
					$state['phase'] = 'active';
				}
				self::require_check( update_option( self::OPTION, $state, false ) && get_option( self::OPTION ) === $state );
				return array_intersect_key( $state, array_flip( array( 'phase', 'cursor', 'total' ) ) );
			}
		);
	}
}
