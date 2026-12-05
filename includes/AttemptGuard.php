<?php
/** Temporary site-local access restrictions.
 *
 * @package FileWarden
 */

namespace FileWarden;

/** Expiring, non-autoloaded rows. Direct reads avoid stale request-local option caches. */
final class AttemptGuard {
	const RULE     = 'filewarden_attempt_rule';
	const PREFIX   = 'filewarden_attempt_ip_';
	const DEFAULTS = array(
		'enabled'  => false,
		'limit'    => 5,
		'window'   => 10,
		'duration' => 15,
	);

	/** Current site policy. */
	public static function rule() {
		return (array) get_option( self::RULE, array() ) + self::DEFAULTS;
	}

	/** Origin resolved with the same trust boundary as the audit log. */
	private static function ip() {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- AuditIp validates each literal address.
		return AuditIp::resolve( $_SERVER['REMOTE_ADDR'] ?? '', $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '', defined( 'FILEWARDEN_TRUSTED_PROXIES' ) && is_array( FILEWARDEN_TRUSTED_PROXIES ) ? FILEWARDEN_TRUSTED_PROXIES : array() );
	}

	/** Storage name for an origin.
	 *
	 * @param string $ip Validated address.
	 */
	private static function key( $ip ) {
		return self::PREFIX . hash_hmac( 'sha256', $ip, wp_salt( 'auth' ) );
	}

	/** Read live state only.
	 *
	 * @param string $key Site-scoped name.
	 */
	private static function state( $key ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Uncached canonical state for concurrent requests.
		$value = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM $wpdb->options WHERE option_name=%s", $key ) );
		$row   = $value ? json_decode( $value, true ) : array();
		return ( $row['until'] ?? 0 ) > time() ? $row : array();
	}

	/** Seconds before this client may retry. */
	public static function remaining() {
		if ( ! self::rule()['enabled'] ) {
			return 0;
		}
		$ip  = self::ip();
		$row = $ip ? self::state( self::key( $ip ) ) : array();
		return ! empty( $row['blocked'] ) ? max( 0, $row['until'] - time() ) : 0;
	}

	/** Reject a blocked public request before revealing resource information. */
	public static function enforce() {
		$seconds = self::remaining();
		if ( $seconds ) {
			self::denied( $seconds );
		}
	}

	/** Compute one sliding-window transition without extending an active restriction.
	 *
	 * @param array $row Previous state.
	 * @param array $rule Site rule.
	 * @param int   $now Evaluation timestamp.
	 */
	public static function advance( array $row, array $rule, $now ) {
		if ( ! empty( $row['blocked'] ) && $row['until'] > $now ) {
			return $row;
		}
		$times   = array_values( array_filter( $row['times'] ?? array(), static fn( $at ) => $at > $now - $rule['window'] * MINUTE_IN_SECONDS ) );
		$times[] = $now;
		$blocked = count( $times ) >= $rule['limit'];
		return array(
			'blocked' => $blocked,
			'until'   => $now + ( $blocked ? $rule['duration'] : $rule['window'] ) * MINUTE_IN_SECONDS,
			'times'   => $blocked ? array() : $times,
			'start'   => $blocked ? $now : 0,
		);
	}

	/** The failure timestamps are bounded by the configured threshold.
	 *
	 * @param string $reason Allowlisted internal failure code.
	 * @throws \RuntimeException On a failed database write.
	 */
	public static function failure( $reason ) {
		$rule = self::rule();
		if ( ! $rule['enabled'] ) {
			return;
		}
		$ip = self::ip();
		if ( '' === $ip ) {
			return;
		}
		global $wpdb;
		$key  = self::key( $ip );
		$repo = new Repository();
		$lock = $repo->lock( 'attempt-guard' );
		try {
			// Refresh the rule after waiting for a concurrent administrative change.
			wp_cache_delete( self::RULE, 'options' );
			$rule = self::rule();
			if ( ! $rule['enabled'] ) {
				return;
			}
			$row = self::state( $key );
			$now = time();
			if ( empty( $row['blocked'] ) ) {
				$row     = self::advance( $row, $rule, $now );
				$blocked = $row['blocked'];
				if ( $blocked ) {
					$row['reason'] = $reason;
					$row['ip']     = '1' === get_option( 'filewarden_audit_collect_ip', '0' ) ? $ip : '';
				}
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Serialize failed attempts under the repository gate.
				$written = $wpdb->query( $wpdb->prepare( "INSERT INTO $wpdb->options (option_name,option_value,autoload) VALUES (%s,%s,'no') ON DUPLICATE KEY UPDATE option_value=VALUES(option_value)", $key, wp_json_encode( $row ) ) );
				if ( false === $written ) {
					throw new \RuntimeException( 'Cannot record attempt.' );
				}
				if ( $blocked ) {
					( new AuditService() )->record( 'origin_blocked' );
				}
			}
		} finally {
			$repo->unlock( $lock );
		}
		if ( $row['blocked'] ) {
			self::denied( max( 1, $row['until'] - time() ) );
		}
	}

	/** Return a branded response for every protected public route.
	 *
	 * @param int $seconds Remaining wait.
	 */
	private static function denied( $seconds ) {
		status_header( 429 );
		nocache_headers();
		header( 'Cache-Control: private, no-store' );
		header( 'Retry-After: ' . (int) $seconds );
		header( 'Referrer-Policy: no-referrer' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Content-Type: text/html; charset=UTF-8' );
		if ( 'HEAD' !== sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) {
			$title = __( 'Access temporarily suspended', 'filewarden' );
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Presentation only.
			$action  = sanitize_key( wp_unslash( $_GET['action'] ?? '' ) );
			$feature = match ( $action ) {
				'filewarden_send' => 'send', 'filewarden_receive' => 'receive', default => 'document'
			};
			$until  = (int) ceil( ( time() + $seconds ) / 60 ) * 60;
			$format = wp_date( 'Y-m-d' ) === wp_date( 'Y-m-d', $until ) ? 'H:i T' : __( 'd/m/Y H:i T', 'filewarden' );
			RecipientPage::start( $title, $feature, 'clock' );
			echo '<h1 data-block-heading>' . esc_html( $title ) . '</h1><p data-block-info>' . esc_html__( 'Several unsuccessful attempts were detected from your connection.', 'filewarden' ) . '</p><p class="fw-attempt-retry" data-wait-time>' . esc_html__( 'You can try again at', 'filewarden' ) . ' <strong>' . esc_html( wp_date( $format, $until ) ) . '</strong></p><button hidden class="fw-login" data-retry-after="' . esc_attr( $seconds ) . '" data-heading="' . esc_attr__( 'You can try again', 'filewarden' ) . '" data-info="' . esc_attr__( 'The waiting period has ended. Reopen the link to continue.', 'filewarden' ) . '">' . esc_html__( 'Try again', 'filewarden' ) . '</button></div></section></main></body></html>';
		}
		exit;
	}

	/** Remove expired counters and block records on scheduled maintenance. */
	public static function cleanup() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Only expired security rows, with expiry rechecked by the DELETE.
		$wpdb->query( $wpdb->prepare( "DELETE FROM $wpdb->options WHERE option_name LIKE %s AND CAST(JSON_UNQUOTE(JSON_EXTRACT(option_value,'$.until')) AS UNSIGNED)<=%d", $wpdb->esc_like( self::PREFIX ) . '%', time() ) );
	}
}
