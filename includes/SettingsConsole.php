<?php
/** Categorized settings and measured storage health.
 *
 * @package FileWarden
 */

namespace FileWarden;

/** Save only submitted settings; hidden or absent categories never reset values. */
final class SettingsConsole {
	const FIELDS = array(
		'upload_mb'     => array( 50, 1, 1024 ),
		'trash_days'    => array( 30, 1, 3650 ),
		'audit_days'    => array( 365, 1, 3650 ),
		'audit_ip_days' => array( 30, 1, 3650 ),
	);

	/** One registry for navigation and panel headings; extensions may add read-only categories.
	 *
	 * @return array Validated category metadata.
	 */
	public static function sections() {
		$sections = array(
			'general'       => array(
				'label'       => __( 'General', 'filewarden' ),
				'description' => __( 'Personalize how FileWarden behaves.', 'filewarden' ),
				'icon'        => 'sliders-horizontal',
			),
			'accessibility' => array(
				'label'       => __( 'Accessibility', 'filewarden' ),
				'description' => '',
				'icon'        => 'accessibility',
			),
			'roles'         => array(
				'label'       => __( 'Roles and access', 'filewarden' ),
				'description' => '',
				'icon'        => 'users',
			),
			'notifications' => array(
				'label'       => __( 'Notifications', 'filewarden' ),
				'description' => '',
				'icon'        => 'bell',
			),
			'storage'       => array(
				'label'       => __( 'Storage and security', 'filewarden' ),
				'description' => __( 'Keep your documents separate from the plugin code.', 'filewarden' ),
				'icon'        => 'shield-check',
			),
			'backup'        => array(
				'label'       => __( 'Backup and migration', 'filewarden' ),
				'description' => __( 'Export or restore an encrypted library.', 'filewarden' ),
				'icon'        => 'download',
			),
			'retention'     => array(
				'label'       => __( 'Retention', 'filewarden' ),
				'description' => __( 'Choose how long deleted documents remain in the trash.', 'filewarden' ),
				'icon'        => 'archive-box',
			),
			'audit'         => array(
				'label'       => __( 'Audit log', 'filewarden' ),
				'description' => __( 'Choose how long recorded events are retained.', 'filewarden' ),
				'icon'        => 'scroll-text',
			),
		);
		if ( ! Delegations::admin() ) {
			unset( $sections['roles'] );
		}
		$filtered = apply_filters( 'filewarden_settings_sections', $sections );
		foreach ( is_array( $filtered ) ? $filtered : array() as $id => $section ) {
			if ( ! is_string( $id ) || '' === $id || sanitize_key( $id ) !== $id || ! is_array( $section )
				|| ! isset( $section['label'], $section['description'], $section['icon'] )
				|| ! is_string( $section['label'] ) || ! is_string( $section['description'] ) || ! is_string( $section['icon'] ) ) {
				continue; }
			$section['icon'] = sanitize_key( $section['icon'] );
			$sections[ $id ] = $section;
		}
		$sections['diagnostic'] = array(
			'label'       => __( 'Diagnostic', 'filewarden' ),
			'description' => __( 'Check prerequisites and identify blocked operations.', 'filewarden' ),
			'icon'        => 'stethoscope',
		);
		return $sections;
	}

