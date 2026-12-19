<?php
/**
 * Purpose-specific recipient credentials for temporary shares and deposits.
 *
 * @package FileWarden
 */

namespace FileWarden;

/** Never derive new recipient links from WordPress authentication material. */
final class RecipientKeys {
	/** Generate independent secret material only when creating a resource. */
	public static function generate() {
		return bin2hex( random_bytes( 32 ) );
	}

	/** Produce a stable link for the authorized management screen or recipient form.
	 *
	 * @param string $channel Send or Receive.
	 * @param string $id Resource UUID.
	 * @param array  $record Stored resource, never request data.
	 */
	public static function token( $channel, $id, array $record ) {
		if ( ! in_array( $channel, array( 'send', 'receive' ), true ) || ! wp_is_uuid( $id, 4 ) ) {
			return '';
		}
		if ( ! array_key_exists( 'link_seed', $record ) ) {
			// Only previously issued URLs have no seed. WP 6.8+ reproduces their exact HMAC.
			$prefix = 'send' === $channel ? 'filewarden/send/link/' : 'filewarden/receive/';
			return wp_hash( $prefix . $id, 'auth', 'sha256' );
		}
		$seed = $record['link_seed'];
		if ( ! is_string( $seed ) || ! preg_match( '/^[a-f0-9]{64}$/D', $seed ) ) {
			return '';
		}
		return hash_hmac( 'sha256', 'filewarden/link/' . $channel . '/' . $id, hex2bin( $seed ) );
	}

	/** Accept the exact URL credential. Never strip tags or whitespace into a valid key.
	 *
	 * @param string $channel Recipient route.
	 * @throws \DomainException If the key is missing or malformed.
	 */
	public static function submitted( $channel ) {
		$key = filter_input( INPUT_GET, 'k', FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => '/^[a-f0-9]{64}$/D' ) ) );
		if ( ! is_string( $key ) ) {
			if ( false === $key ) {
				AttemptGuard::failure( $channel . '_key' );
			}
			throw new \DomainException();
		}
		return $key;
	}

	/** Reject invalid or missing credentials before disclosing any resource state.
	 *
	 * @param string     $channel Send or Receive.
	 * @param string     $id Resource UUID.
	 * @param array|null $record Current stored resource.
	 * @param string     $key Submitted link key.
	 * @throws \DomainException On an unknown resource or invalid key.
	 */
	public static function verify( $channel, $id, $record, $key ) {
		if ( ! is_string( $key ) || '' === $key ) {
			throw new \DomainException();
		}
		if ( ! is_array( $record ) || ! hash_equals( self::token( $channel, $id, $record ), $key ) ) {
			AttemptGuard::failure( $channel . '_key' );
			throw new \DomainException();
		}
	}

	/** Keep the content key separate from the public link and the stored ciphertext.
	 *
	 * @param array $record Stored or newly created Send.
	 * @throws \DomainException If the key derivation result is invalid.
	 */
	public static function text_key( array $record ) {
		$legacy = ! array_key_exists( 'link_seed', $record );
		if ( ! $legacy && ( ! is_string( $record['link_seed'] ) || ! preg_match( '/^[a-f0-9]{64}$/D', $record['link_seed'] ) ) ) {
			throw new \DomainException();
		}
		$digest = $legacy ? wp_hash( 'filewarden/send/text', 'secure_auth', 'sha256' ) : wp_hash( 'filewarden/send/text/' . $record['link_seed'], 'nonce', 'sha256' );
		if ( ! is_string( $digest ) || ! preg_match( '/^[a-f0-9]{64}$/D', $digest ) ) {
			throw new \DomainException();
		}
		return hex2bin( $digest );
	}
}
