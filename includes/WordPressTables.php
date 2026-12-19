<?php
/** Explicit, bounded conversion of shared WordPress metadata tables.
 *
 * @package FileWarden
 */

namespace FileWarden;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Only the three fixed current-site table identifiers are permitted.
/** Operator maintenance is required; DDL has no multi-table rollback guarantee. */
final class WordPressTables {
	const CHECKPOINT         = 'filewarden_wordpress_table_conversion';
	const MAX_ROWS           = 200000;
	const MAX_BYTES          = 67108864;
	const ADVANCED_ROWS      = 1000000;
	const ADVANCED_BYTES     = 536870912;
	const ADVANCED_POSTMETA  = 'advanced-postmeta';
	const DIAGNOSTIC_ACTION  = 'filewarden_diagnostic_table';
	const SETUP_ACTION       = 'filewarden_setup_options';
	const RESTORATION_ACTION = 'filewarden_wp_tables';
	/** Internal converter connection.
	 *
	 * @var bool
	 */
	private static $running = false;

	/** Require both WordPress administration and FileWarden settings privileges.
	 *
	 * @throws \DomainException Without independent administration privileges.
	 */
	public static function authorize() {
		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'filewarden_manage_settings' ) ) {
			throw new \DomainException( 'Access denied.' ); }
	}
	/** Block plugin writers while an interrupted conversion awaits verification.
	 *
	 * @throws \RuntimeException On a pending or unreadable checkpoint.
	 */
	public static function guard() {
		if ( self::$running ) {
			return; }
		global $wpdb;
		$state = $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $wpdb->options, self::CHECKPOINT ) );
		if ( $wpdb->last_error || $state || PostmetaConversion::blocks() ) {
			throw new \RuntimeException( 'Database repair pending.' ); }
	}
	/** Exact logical table/primary-key pairs.
	 *
	 * @param bool|string $scope Full legacy scope, setup options, or a Diagnostic logical table.
	 * @throws WordPressTableIssue On an unknown table scope.
	 */
	private static function tables( $scope = false ) {
		global $wpdb;
		$tables = array(
			'options'  => array( $wpdb->options, 'option_id' ),
			'posts'    => array( $wpdb->posts, 'ID' ),
			'postmeta' => array( $wpdb->postmeta, 'meta_id' ),
		);
		if ( false === $scope ) {
			return $tables;
		}
		$logical = true === $scope ? 'options' : ( self::ADVANCED_POSTMETA === $scope ? 'postmeta' : $scope );
		if ( ! is_string( $logical ) || ! isset( $tables[ $logical ] ) ) {
			throw new WordPressTableIssue( 'FWDB_SCOPE' );
		}
		return array( $logical => $tables[ $logical ] );
	}

	/** Read a current or legacy conversion checkpoint scope.
	 *
	 * @param array $state Conversion checkpoint.
	 * @return bool|string
	 */
	public static function checkpoint_scope( array $state ) {
		return $state['diagnostic_table'] ?? ( $state['options_only'] ?? false );
	}

	/** Read eligibility independently so one oversized table cannot hide another.
	 *
	 * @return array Safe logical table states and active conversion channel.
	 */
	public static function diagnostic_status() {
		$pending    = get_option( self::CHECKPOINT );
		$scope      = is_array( $pending ) ? self::checkpoint_scope( $pending ) : false;
		$can_manage = current_user_can( 'manage_options' ) && current_user_can( 'filewarden_manage_settings' );
		$can_resume = is_array( $pending ) && (int) ( $pending['owner'] ?? 0 ) === get_current_user_id();
		$advanced   = PostmetaConversion::report();
		$tables     = array();
		foreach ( array_keys( self::tables() ) as $logical ) {
			$engine = '';
			$state  = 'unknown';
			$size   = array();
			if ( 'postmeta' === $logical && $advanced['active'] ) {
				$tables[ $logical ] = array(
					'engine' => '',
					'state'  => 'pending',
					'action' => false,
					'size'   => $advanced['size'],
				);
				continue;
			}
			try {
				$status = self::status( false, $logical );
				$engine = $status['engines'][ $logical ];
				$size   = $status['sizes'][ $logical ];
				$state  = 'innodb' === $engine ? 'verified' : ( $status['over_limit'][ $logical ] ? 'limited' : 'eligible' );
			} catch ( WordPressTableIssue $error ) {
				// Leave this table unavailable while observing the remaining tables.
				$state = 'unknown';
			}
			$resume             = $scope === $logical && 'limited' !== $state && 'unknown' !== $state;
			$tables[ $logical ] = array(
				'engine' => $engine,
				'state'  => $resume ? 'pending' : $state,
				'action' => $can_manage && ! $advanced['active'] && ( $pending ? $resume && $can_resume : 'eligible' === $state ),
				'size'   => $size,
			);
		}
		return array(
			'tables'   => $tables,
			'pending'  => $pending ? ( true === $scope ? 'setup' : ( is_string( $scope ) ? $scope : 'legacy' ) ) : '',
			'advanced' => $advanced + array(
				'available' => $can_manage && ( ! $pending || ( self::ADVANCED_POSTMETA === $scope && $can_resume ) ),
			),
		);
	}

	/** Sign the reviewed engines and distinguish Diagnostic from earlier flows.
	 *
	 * @param int         $time Review timestamp.
	 * @param array       $engines Observed engines.
	 * @param bool|string $scope Conversion scope.
	 * @return string
	 */
	private static function proof( $time, array $engines, $scope ) {
		$review = array( get_current_user_id(), $time, $engines );
		if ( is_string( $scope ) ) {
			$review[] = $scope;
		}
		return wp_hash( wp_json_encode( $review ) );
	}

	/** Observe exact engines and apply interactive safety bounds.
	 *
	 * @param bool        $bounded Enforce helper limits when preparing conversion.
	 * @param bool|string $scope Full legacy scope, setup options, or a Diagnostic logical table.
	 * @throws WordPressTableIssue On missing metadata, unsupported engines or bounds.
	 */
	public static function status( $bounded = true, $scope = false ) {
		global $wpdb;
		$tables   = self::tables( $scope );
		$names    = array_column( $tables, 0 );
		$previous = $wpdb->suppress_errors( true );
		try {
			$rows = 1 === count( $names )
				? $wpdb->get_results( $wpdb->prepare( 'SHOW TABLE STATUS WHERE Name = %s', $names[0] ), ARRAY_A )
				: $wpdb->get_results( $wpdb->prepare( 'SHOW TABLE STATUS WHERE Name IN (%s,%s,%s)', $names[0], $names[1], $names[2] ), ARRAY_A );
			if ( $wpdb->last_error || ! is_array( $rows ) || count( $rows ) !== count( $names ) ) {
				throw new WordPressTableIssue( 'FWDB_METADATA' ); }
			$by_name  = array_column( $rows, null, 'Name' );
			$engines  = array();
			$required = 0;
			$limits   = array();
			$sizes    = array();
			$advanced = self::ADVANCED_POSTMETA === $scope;
			foreach ( $tables as $logical => $table ) {
				$row = $by_name[ $table[0] ] ?? null;
				if ( ! $row ) {
					throw new WordPressTableIssue( 'FWDB_METADATA', $logical ); }
				if ( ! in_array( strtolower( (string) $row['Engine'] ), array( 'myisam', 'innodb' ), true ) ) {
					throw new WordPressTableIssue( 'FWDB_ENGINE', $logical ); }
				$bytes               = (int) $row['Data_length'] + (int) $row['Index_length'];
				$engines[ $logical ] = strtolower( $row['Engine'] );
				if ( $advanced && ( ! is_numeric( $row['Rows'] ) || ! is_numeric( $row['Data_length'] ) || ! is_numeric( $row['Index_length'] ) ) ) {
					throw new WordPressTableIssue( 'FWDB_METADATA', 'postmeta' );
				}
				$sizes[ $logical ]  = array(
					'rows'  => (int) $row['Rows'],
					'bytes' => $bytes,
				);
				$limits[ $logical ] = $bytes > ( $advanced ? self::ADVANCED_BYTES : self::MAX_BYTES ) || (int) $row['Rows'] > ( $advanced ? self::ADVANCED_ROWS : self::MAX_ROWS );
				// For a single Diagnostic table, InnoDB allocation estimates may grow after conversion.
				// Snapshot verification still enforces the exact row and content bounds on resume.
				if ( $bounded && $limits[ $logical ] && ( ! is_string( $scope ) || 'myisam' === $engines[ $logical ] ) ) {
					throw new WordPressTableIssue( $advanced ? 'FWDB_ADVANCED_LIMIT' : 'FWDB_TABLE_LIMIT', $logical ); }
				if ( 'myisam' === $engines[ $logical ] ) {
					$required += $advanced ? $bytes * 3 + 67108864 : $bytes * 2 + 16777216; }
			}
			return array(
				'engines'        => $engines,
				'required_bytes' => $required,
				'over_limit'     => $limits,
				'sizes'          => $sizes,
			);
		} finally {
			$wpdb->suppress_errors( $previous ); }
	}
	/** Hash full bounded content, schema and indexes; exclude only our checkpoint row.
	 *
	 * @param string $logical Fixed logical table key.
	 * @param bool   $advanced Stream digests for a standard postmeta table.
	 * @throws \RuntimeException If bounded verification fails.
	 * @throws WordPressTableIssue If the interactive limits are exceeded.
	 */
	private static function snapshot( $logical, $advanced = false ) {
		global $wpdb;
		list( $table, $key ) = self::tables()[ $logical ];
		$columns             = $wpdb->get_results( $wpdb->prepare( 'SHOW FULL COLUMNS FROM %i', $table ), ARRAY_A );
		$indexes             = $wpdb->get_results( $wpdb->prepare( 'SHOW INDEX FROM %i', $table ), ARRAY_A );
		$metadata            = $wpdb->get_row( $wpdb->prepare( 'SHOW TABLE STATUS WHERE Name = %s', $table ), ARRAY_A );
		if ( $wpdb->last_error || ! $columns || ! $indexes || ! $metadata ) {
			throw new \RuntimeException( 'Core table verification failed.' ); }
		if ( $advanced ) {
			$primary = array_values( array_filter( $indexes, static fn( $index ) => 'PRIMARY' === $index['Key_name'] ) );
			if ( array_column( $columns, 'Field' ) !== array( 'meta_id', 'post_id', 'meta_key', 'meta_value' )
				|| array_column( $primary, 'Column_name' ) !== array( 'meta_id' )
				|| null !== $primary[0]['Sub_part'] ) {
				throw new WordPressTableIssue( 'FWDB_ADVANCED_SCHEMA', 'postmeta' );
			}
		}
		$indexes = array_map( static fn( $row ) => array_intersect_key( $row, array_flip( array( 'Key_name', 'Non_unique', 'Seq_in_index', 'Column_name', 'Sub_part', 'Index_type', 'Collation', 'Null' ) ) ), $indexes );
		usort( $indexes, static fn( $a, $b ) => array( $a['Key_name'], (int) $a['Seq_in_index'] ) <=> array( $b['Key_name'], (int) $b['Seq_in_index'] ) );
		$hash  = hash_init( 'sha256' );
		$last  = '0';
		$count = 0;
		$bytes = 0;
		do {
			if ( $advanced ) {
				// Return fixed-size digests, even when individual metadata values are very large.
				$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT meta_id, post_id, SHA2(meta_key, 256) AS key_digest, SHA2(meta_value, 256) AS value_digest, meta_key IS NULL AS key_null, meta_value IS NULL AS value_null, COALESCE(OCTET_LENGTH(meta_key), 0) + COALESCE(OCTET_LENGTH(meta_value), 0) AS bytes FROM %i WHERE (%d = 1 OR meta_id > CAST(%s AS UNSIGNED)) ORDER BY meta_id LIMIT 200', $table, 0 === $count ? 1 : 0, $last ), ARRAY_A );
			} else {
				$rows = 'options' === $logical
				? $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE %i > CAST(%s AS UNSIGNED) AND option_name <> %s ORDER BY %i LIMIT 200', $table, $key, $last, self::CHECKPOINT, $key ), ARRAY_A )
				: $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE %i > CAST(%s AS UNSIGNED) ORDER BY %i LIMIT 200', $table, $key, $last, $key ), ARRAY_A );
			}
			if ( $wpdb->last_error || ! is_array( $rows ) ) {
				throw new \RuntimeException( 'Core table verification failed.' ); }
			foreach ( $rows as $row ) {
				if ( $advanced && ( ( ! (int) $row['key_null'] && 64 !== strlen( (string) $row['key_digest'] ) )
					|| ( ! (int) $row['value_null'] && 64 !== strlen( (string) $row['value_digest'] ) ) ) ) {
					throw new \RuntimeException( 'Core table verification failed.' );
				}
				$json = wp_json_encode( $row );
				if ( ! is_string( $json ) ) {
					throw new \RuntimeException( 'Core table verification failed.' ); }
				$bytes += $advanced ? (int) $row['bytes'] : strlen( $json );
				++$count;
				if ( $count > ( $advanced ? self::ADVANCED_ROWS : self::MAX_ROWS ) || $bytes > ( $advanced ? self::ADVANCED_BYTES : self::MAX_BYTES ) ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- The exception stores a fixed logical table key, never rendered as HTML.
					throw new WordPressTableIssue( $advanced ? 'FWDB_ADVANCED_LIMIT' : 'FWDB_TABLE_LIMIT', $logical ); }
				hash_update( $hash, strlen( $json ) . ':' . $json );
				$last = (string) $row[ $key ];
			}
			$batch_count = count( $rows );
		} while ( 200 === $batch_count );
		return array(
			'rows'     => $count,
			'data'     => hash_final( $hash ),
			'columns'  => hash( 'sha256', wp_json_encode( $columns ) ),
			'indexes'  => hash( 'sha256', wp_json_encode( $indexes ) ),
			'metadata' => array( $metadata['Collation'], $metadata['Auto_increment'] ),
		);
	}
	/** Update an existing reserved option without advancing its auto-increment.
	 *
	 * @param array $state Verified checkpoint.
	 * @throws \RuntimeException On checkpoint persistence failure.
	 */
	private static function save( array $state ) {
		global $wpdb;
		if ( false === $wpdb->update( $wpdb->options, array( 'option_value' => maybe_serialize( $state ) ), array( 'option_name' => self::CHECKPOINT ) ) ) {
			throw new \RuntimeException( 'Core table checkpoint failed.' ); }
		wp_cache_delete( self::CHECKPOINT, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
	}
	/** Real SQL exclusion while inspecting or converting a table.
	 *
	 * @param bool|string $scope Full legacy scope, setup options, or a Diagnostic logical table.
	 * @throws WordPressTableIssue If the SQL locks cannot be acquired.
	 */
	private static function lock_tables( $scope = false ) {
		global $wpdb;
		$tables = self::tables( $scope );
		if ( false === $scope ) {
			$result = $wpdb->query( $wpdb->prepare( 'LOCK TABLES %i WRITE, %i WRITE, %i WRITE', $wpdb->options, $wpdb->posts, $wpdb->postmeta ) );
		} elseif ( self::ADVANCED_POSTMETA === $scope ) {
			$result = $wpdb->query( $wpdb->prepare( 'LOCK TABLES %i WRITE', $wpdb->postmeta ) );
		} elseif ( isset( $tables['options'] ) ) {
			$result = $wpdb->query( $wpdb->prepare( 'LOCK TABLES %i WRITE', $wpdb->options ) );
		} else {
			// The options table holds the durable checkpoint, even when another table is converted.
			$target = reset( $tables );
			$result = $wpdb->query( $wpdb->prepare( 'LOCK TABLES %i WRITE, %i WRITE', $wpdb->options, $target[0] ) );
		}
		if ( false === $result ) {
			throw WordPressTableIssue::database( 'lock' ); }
	}
	/** Readiness report with a signed review; no DDL or physical path is returned.
	 *
	 * @param bool|string $scope Full legacy scope, setup options, or a Diagnostic logical table.
	 * @throws WordPressTableIssue For another administrator’s checkpoint or insufficient disk capacity.
	 */
	public static function preflight( $scope = false ) {
		self::authorize();
		global $wpdb;
		if ( self::ADVANCED_POSTMETA !== $scope && PostmetaConversion::blocks() ) {
			throw new WordPressTableIssue( 'FWDB_ADVANCED_BUSY', 'postmeta' );
		}
		$state = get_option( self::CHECKPOINT );
		if ( $state && ( ! is_array( $state ) || (int) ( $state['owner'] ?? 0 ) !== get_current_user_id() ) ) {
			throw new WordPressTableIssue( 'FWDB_OWNER' ); }
		if ( $state && self::checkpoint_scope( $state ) !== $scope ) {
			throw new WordPressTableIssue( 'FWDB_SCOPE' ); }
		$status = self::status( true, $scope );
		$wait   = (int) $wpdb->get_var( 'SELECT @@SESSION.lock_wait_timeout' );
		$wpdb->query( 'SET SESSION lock_wait_timeout = 5' );
		try {
			self::lock_tables( $scope ); } finally {
			$wpdb->query( 'UNLOCK TABLES' );
			$wpdb->query( $wpdb->prepare( 'SET SESSION lock_wait_timeout = %d', max( 1, $wait ) ) ); }
			$free     = false;
			$datadir  = $wpdb->get_var( 'SELECT @@datadir' );
			$sql_host = $wpdb->get_var( 'SELECT @@hostname' );
			$local    = 1 === preg_match( '/^(?:localhost|127\.0\.0\.1|\[::1\])(?::[0-9]+)?$/Di', DB_HOST ) && is_string( $sql_host ) && 0 === strcasecmp( $sql_host, (string) gethostname() );
			if ( $local && is_string( $datadir ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions -- Optional local observation. Treat denied filesystem access as unmeasurable.
				$free = FileIO::attempt( static fn() => is_dir( $datadir ) && is_readable( $datadir ) ? disk_free_space( $datadir ) : false ); }
			if ( false !== $free && $free < $status['required_bytes'] ) {
				throw new WordPressTableIssue( 'FWDB_DISK' ); }
			if ( $local && self::ADVANCED_POSTMETA === $scope ) {
				$temp = $wpdb->get_var( 'SELECT @@tmpdir' );
				// phpcs:ignore WordPress.WP.AlternativeFunctions -- Optional local SQL temporary volume check. The path is never reported.
				$temp_free = FileIO::attempt( static fn() => is_string( $temp ) && is_dir( $temp ) && is_readable( $temp ) ? disk_free_space( $temp ) : false );
				if ( false !== $temp_free && $temp_free < $status['required_bytes'] ) {
					throw new WordPressTableIssue( 'FWDB_DISK' );
				}
				if ( false === $temp_free ) {
					$free = false;
				}
			}
			$time = time();
			return array(
				'engines'        => $status['engines'],
				'sizes'          => $status['sizes'],
				'disk_measured'  => false !== $free,
				'required_bytes' => $status['required_bytes'],
				'pending'        => (bool) $state,
				'completed'      => count( $state['completed'] ?? array() ),
				'reviewed_at'    => $state['reviewed_at'] ?? $time,
				'proof'          => $state['proof'] ?? self::proof( $time, $status['engines'], $scope ),
			);
	}
	/** Convert at most one table, verify all snapshots and retain a resumable checkpoint.
	 *
	 * @param int         $reviewed_at Signed review timestamp.
	 * @param string      $proof Bound review digest.
	 * @param bool        $confirmed Backup and maintenance confirmed.
	 * @param bool        $disk_confirmed Host confirmed remote database disk space.
	 * @param bool|string $scope Full legacy scope, setup options, or a Diagnostic logical table.
	 * @throws \InvalidArgumentException On missing explicit confirmation.
	 * @throws \RuntimeException If conversion, verification or recovery cannot finish.
	 * @throws WordPressTableIssue If a table safety check or SQL operation blocks conversion.
	 * @throws \Throwable After retaining a prepared checkpoint and releasing locks.
	 */
	public static function step( $reviewed_at, $proof, $confirmed, $disk_confirmed, $scope = false ) {
		self::authorize();
		if ( true !== $confirmed || ! is_int( $reviewed_at ) || ! is_string( $proof ) ) {
			throw new \InvalidArgumentException( 'Conversion confirmation required.' ); }
		global $wpdb;
		$advanced = self::ADVANCED_POSTMETA === $scope;
		if ( $advanced && ! PostmetaConversion::owns_lock() ) {
			throw new WordPressTableIssue( 'FWDB_ADVANCED_WORKER', 'postmeta' );
		}
		$repo          = new Repository();
		$lock          = null;
		$sql_locked    = false;
		$created       = false;
		$prepared      = false;
		$tables        = self::tables( $scope );
		$previous      = $wpdb->suppress_errors( true );
		self::$running = true;
		$wait          = (int) $wpdb->get_var( 'SELECT @@SESSION.lock_wait_timeout' );
		$wpdb->query( 'SET SESSION lock_wait_timeout = 5' );
		try {
			$lock = $repo->lock( 'wordpress-table-conversion' );
			Repository::require_transactions();
			$review = self::preflight( $scope );
			$state  = get_option( self::CHECKPOINT );
			if ( ! $state ) {
				$expected = self::proof( $reviewed_at, $review['engines'], $scope );
				if ( $reviewed_at > time() || time() - $reviewed_at > 600 || ! hash_equals( $expected, $proof ) ) {
					throw new WordPressTableIssue( 'FWDB_REVIEW' ); }
			}
			if ( ! $review['disk_measured'] && true !== $disk_confirmed ) {
				throw new WordPressTableIssue( 'FWDB_DISK_UNKNOWN' ); }
			if ( ! $state && false !== $scope && ! in_array( 'myisam', $review['engines'], true ) ) {
				return array(
					'done'      => true,
					'completed' => 1,
					'engines'   => $review['engines'],
				);
			}
			if ( ! $state ) {
				$state = array(
					'owner'        => get_current_user_id(),
					'reviewed_at'  => $reviewed_at,
					'proof'        => $proof,
					'options_only' => true === $scope,
					'snapshots'    => array(),
					'completed'    => array(),
				);
				if ( is_string( $scope ) ) {
					$state['diagnostic_table'] = $scope;
				}
				if ( $advanced ) {
					self::lock_tables( $scope );
					$sql_locked                     = true;
					$state['snapshots']['postmeta'] = self::snapshot( 'postmeta', true );
					$wpdb->query( 'UNLOCK TABLES' );
					$sql_locked = false;
					if ( ! PostmetaConversion::owns_lock() ) {
						throw new WordPressTableIssue( 'FWDB_ADVANCED_WORKER', 'postmeta' );
					}
				}
				if ( ! add_option( self::CHECKPOINT, $state, '', false ) ) {
					throw new \RuntimeException( 'Core table checkpoint failed.' ); }
				$created  = true;
				$prepared = $advanced;
				self::lock_tables( $scope );
				$sql_locked = true;
				if ( ! $advanced ) {
					foreach ( array_keys( $tables ) as $logical ) {
						$state['snapshots'][ $logical ] = self::snapshot( $logical );
					}
					self::save( $state );
					$prepared = true;
				}
			} else {
				if ( ! hash_equals( (string) ( $state['proof'] ?? '' ), $proof ) || array_keys( $state['snapshots'] ?? array() ) !== array_keys( $tables ) ) {
					throw new \RuntimeException( 'Core table checkpoint failed.' ); }
				self::lock_tables( $scope );
				$sql_locked = true;
			}
			$converted = false;
			foreach ( $tables as $logical => $table ) {
				if ( self::snapshot( $logical, $advanced ) !== $state['snapshots'][ $logical ] ) {
					throw new WordPressTableIssue( 'FWDB_DATA_CHANGED', $logical ); }
				if ( in_array( $logical, $state['completed'], true ) ) {
					continue; }
				if ( 'myisam' === $review['engines'][ $logical ] && $converted ) {
					continue; }
				if ( 'myisam' === $review['engines'][ $logical ] ) {
					// DDL commits implicitly; reacquire locks because ALTER may release a table lock.
					$query = $wpdb->prepare( 'ALTER TABLE %i ENGINE=InnoDB, LOCK=EXCLUSIVE', $table[0] );
					if ( $advanced && ! PostmetaConversion::owns_lock() ) {
						throw new WordPressTableIssue( 'FWDB_ADVANCED_WORKER', 'postmeta' );
					}
					// wpdb may reconnect and retry a failed query. DDL must never replay on a new session.
					// phpcs:ignore WordPress.DB.RestrictedFunctions, WordPress.DB.PreparedSQL.NotPrepared -- Fixed prepared DDL, with no automatic reconnect in advanced mode.
					$result = $advanced ? mysqli_query( $wpdb->dbh, $query ) : $wpdb->query( $query );
					if ( false === $result ) {
						throw WordPressTableIssue::database( 'alter', $logical ); }
					self::lock_tables( $scope );
					$converted = true;
					if ( self::snapshot( $logical, $advanced ) !== $state['snapshots'][ $logical ] ) {
						throw new \RuntimeException( 'Core table verification failed.' ); }
				}
				if ( $advanced ) {
					$wpdb->query( 'UNLOCK TABLES' );
					$sql_locked = false;
					if ( ! PostmetaConversion::owns_lock() ) {
						throw new WordPressTableIssue( 'FWDB_ADVANCED_WORKER', 'postmeta' );
					}
				}
				$state['completed'][] = $logical;
				self::save( $state );
			}
			$wpdb->query( 'UNLOCK TABLES' );
			$sql_locked = false;
			$engines    = self::status( true, $scope )['engines'];
			$done       = count( $state['completed'] ) === count( $tables ) && ! array_diff( $engines, array( 'innodb' ) );
			if ( $done ) {
				if ( empty( $state['audited'] ) ) {
					$event = match ( $scope ) {
						true => 'wordpress_options_converted',
						false => 'wordpress_tables_converted',
						default => 'wordpress_table_converted',
					};
					( new AuditService() )->record( $event, 0, is_string( $scope ) ? array( 'context' => $advanced ? 'postmeta' : $scope ) : array() );
					$state['audited'] = true;
					self::save( $state );
				}
				if ( false === $wpdb->delete( $wpdb->options, array( 'option_name' => self::CHECKPOINT ) ) ) {
					throw new \RuntimeException( 'Core table checkpoint failed.' ); }
				wp_cache_delete( self::CHECKPOINT, 'options' );
				wp_cache_delete( 'notoptions', 'options' );
			}
			return array(
				'done'      => $done,
				'completed' => count( $state['completed'] ),
				'engines'   => $engines,
			);
		} catch ( \Throwable $error ) {
			if ( $created && ! $prepared ) {
				$wpdb->delete( $wpdb->options, array( 'option_name' => self::CHECKPOINT ) );
				wp_cache_delete( self::CHECKPOINT, 'options' ); }
			throw $error;
		} finally {
			if ( $sql_locked ) {
				$wpdb->query( 'UNLOCK TABLES' ); }
			$wpdb->query( $wpdb->prepare( 'SET SESSION lock_wait_timeout = %d', max( 1, $wait ) ) );
			if ( $lock ) {
				$repo->unlock( $lock ); }
			self::$running = false;
			$wpdb->suppress_errors( $previous );
		}
	}
	/** Nonce/capability-bound helper; return static guidance instead of SQL errors.
	 *
	 * @throws \InvalidArgumentException On an unknown operation.
	 * @throws WordPressTableIssue On an invalid scope.
	 */
	public static function handle() {
		$action = match ( current_action() ) {
			'wp_ajax_' . self::SETUP_ACTION => self::SETUP_ACTION,
			'wp_ajax_' . self::DIAGNOSTIC_ACTION => self::DIAGNOSTIC_ACTION,
			default => self::RESTORATION_ACTION,
		};
		check_ajax_referer( $action );
		nocache_headers();
		global $wpdb;
		$wpdb->suppress_errors( true );

		$preflight = false;
		try {
			self::authorize();
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Fixed operation and exact scalar flags; IDs and proof validated below.
			$input     = wp_unslash( $_POST );
			$preflight = 'preflight' === ( $input['operation'] ?? '' );
			$scope     = self::SETUP_ACTION === $action;
			if ( self::DIAGNOSTIC_ACTION === $action ) {
				$scope = $input['table'] ?? '';
				if ( ! in_array( $scope, array( 'options', 'posts', 'postmeta' ), true ) ) {
					throw new WordPressTableIssue( 'FWDB_SCOPE' );
				}
			}
			if ( $preflight ) {
				wp_send_json_success( self::preflight( $scope ) ); }
			if ( 'convert' !== ( $input['operation'] ?? '' ) ) {
				throw new \InvalidArgumentException( 'Unknown conversion action.' ); }
			wp_send_json_success( self::step( RestController::integer( $input['reviewed_at'] ?? null ), $input['proof'] ?? '', ( '1' === ( $input['confirmed'] ?? '' ) ), ( '1' === ( $input['disk_confirmed'] ?? '' ) ), $scope ) );
		} catch ( \Throwable $error ) {
			$denied = $error instanceof \DomainException && 'Access denied.' === $error->getMessage();
			wp_send_json_error( WordPressTableIssue::feedback( $error, $preflight ), $denied ? 403 : 400 );
		}
	}
}
