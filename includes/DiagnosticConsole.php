<?php
/** Settings-only, nonce-protected diagnostics.
 *
 * @package FileWarden
 */

namespace FileWarden;

/** Read results locally; never repair or expose raw errors. */
final class DiagnosticConsole {
	/** Render outside the settings save form. */
	public static function render() {
		echo '<section id="fw-settings-diagnostic" class="fw-settings-panel fw-diagnostic"' . ( get_option( PostmetaConversion::JOB ) ? ' data-postmeta-follow' : '' ) . '><h2 tabindex="-1"><span class="fw-action-icon fw-icon-stethoscope" aria-hidden="true"></span>' . esc_html__( 'Diagnostic', 'filewarden' ) . '</h2><p class="fw-settings-description">' . esc_html__( 'Check prerequisites and identify the causes of blocked operations.', 'filewarden' ) . '</p><div class="fw-diagnostic-actions"><button type="button" class="button button-primary" data-diagnostic-run disabled><span class="fw-action-icon fw-icon-stethoscope" aria-hidden="true"></span>' . esc_html__( 'Run diagnostic', 'filewarden' ) . '</button><button type="button" class="button" data-diagnostic-download disabled><span class="fw-action-icon fw-icon-download" aria-hidden="true"></span>' . esc_html__( 'Technical report', 'filewarden' ) . '</button></div><p data-diagnostic-status role="status" aria-live="polite">' . esc_html__( 'No diagnostic has been run in this page.', 'filewarden' ) . '</p><div data-diagnostic-checks></div><details class="fw-diagnostic-report" hidden><summary>' . esc_html__( 'View report contents', 'filewarden' ) . '</summary><p>' . esc_html__( 'Only versions, limits and measured results are included. No passwords, keys, physical paths, IP addresses, document names or account identities.', 'filewarden' ) . '</p><pre></pre></details><p class="description">' . esc_html__( 'Running the diagnostic makes no database repairs. Table conversion requires a separate confirmation.', 'filewarden' ) . '</p><noscript><p>' . esc_html__( 'Enable JavaScript to run diagnostics and download the report.', 'filewarden' ) . '</p></noscript>';
		echo '<template id="fw-diagnostic-table-template">';
		WordPressTableConsole::render( false, true );
		echo '</template><template id="fw-diagnostic-advanced-template"><section class="fw-wp-conversion fw-diagnostic-table-panel fw-postmeta-advanced" tabindex="-1" aria-labelledby="fw-advanced-heading"><h3 id="fw-advanced-heading">' . esc_html__( 'Advanced postmeta conversion', 'filewarden' ) . '</h3><p>' . esc_html__( 'Converting this WordPress table can temporarily block site access and uses additional database disk space. Keep maintenance active until the result is verified.', 'filewarden' ) . '</p><p class="description">' . esc_html__( 'Advanced limits are 1,000,000 rows and 512 MiB. FileWarden verifies the table contents before and after conversion.', 'filewarden' ) . '</p><p class="description" data-advanced-launch-mode></p><p role="status" aria-live="polite" data-advanced-status></p><button type="button" class="button" data-advanced-review>' . esc_html__( 'Check conversion prerequisites', 'filewarden' ) . '</button><div data-advanced-confirm hidden><p data-advanced-capacity></p><label><input type="checkbox" name="backup"> ' . esc_html__( 'I have an independent complete database backup available for recovery.', 'filewarden' ) . '</label><label><input type="checkbox" name="maintenance"> ' . esc_html__( 'Site writes, other scheduled tasks and external database writers are stopped for maintenance.', 'filewarden' ) . '</label><label><input type="checkbox" name="advanced"> ' . esc_html__( 'I confirm conversion beyond the guided size limit during this maintenance window.', 'filewarden' ) . '</label><label data-advanced-disk><input type="checkbox" name="disk"> ' . esc_html__( 'My host has confirmed enough free space on the database server for this conversion.', 'filewarden' ) . '</label><button type="button" class="button button-primary" data-advanced-queue disabled>' . esc_html__( 'Convert postmeta to InnoDB', 'filewarden' ) . '</button></div></section></template></section>';
	}

