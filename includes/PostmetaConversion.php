<?php
/** Operator-confirmed postmeta conversion via authenticated WordPress AJAX or WP-CLI.
 *
 * @package FileWarden
 */

namespace FileWarden;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Site-scoped connection mutex; jobs contain no SQL or table names.
/** Durable queue with an exclusive, single-use claim per confirmed operation. */
final class PostmetaConversion {
	const ACTION    = 'filewarden_postmeta_conversion';
	const JOB       = 'filewarden_postmeta_conversion_job';
	const HEARTBEAT = 'filewarden_postmeta_worker_seen';
	const COMMAND   = 'filewarden postmeta-worker';
	const FRESH_FOR = 180;
	const CLAIM_FOR = 20;

	/** The direct worker may enter the converter only after claiming its queued job.
	 *
	 * @var bool
	 */
	private static $direct_worker = false;

	/** Register separate browser and server entry points. */
	public static function register() {
		add_action( 'wp_ajax_' . self::ACTION, array( self::class, 'handle' ) );
		if ( self::cli() ) {
			\WP_CLI::add_command( self::COMMAND, array( self::class, 'run' ), array( 'shortdesc' => 'Check for an authorized FileWarden postmeta conversion job.' ) );
		}
	}

	/** Whether the current process is WordPress CLI. */
	private static function cli() {
		return 'cli' === PHP_SAPI && defined( 'WP_CLI' ) && WP_CLI;
	}

	/** Connection mutex scoped to the current database and site. */
	private static function lock_name() {
		global $wpdb;
		return 'fwp_' . substr( hash( 'sha256', DB_NAME . ':' . $wpdb->postmeta ), 0, 60 );
	}

	/** Check that the worker still owns its original database session. */
	public static function owns_lock() {
		return ( self::cli() || self::$direct_worker ) && self::owns_connection();
	}

