<?php
use FileWarden\EncryptedStream;
use FileWarden\ManagedStorage;
use FileWarden\StorageMigration;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

final class StorageMigrationTest extends TestCase {
	#[RunInSeparateProcess]
	#[PreserveGlobalState(false)]
	public function test_migration_authenticates_the_last_frame_with_or_without_library_metadata(): void {
		if ( ! extension_loaded( 'sodium' ) ) {
			self::markTestSkipped( 'Native Sodium required.' );
		}
		function get_option( $name, $default = false ) {
			return ManagedStorage::OPTION === $name ? str_repeat( 'ab', 32 ) : $default;
		}
		function sanitize_key( $value ) {
			return $value;
		}
		$validate = new ReflectionMethod( StorageMigration::class, 'authenticate' );
		$id       = bin2hex( random_bytes( 32 ) );
		$name     = $id . '.bin';
		$path     = tempnam( sys_get_temp_dir(), 'fw-migrate-' );
		try {
			foreach ( array( 1, 65535, 65536, 65537, 131072, 131073 ) as $size ) {
				$bytes = random_bytes( $size );
				$input = fopen( 'php://memory', 'w+b' );
				$out   = fopen( $path, 'wb' );
				try {
					fwrite( $input, $bytes );
					rewind( $input );
					EncryptedStream::transfer( $input, $out, $size, ( new ManagedStorage() )->key( $id ), true );
				} finally {
					fclose( $input );
					fclose( $out );
				}
				clearstatcache();
				$refs = array( $name => array( $size, hash( 'sha256', $bytes ) ) );
				$validate->invoke( null, $path, $name, $refs );
				$validate->invoke( null, $path, $name, array() );
				$original = file_get_contents( $path );
				$changed = $original;
				$changed[25] = chr( ord( $changed[25] ) ^ 1 );
				foreach ( array(
					array( $original, array( $name => array( $size, str_repeat( '0', 64 ) ) ) ),
					array( $original, array( $name => array( $size + 1, null ) ) ),
					array( $changed, array() ),
					array( substr( $original, 0, -1 ), array() ),
					array( $original . 'x', array() ),
				) as list( $candidate, $metadata ) ) {
					file_put_contents( $path, $candidate );
					clearstatcache();
					try {
						$validate->invoke( null, $path, $name, $metadata );
						self::fail( 'Invalid ciphertext or mismatched metadata accepted' );
					} catch ( RuntimeException $error ) {
						self::assertNotSame( '', $error->getMessage() );
					}
				}
			}
		} finally {
			unlink( $path );
		}
	}
}
