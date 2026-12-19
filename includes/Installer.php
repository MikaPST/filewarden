<?php
/**
 * Database and capability installation.
 *
 * @package FileWarden
 */

namespace FileWarden;

/**
 * Installer implementation.
 */
final class Installer {
	const SCHEMA       = '9';
	const CAPABILITIES = array( 'filewarden_read_all_files', 'filewarden_upload_files', 'filewarden_edit_files', 'filewarden_delete_files', 'filewarden_manage_permissions', 'filewarden_manage_settings', 'filewarden_view_audit', 'filewarden_manage_audit', 'filewarden_export_library', 'filewarden_restore_library' );

	/** Check the active database driver before any MySQL query or FileWarden write.
	 *
	 * @return string Untranslated reason, empty when the prerequisites are met.
	 */
	public static function requirement_issue() {
		global $wpdb;
		if ( PHP_VERSION_ID < 80200 || ! is_wp_version_compatible( '6.8' ) ) {
			return 'version';
		}
		if ( ( defined( 'DB_ENGINE' ) && 'sqlite' === strtolower( (string) DB_ENGINE ) )
			|| ( defined( 'DATABASE_TYPE' ) && 'sqlite' === strtolower( (string) DATABASE_TYPE ) )
			|| $wpdb instanceof \WP_SQLite_DB || empty( $wpdb->is_mysql ) ) {
			return 'database';
		}
		if ( ! extension_loaded( 'fileinfo' ) || ! class_exists( 'finfo', false ) ) {
			return 'fileinfo';
		}
		return '';
	}

	/** Grant the new independent capabilities once; later administrator revocations persist. */
	public static function backup_capabilities() {
		if ( add_option( 'filewarden_backup_capabilities', '1', '', false ) ) {
			$role = get_role( 'administrator' );
			if ( $role ) {
				$role->add_cap( 'filewarden_export_library' );
				$role->add_cap( 'filewarden_restore_library' );
			}
		}
	}

	/**
	 * Install the single-site schema and administrator capabilities.
	 *
	 * @param mixed $network_wide network wide value.
	 * @return mixed Operation result.
	 */
	public static function activate( $network_wide = false ) {
		global $wpdb;
		if ( is_multisite() || $network_wide ) {
			wp_die( esc_html__( 'FileWarden currently supports single-site WordPress only.', 'filewarden' ) );
		}
		if ( self::requirement_issue() || get_option( WordPressTables::CHECKPOINT ) ) {
			return;
		}
		$fresh = false === get_option( 'filewarden_schema', false );
		// An interrupted engine repair must remain accessible after reactivation, without schema writes.
		if ( ! get_option( BackupJobs::BARRIER ) && ! get_option( DatabaseUpgrade::CHECKPOINT ) ) {
			$previous = $wpdb->suppress_errors( true );
			try {
				self::migrate();
			} catch ( \Throwable $error ) {
				wp_die( esc_html__( 'FileWarden could not initialize its tables. Check database permissions, named locks and InnoDB availability, then retry activation.', 'filewarden' ), '', array( 'back_link' => true ) );
			} finally {
				$wpdb->suppress_errors( $previous );
			}
			if ( $fresh ) {
				add_option( 'filewarden_first_setup', '1', '', false );
			}
		}
		$role = get_role( 'administrator' );
		if ( $role ) {
			foreach ( self::CAPABILITIES as $capability ) {
				$role->add_cap( $capability );
			}
		}
	}

