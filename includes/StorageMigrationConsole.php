<?php
/** Explicit administrator consent and resumable progress for the uploads migration.
 *
 * @package FileWarden
 */

namespace FileWarden;

/** Never accept file names, directories, offsets or keys from a browser. */
final class StorageMigrationConsole {
	/** Safe, actionable failure without exception details.
	 *
	 * @param \Throwable $error Storage failure.
	 */
	public static function message( $error ) {
		$reason = $error instanceof StorageCheckFailed ? $error->reason : '';
		return match ( $reason ) {
			'https' => _x( 'FileWarden could not confirm through HTTPS that the storage directory is inaccessible from the Internet. Check the site HTTPS configuration and the server rules for this directory.', 'Setup wizard', 'filewarden' ),
			'key' => _x( 'The encryption key could not be verified. Run Diagnostics and check your WordPress backup before changing the storage.', 'Setup wizard', 'filewarden' ),
			'space' => __( 'Check free space and write quotas in WordPress uploads before resuming the copy.', 'filewarden' ),
			'identity' => __( 'The storage identity is missing or does not match. Restore the matching folder and database together.', 'filewarden' ),
			'permissions', 'directory' => __( 'PHP cannot create or write the FileWarden storage directory. Check permissions for the WordPress uploads directory with your host.', 'filewarden' ),
			default => __( 'Copy stopped. Keep the originals and database together. Check the key, file integrity and destination before resuming.', 'filewarden' ),
		};
	}

	/** Authorize each independent request.
	 *
	 * @param StorageService $storage Configured service.
	 */
	public static function handle( StorageService $storage ) {
		if ( 'POST' !== sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) {
			wp_send_json_error( null, 405 );
		}
		check_ajax_referer( 'filewarden_migrate_storage', 'nonce' );
		if ( ! Delegations::admin() || ! current_user_can( 'manage_options' ) || '1' !== filter_input( INPUT_POST, 'confirmed', FILTER_VALIDATE_REGEXP, array( 'options' => array( 'regexp' => '/^1$/D' ) ) ) ) {
			wp_send_json_error( null, 403 );
		}
		try {
			$progress = StorageMigration::advance( $storage );
		} catch ( \Throwable $error ) {
			wp_send_json_error( self::message( $error ), 409 );
		}
		wp_send_json_success( $progress );
	}

	/** Show only for sites with a legacy encrypted inventory.
	 *
	 * @param StorageService $storage Configured service.
	 */
	public static function render( StorageService $storage ) {
		if ( ! Delegations::admin() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		try {
			if ( ! StorageMigration::pending( $storage instanceof PrivateStorage ? $storage->root() : '' ) ) {
				return;
			}
		} catch ( \Throwable $error ) {
			echo '<p role="alert">' . esc_html( self::message( $error ) ) . '</p>';
			return;
		}
		$state = get_option( StorageMigration::OPTION, array() );
		?>
		<section class="fw-content" id="fw-migrate-storage" data-nonce="<?php echo esc_attr( wp_create_nonce( 'filewarden_migrate_storage' ) ); ?>"
			data-error="<?php echo esc_attr__( 'Connection interrupted. Reload the page to check progress and resume.', 'filewarden' ); ?>"
			data-success="<?php echo esc_attr__( 'Copy verified. Reload the page and check your files. The originals have been retained.', 'filewarden' ); ?>">
			<h3><?php esc_html_e( 'Move encrypted files to protected WordPress uploads', 'filewarden' ); ?></h3>
			<p><?php esc_html_e( 'FileWarden copies encrypted files and backup jobs in batches, then switches storage after verification. Custom document folders stay in place. Keep the original folder protected.', 'filewarden' ); ?></p>
			<p><label><input type="checkbox"> <?php esc_html_e( 'I have a verified backup of the database and files, enough space for a second copy, and have paused site writes.', 'filewarden' ); ?></label></p>
			<p><button type="button" class="button button-primary" disabled><?php esc_html_e( 'Copy and verify files', 'filewarden' ); ?></button></p>
			<p role="status" aria-live="polite"><?php echo isset( $state['cursor'] ) ? esc_html( $state['cursor'] . ' / ' . $state['total'] ) : ''; ?></p>
		</section>
		<?php
	}
}
