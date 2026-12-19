<?php
/** Actionable feedback for a blocked WordPress table conversion.
 *
 * @package FileWarden
 */

namespace FileWarden;

/** Carry only a fixed reason and, optionally, a logical WordPress table name. */
final class WordPressTableIssue extends \RuntimeException {
	/** Capture a reason before SQL cleanup resets the driver error.
	 *
	 * @param string $reference Stable support code.
	 * @param string $table Logical WordPress table name.
	 */
	public function __construct( public readonly string $reference, public readonly string $table = '' ) {
		parent::__construct( $reference );
	}

	/** Classify the driver error without exposing SQL or driver error text.
	 *
	 * @param string $action The fixed lock or alter operation.
	 * @param string $table Logical WordPress table name.
	 * @return self
	 */
	public static function database( string $action, string $table = '' ) {
		global $wpdb;
		$connection = $wpdb->dbh;
		$number     = $connection instanceof \mysqli ? $connection->errno : 0;
		$lock       = 'lock' === $action;
		if ( in_array( $number, array( 1044, 1045, 1142, 1143, 1227 ), true ) ) {
			return new self( $lock ? 'FWDB_LOCK_PERMISSION' : 'FWDB_ALTER_PERMISSION', $table );
		}
		if ( in_array( $number, array( 1205, 1213 ), true ) ) {
			return new self( 'FWDB_LOCK_BUSY', $table );
		}
		return new self( $lock ? 'FWDB_LOCK' : 'FWDB_ALTER', $table );
	}

	/** Provide static, translatable guidance for the two different phases.
	 *
	 * @param \Throwable $error Internal error.
	 * @param bool       $preflight Whether conversion has not yet been requested.
	 * @return array Safe feedback for an authorized administrator.
	 */
	public static function feedback( \Throwable $error, bool $preflight ) {
		$reference = $error instanceof self ? $error->reference : ( $preflight ? 'FWDB_PREFLIGHT' : 'FWDB_CONVERSION' );
		$table     = $error instanceof self && in_array( $error->table, array( 'options', 'posts', 'postmeta' ), true ) ? $error->table : '';
		$message   = match ( $reference ) {
			'FWDB_ADVANCED_LIMIT' => __( 'The table exceeds the advanced limits. Ask your host to convert it during maintenance.', 'filewarden' ),
			'FWDB_ADVANCED_SCHEMA' => __( 'FileWarden cannot verify the customized postmeta structure. Ask your host to review the conversion.', 'filewarden' ),
			'FWDB_ADVANCED_WORKER' => __( 'The server task is unavailable. Configure the FileWarden WP-CLI task or ask your host for help.', 'filewarden' ),
			'FWDB_ADVANCED_BUSY' => __( 'An advanced postmeta conversion is already queued or running.', 'filewarden' ),
			'FWDB_ADVANCED_OPTIONS' => __( 'The WordPress options table must use InnoDB before an advanced conversion can be scheduled.', 'filewarden' ),
			'FWDB_ADVANCED_NOT_NEEDED' => __( 'The current postmeta state does not require the advanced converter. Run Diagnostic again.', 'filewarden' ),
			'FWDB_ADVANCED_CONFIRM' => __( 'Confirm the backup, maintenance and the higher conversion limits before scheduling.', 'filewarden' ),
			'FWDB_ADVANCED_EXPIRED' => __( 'The request expired before the conversion started. Check the prerequisites and confirm again during maintenance.', 'filewarden' ),
			'FWDB_ADVANCED_INTERRUPTED' => __( 'The server stopped before verification finished. Keep maintenance active and check the table before confirming recovery. If your host limits request duration, use WP-CLI or contact your host.', 'filewarden' ),
			'FWDB_METADATA'         => __( 'WordPress could not read the required table metadata. Ask your host to check access to the WordPress database.', 'filewarden' ),
			'FWDB_ENGINE'           => __( 'A WordPress table uses an engine that the guided converter cannot handle. Ask your host to review its engine.', 'filewarden' ),
			'FWDB_TABLE_LIMIT'      => __( 'A WordPress table exceeds the guided conversion limits. Ask your host to convert the affected tables during maintenance.', 'filewarden' ),
			'FWDB_LOCK_PERMISSION' => __( 'The database denied access to the required table locks. Ask your host to check the LOCK TABLES and SELECT privileges for the WordPress database account, or to perform the conversion.', 'filewarden' ),
			'FWDB_LOCK_BUSY'       => __( 'The database did not grant the locks in time. Keep maintenance active, stop other writers and check again when the database is idle.', 'filewarden' ),
			'FWDB_LOCK'            => __( 'The database could not lock the WordPress tables. Ask your host to check why locking is unavailable.', 'filewarden' ),
			'FWDB_ALTER_PERMISSION' => __( 'The database denied permission to convert a WordPress table. Keep maintenance active and ask your host to check the ALTER privilege.', 'filewarden' ),
			'FWDB_ALTER'           => __( 'The database rejected the table conversion. Keep maintenance active and ask your host to check the database error.', 'filewarden' ),
			'FWDB_DISK'            => __( 'There is not enough measured space on the database server. Ask your host to free space or perform the conversion.', 'filewarden' ),
			'FWDB_DISK_UNKNOWN'    => __( 'Confirm that your host has checked database disk space before starting the conversion.', 'filewarden' ),
			'FWDB_OWNER'           => __( 'Another administrator owns the pending conversion. Ask them to resume it before trying again.', 'filewarden' ),
			'FWDB_SCOPE'           => __( 'A different WordPress table conversion is pending. Resume it from its original screen before starting another conversion.', 'filewarden' ),
			'FWDB_REVIEW'          => __( 'The conversion review has expired or the tables have changed. Check the prerequisites again before confirming.', 'filewarden' ),
			'FWDB_DATA_CHANGED'    => __( 'The table contents changed during maintenance. Keep the site in maintenance and ask your host to review the database before continuing.', 'filewarden' ),
			'FWDB_PREFLIGHT'       => __( 'The conversion prerequisites could not be verified. Share this reference with your host if the check fails again.', 'filewarden' ),
			default               => __( 'Conversion could not complete. Keep maintenance active and your independent backup. Check SQL permissions, database disk space and table size with your host; review and resume if the data is unchanged. No automatic rollback was attempted.', 'filewarden' ),
		};
		return array(
			'reference' => $reference,
			'table'     => $table,
			'message'   => $message,
		);
	}
}
