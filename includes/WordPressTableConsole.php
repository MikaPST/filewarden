<?php
/** Explicit shared-table conversion controls; never nested in a mutation form.
 *
 * @package FileWarden
 */

namespace FileWarden;

/** A helper action is not a settings-save side effect. */
final class WordPressTableConsole {
	/** Show the shared review and confirmation controls.
	 *
	 * @param bool $wizard Whether the wizard supplies the engine list from its latest check.
	 * @param bool $diagnostic Whether this is the template for a single Diagnostic table.
	 */
	public static function render( $wizard = false, $diagnostic = false ) {
		$engines = array();
		if ( ! $wizard && ! $diagnostic ) {
			$pending = get_option( WordPressTables::CHECKPOINT );
			if ( is_array( $pending ) && true === ( $pending['options_only'] ?? false ) ) {
				echo '<section id="fw-wp-table-conversion" class="fw-wp-conversion" tabindex="-1"><h3>' . esc_html__( 'WordPress options conversion pending', 'filewarden' ) . '</h3><p>' . esc_html__( 'Resume the options conversion in the setup wizard before preparing the restoration tables.', 'filewarden' ) . '</p><a class="button button-primary" href="' . esc_url( SetupWizard::url() ) . '">' . esc_html__( 'Open the setup wizard', 'filewarden' ) . '</a></section>';
				return;
			}
			if ( PostmetaConversion::blocks() || ( is_array( $pending ) && is_string( WordPressTables::checkpoint_scope( $pending ) ) ) ) {
				echo '<section id="fw-wp-table-conversion" class="fw-wp-conversion" tabindex="-1"><h3>' . esc_html__( 'WordPress table conversion pending', 'filewarden' ) . '</h3><p>' . esc_html__( 'Run the Diagnostic and resume the selected table.', 'filewarden' ) . '</p><a class="button button-primary" href="#fw-settings-diagnostic">' . esc_html__( 'Open Diagnostic', 'filewarden' ) . '</a></section>';
				return;
			}
			try {
				$engines = WordPressTables::status( false )['engines'];
				if ( ! array_diff( $engines, array( 'innodb' ) ) && ! $pending ) {
					return;
				}
			} catch ( \Throwable $error ) {
				$engines = array(); // Leave detailed review available to the administrator.
			}
		}
		$id      = $diagnostic ? 'fw-diagnostic-table-conversion' : 'fw-wp-table-conversion';
		$heading = $wizard || $diagnostic ? __( 'Prepare conversion to InnoDB', 'filewarden' ) : __( 'Prepare WordPress tables for restoration', 'filewarden' );
		$intro   = $wizard
			? _x( 'This step converts only the WordPress options table so FileWarden can save its settings. Diagnostics checks the tables required for restoration.', 'Setup wizard', 'filewarden' )
			: ( $diagnostic ? __( 'FileWarden checks and converts the selected table only.', 'filewarden' ) : __( 'Restoration needs transactional options, posts and postmeta tables. This voluntary helper converts only these three site tables, never your whole database.', 'filewarden' ) );
		echo '<section id="' . esc_attr( $id ) . '" class="fw-wp-conversion" tabindex="-1" aria-labelledby="' . esc_attr( $id . '-heading' ) . '"><h3 id="' . esc_attr( $id . '-heading' ) . '">' . esc_html( $heading ) . '</h3><p>' . esc_html( $intro ) . '</p><ul data-wp-table-engines>';
		foreach ( $engines as $logical => $engine ) {
			echo '<li><code>' . esc_html( $logical ) . '</code> — ' . esc_html( $engine ) . '</li>';
		}
		echo '</ul>';
		if ( ! current_user_can( 'manage_options' ) ) {
			echo '<p>' . esc_html__( 'A WordPress administrator must prepare these shared tables.', 'filewarden' ) . '</p></section>';
			return;
		}
		echo '<p class="description">' . esc_html__( 'Before conversion, keep an independent full database backup and stop site writes, scheduled tasks and external writers. Each table is verified separately. A conversion can lock WordPress and cannot be rolled back as one transaction.', 'filewarden' ) . '</p><p class="description">' . esc_html__( 'The interactive helper is limited to 200,000 rows and 64 MiB per table. Larger tables, unavailable SQL permissions or unverifiable data require your host. SQL disk space may need confirmation by your host.', 'filewarden' ) . '</p><button type="button" class="button" data-wp-table-check>' . esc_html__( 'Check conversion prerequisites', 'filewarden' ) . '</button><div data-wp-table-review hidden><p data-wp-table-capacity></p><label><input type="checkbox" data-wp-table-backup> ' . esc_html__( 'I have an independent complete database backup available for recovery.', 'filewarden' ) . '</label><label><input type="checkbox" data-wp-table-maintenance> ' . esc_html__( 'Site writes, scheduled tasks and external database writers are stopped for maintenance.', 'filewarden' ) . '</label><label data-wp-table-disk-label><input type="checkbox" data-wp-table-disk> ' . esc_html__( 'My host has confirmed enough free space on the database server for this conversion.', 'filewarden' ) . '</label><button type="button" class="button button-primary" data-wp-table-convert disabled>' . esc_html( $wizard ? _x( 'Convert / resume the options table', 'Setup wizard', 'filewarden' ) : ( $diagnostic ? __( 'Confirm table conversion', 'filewarden' ) : __( 'Convert / resume the affected tables', 'filewarden' ) ) ) . '</button></div><p role="status" aria-live="polite" data-wp-table-status></p>';
		if ( ! $wizard && ! $diagnostic ) {
			echo '<a class="button" href="#fw-settings-diagnostic" data-wp-table-recheck hidden>' . esc_html__( 'Run diagnostic again', 'filewarden' ) . '</a>';
		}
		echo '<noscript><p>' . esc_html__( 'Enable JavaScript to use the guided converter, or contact your host.', 'filewarden' ) . '</p></noscript></section>';
	}
	/** Local script with safe messages and its own nonce.
	 *
	 * @param bool $wizard Whether to load independently of the settings navigator.
	 */
	public static function assets( $wizard = false ) {
		$action = $wizard ? WordPressTables::SETUP_ACTION : WordPressTables::RESTORATION_ACTION;
		wp_enqueue_script( 'filewarden-wp-tables', plugins_url( 'assets/wordpress-tables.js', FILEWARDEN_PATH . 'filewarden.php' ), $wizard ? array() : array( 'filewarden-settings' ), FILEWARDEN_VERSION . '-' . substr( hash_file( 'sha256', FILEWARDEN_PATH . 'assets/wordpress-tables.js' ), 0, 12 ), true );
		wp_localize_script(
			'filewarden-wp-tables',
			'filewardenWordPressTables',
			array(
				'endpoint'         => admin_url( 'admin-ajax.php' ),
				'action'           => $action,
				'nonce'            => wp_create_nonce( $action ),
				'diagnosticAction' => WordPressTables::DIAGNOSTIC_ACTION,
				'diagnosticNonce'  => $wizard ? '' : wp_create_nonce( WordPressTables::DIAGNOSTIC_ACTION ),
				'tableVerified'    => __( 'The selected table was verified as InnoDB.', 'filewarden' ),
				'working'          => __( 'Checking or converting the next table. Keep maintenance active.', 'filewarden' ),
				'measured'         => __( 'SQL locking passed and measured database disk space covers the current estimate. ALTER permission is checked by the server during conversion.', 'filewarden' ),
				'unknown'          => __( 'SQL locking passed, but database disk space cannot be measured here. Confirm available space with your host before continuing.', 'filewarden' ),
				/* translators: %d: verified shared tables. */
				'progress'         => $wizard ? _x( 'WordPress options table verified.', 'Setup wizard', 'filewarden' ) : __( '%d of 3 WordPress tables verified.', 'filewarden' ),
				'done'             => __( 'The three WordPress tables are verified as InnoDB. Run diagnostics again before restoring.', 'filewarden' ),
				'checkError'       => __( 'The server did not return a readable response to the prerequisite check. Try again, then share this reference with your host if it persists.', 'filewarden' ),
				'requestDenied'    => __( 'The server refused the request. Reload the page after signing in again. If it persists, ask your host to check the request filtering rules.', 'filewarden' ),
				'preflightFailed'  => __( 'Prerequisite check blocked', 'filewarden' ),
				'conversionFailed' => __( 'Conversion interrupted', 'filewarden' ),
				'error'            => __( 'Conversion could not complete. Keep maintenance active and your independent backup. Check SQL permissions, database disk space and table size with your host; review and resume if the data is unchanged. No automatic rollback was attempted.', 'filewarden' ),
			)
		);
	}
}