	/**
	 * Apply repeatable schema migrations.
	 *
	 * @throws \RuntimeException When the operation cannot be completed safely.
	 * @return mixed Operation result.
	 */
	public static function migrate() {
		global $wpdb;
		$repository = new Repository();
		$lock       = $repository->lock( -1 );
		try {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
			$charset = $wpdb->get_charset_collate();
			$prefix  = $wpdb->prefix . 'filewarden_';
			$sql     = array(
				"CREATE TABLE {$prefix}folders (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			uuid char(36) DEFAULT NULL,
			parent_id bigint(20) unsigned NOT NULL DEFAULT 0,
			name varchar(255) NOT NULL,
			policy longtext NOT NULL,
			created_by bigint(20) unsigned NOT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY uuid (uuid),
			KEY parent_id (parent_id)
			) ENGINE=InnoDB $charset;",
				"CREATE TABLE {$prefix}documents (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			uuid char(36) NOT NULL,
			folder_id bigint(20) unsigned NOT NULL DEFAULT 0,
            folder_added_at datetime DEFAULT NULL,
            description text DEFAULT NULL,
			name varchar(255) NOT NULL,
			storage_key char(64) NOT NULL,
            retained_rules longtext DEFAULT NULL,
            trashed_at datetime DEFAULT NULL,
            trash_origin longtext DEFAULT NULL,
            purging tinyint(1) NOT NULL DEFAULT 0,
			mime varchar(100) NOT NULL,
			size bigint(20) unsigned NOT NULL,
			sha256 char(64) NOT NULL,
			policy longtext NOT NULL,
			created_by bigint(20) unsigned NOT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY uuid (uuid),
			UNIQUE KEY storage_key (storage_key),
            KEY content_lookup (sha256,size),
			KEY folder_id (folder_id),
            KEY trashed_at (trashed_at)
			) ENGINE=InnoDB $charset;",
				"CREATE TABLE {$prefix}audit_logs (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			actor_id bigint(20) unsigned NOT NULL DEFAULT 0,
			actor_login varchar(60) NOT NULL DEFAULT '',
			actor_type varchar(16) NOT NULL DEFAULT '',
			actor_ip varchar(45) NOT NULL DEFAULT '',
			ip_expires_at datetime DEFAULT NULL,
			resource_type varchar(16) NOT NULL DEFAULT '',
			resource_name varchar(255) NOT NULL DEFAULT '',
			resource_rules longtext DEFAULT NULL,
			event varchar(64) NOT NULL,
			object_id bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY created_at (created_at),
			KEY ip_expires_at (ip_expires_at)
			) ENGINE=InnoDB $charset;",
			);
			foreach ( $sql as $statement ) {
				dbDelta( $statement );
				if ( $wpdb->last_error ) {
					throw new \RuntimeException( 'FileWarden schema installation failed.' );
				}
			}
			// Only require our own tables on fresh installs. Existing sites need access to engine repair.
			if ( false === get_option( 'filewarden_schema', false ) ) {
				Repository::require_transactions();
			}
			// Nullable unique UUIDs allow upgrades with existing rows; conditional writes are retry-safe.
			do {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Bounded migration of custom records.
				$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE uuid IS NULL LIMIT 100', $prefix . 'folders' ) );
				if ( $wpdb->last_error ) {
					throw new \RuntimeException( 'Folder migration read failed.' ); }
				foreach ( $ids as $id ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Prepared, conditional backfill preserves existing references.
					if ( false === $wpdb->query( $wpdb->prepare( 'UPDATE %i SET uuid = %s WHERE id = %d AND uuid IS NULL', $prefix . 'folders', wp_generate_uuid4(), $id ) ) ) {
						throw new \RuntimeException( 'Folder UUID migration failed.' );
					}
				}
				$count = count( $ids );
			} while ( 100 === $count );
			add_option( 'filewarden_root_uuid', wp_generate_uuid4(), '', false );
			if ( ! wp_is_uuid( get_option( 'filewarden_root_uuid' ), 4 ) ) {
				throw new \RuntimeException( 'Invalid root UUID.' ); }
			if ( in_array( get_option( 'filewarden_schema' ), array( '1', '2', '3', '4', '5' ), true ) && get_role( 'administrator' ) ) {
				get_role( 'administrator' )->add_cap( 'filewarden_manage_audit' ); }
			update_option( 'filewarden_schema', self::SCHEMA, false );
		} finally {
			$repository->unlock( $lock ); }
	}
}
