<?php
/**
 * Audit actors and ACL-protected logical resource snapshots and opt-in expiring IPs; never tokens or storage paths.
 *
 * @package FileWarden
 */

namespace FileWarden;

/**
 * AuditService implementation.
 */
final class AuditService {
	/**
	 * Persist a minimal audit event or fail closed.
	 *
	 * @param mixed $event event value.
	 * @param mixed $object_id object id value.
	 * @param array $snapshot Optional pre-deletion resource snapshot.
	 * @throws \RuntimeException When the operation cannot be completed safely.
	 * @return mixed Operation result.
	 */
	public function record( $event, $object_id = 0, array $snapshot = array() ) {
		$repo = new Repository();
		$lock = $repo->lock( 'audit-write' );
		try {
			$this->write( $event, $object_id, $snapshot );
		} finally {
			$repo->unlock( $lock );
		}
	}

	/** Persist one event under the common database write gate.
	 *
	 * @param string $event Event code.
	 * @param int    $object_id Resource ID.
	 * @param array  $snapshot Authorized snapshot.
	 * @throws \RuntimeException On persistence failure.
	 */
	private function write( $event, $object_id, array $snapshot ) {
		global $wpdb;
		$actor_id    = get_current_user_id();
		$actor       = $actor_id ? get_userdata( $actor_id ) : false;
		$actor_login = $actor ? (string) $actor->user_login : '';
		$system      = ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) || ( defined( 'WP_CLI' ) && WP_CLI );
		$type        = str_starts_with( $event, 'document_' ) || in_array( $event, array( 'download_started', 'download_head', 'preview_requested' ), true ) ? 'document' : ( str_starts_with( $event, 'folder_' ) || 'upload_requested' === $event || str_starts_with( $event, 'upload_failed_' ) ? 'folder' : '' );
		$name        = isset( $snapshot['context'] ) && ! $type ? mb_substr( sanitize_text_field( $snapshot['context'] ), 0, 255 ) : '';
		$rules       = null;
		if ( $object_id && $type ) {
			$repo     = new Repository();
			$resource = $snapshot ? $snapshot : ( 'document' === $type ? $repo->document_by_id( $object_id, true ) : $repo->folder( $object_id ) );
			if ( $resource ) {
				if ( is_string( $resource['policy'] ?? null ) ) {
					$resource['policy'] = json_decode( $resource['policy'], true ); }
				if ( is_string( $resource['retained_rules'] ?? null ) ) {
					$resource['retained_rules'] = json_decode( $resource['retained_rules'], true ); }
				try {
					$rules = wp_json_encode(
						array(
							'policies' => AccessSummary::chain( $resource, $repo ),
							'recovery' => isset( $resource['folder_id'] ) && 0 === (int) $resource['folder_id'],
						)
					);
					$name  = (string) $resource['name'];
				} catch ( \DomainException $error ) {
					$rules = null; }
			}
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom tables require fresh authorization data and prepared database access.
		$network = array();
		if ( AuditIp::available() ) {
			$ip      = AuditIp::capture( $event, $system );
			$network = array(
				'actor_ip'      => $ip,
				'ip_expires_at' => $ip ? gmdate( 'Y-m-d H:i:s', time() + AuditIp::days() * DAY_IN_SECONDS ) : null,
			);
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Prepared custom audit insertion under the writer gate.
		$result = $wpdb->insert(
			$wpdb->prefix . 'filewarden_audit_logs',
			$network + array(
				'actor_id'       => $actor_id,
				'actor_login'    => $actor_login,
				'actor_type'     => $actor_id ? 'user' : ( $system ? 'system' : 'visitor' ),
				'resource_type'  => $type,
				'resource_name'  => $name,
				'resource_rules' => $rules,
				'event'          => $event,
				'object_id'      => $object_id,
				'created_at'     => current_time( 'mysql', true ),
			),
			array_merge( $network ? array( '%s', '%s' ) : array(), array( '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s' ) )
		);
		if ( false === $result ) {
			throw new \RuntimeException( 'Audit unavailable.' );
		}
	}

	/**
	 * Remove one expired audit batch.
	 *
	 * @return mixed Operation result.
	 * @throws \RuntimeException On an unexpected lock failure.
	 */
	public static function cleanup() {
		global $wpdb;
		$repo = new Repository();
		$lock = null;
		try {
			$lock = $repo->lock( 'audit-write' );
			if ( AuditIp::available() ) {
				$now    = gmdate( 'Y-m-d H:i:s' );
				$cutoff = gmdate( 'Y-m-d H:i:s', time() - AuditIp::days() * DAY_IN_SECONDS );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Erase only expired addresses; preserve event rows.
				$wpdb->query( $wpdb->prepare( "UPDATE %i SET actor_ip = '', ip_expires_at = NULL WHERE actor_ip <> '' AND (ip_expires_at IS NULL OR ip_expires_at <= %s OR created_at <= %s) LIMIT 10000", $wpdb->prefix . 'filewarden_audit_logs', $now, $cutoff ) );
				if ( $wpdb->last_error ) {
					throw new \RuntimeException( 'Audit IP cleanup failed.' );
				}
			}
			$days = max( 1, (int) get_option( 'filewarden_audit_days', 365 ) );
			$end  = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
			// Bounded, repeatable cleanup: additional batches run on subsequent cron ticks.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom tables require fresh authorization data and prepared database access.
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}filewarden_audit_logs WHERE created_at < %s LIMIT 10000", $end ) );
		} catch ( \RuntimeException $error ) {
			if ( ! in_array( $error->getMessage(), array( 'Database repair pending.', 'Document is busy.', 'Library backup in progress.' ), true ) ) {
				throw $error; }
			// Defer this batch without aborting later WordPress cron callbacks.
		} finally {
			if ( $lock ) {
				$repo->unlock( $lock ); }
		}
	}

	/**
	 * Return recent audit events to authorized users.
	 *
	 * @return mixed Operation result.
	 */
	public function recent() {
		global $wpdb;
		if ( ! current_user_can( 'filewarden_view_audit' ) ) {
			return array();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom tables require fresh authorization data and prepared database access.
		return $wpdb->get_results( "SELECT actor_id, actor_login, event, object_id, created_at FROM {$wpdb->prefix}filewarden_audit_logs ORDER BY id DESC LIMIT 50", ARRAY_A ) ?? array();
	}
}