	/** Validate every submitted value before persisting any setting.
	 *
	 * @param array        $source Posted settings.
	 * @param AuditService $audit Audit persistence.
	 * @throws \DomainException Without settings capability.
	 * @throws \InvalidArgumentException For invalid values.
	 * Persistence and audit failures propagate from the transaction.
	 */
	public static function save( array $source, AuditService $audit ) {
		if ( ! current_user_can( 'filewarden_manage_settings' ) ) {
			throw new \DomainException( 'Access denied.' ); }
		$values = array();
		foreach ( self::FIELDS as $name => $bounds ) {
			if ( ! array_key_exists( $name, $source ) ) {
				continue; }
			$value = RestController::integer( wp_unslash( $source[ $name ] ) );
			if ( $value < $bounds[1] || $value > $bounds[2] ) {
				throw new \InvalidArgumentException( 'Invalid settings.' ); }
			$values[ 'filewarden_' . $name ] = $value;
		}
		if ( array_key_exists( 'audit_collect_ip', $source ) ) {
			$ip_choice = wp_unslash( $source['audit_collect_ip'] );
			if ( ! is_string( $ip_choice ) || ! in_array( $ip_choice, array( '0', '1' ), true ) ) {
				throw new \InvalidArgumentException( 'Invalid audit IP setting.' );
			}
			$values['filewarden_audit_collect_ip'] = $ip_choice;
		}
		if ( array_key_exists( 'notification_seconds', $source ) ) {
			$value = RestController::integer( wp_unslash( $source['notification_seconds'] ) );
			if ( ! in_array( $value, Notice::DURATIONS, true ) ) {
				throw new \InvalidArgumentException( 'Invalid notification duration.' ); }
			$values['filewarden_notification_seconds'] = $value;
		}
		if ( array_key_exists( 'language', $source ) ) {
			$value = wp_unslash( $source['language'] );
			if ( ! is_string( $value ) || ! in_array( $value, Language::choices(), true ) ) {
				throw new \InvalidArgumentException( 'Invalid language.' );
			}
			$values['filewarden_language'] = $value;
		}
		if ( array_key_exists( 'allow_all_types', $source ) ) {
			$value = wp_unslash( $source['allow_all_types'] );
			if ( ! is_string( $value ) || ! in_array( $value, array( '0', '1' ), true ) ) {
				throw new \InvalidArgumentException( 'Invalid import policy.' );
			}
			$values['filewarden_allow_all_types'] = $value;
		}
		if ( ! $values ) {
			throw new \InvalidArgumentException( 'No settings submitted.' ); }
		$repo = new Repository();
		$lock = $repo->lock( 'settings' );
		try {
			$before = ImportPolicy::unrestricted( true );
			$after  = isset( $values['filewarden_allow_all_types'] ) ? '1' === $values['filewarden_allow_all_types'] : $before;
			if ( $after && ! $before && '1' !== ( $source['all_types_confirmed'] ?? null ) ) {
				throw new \InvalidArgumentException( 'Import confirmation required.' );
			}
			LibraryActions::options_transaction(
				array_keys( $values ),
				static function () use ( $values, $audit, $before, $after ) {
					$audit->record( 'settings_changed' );
					foreach ( $values as $name => $value ) {
						update_option( $name, $value );
						if ( (string) get_option( $name ) !== (string) $value ) {
							throw new \RuntimeException( 'Settings could not be saved.' );
						}
					}
					if ( $before !== $after ) {
						$audit->record( $after ? 'all_file_types_enabled' : 'all_file_types_disabled' );
					}
				}
			);
		} finally {
			$repo->unlock( $lock );
		}
	}