	/** Verify the connection-scoped mutex before changing job state. */
	private static function owns_connection() {
		global $wpdb;
		return '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT CONNECTION_ID() = IS_USED_LOCK(%s)', self::lock_name() ) );
	}

	/** Acquire the job mutex without blocking an in-progress conversion. */
	private static function acquire() {
		global $wpdb;
		return '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', self::lock_name() ) );
	}

	/** Release the job mutex. */
	private static function release() {
		global $wpdb;
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', self::lock_name() ) );
	}

	/** Refresh job metadata after obtaining the mutex.
	 *
	 * @return array Internal job state.
	 */
	private static function current() {
		wp_cache_delete( self::JOB, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		return (array) get_option( self::JOB, array() );
	}

	/** A pending conversion also gates library writes and restoration. */
	public static function blocks() {
		$job = (array) get_option( self::JOB, array() );
		return 'running' === ( $job['state'] ?? '' ) || ( 'queued' === ( $job['state'] ?? '' ) && time() < ( $job['expires'] ?? 0 ) );
	}

	/** Detect a recent check-in from the actual server process. */
	private static function ready() {
		return time() - (int) get_option( self::HEARTBEAT, 0 ) < self::FRESH_FOR;
	}

	/** Respect the earlier explicit opt-out. A PHP binary is no longer needed. */
	private static function direct_enabled() {
		return ! defined( 'FILEWARDEN_CLI_PHP' ) || false !== FILEWARDEN_CLI_PHP;
	}

	/** Bind the one-shot launch secret to the administrator's current login session.
	 *
	 * @param string $token Random value from the queue response.
	 */
	private static function launch_hash( $token ) {
		return wp_hash( $token . wp_get_session_token(), 'nonce' );
	}

	/** Return only public job phases and safe logical table measurements for Diagnostic. */
	public static function report() {
		$job       = (array) get_option( self::JOB, array() );
		$state     = $job['state'] ?? '';
		$reference = $job['reference'] ?? '';
		if ( 'queued' === $state && time() >= $job['expires'] ) {
			$state     = 'interrupted';
			$reference = 'FWDB_ADVANCED_EXPIRED';
		}
		return array(
			'ready'    => self::ready(),
			'direct'   => self::direct_enabled(),
			'waiting'  => 'queued' === $state && isset( $job['launch_until'] )
				? ( time() < $job['launch_until'] ? 'direct' : 'cli' )
				: '',
			'active'   => in_array( $state, array( 'queued', 'running' ), true ),
			'state'    => $state,
			'size'     => $job['size'] ?? array(),
			'feedback' => $reference ? WordPressTableIssue::feedback( new WordPressTableIssue( $reference, 'postmeta' ), false ) : null,
		);
	}

	/** Prepare the signed review before asking for the confirmations.
	 *
	 * @throws WordPressTableIssue If the worker, database or table is not ready.
	 */
	private static function review() {
		if ( self::blocks() ) {
			throw new WordPressTableIssue( 'FWDB_ADVANCED_BUSY', 'postmeta' );
		}
		if ( ! self::direct_enabled() && ! self::ready() ) {
			throw new WordPressTableIssue( 'FWDB_ADVANCED_WORKER', 'postmeta' );
		}
		if ( 'innodb' !== WordPressTables::status( false, true )['engines']['options'] ) {
			throw new WordPressTableIssue( 'FWDB_ADVANCED_OPTIONS', 'postmeta' );
		}
		$review = WordPressTables::preflight( WordPressTables::ADVANCED_POSTMETA );
		$size   = $review['sizes']['postmeta'];
		if ( ! $review['pending'] && ( 'myisam' !== $review['engines']['postmeta'] || ( $size['bytes'] <= WordPressTables::MAX_BYTES && $size['rows'] <= WordPressTables::MAX_ROWS ) ) ) {
			throw new WordPressTableIssue( 'FWDB_ADVANCED_NOT_NEEDED', 'postmeta' );
		}
		$review['issued_at'] = time();
		$review['ticket']    = self::ticket( $review, $review['issued_at'] );
		return $review;
	}

	/** Bind the browser confirmation to this user and the exact reviewed table state.
	 *
	 * @param array $review Server-verified review.
	 * @param int   $issued_at Timestamp signed at review.
	 */
	private static function ticket( array $review, $issued_at ) {
		return wp_hash( wp_json_encode( array( self::ACTION, get_current_user_id(), $issued_at, $review['engines'], $review['sizes'], $review['pending'] ) ) );
	}

	/** Atomically queue a single reviewed operation for the server process.
	 *
	 * @param array $input Confirmations and the review signature.
	 * @throws WordPressTableIssue If confirmations, lock, or review are missing.
	 * @throws \RuntimeException If the job cannot be persisted.
	 */
	private static function queue( array $input ) {
		if ( '1' !== ( $input['backup'] ?? '' ) || '1' !== ( $input['maintenance'] ?? '' ) || '1' !== ( $input['advanced'] ?? '' ) ) {
			throw new WordPressTableIssue( 'FWDB_ADVANCED_CONFIRM', 'postmeta' );
		}
		$token = self::direct_enabled() ? bin2hex( random_bytes( 32 ) ) : '';
		if ( ! self::acquire() ) {
			throw new WordPressTableIssue( 'FWDB_ADVANCED_BUSY', 'postmeta' );
		}
		try {
			$current = self::current();
			$review  = self::review();
			$issued  = RestController::integer( $input['issued_at'] ?? null );
			$ticket  = $input['ticket'] ?? '';
			if ( ! is_string( $ticket ) || $issued > time() || $issued < time() - 600 || ! hash_equals( self::ticket( $review, $issued ), $ticket ) || hash_equals( $current['ticket_hash'] ?? '', hash( 'sha256', $ticket ) ) ) {
				throw new WordPressTableIssue( 'FWDB_REVIEW', 'postmeta' );
			}
			$disk = '1' === ( $input['disk'] ?? '' );
			if ( ! $review['disk_measured'] && ! $disk ) {
				throw new WordPressTableIssue( 'FWDB_DISK_UNKNOWN', 'postmeta' );
			}
			$job = array(
				'state'       => 'queued',
				'expires'     => time() + self::FRESH_FOR,
				'owner'       => get_current_user_id(),
				'size'        => $review['sizes']['postmeta'],
				'reviewed_at' => $review['reviewed_at'],
				'proof'       => $review['proof'],
				'ticket_hash' => hash( 'sha256', $ticket ),
				'disk'        => $disk,
			);
			if ( $token ) {
				$job['launch_hash']  = self::launch_hash( $token );
				$job['launch_until'] = time() + self::CLAIM_FOR;
			}
			if ( ! update_option( self::JOB, $job, false ) ) {
				throw new \RuntimeException( 'Conversion job could not be saved.' );
			}
		} finally {
			self::release();
		}
		// Only the confirming request receives the token. Never expose it in status or diagnostics.
		return self::report() + ( $token ? array( 'launch_token' => $token ) : array() );
	}

	/** WP-CLI fallback checks the queue or recovers a dead worker. */
	public static function run() {
		if ( self::cli() ) {
			self::consume();
		}
	}

	/** A separate authenticated POST claims the job while Diagnostic polls its status.
	 *
	 * @param mixed $token One-use launch secret.
	 * @throws \DomainException If the claim is not valid for this session and job.
	 */
	private static function launch( $token ) {
		if ( ! self::direct_enabled() || ! is_string( $token ) || ! preg_match( '/^[0-9a-f]{64}$/D', $token ) || ! self::consume( $token ) ) {
			throw new \DomainException( 'Invalid conversion claim.' );
		}
		return self::report();
	}

	/** Execute one confirmed job. An interrupted worker requires fresh consent.
	 *
	 * @param string|null $token One-shot claim token, or null for WP-CLI.
	 * @return bool Whether the worker claimed the job.
	 * @throws \RuntimeException Captured as a verification failure for the current job.
	 * @throws WordPressTableIssue Captured as a prerequisite failure for the current job.
	 */
	private static function consume( $token = null ) {
		if ( ! self::acquire() ) {
			return false;
		}
		try {
			$job   = self::current();
			$state = $job['state'] ?? '';
			if ( null === $token ) {
				update_option( self::HEARTBEAT, time(), false );
				if ( 'running' === $state || ( 'queued' === $state && time() >= $job['expires'] ) ) {
					self::finish( $job, 'interrupted', 'running' === $state ? 'FWDB_ADVANCED_INTERRUPTED' : 'FWDB_ADVANCED_EXPIRED' );
					return false;
				}
			} elseif ( 'queued' !== $state || time() >= ( $job['launch_until'] ?? 0 ) || time() >= ( $job['expires'] ?? 0 )
				|| get_current_user_id() !== ( $job['owner'] ?? 0 )
				|| ! hash_equals( $job['launch_hash'] ?? '', self::launch_hash( $token ) ) ) {
				return false;
			}
			if ( 'queued' !== $state ) {
				return false;
			}
			unset( $job['launch_hash'], $job['launch_until'] );
			$job['state'] = 'running';
			if ( ! update_option( self::JOB, $job, false ) ) {
				return false;
			}
			self::$direct_worker = null !== $token;
			if ( self::$direct_worker && function_exists( 'ignore_user_abort' ) ) {
				ignore_user_abort( true );
			}
			$previous = get_current_user_id();
			try {
				wp_set_current_user( (int) $job['owner'] );
				WordPressTables::authorize();
				$actual = WordPressTables::status( false, WordPressTables::ADVANCED_POSTMETA );
				if ( 'myisam' === $actual['engines']['postmeta'] && $actual['sizes']['postmeta'] !== $job['size'] ) {
					throw new WordPressTableIssue( 'FWDB_REVIEW', 'postmeta' );
				}
				$result = WordPressTables::step( $job['reviewed_at'], $job['proof'], true, $job['disk'], WordPressTables::ADVANCED_POSTMETA );
				if ( ! $result['done'] ) {
					throw new \RuntimeException( 'Conversion verification incomplete.' );
				}
				self::finish( $job, 'verified' );
			} catch ( \Throwable $error ) {
				self::finish( $job, 'interrupted', WordPressTableIssue::feedback( $error, false )['reference'] );
			} finally {
				wp_set_current_user( $previous );
			}
			return true;
		} finally {
			self::$direct_worker = false;
			self::release();
		}
	}

	/** Recover a stopped process when an authorized administrator checks its status.
	 *
	 * A running worker owns the same mutex throughout the conversion.
	 */
	private static function inspect() {
		$job = (array) get_option( self::JOB, array() );
		if ( 'running' === ( $job['state'] ?? '' ) && self::acquire() ) {
			try {
				$job = self::current();
				if ( 'running' === ( $job['state'] ?? '' ) ) {
					self::finish( $job, 'interrupted', 'FWDB_ADVANCED_INTERRUPTED' );
				}
			} finally {
				self::release();
			}
		}
		return self::report();
	}

	/** Persist the outcome if the process still owns the job.
	 *
	 * @param array  $job Current job.
	 * @param string $state Safe terminal state.
	 * @param string $reference Stable reason code.
	 */
	private static function finish( array $job, $state, $reference = '' ) {
		if ( ! self::owns_connection() ) {
			return;
		}
		update_option(
			self::JOB,
			array(
				'state'       => $state,
				'size'        => $job['size'],
				'reference'   => $reference,
				'ticket_hash' => $job['ticket_hash'],
			),
			false
		);
		if ( self::cli() ) {
			update_option( self::HEARTBEAT, time(), false );
		}
	}

	/** Nonce-protected review, queue and progress endpoints for both authorized capabilities.
	 *
	 * @throws \InvalidArgumentException On an unknown browser operation.
	 */
	public static function handle() {
		check_ajax_referer( self::ACTION );
		nocache_headers();
		if ( 'POST' !== sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) {
			wp_send_json_error( null, 405 );
		}
		try {
			WordPressTables::authorize();
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Operations and confirmation values are exact; timestamps and signatures are verified.
			$input = wp_unslash( $_POST );
			$data  = match ( $input['operation'] ?? '' ) {
				'status' => self::inspect(),
				'review' => self::review(),
				'queue' => self::queue( $input ),
				'launch' => self::launch( $input['launch_token'] ?? null ),
				default => throw new \InvalidArgumentException( 'Unknown conversion action.' ),
			};
			wp_send_json_success( $data );
		} catch ( \Throwable $error ) {
			wp_send_json_error( WordPressTableIssue::feedback( $error, true ), $error instanceof \DomainException ? 403 : 400 );
		}
	}
}
