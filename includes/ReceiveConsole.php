<?php
/** Receive management and depositor screens.
 *
 * @package FileWarden
 */

namespace FileWarden;

/** Render recipient and manager interfaces. */
final class ReceiveConsole {
	/** Start an operation-specific management form.
	 *
	 * @param string $id Deposit identifier.
	 * @param string $op Management operation.
	 */
	private static function form( $id, $op ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="filewarden_receive_manage"><input type="hidden" name="box" value="' . esc_attr( $id ) . '"><input type="hidden" name="op" value="' . esc_attr( $op ) . '">';
		wp_nonce_field( 'fw-receive-' . $id );
	}

	/** Render a create, edit or reopen dialog.
	 *
	 * @param string     $id Deposit identifier.
	 * @param array|null $box Deposit metadata.
	 * @param string     $op Management operation.
	 * @param int        $free Available bytes.
	 */
	private static function editor( $id, $box, $op, $free ) {
		$max    = min( 1024, (int) floor( ( $free + ( $box['used'] ?? 0 ) ) / MB_IN_BYTES ) );
		$title  = '' === $id ? __( 'New deposit', 'filewarden' ) : ( 'reopen' === $op ? __( 'Reopen deposit', 'filewarden' ) : __( 'Edit deposit', 'filewarden' ) );
		$target = 'fw-edit-' . $op . $id;
		echo '<button class="button ' . ( '' === $id ? 'button-primary' : '' ) . '" data-fw-dialog="' . esc_attr( $target ) . '"><span aria-hidden="true" class="fw-action-icon ' . ( '' === $id ? 'fw-icon-receive' : ( 'reopen' === $op ? 'fw-icon-folder-open' : 'fw-icon-pencil' ) ) . '"></span>' . esc_html( $title ) . '</button><dialog id="' . esc_attr( $target ) . '" aria-labelledby="' . esc_attr( $target . '-heading' ) . '"><h2 id="' . esc_attr( $target . '-heading' ) . '">' . esc_html( $title ) . '</h2>';
		self::form( $id, $op );
		echo '<label>' . esc_html__( 'Deposit name', 'filewarden' ) . '<input name="title" placeholder="' . esc_attr__( 'Example: Hall renovation quotes', 'filewarden' ) . '" maxlength="100" required value="' . esc_attr( $box['title'] ?? '' ) . '"></label><label>' . esc_html__( 'Instructions for depositors', 'filewarden' ) . '<textarea placeholder="' . esc_attr__( 'List the documents you need (optional).', 'filewarden' ) . '" name="instructions" maxlength="500">' . esc_textarea( $box['message'] ?? '' ) . '</textarea></label><label>' . esc_html__( 'Expiration', 'filewarden' ) . '<select name="hours">';
		if ( $id && 'reopen' !== $op ) {
			echo '<option value="0">' . esc_html__( 'Keep current expiry', 'filewarden' ) . '</option>';
		}
		foreach ( Receive::HOURS as $hours ) {
			// translators: %s is the number of days until expiry.
			$label = 1 === $hours ? __( '1 hour', 'filewarden' ) : sprintf( _n( '%s day', '%s days', $hours / 24, 'filewarden' ), $hours / 24 );
			echo '<option value="' . esc_attr( $hours ) . '"' . selected( ( empty( $id ) || 'reopen' === $op ) && 168 === $hours, true, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select><small data-expiry></small></label><div class="fw-deposit-limits"><label>' . esc_html__( 'Total capacity (MB)', 'filewarden' ) . '<input type="number" name="cap" min="' . esc_attr( max( 1, ceil( ( $box['used'] ?? 0 ) / MB_IN_BYTES ) ) ) . '" max="' . esc_attr( $max ) . '" required value="' . esc_attr( $box['cap'] ?? min( 50, $max ) ) . '"></label><label>' . esc_html__( 'Files per submission', 'filewarden' ) . '<input type="number" name="batch" min="1" max="20" required value="' . esc_attr( $box['batch'] ?? 3 ) . '"></label></div><small>' . esc_html__( 'Maximum available capacity (MB)', 'filewarden' ) . ' · ' . esc_html( $max ) . '</small><p><strong>' . esc_html__( 'Accepted file formats', 'filewarden' ) . '</strong><br>PDF, Word (DOCX), Excel (XLSX), PowerPoint (PPTX), JPEG, PNG, ZIP</p><label><input type="checkbox" name="extra"' . checked( ! empty( $box['extra'] ), true, false ) . '> ' . esc_html__( 'Also accept OpenDocument and CSV files', 'filewarden' ) . ' (ODT, ODS, ODP, CSV)</label><label><input type="checkbox" name="protected"' . checked( ! empty( $box['password'] ), true, false ) . '> ' . esc_html__( 'Protect with a password', 'filewarden' ) . '</label><label>' . esc_html( ! empty( $box['password'] ) ? __( 'Leave blank to keep the current password.', 'filewarden' ) : __( 'Password', 'filewarden' ) ) . '<input type="password" maxlength="256" name="password" autocomplete="new-password"><meter min="0" max="3" value="0"></meter><output data-levels="' . esc_attr( wp_json_encode( array( __( 'Weak password', 'filewarden' ), __( 'Moderate password', 'filewarden' ), __( 'Strong password', 'filewarden' ) ) ) ) . '"></output></label><div class="fw-send-footer"><button type="button" class="button" data-fw-close>' . esc_html__( 'Cancel', 'filewarden' ) . '</button><button class="button button-primary">' . esc_html( ! $id ? __( 'Create deposit', 'filewarden' ) : ( 'reopen' === $op ? $title : __( 'Save changes', 'filewarden' ) ) ) . '</button></div></form></dialog>';
	}

	/** Render the administrator inbox table.
	 *
	 * @param DocumentService $service Document service.
	 */
	public static function page( $service ) {
		if ( ! Delegations::admin() ) {
			wp_die( '', '', 403 );
		}
		echo '<div class="wrap filewarden-admin fw-workspace fw-send-console fw-receive">';
		AdminBrand::heading( 'Receive' );
		echo '<p class="fw-send-intro"><span class="fw-action-icon fw-icon-info" aria-hidden="true"></span>' . esc_html__( 'Create a temporary link to receive files. Depositors can send documents privately.', 'filewarden' ) . '</p><section class="fw-content fw-send-panel"><div class="fw-send-top"><h2>' . esc_html__( 'Deposit links', 'filewarden' ) . '</h2>';
		$free = Receive::available( $service );
		self::editor( '', array(), 'save', $free );
		echo '</div><div class="fw-send-scroll"><table class="fw-send-table"><thead><tr>';
		foreach ( array( __( 'Deposit name', 'filewarden' ), __( 'Status', 'filewarden' ), __( 'Expires', 'filewarden' ), __( 'Files received', 'filewarden' ), __( 'Actions', 'filewarden' ) ) as $label ) {
			echo '<th scope="col">' . esc_html( $label ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		$boxes = Receive::boxes();
		foreach ( $boxes as $id => $box ) {
			$active = Receive::active( $box );
			$status = $box['closed'] ? __( 'Closed', 'filewarden' ) : ( $active ? __( 'Open for deposits', 'filewarden' ) : __( 'Expired', 'filewarden' ) );
			echo '<tr><td><button class="button-link" data-fw-dialog="files-' . esc_attr( $id ) . '">' . esc_html( $box['title'] ) . '</button></td><td><span class="fw-state ' . ( $active ? 'live' : 'closed' ) . '">' . esc_html( $status ) . '</span></td><td data-order="' . esc_attr( $box['until'] ) . '">' . esc_html( wp_date( 'd/m/Y H:i', $box['until'] ) ) . '</td><td data-order="' . esc_attr( count( $box['files'] ) ) . '">' . esc_html( count( $box['files'] ) . ' · ' . size_format( $box['used'] ) . ' / ' . size_format( $box['cap'] * MB_IN_BYTES ) ) . '</td><td><div class="fw-send-actions">';
			ob_start();
			self::public_page( $id, $box, '', array(), $free, true );
			$preview = ob_get_clean();
			echo '<button class="button" data-fw-dialog="preview-' . esc_attr( $id ) . '"><span class="fw-action-icon fw-icon-eye" aria-hidden="true"></span>' . esc_html__( 'Preview deposit', 'filewarden' ) . '</button><dialog id="preview-' . esc_attr( $id ) . '" aria-label="' . esc_attr__( 'Private deposit preview', 'filewarden' ) . '"><h2>' . esc_html__( 'Private deposit preview', 'filewarden' ) . '</h2><iframe loading="lazy" sandbox="" class="fw-send-private-preview" title="' . esc_attr__( 'Preview deposit', 'filewarden' ) . '" srcdoc="' . esc_attr( $preview ) . '"></iframe><button class="button" data-fw-close>' . esc_html__( 'Close', 'filewarden' ) . '</button></dialog>';
			if ( $active ) {
				echo '<div><button class="button fw-send-copy"><span class="fw-action-icon fw-icon-files" aria-hidden="true"></span>' . esc_html__( 'Copy link', 'filewarden' ) . '</button><input type="url" readonly aria-label="' . esc_attr__( 'Deposit link', 'filewarden' ) . '" value="' . esc_attr( Receive::link( $id ) ) . '"></div>';
			}
			self::editor( $id, $box, 'save', $free );
			if ( $active ) {
				self::form( $id, 'close' );
				echo '<button class="button fw-button-danger"><span class="fw-action-icon fw-icon-lock-keyhole" aria-hidden="true"></span>' . esc_html__( 'Close deposit', 'filewarden' ) . '</button></form>';
			} else {
				self::editor( $id, $box, 'reopen', $free );
			}
			echo '</div><dialog aria-label="' . esc_attr__( 'Files received', 'filewarden' ) . '" id="files-' . esc_attr( $id ) . '"><h2>' . esc_html( $box['title'] ) . '</h2>';
			foreach ( $box['files'] as $file_id => $file ) {
				self::form( $id, 'download' );
				echo '<input type="hidden" name="file" value="' . esc_attr( $file_id ) . '"><button class="button">' . esc_html( $file['name'] . ' · ' . size_format( $file['size'] ) ) . '</button></form>';
			}
			if ( ! $box['files'] ) {
				echo '<p>' . esc_html__( 'No files received yet.', 'filewarden' ) . '</p>';
			}
			echo '<button class="button" data-fw-close>' . esc_html__( 'Close', 'filewarden' ) . '</button></dialog></td></tr>';
		}
		if ( ! $boxes ) {
			echo '<tr><td colspan="5">' . esc_html__( 'No results', 'filewarden' ) . '</td></tr>';
		}
		echo '</tbody></table></div></section></div>';
	}

	/** Render the branded write-only deposit form.
	 *
	 * @param string     $id Deposit identifier.
	 * @param array|null $box Deposit metadata.
	 * @param string     $message Submission feedback.
	 * @param array      $names Confirmed filenames.
	 * @param int        $free Available bytes.
	 * @param bool       $preview Render the private preview.
	 */
	public static function public_page( $id, $box, $message, $names, $free, $preview = false ) {
		// phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet,WordPress.Security.EscapeOutput.OutputNotEscaped -- Standalone page uses locally validated and escaped branding.
		echo '<!doctype html><html lang="' . esc_attr( Language::html() ) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>Receive</title><link rel="stylesheet" href="' . esc_url( FrontendAppearance::stylesheet_url( 'publication' ) ) . '">' . FrontendAppearance::style() . '</head><body class="fw-public-theme"><main class="fw-denied-wrap fw-send-recipient">' . FrontendAppearance::brand() . '<section class="fw-denied fw-denied-centered"><div>';
		echo '<span class="fw-feature-mark fw-mark-receive" aria-hidden="true"></span>';
		if ( ! Receive::active( $box ) ) {
			echo '<h1>' . esc_html__( 'This deposit is unavailable.', 'filewarden' ) . '</h1>';
		} else {
			echo '<h1>' . esc_html( $box['title'] ) . '</h1><p>' . nl2br( esc_html( $box['message'] ) ) . '</p>';
			if ( $message ) {
				echo '<p role="alert">' . esc_html( $message ) . '</p>';
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only receipt display.
			} elseif ( $names ) {
				echo '<p role="status">' . esc_html__( 'Your files have been received.', 'filewarden' ) . '</p><ul>';
				foreach ( $names as $name ) {
					echo '<li>' . esc_html( $name ) . '</li>';
				}
				echo '</ul><a class="fw-login" href="' . esc_url( Receive::link( $id ) ) . '">' . esc_html__( 'Make another deposit', 'filewarden' ) . '</a>';
			}
			if ( ! $names ) {
				$remaining = min( $free, $box['cap'] * MB_IN_BYTES - $box['used'] );
				echo '<form data-max="' . esc_attr( $box['batch'] ) . '" data-remaining="' . esc_attr( $remaining ) . '" data-icons="' . esc_url( plugins_url( 'assets/icons/', FILEWARDEN_PATH . 'filewarden.php' ) ) . '" method="post" enctype="multipart/form-data" action="' . esc_url( $preview ? '' : Receive::link( $id ) ) . '">';
				if ( ! $preview ) {
					wp_nonce_field( 'fw-deposit-' . $id, '_wpnonce', false );
				}
				if ( $box['password'] ) {
					echo '<label>' . esc_html__( 'Password', 'filewarden' ) . ' <input required name="password" type="password" autocomplete="current-password"></label>';
				}
				echo '<label class="fw-receive-zone">' . esc_html__( 'Choose files or drop them here', 'filewarden' ) . '<input required type="file" multiple name="documents[]" accept=".' . esc_attr( implode( ',.', Receive::formats( $box ) ) ) . '"></label><p>' . esc_html( strtoupper( implode( ', ', Receive::formats( $box ) ) ) ) . '</p><p>' . esc_html__( 'Files per submission', 'filewarden' ) . ' · ' . esc_html( $box['batch'] ) . ' / ' . esc_html__( 'Available space', 'filewarden' ) . ' · ' . esc_html( size_format( $remaining, 1 ) ) . '</p><div class="fw-selection" hidden data-labels="' . esc_attr( wp_json_encode( array( __( 'Your selection', 'filewarden' ), __( 'Remove', 'filewarden' ), __( 'Total selected', 'filewarden' ), __( 'Files', 'filewarden' ), __( 'File limit reached.', 'filewarden' ), __( 'Unsupported format or insufficient space.', 'filewarden' ), __( 'Submit files', 'filewarden' ) ) ) ) . '"></div><button class="fw-login" ' . disabled( $preview, true, false ) . '>' . esc_html__( 'Submit files', 'filewarden' ) . '</button></form><p>' . esc_html__( 'This link expires on', 'filewarden' ) . ' ' . esc_html( wp_date( 'd/m/Y H:i T', $box['until'] ) ) . '</p>';
			}
		}
		if ( ! $preview ) {
			// phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- Standalone recipient page.
			echo '<script defer src="' . esc_url( plugins_url( 'assets/receive.js', FILEWARDEN_PATH . 'filewarden.php' ) ) . '"></script>';
		}
		echo '</div></section><footer class="fw-tagline" lang="en">Your files. Your control.</footer></main></body></html>';
	}
}