	/** Render real categories and health, without a security claim beyond the measured checks.
	 *
	 * @param DocumentService $service Services.
	 * @param AdminController $ui Form helpers.
	 */
	public static function page( DocumentService $service, AdminController $ui ) {
		if ( ! current_user_can( 'filewarden_manage_settings' ) ) {
			return; }
		$status  = 'unverified';
		$message = __( 'Not verified', 'filewarden' );
		try {
			$service->storage->root();
			$status  = 'verified';
			$message = __( 'Storage directory checks passed.', 'filewarden' );
		} catch ( \Throwable $error ) {
			$status  = str_contains( $error->getMessage(), 'verified' ) ? 'unverified' : 'critical';
			$message = $error instanceof StorageCheckFailed && 'migration' === $error->reason
				? __( 'Your encrypted files need to be migrated. Open Storage and security to copy and verify them before resuming file operations.', 'filewarden' )
				: ( $error instanceof StorageCheckFailed ? StorageMigrationConsole::message( $error ) : __( 'Storage protection could not be verified. File operations remain blocked. Check your hosting configuration.', 'filewarden' ) );
		}
		$database       = DatabaseUpgrade::status();
		$pending        = (bool) get_option( DatabaseUpgrade::CHECKPOINT );
		$database_ready = 'ready' === $database['state'] && ! $pending;
		$checked        = time();
		update_option( 'filewarden_storage_checked_at', $checked, false );
		$warning = ! class_exists( '\ZipArchive' ) || wp_max_upload_size() < (int) get_option( 'filewarden_upload_mb', 50 ) * MB_IN_BYTES;
		if ( ! class_exists( '\DOMDocument' ) ) {
			$warning = true; }
		$labels = array(
			'unverified' => __( 'Not verified', 'filewarden' ),
			'verified'   => __( 'Verified', 'filewarden' ),
			'critical'   => __( 'Critical', 'filewarden' ),
		);
		echo '<div class="wrap fw-workspace fw-settings" lang="' . esc_attr( Language::html() ) . '">';
		AdminBrand::heading( __( 'FileWarden settings', 'filewarden' ), 'sliders-horizontal' );
		echo '<section class="fw-content fw-health" data-storage-status="' . esc_attr( $status ) . '"><div class="fw-health-summary"><span class="fw-action-icon fw-icon-shield-check" aria-hidden="true"></span><h2>' . esc_html__( 'FileWarden health', 'filewarden' ) . '</h2><strong class="fw-health-status">' . esc_html__( 'Storage', 'filewarden' ) . ' : ' . esc_html( $labels[ $status ] ) . '</strong><span class="fw-health-check">' . esc_html__( 'Last check', 'filewarden' ) . ' <time datetime="' . esc_attr( gmdate( 'c', $checked ) ) . '">' . esc_html( wp_date( 'Y-m-d H:i:s T', $checked ) ) . '</time></span></div>';
		if ( 'verified' !== $status ) {
			echo '<p class="fw-health-alert">' . esc_html( $message ) . '</p>'; }
		if ( $warning ) {
			echo '<p class="fw-health-warning">' . esc_html__( 'Warning: server upload limits or ZIP support restrict available imports.', 'filewarden' ) . '</p>'; }
		echo '<details class="fw-health-details"><summary>' . esc_html__( 'Details', 'filewarden' ) . '</summary><dl><dt>' . esc_html__( 'Storage', 'filewarden' ) . '</dt><dd><strong>' . esc_html( $labels[ $status ] ) . '</strong> — ' . esc_html( $message ) . '</dd><dt>' . esc_html__( 'Database', 'filewarden' ) . '</dt><dd class="fw-database-summary">' . esc_html( $database_ready ? __( 'Operational — The three tables use InnoDB.', 'filewarden' ) : __( 'Attention required — Review Storage and security.', 'filewarden' ) ) . '</dd><dt>' . esc_html__( 'Configuration', 'filewarden' ) . '</dt><dd>' . esc_html( $warning ? __( 'Warning: server upload limits or ZIP support restrict available imports.', 'filewarden' ) : __( 'Required upload capabilities are available.', 'filewarden' ) ) . '</dd><dt>' . esc_html__( 'Last check', 'filewarden' ) . '</dt><dd><time>' . esc_html( wp_date( 'Y-m-d H:i:s T', $checked ) ) . '</time></dd></dl></details>';
		if ( ! $database_ready ) {
			echo '<p class="fw-database-alert">' . esc_html__( 'Database attention required. Review Storage and security; folder deletion remains blocked until transactional tables are verified.', 'filewarden' ) . ' <a href="#fw-settings-storage" data-fw-open-storage>' . esc_html__( 'Review Storage and security', 'filewarden' ) . '</a></p>'; }
		echo '</section>';
		if ( $warning ) {
			Notice::show( __( 'Server limits or missing PHP extensions restrict imports. Review Storage and security before uploading.', 'filewarden' ), 'warning' ); }
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only post/redirect feedback, never authorization.
		$result = isset( $_GET['result'] ) && is_string( $_GET['result'] ) ? sanitize_key( wp_unslash( $_GET['result'] ) ) : '';
		if ( $result ) {
			if ( 'database_repaired' === $result && Notice::verified( $result ) ) {
				Notice::show( __( 'The three FileWarden tables use InnoDB. Their records and indexes were verified. Folder deletion can now be retried.', 'filewarden' ), 'success', __( 'Database verified', 'filewarden' ) );
			} elseif ( 'database_failed' === $result ) {
				Notice::show( __( 'Database repair could not be confirmed. No table was reset. A partial conversion may have occurred; review the database and retry the repair after checking your backup.', 'filewarden' ), 'error', __( 'Database repair incomplete', 'filewarden' ), true );
			} elseif ( 'success' !== $result || Notice::verified( $result ) ) {
				Notice::show( 'success' === $result ? __( 'Settings saved.', 'filewarden' ) : __( 'Settings could not be saved.', 'filewarden' ), 'success' === $result ? 'success' : 'error', 'success' === $result ? __( 'Settings saved', 'filewarden' ) : __( 'Settings not saved', 'filewarden' ) ); }
		}
		$sections = self::sections();
		echo '<div class="fw-settings-layout"><nav class="fw-settings-nav" aria-label="' . esc_attr__( 'Settings categories', 'filewarden' ) . '"><p class="fw-settings-kicker">' . esc_html__( 'Preferences', 'filewarden' ) . '</p><div class="fw-settings-links">';
		foreach ( $sections as $id => $section ) {
			$icon = plugins_url( 'assets/icons/' . $section['icon'] . '.svg', FILEWARDEN_PATH . 'filewarden.php' );
			echo '<a href="#fw-settings-' . esc_attr( $id ) . '" data-settings-section="' . esc_attr( $id ) . '"><span class="fw-settings-icon" aria-hidden="true" style="' . esc_attr( '--fw-settings-icon:url(' . $icon . ')' ) . '"></span><span class="fw-settings-label">' . esc_html( $section['label'] ) . '</span></a>'; }
		echo '</div></nav><section class="fw-content">';
		$ui->form_start( 'settings' );
		foreach ( $sections as $id => $section ) {
			if ( in_array( $id, array( 'backup', 'diagnostic', 'roles', 'notifications' ), true ) ) {
				continue; }
			echo '<section id="fw-settings-' . esc_attr( $id ) . '" class="fw-settings-panel"><h2 tabindex="-1"><span aria-hidden="true" class="fw-settings-icon" style="' . esc_attr( '--fw-settings-icon:url(' . plugins_url( 'assets/icons/' . $section['icon'] . '.svg', FILEWARDEN_PATH . 'filewarden.php' ) . ')' ) . '"></span>' . esc_html( $section['label'] ) . '</h2><p class="fw-settings-description">' . esc_html( $section['description'] ) . '</p>';
			if ( 'general' === $id ) {
				self::language_panel();
				echo '<h3><span class="fw-action-icon fw-icon-info" aria-hidden="true"></span> ' . esc_html__( 'Alerts and confirmations', 'filewarden' ) . '</h3><p><label for="fw-notification-seconds">' . esc_html__( 'Display duration', 'filewarden' ) . '</label><select id="fw-notification-seconds" name="notification_seconds" aria-describedby="fw-notification-help">';
				foreach ( Notice::DURATIONS as $seconds ) {
					/* translators: %d: notification duration in seconds. */
					$duration_label = sprintf( __( '%d seconds', 'filewarden' ), $seconds );
					if ( 10 === $seconds ) {
						$duration_label .= ' — ' . __( 'default', 'filewarden' ); }
					echo '<option value="' . esc_attr( $seconds ) . '"' . selected( Notice::duration(), $seconds, false ) . '>' . esc_html( $duration_label ) . '</option>';
				}
				echo '</select></p><p id="fw-notification-help" class="description">' . esc_html__( 'Choose how long temporary messages appear in the top right of FileWarden.', 'filewarden' ) . '</p><button type="button" class="button fw-button-accent" id="fw-test-duration" data-title="' . esc_attr__( 'Example confirmation', 'filewarden' ) . '" data-message="' . esc_attr__( 'This message disappears after {seconds} seconds.', 'filewarden' ) . '">' . esc_html__( 'Test display', 'filewarden' ) . '</button>'; }
			if ( 'accessibility' === $id ) {
				Accessibility::cards();
			}
			if ( 'storage' === $id ) {
				echo '<p><a class="button fw-button-accent" href="' . esc_url( SetupWizard::url() ) . '"><span class="fw-action-icon fw-icon-rotate-ccw" aria-hidden="true"></span>' . esc_html_x( 'Relaunch setup wizard', 'Setup wizard', 'filewarden' ) . '</a></p>';
				echo '<p>' . esc_html__( 'Documents are stored separately from the plugin. Storage operations remain blocked until protection is verified.', 'filewarden' ) . '</p><p>' . esc_html( $message ) . '</p>'; }
			if ( 'storage' === $id ) {
				StorageMigrationConsole::render( $service->storage );
				self::import_panel();
				submit_button( __( 'Save settings', 'filewarden' ), 'primary', 'save_storage', false );
				AttemptSettings::panel();
				WordPressTableConsole::render();
				if ( ! $database_ready ) {
					self::database_panel( $database, $pending );
				}
			}
			$field = match ( $id ) {
				'retention' => 'trash_days', 'audit' => 'audit_days', default => null };
			if ( $field ) {
				$label = match ( $field ) {
					'trash_days' => __( 'Trash retention (days)', 'filewarden' ), default => __( 'Audit retention (days)', 'filewarden' ) };
				$bounds = self::FIELDS[ $field ];
				echo '<p><label for="fw-setting-' . esc_attr( $field ) . '">' . esc_html( $label ) . '</label><input type="number" id="fw-setting-' . esc_attr( $field ) . '" name="' . esc_attr( $field ) . '" min="' . esc_attr( $bounds[1] ) . '" max="' . esc_attr( $bounds[2] ) . '" value="' . esc_attr( get_option( 'filewarden_' . $field, $bounds[0] ) ) . '" required></p>';
			}
			if ( 'audit' === $id ) {
				echo '<section class="fw-audit-ip-settings"><h3>' . esc_html__( 'Network origin of sensitive events', 'filewarden' ) . '</h3><input type="hidden" name="audit_collect_ip" value="0"><label><input type="checkbox" name="audit_collect_ip" value="1"' . checked( '1' === get_option( 'filewarden_audit_collect_ip', '0' ), true, false ) . '> ' . esc_html__( 'Record IP addresses for access refusals and sensitive operations', 'filewarden' ) . '</label><p class="description">' . esc_html__( 'Disabled by default. Includes permission and security-setting changes, permanent deletion, audit exports and backup/restoration operations. Ordinary document views are excluded.', 'filewarden' ) . '</p><p><label for="fw-audit-ip-days">' . esc_html__( 'IP retention (days)', 'filewarden' ) . '</label><input id="fw-audit-ip-days" name="audit_ip_days" type="number" min="1" max="3650" value="' . esc_attr( get_option( 'filewarden_audit_ip_days', 30 ) ) . '" required></p><p class="description">' . esc_html__( 'Initially 30 days, never longer than audit retention. Expired IPs are hidden immediately and erased by scheduled cleanup. Disabling collection stops new IP records.', 'filewarden' ) . '</p><p class="description">' . esc_html__( 'The server connection address is used. Forwarded headers are accepted only from proxies explicitly configured by the server operator.', 'filewarden' ) . '</p></section>';
				echo '<a class="button fw-button-accent" href="' . esc_url( admin_url( 'admin.php?page=filewarden-audit' ) ) . '"><span class="fw-action-icon fw-icon-scroll-text" aria-hidden="true"></span>' . esc_html__( 'Open audit log', 'filewarden' ) . '</a>'; }
			echo '</section>';
		}
		submit_button( __( 'Save settings', 'filewarden' ) );
		echo '</form>';
		$ui->form_start( 'database_repair' );
		echo '</form>';
		AttemptSettings::forms();
		self::import_confirmation();
		Delegations::settings();
		Notifications::settings();
		BackupConsole::render();
		DiagnosticConsole::render();
		echo '</section></div></div>';
	}

