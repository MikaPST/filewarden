<?php
/** Encrypted objects and legacy RC4 objects can coexist in a verified private directory.
 *
 * @package FileWarden
 */

namespace FileWarden;

/** Dispatch reads by object format and writes by site policy. */
final class PrivateStorage extends StorageService {
	/** Legacy byte storage.
	 *
	 * @var StorageService
	 */
	private $raw;
	/** Authenticated secretstream backend.
	 *
	 * @var StorageService
	 */
	private $encrypted;
	/** Configured custom directory.
	 *
	 * @var string
	 */
	private $policy_path;

	/** Initialize both formats for the same verified directory.
	 *
	 * @param string $path Local directory or object path.
	 * @param array  $roots Known public roots.
	 * @param bool   $verified Server verification flag.
	 */
	public function __construct( $path, array $roots, $verified ) {
		parent::__construct( $path, $roots, $verified );
		$this->raw         = new StorageService( $path, $roots, $verified );
		$this->encrypted   = new StorageService( $path, $roots, $verified, new ManagedStorage( $this->raw ) );
		$this->policy_path = $path;
	}

	/** Check the explicit plaintext exception for this directory.
	 */
	public function clear_enabled() {
		return $this->policy_path && get_option( 'filewarden_clear_path', false ) === $this->root();
	}

	/** Select the backend for new objects.
	 */
	private function writer() {
		return $this->clear_enabled() ? $this->raw : $this->encrypted;
	}

	/** Resolve the format of an existing object.
	 *
	 * @param string $id Opaque object key.
	 */
	private function reader( $id ) {
		$path = $this->raw->path( $id ) . '.bin';
		return is_file( $path ) || is_link( $path ) ? $this->encrypted : $this->raw;
	}

	/** Resolve the configured storage path.
	 *
	 * @param string $key Opaque object key.
	 */
	public function path( $key ) {
		return $this->reader( $key )->path( $key );
	}