	/** Load local UI and safe translated labels. */
	public static function assets() {
		wp_enqueue_script( 'filewarden-diagnostic', plugins_url( 'assets/diagnostic.js', FILEWARDEN_PATH . 'filewarden.php' ), array( 'filewarden-notices', 'filewarden-wp-tables' ), FILEWARDEN_VERSION . '-' . substr( hash_file( 'sha256', FILEWARDEN_PATH . 'assets/diagnostic.js' ), 0, 12 ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Content-address the same-version corrective candidate.
		wp_localize_script(
			'filewarden-diagnostic',
			'filewardenDiagnostic',
			array(
				'storageURL'  => admin_url( 'admin.php?page=filewarden-settings&repair=wordpress#fw-settings-storage' ),
				'convert'     => __( 'Prepare conversion to InnoDB', 'filewarden' ),
				'resume'      => __( 'Resume conversion', 'filewarden' ),
				'wizardURL'   => SetupWizard::url(),
				'wizard'      => __( 'Open the setup wizard', 'filewarden' ),
				'legacy'      => __( 'Resume the pending conversion in Storage and security', 'filewarden' ),
				'inProgress'  => __( 'A conversion is pending. Resume it before starting another table.', 'filewarden' ),
				/* translators: %s: logical WordPress table name. */
				'converted'   => __( 'The %s table was verified as InnoDB.', 'filewarden' ),
				'advanced'    => array(
					'action'         => PostmetaConversion::ACTION,
					'nonce'          => wp_create_nonce( PostmetaConversion::ACTION ),
					'command'        => 'wp ' . PostmetaConversion::COMMAND,
					'prepare'        => __( 'Prepare advanced conversion', 'filewarden' ),
					'host'           => __( 'Copy details for your host', 'filewarden' ),
					'copied'         => __( 'Conversion details copied.', 'filewarden' ),
					'copyHint'       => __( 'Copy the selected text and share it with your host.', 'filewarden' ),
					'hostRequest'    => __( 'Please review this WordPress postmeta table and plan its conversion from MyISAM to InnoDB during maintenance.', 'filewarden' ),
					'worker'         => __( 'Direct launch is disabled. Run this WP-CLI command from the WordPress directory, then rerun Diagnostic. Run the command again after confirmation.', 'filewarden' ),
					/* translators: 1: observed number of rows, 2: observed size in MiB. */
					'size'           => __( 'Observed size: %1$s rows, %2$s MiB including indexes.', 'filewarden' ),
					'rowsLimit'      => __( 'Guided row limit exceeded (200,000).', 'filewarden' ),
					'bytesLimit'     => __( 'Guided size limit exceeded (64 MiB).', 'filewarden' ),
					'overLimit'      => __( 'This table also exceeds the advanced conversion limits.', 'filewarden' ),
					/* translators: %s: estimated required database disk space in MiB. */
					'measured'       => __( 'Measured database disk space covers the current estimate (%s MiB).', 'filewarden' ),
					/* translators: %s: estimated required database disk space in MiB. */
					'unknown'        => __( 'Available database disk space could not be measured. Confirm at least %s MiB with your host.', 'filewarden' ),
					'checking'       => __( 'Checking the server and conversion prerequisites…', 'filewarden' ),
					'unavailable'    => __( 'The conversion status could not be retrieved. Retry Diagnostic to check the latest result.', 'filewarden' ),
					'queued'         => __( 'Waiting for the server task. You can reopen Diagnostic to follow the conversion.', 'filewarden' ),
					'running'        => __( 'The server is converting or verifying postmeta. Keep maintenance active.', 'filewarden' ),
					'starting'       => __( 'Starting the conversion on the server…', 'filewarden' ),
					'directFallback' => __( 'Direct launch was not confirmed. Run the WP-CLI command during this maintenance window to process the queued conversion.', 'filewarden' ),
					'directMode'     => __( 'WordPress starts the conversion directly after confirmation. No scheduled task is required. Keep this tab open until the result is verified. If the connection drops, run Diagnostic again.', 'filewarden' ),
					'cliMode'        => __( 'After confirmation, run the WP-CLI command within three minutes unless it is already scheduled.', 'filewarden' ),
					'interrupted'    => __( 'Conversion requires attention.', 'filewarden' ),
					'verified'       => __( 'Conversion verified. The postmeta table uses InnoDB.', 'filewarden' ),
					'limits'         => array( WordPressTables::ADVANCED_ROWS, WordPressTables::ADVANCED_BYTES ),
					'guided'         => array( WordPressTables::MAX_ROWS, WordPressTables::MAX_BYTES ),
				),
				'tableStates' => array(
					'verified' => __( 'Verified', 'filewarden' ),
					'eligible' => __( 'Eligible for review', 'filewarden' ),
					'limited'  => __( 'Exceeds the guided conversion limit of 200,000 rows or 64 MiB. Ask your host to convert this table during maintenance.', 'filewarden' ),
					'unknown'  => __( 'Eligibility could not be verified.', 'filewarden' ),
					'pending'  => __( 'Conversion pending', 'filewarden' ),
				),
				'storage'     => __( 'Open Storage and security', 'filewarden' ),
				'endpoint'    => admin_url( 'admin-ajax.php' ),
				'nonce'       => wp_create_nonce( 'filewarden_diagnostic' ),
				'groups'      => Diagnostics::groups(),
				'states'      => array(
					'good'    => __( 'Verified', 'filewarden' ),
					'blocked' => __( 'Blocking', 'filewarden' ),
					'unknown' => __( 'Not verified', 'filewarden' ),
				),
				'working'     => __( 'Running the server checks…', 'filewarden' ),
				'good'        => __( 'No blocking issue was detected by these checks.', 'filewarden' ),
				'blocked'     => __( 'An operation requires attention. Open the details below.', 'filewarden' ),
				'unknown'     => __( 'Diagnostic incomplete. Some checks could not be verified.', 'filewarden' ),
				'failed'      => __( 'Diagnostic unavailable. Check your session and permissions, then retry.', 'filewarden' ),
				'downloaded'  => __( 'The browser has been asked to download the technical report.', 'filewarden' ),
			)
		);
	}

	/** Run only for a current authorized user and valid diagnostic nonce.
	 *
	 * @param DocumentService $service Shared services.
	 */
	public static function handle( DocumentService $service ) {
		check_ajax_referer( 'filewarden_diagnostic' );
		if ( ! current_user_can( 'filewarden_manage_settings' ) ) {
			wp_send_json_error( array( 'message' => __( 'Diagnostic access denied.', 'filewarden' ) ), 403 );
		}
		nocache_headers();
		try {
			wp_send_json_success( Diagnostics::run( $service ) );
		} catch ( \Throwable $error ) {
			wp_send_json_error( array( 'message' => __( 'Diagnostic could not complete. No automatic repair was performed.', 'filewarden' ) ), 400 );
		}
	}
}