	/** Render the plugin-wide language preference before notification settings. */
	private static function language_panel() {
		echo '<section class="fw-language-settings"><h3><span class="fw-action-icon fw-icon-languages" aria-hidden="true"></span>' . esc_html__( 'Language', 'filewarden' ) . '</h3><p><label for="fw-language">' . esc_html__( 'FileWarden language', 'filewarden' ) . '</label><select id="fw-language" name="language" aria-describedby="fw-language-help">';
		foreach ( array(
			'auto'  => __( 'Automatic — Site language', 'filewarden' ),
			'fr_FR' => 'FR — Français',
			'en_US' => 'EN — English',
		) as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '"' . selected( Language::choice(), $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></p><p class="description" id="fw-language-help">' . esc_html__( 'Choose the language of FileWarden interfaces and messages. Automatic mode uses English when the site language is unavailable.', 'filewarden' ) . '</p>';
		/* translators: %s: native language name. */
		echo '<p class="fw-language-current">' . esc_html( sprintf( __( 'Language in use: %s', 'filewarden' ), Language::LANGUAGES[ Language::locale() ] ) ) . '</p></section>';
	}

	/** Render a default-off opt-in without weakening the independent storage controls. */
	private static function import_panel() {
		$enabled = ImportPolicy::unrestricted();
		echo '<section class="fw-import-settings"><h3><span class="fw-action-icon fw-icon-files" aria-hidden="true"></span> ' . esc_html__( 'File types and sizes', 'filewarden' ) . '</h3><input type="hidden" name="allow_all_types" value="0"><div class="fw-import-option"><label for="fw-allow-all-types"><input id="fw-allow-all-types" type="checkbox" name="allow_all_types" value="1" data-fw-enabled="' . ( $enabled ? 'true' : 'false' ) . '"' . checked( $enabled, true, false ) . '> ' . esc_html__( 'Allow all file types', 'filewarden' ) . '</label><p>' . esc_html__( 'By default, executables, macros, active content and unsafe archives are refused. This option allows additional formats. Access, storage and size restrictions still apply.', 'filewarden' ) . '</p><p class="fw-import-caution">' . esc_html__( 'Advanced option — disabled by default', 'filewarden' ) . '</p></div>';
		if ( $enabled ) {
			echo '<p class="fw-import-active"><strong>' . esc_html__( 'All file types are allowed.', 'filewarden' ) . '</strong> ' . esc_html__( 'Format and active-content restrictions are lifted. Check the origin of shared files.', 'filewarden' ) . '</p>';
		} else {
			echo '<noscript><p class="fw-import-caution">' . esc_html__( 'Some files may contain malicious programs, macros or scripts. Sharing and opening them can put users at risk.', 'filewarden' ) . '</p><label><input type="checkbox" name="all_types_confirmed" value="1"> ' . esc_html__( 'I understand the risks and confirm that I want to allow all file types.', 'filewarden' ) . '</label></noscript>';
		}
		$bounds = self::FIELDS['upload_mb'];
		echo '<p><label for="fw-setting-upload_mb">' . esc_html__( 'Maximum file size (MB)', 'filewarden' ) . '</label><input id="fw-setting-upload_mb" name="upload_mb" type="number" required min="' . esc_attr( $bounds[1] ) . '" max="' . esc_attr( $bounds[2] ) . '" value="' . esc_attr( get_option( 'filewarden_upload_mb', $bounds[0] ) ) . '"></p><div class="fw-size-notice"><strong>' . esc_html__( 'Maximum file size (MB)', 'filewarden' ) . ' · <output for="fw-setting-upload_mb">' . esc_html( get_option( 'filewarden_upload_mb', $bounds[0] ) ) . '</output></strong> — ' . esc_html__( 'A lower server limit takes precedence.', 'filewarden' ) . '<br>' . esc_html__( 'ZIP files remain downloadable archives; they are inspected but never extracted automatically.', 'filewarden' ) . '</div></section>';
	}

	/** Native dialog: cancellation never activates or saves the opt-in. */
	private static function import_confirmation() {
		echo '<dialog class="fw-import-dialog" aria-labelledby="fw-import-dialog-title" aria-describedby="fw-import-dialog-description"><div class="fw-import-dialog-heading"><span class="fw-action-icon fw-icon-warning" aria-hidden="true"></span><span>' . esc_html__( 'Security confirmation', 'filewarden' ) . '</span></div><h2 id="fw-import-dialog-title">' . esc_html__( 'Allow all file types?', 'filewarden' ) . '</h2><p id="fw-import-dialog-description">' . esc_html__( 'Some files may contain malicious programs, macros or scripts. Sharing and opening them can put users at risk.', 'filewarden' ) . '</p><p class="fw-import-caution">' . esc_html__( 'Enable this option only if you trust the origin of the files and understand the risks.', 'filewarden' ) . '</p><p>' . esc_html__( 'After confirming, save the settings to apply your choice.', 'filewarden' ) . '</p><div class="fw-import-dialog-actions"><button class="button" type="button" data-fw-import-cancel autofocus>' . esc_html__( 'Cancel', 'filewarden' ) . '</button><button class="button button-primary" type="button" data-fw-import-confirm>' . esc_html__( 'Confirm activation', 'filewarden' ) . '</button></div></dialog>';
	}

	/** Render an explicit repair offer; controls belong to a separate non-nested form.
	 *
	 * @param array $database Measured table engines.
	 * @param bool  $pending Interrupted repair checkpoint.
	 */
	private static function database_panel( array $database, $pending ) {
		echo '<div id="fw-database-repair-section" class="fw-database-panel" tabindex="-1"><h3>' . esc_html__( 'Transactional database tables', 'filewarden' ) . '</h3>';
		$messages = array(
			'ready'        => __( 'The three FileWarden tables use InnoDB.', 'filewarden' ),
			'incompatible' => __( 'Existing MyISAM tables prevent safe folder deletion. Convert the three FileWarden tables to InnoDB after backing up.', 'filewarden' ),
			'missing'      => __( 'A FileWarden table is missing or its engine is unreadable. Ask your host to verify the installation before repairing.', 'filewarden' ),
			'unavailable'  => __( 'Table metadata could not be read. Ask your host to check database permissions. No engine change can be offered safely.', 'filewarden' ),
			'unsupported'  => __( 'An unsupported database engine was found. Ask your host to review it; automatic conversion is unavailable.', 'filewarden' ),
		);
		echo '<p>' . esc_html( $messages[ $database['state'] ] ) . '</p><ul>';
		foreach ( $database['engines'] as $table => $engine ) {
			echo '<li><code>' . esc_html( $table ) . '</code> : ' . esc_html( $engine ) . '</li>'; }
		echo '</ul>';
		if ( $pending ) {
			echo '<p class="fw-database-alert">' . esc_html__( 'A repair checkpoint remains. FileWarden writes are paused until the integrity check and repair succeed. Do not delete this checkpoint or reset the tables.', 'filewarden' ) . '</p>'; }
		if ( 'incompatible' === $database['state'] || ( $pending && 'ready' === $database['state'] ) ) {
			echo '<p>' . esc_html__( 'Back up the complete database, encryption key and document storage first. Pause external writers and allow time and free disk space for the conversion. ALTER TABLE commits each table separately; a failed repair may need to be resumed. Document files are not moved.', 'filewarden' ) . '</p><p><label><input type="checkbox" name="backup_confirmed" value="1" form="fw-database-repair" required> ' . esc_html__( 'I have a complete backup and have paused external writes for this maintenance operation.', 'filewarden' ) . '</label></p><button class="button" type="submit" form="fw-database-repair"><span class="fw-action-icon fw-icon-shield-check" aria-hidden="true"></span>' . esc_html__( 'Verify and repair database tables', 'filewarden' ) . '</button>'; }
		echo '</div>';
	}
}