	/** Coordinate access with conversion and deletion.
	 *
	 * @param int      $operation File lock mode.
	 * @param callable $work Protected operation.
	 * @throws \RuntimeException When the operation cannot complete safely.
	 */
	private function locked( $operation, callable $work ) {
		$path = $this->root() . '/.filewarden-storage.lock';
		$lock = is_link( $path ) ? false : FileIO::attempt( fn() => fopen( $path, 'c+b' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Native streams preserve locking, private permissions and atomic replacement.
		if ( ! $lock ) {
			throw new \RuntimeException( 'Private storage lock unavailable.' );
		}
		try {
			if ( ! flock( $lock, $operation ) ) {
				throw new \RuntimeException( 'Private storage lock unavailable.' );
			}
			return $work();
		} finally {
			fclose( $lock ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Native streams preserve locking, private permissions and atomic replacement.
		}
	}

	/** Store a new uploaded object.
	 *
	 * @param string $temporary Upload source.
	 * @param int    $expected_size Expected plaintext length.
	 */
	public function put( $temporary, $expected_size ) {
		return $this->locked( LOCK_SH, fn() => $this->writer()->put( $temporary, $expected_size ) );
	}

	/** Restore one object from a chunk producer.
	 *
	 * @param string   $id Opaque object key.
	 * @param int      $size Expected plaintext length.
	 * @param callable $produce Chunk producer.
	 * @throws \RuntimeException When the operation cannot complete safely.
	 */
	public function receive_chunks( $id, $size, callable $produce ) {
		$this->locked(
			LOCK_EX,
			function () use ( $id, $size, $produce ) {
				if ( file_exists( $this->path( $id ) ) ) {
					throw new \RuntimeException( 'Storage entry already exists.' );
				}
				$this->writer()->receive_chunks( $id, $size, $produce );
			}
		);
	}

	/** Open a verified seekable stream.
	 *
	 * @param string $key Opaque object key.
	 * @param int    $expected_size Expected plaintext length.
	 */
	public function open( $key, $expected_size ) {
		return $this->locked( LOCK_SH, fn() => $this->reader( $key )->open( $key, $expected_size ) );
	}

	/** Visit authenticated plaintext chunks.
	 *
	 * @param string   $id Opaque object key.
	 * @param int      $size Expected plaintext length.
	 * @param callable $consume Chunk consumer.
	 */
	public function visit_chunks( $id, $size, callable $consume ) {
		$this->locked( LOCK_SH, fn() => $this->reader( $id )->visit_chunks( $id, $size, $consume ) );
	}

	/** Remove all representations of one object.
	 *
	 * @param string $key Opaque object key.
	 * @throws \RuntimeException When a private staging object cannot be removed.
	 */
	public function remove( $key ) {
		$this->locked(
			LOCK_EX,
			function () use ( $key ) {
				$partial = $this->raw->path( $key ) . '.bin.partial';
				if ( is_link( $partial ) || ( file_exists( $partial ) && ! unlink( $partial ) ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions -- Remove only the validated private staging object while locked.
					throw new \RuntimeException( 'Storage cleanup failed.' );
				}
				$this->raw->remove( $key );
				$path = $this->raw->path( $key ) . '.bin';
				if ( file_exists( $path ) || is_link( $path ) ) {
					$this->encrypted->remove( $key );
				}
			}
		);
	}

	/** List remaining RC4 objects.
	 *
	 * @param int $limit Maximum number of entries.
	 */
	public function legacy( $limit = PHP_INT_MAX ) {
		$list = array();
		foreach ( new \DirectoryIterator( $this->root() ) as $entry ) {
			if ( preg_match( '/^[a-f0-9]{64}$/D', $entry->getFilename() ) && ! $entry->isLink() && $entry->isFile() ) {
				$list[] = $entry->getFilename();
				if ( count( $list ) >= $limit ) {
					break;
				}
			}
		}
		return $list;
	}

	/** Convert up to five RC4 objects and verify their contents.
	 *
	 * @throws \RuntimeException When the operation cannot complete safely.
	 */
	public function migrate_batch() {
		return $this->locked(
			LOCK_EX,
			function () {
				if ( $this->clear_enabled() ) {
					throw new \RuntimeException( 'Activez le chiffrement avant la conversion.' );
				}
				foreach ( $this->legacy( 5 ) as $id ) {
					$source = $this->raw->path( $id );
					$size   = filesize( $source );
					$target = $this->encrypted->path( $id );
					$tmp    = $target . '.partial';
					if ( is_link( $tmp ) || ( file_exists( $tmp ) && ! unlink( $tmp ) ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions -- Native streams preserve locking, private permissions and atomic replacement.
						throw new \RuntimeException( 'Private staging file unavailable.' );
					}
					if ( ! file_exists( $target ) ) {
						$key = ( new ManagedStorage( $this->raw ) )->key( $id, true );
						$in  = $this->raw->open( $id, $size );
						try {
							$out = fopen( $tmp, 'xb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Native streams preserve locking, private permissions and atomic replacement.
							if ( ! $out ) {
								throw new \RuntimeException( 'Private staging file unavailable.' );
							}
							try {
								if ( ! chmod( $tmp, 0600 ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions -- Native streams preserve locking, private permissions and atomic replacement.
									throw new \RuntimeException( 'Private staging permissions unavailable.' );
								}
								EncryptedStream::transfer( $in, $out, $size, $key, true );
								if ( ! fflush( $out ) ) {
									throw new \RuntimeException( 'Storage flush failed.' );
								}
							} finally {
								fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Native streams preserve locking, private permissions and atomic replacement.
							}
						} finally {
							fclose( $in ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Native streams preserve locking, private permissions and atomic replacement.
						}
						$this->verify_copy( $id, $size, $source, $tmp );
						if ( ! rename( $tmp, $target ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions -- Native streams preserve locking, private permissions and atomic replacement.
							throw new \RuntimeException( 'Storage conversion failed.' );
						}
					} else {
						$this->verify_copy( $id, $size, $source, $target );
					}
					$this->raw->remove( $id );
				}
			}
		);
	}

	/** Authenticate replacement bytes against the original.
	 *
	 * @param string $id Opaque object key.
	 * @param int    $size Expected plaintext length.
	 * @param string $source Legacy plaintext object.
	 * @param string $candidate Encrypted replacement.
	 * @throws \RuntimeException When the operation cannot complete safely.
	 */
	private function verify_copy( $id, $size, $source, $candidate ) {
		$hash  = hash_init( 'sha256' );
		$input = fopen( $candidate, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Native streams preserve locking, private permissions and atomic replacement.
		if ( ! $input ) {
			throw new \RuntimeException( 'Cannot verify encrypted object.' );
		}
		$this->encrypted->visit_stream( $id, $size, $input, static fn( $bytes ) => hash_update( $hash, $bytes ) );
		if ( hash_file( 'sha256', $source ) !== hash_final( $hash ) ) {
			throw new \RuntimeException( 'Storage verification failed.' );
		}
	}
}
