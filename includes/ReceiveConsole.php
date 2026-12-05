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
		if ( $id ) {
			AdminBrand::row_action( $title, 'fw-action-icon ' . ( 'reopen' === $op ? 'fw-icon-folder-open' : 'fw-icon-pencil' ), array( 'data-fw-dialog' => $target ) );
		} else {
			echo '<button class="button button-primary" data-fw-dialog="' . esc_attr( $target ) . '"><span class="fw-action-icon fw-icon-receive" aria-hidden="true"></span>' . esc_html( $title ) . '</button>';
		}
		echo '<dialog class="fw-deposit-editor" id="' . esc_attr( $target ) . '" aria-labelledby="' . esc_attr( $target . '-heading' ) . '">';
		AdminBrand::editor_heading( $target . '-heading', $title, 'fw-icon-receive' );
		self::form( $id, $op );
		echo '<div class="fw-deposit-fields"><label>' . esc_html__( 'Deposit name', 'filewarden' ) . '<input name="title" placeholder="' . esc_attr__( 'Example: Hall renovation quotes', 'filewarden' ) . '" maxlength="100" required value="' . esc_attr( $box['title'] ?? '' ) . '"></label><label>' . esc_html__( 'Instructions for depositors', 'filewarden' ) . '<textarea placeholder="' . esc_attr__( 'List the documents you need (optional).', 'filewarden' ) . '" name="instructions" maxlength="500">' . esc_textarea( $box['message'] ?? '' ) . '</textarea></label><label>' . esc_html__( 'Expiration', 'filewarden' ) . '<select name="hours">';
		if ( $id && 'reopen' !== $op ) {
			echo '<option value="0">' . esc_html__( 'Keep current expiry', 'filewarden' ) . '</option>';
		}
		foreach ( Receive::HOURS as $hours ) {
			// translators: %s is the number of days until expiry.
			$label = 1 === $hours ? __( '1 hour', 'filewarden' ) : sprintf( _n( '%s day', '%s days', $hours / 24, 'filewarden' ), $hours / 24 );
			echo '<option value="' . esc_attr( $hours ) . '"' . selected( ( empty( $id ) || 'reopen' === $op ) && 168 === $hours, true, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select><small data-expiry></small></label><div class="fw-deposit-limits"><label>' . esc_html__( 'Total capacity (MB)', 'filewarden' ) . '<input type="number" name="cap" min="' . esc_attr( max( 1, ceil( ( $box['used'] ?? 0 ) / MB_IN_BYTES ) ) ) . '" max="' . esc_attr( $max ) . '" required value="' . esc_attr( $box['cap'] ?? min( 50, $max ) ) . '"></label><label>' . esc_html__( 'Maximum files per deposit', 'filewarden' ) . '<input type="number" name="batch" min="1" max="20" required value="' . esc_attr( $box['batch'] ?? 3 ) . '"></label></div><small>' . esc_html( 1024 === $max ? __( 'You can allow up to 1 GB per deposit.', 'filewarden' ) : sprintf( /* translators: %d: available megabytes. */ __( 'You can allow up to %d MB based on available storage.', 'filewarden' ), $max ) ) . '</small><p><strong>' . esc_html__( 'Accepted file formats', 'filewarden' ) . '</strong><br>PDF, Word (DOCX), Excel (XLSX), PowerPoint (PPTX), JPEG, PNG, ZIP</p><label><input type="checkbox" name="extra"' . checked( ! empty( $box['extra'] ), true, false ) . '> ' . esc_html__( 'Also accept OpenDocument and CSV files', 'filewarden' ) . ' (ODT, ODS, ODP, CSV)</label><label><input type="checkbox" name="protected"' . checked( ! empty( $box['password'] ), true, false ) . '> ' . esc_html__( 'Protect with a password', 'filewarden' ) . '</label><label>' . esc_html( ! empty( $box['password'] ) ? __( 'Leave blank to keep the current password.', 'filewarden' ) : __( 'Password', 'filewarden' ) ) . '<input type="password" maxlength="256" name="password" autocomplete="new-password"><meter hidden aria-hidden="true" class="fw-password-meter" min="0" max="3" low="2" high="3" optimum="3" value="0"></meter><output aria-live="polite" data-levels="' . esc_attr( wp_json_encode( array( __( 'Weak password', 'filewarden' ), __( 'Moderate password', 'filewarden' ), __( 'Strong password', 'filewarden' ) ) ) ) . '"></output></label><label><input type="checkbox" name="notify"' . checked( ! empty( $box['notify'] ), true, false ) . '> ' . esc_html__( 'Email me when files arrive in this deposit', 'filewarden' ) . '</label>';
		$owner = get_userdata( $box['owner'] ?? get_current_user_id() );
		echo '<div class="fw-notify-recipient"><small>' . esc_html__( 'Creator email', 'filewarden' ) . ' · ' . esc_html( $owner ? $owner->user_email : '' ) . '</small><label><input type="checkbox" name="custom_recipient"' . checked( ! empty( $box['notify_email'] ), true, false ) . '> ' . esc_html__( 'Use another address for this deposit', 'filewarden' ) . '</label><label>' . esc_html__( 'Notification email address', 'filewarden' ) . '<input type="email" name="notify_email" maxlength="254" value="' . esc_attr( $box['notify_email'] ?? '' ) . '"></label></div>';
		echo '</div><div class="fw-send-footer"><button type="button" class="button" data-fw-close>' . esc_html__( 'Cancel', 'filewarden' ) . '</button><button class="button button-primary">' . ( ! $id ? '<span aria-hidden="true" class="fw-action-icon fw-icon-receive"></span> ' : '' ) . esc_html( ! $id ? __( 'Create deposit', 'filewarden' ) : ( 'reopen' === $op ? $title : __( 'Save changes', 'filewarden' ) ) ) . '</button></div></form></dialog>';
	}

	/** Render the administrator inbox table.
	 *
	 * @param DocumentService $service Document service.
	 */
	public static function page( $service ) {
		if ( ! Receive::can_manage() ) {
			wp_die( '', '', 403 );
		}
		echo '<div class="wrap filewarden-admin fw-workspace fw-send-console fw-receive">';
		AdminBrand::heading( 'Receive', 'inbox' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- One-time receipt scoped to the current account after a nonce-verified POST.
		$flash     = 'fw_flash_receive_' . get_current_user_id() . '_' . sanitize_key( wp_unslash( $_GET['fw_result'] ?? '' ) );
		$operation = get_transient( $flash );
		$created   = is_array( $operation ) ? ( $operation['created'] ?? '' ) : '';
		if ( $operation ) {
			delete_transient( $flash );
			$title     = is_array( $operation ) ? $operation['title'] : '';
			$operation = is_array( $operation ) ? $operation['operation'] : $operation;
			$messages  = array(
				'close'       => __( 'Deposit closed. Received files remain available.', 'filewarden' ) . ' · ' . $title,
				'save'        => __( 'Deposit saved.', 'filewarden' ),
				'transfer'    => __( 'File transferred to the library.', 'filewarden' ),
				'remove_file' => __( 'File deleted.', 'filewarden' ),
				'delete'      => __( 'Deposit deleted.', 'filewarden' ) . ' · ' . $title,
			);
			Notice::show( $messages[ $operation ] ?? __( 'Changes saved.', 'filewarden' ), 'success' );
		}
		echo '<p class="fw-send-intro"><span class="fw-action-icon fw-icon-info" aria-hidden="true"></span>' . esc_html__( 'Create a temporary link to receive files. Depositors can send documents privately.', 'filewarden' ) . '</p><section class="fw-content fw-send-panel"><div class="fw-send-top"><h2>' . esc_html__( 'Deposit links', 'filewarden' ) . '</h2>';
		$free = Receive::available( $service );
		self::editor( '', array(), 'save', $free );
		echo '</div><div class="fw-send-scroll"><table class="fw-send-table"><thead><tr>';
		foreach ( array( __( 'Deposit name', 'filewarden' ), __( 'Status', 'filewarden' ), __( 'Expires', 'filewarden' ), __( 'Files received', 'filewarden' ), __( 'Actions', 'filewarden' ) ) as $label ) {
			echo '<th scope="col">' . esc_html( $label ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		$boxes   = Receive::boxes();
		$upload  = current_user_can( 'filewarden_upload_files' );
		$choices = $upload || Delegations::allows( 'upload' ) ? $service->folder_choices() : array();
		unset( $choices[0] );
		if ( $upload || Delegations::allows( 'deposit' ) ) {
			$choices = array( 0 => __( 'Documents to classify', 'filewarden' ) ) + $choices;
		}
		$access_labels = array();
		foreach ( $choices as $folder_id => $path ) {
			$access_labels[ $folder_id ] = AccessSummary::effective(
				array(
					'folder_id' => $folder_id,
					'policy'    => array( 'type' => 'inherit' ),
				),
				$service->repository
			)['label'];
		}
		foreach ( $boxes as $id => $box ) {
			$active = Receive::active( $box );
			/* translators: %s: number of received files. */
			$count_label = sprintf( _n( '%s file', '%s files', count( $box['files'] ), 'filewarden' ), count( $box['files'] ) );
			$status      = $box['closed'] ? __( 'Closed', 'filewarden' ) : ( $active ? __( 'Open for deposits', 'filewarden' ) : __( 'Expired', 'filewarden' ) );
			echo '<tr><td><button class="button-link fw-deposit-name" data-fw-dialog="files-' . esc_attr( $id ) . '"><span class="fw-deposit-icon"><i aria-hidden="true" class="fw-action-icon fw-icon-receive"></i></span><span>' . esc_html( $box['title'] ) . '</span></button></td><td><span class="fw-state ' . ( $active ? 'live' : 'closed' ) . '">' . esc_html( $status ) . '</span></td><td class="fw-send-expiry" data-order="' . esc_attr( $box['until'] ) . '">' . esc_html( wp_date( __( 'd/m/Y H:i', 'filewarden' ), $box['until'] ) ) . '</td><td data-order="' . esc_attr( count( $box['files'] ) ) . '">' . esc_html( $count_label ) . ' <span class="fw-state ' . ( $box['used'] < $box['cap'] * MB_IN_BYTES ? 'live' : 'closed' ) . '">' . esc_html( size_format( $box['used'] ) . ' / ' . size_format( $box['cap'] * MB_IN_BYTES ) . ( $box['used'] >= $box['cap'] * MB_IN_BYTES ? ' · ' . __( 'Quota reached', 'filewarden' ) : '' ) ) . '</span></td><td><div class="fw-send-actions">';
			ob_start();
			self::public_page( $id, $box, '', array(), $free, true );
			$preview = ob_get_clean();
			AdminBrand::row_action( __( 'Preview deposit', 'filewarden' ), 'fw-action-icon fw-icon-eye', array( 'data-fw-dialog' => 'preview-' . $id ) );
			echo '<dialog id="preview-' . esc_attr( $id ) . '" aria-label="' . esc_attr__( 'Private deposit preview', 'filewarden' ) . '"><h2>' . esc_html__( 'Private deposit preview', 'filewarden' ) . '</h2><iframe loading="lazy" sandbox="" class="fw-send-private-preview" title="' . esc_attr__( 'Preview deposit', 'filewarden' ) . '" srcdoc="' . esc_attr( $preview ) . '"></iframe><button class="button" data-fw-close>' . esc_html__( 'Close', 'filewarden' ) . '</button></dialog>';
			if ( $active ) {
				echo '<div>';
				$attrs = array( 'class' => 'fw-send-copy' );
				if ( $created === $id ) {
					$attrs['data-auto-copy'] = '1';
				}
				AdminBrand::row_action( __( 'Copy link', 'filewarden' ), 'fw-action-icon fw-icon-chain', $attrs );
				echo '<input type="url" hidden readonly aria-label="' . esc_attr__( 'Deposit link', 'filewarden' ) . '" value="' . esc_attr( Receive::link( $id ) ) . '"></div>';
			}
			if ( empty( $box['deleting'] ) ) {
				self::editor( $id, $box, 'save', $free );
			}
			if ( ! $active && empty( $box['deleting'] ) ) {
				self::editor( $id, $box, 'reopen', $free );
			}
			if ( ! $box['closed'] ) {
				AdminBrand::confirm_action( 'close-' . $id, __( 'Close deposit', 'filewarden' ), $box['title'], __( 'Close this deposit? New submissions will stop. Received files remain available.', 'filewarden' ), 'fw-icon-lock-keyhole' );
				self::form( $id, 'close' );
				echo '<button type="button" class="button" data-fw-close autofocus>' . esc_html__( 'Cancel', 'filewarden' ) . '</button><button class="button fw-close-deposit">' . esc_html__( 'Close deposit', 'filewarden' ) . '</button></form></dialog>';
			}
			if ( $box['closed'] ) {
				AdminBrand::row_action(
					__( 'Delete deposit', 'filewarden' ),
					'fw-action-icon fw-icon-trash-2',
					array(
						'data-fw-dialog' => 'delete-' . $id,
						'class'          => 'fw-button-danger',
					)
				);
				echo '<dialog id="delete-' . esc_attr( $id ) . '" aria-label="' . esc_attr__( 'Delete deposit', 'filewarden' ) . '"><h2><i class="fw-action-icon fw-icon-trash-2" aria-hidden="true"></i> ' . esc_html__( 'Delete deposit', 'filewarden' ) . ' · ' . esc_html( $box['title'] ) . '</h2><p>' . esc_html( $box['files'] ? sprintf( /* translators: %d: number of received files. */ __( 'This deposit and all its files (%d) will be permanently deleted. Transfer files to the library first to keep them.', 'filewarden' ), count( $box['files'] ) ) : __( 'This deposit is empty. Deletion is permanent.', 'filewarden' ) ) . '</p>';
				self::form( $id, 'delete' );
				echo '<input type="hidden" name="revision" value="' . esc_attr( hash( 'sha256', wp_json_encode( array_keys( $box['files'] ) ) ) ) . '"><button type="button" class="button" data-fw-close autofocus>' . esc_html__( 'Cancel', 'filewarden' ) . '</button> <button class="button fw-button-danger">' . esc_html__( 'Delete permanently', 'filewarden' ) . '</button></form></dialog>';
			}
			/* translators: %s: number of received files. */
			echo '</div><dialog class="fw-received" aria-label="' . esc_attr__( 'Files received', 'filewarden' ) . '" id="files-' . esc_attr( $id ) . '"><h2><span class="fw-deposit-icon"><i aria-hidden="true" class="fw-action-icon fw-icon-receive"></i></span> ' . esc_html__( 'Files received', 'filewarden' ) . '</h2><p class="fw-deposit-summary">' . esc_html( $box['title'] ) . ' · ' . esc_html( sprintf( _n( '%s file', '%s files', count( $box['files'] ), 'filewarden' ), number_format_i18n( count( $box['files'] ) ) ) ) . '</p>';
			foreach ( $box['files'] as $file_id => $file ) {
				$extension = strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) );
				echo '<section class="fw-received-row"><div class="fw-send-identity"><img width="30" height="36" alt="" src="' . esc_url( plugins_url( 'assets/icons/' . $extension . '.svg', FILEWARDEN_PATH . 'filewarden.php' ) ) . '"><div>' . esc_html( $file['name'] ) . '<small>' . esc_html( strtoupper( $extension ) . ' · ' . size_format( $file['size'] ) ) . '</small></div></div><div class="fw-received-actions">';
				self::form( $id, 'download' );
				echo '<input type="hidden" name="file" value="' . esc_attr( $file_id ) . '"><button class="button" title="' . esc_attr__( 'Download', 'filewarden' ) . '" aria-label="' . esc_attr__( 'Download', 'filewarden' ) . '"><span class="fw-action-icon fw-icon-download"></span></button></form>';
				if ( $choices ) {
					echo '<button type="button" class="button" data-file-action="transfer"><span class="fw-action-icon fw-icon-folder-open"></span>' . esc_html__( 'Transfer', 'filewarden' ) . '</button>';
				}
				echo '<button type="button" class="button fw-button-danger" data-file-action="remove_file" aria-label="' . esc_attr__( 'Delete', 'filewarden' ) . '" title="' . esc_attr__( 'Delete', 'filewarden' ) . '"><span class="fw-action-icon fw-icon-trash-2"></span></button></div>';
				foreach ( array( 'transfer', 'remove_file' ) as $action ) {
					echo '<div class="fw-file-confirm" data-file-panel="' . esc_attr( $action ) . '" hidden>';
					self::form( $id, $action );
					echo '<input type="hidden" name="file" value="' . esc_attr( $file_id ) . '">';
					if ( 'transfer' === $action ) {
						echo '<label>' . esc_html__( 'Destination folder', 'filewarden' ) . '<select name="destination">';
						foreach ( $choices as $folder_id => $path ) {
							echo '<option data-access="' . esc_attr( $access_labels[ $folder_id ] ) . '" value="' . esc_attr( $folder_id ) . '">' . esc_html( $path ) . '</option>';
						}
						echo '</select></label><p class="fw-destination-review">' . esc_html__( 'Folder restrictions', 'filewarden' ) . ' · <strong data-destination-access></strong></p>';
						if ( current_user_can( 'filewarden_manage_permissions' ) || Delegations::allows( 'policy' ) ) {
							echo '<label>' . esc_html__( 'Access at destination', 'filewarden' ) . '<select name="transfer_rule"><option value="inherit">' . esc_html__( 'Inherit from folder', 'filewarden' ) . '</option><option value="authenticated">' . esc_html__( 'Authenticated users', 'filewarden' ) . '</option><option value="private">' . esc_html__( 'Administrators only', 'filewarden' ) . '</option></select></label>';
						}
						echo '<p>' . esc_html__( 'The file will leave this deposit after transfer.', 'filewarden' ) . '</p>';
					} else {
						echo '<p>' . esc_html__( 'Delete permanently', 'filewarden' ) . ' · ' . esc_html( $file['name'] ) . ' ?</p>';
					}
					echo '<button type="button" data-file-cancel class="button">' . esc_html__( 'Cancel', 'filewarden' ) . '</button> <button class="button ' . ( 'transfer' === $action ? 'button-primary' : 'fw-button-danger' ) . '">' . esc_html( 'transfer' === $action ? __( 'Transfer', 'filewarden' ) : __( 'Delete permanently', 'filewarden' ) ) . '</button></form></div>';
				}
				echo '</section>';
			}
			if ( ! $box['files'] ) {
				echo '<p>' . esc_html__( 'No files received yet.', 'filewarden' ) . '</p>';
			}
			echo '<button class="button fw-inbox-cancel" data-fw-close>' . esc_html__( 'Cancel', 'filewarden' ) . '</button></dialog></td></tr>';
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
		if ( $preview && Receive::active( $box ) && $box['password'] ) {
			RecipientPage::gate( '', '', 'receive' );
			echo '<p class="fw-expiry">' . esc_html__( 'This link expires on', 'filewarden' ) . ' ' . esc_html( wp_date( __( 'd/m/Y H:i T', 'filewarden' ), $box['until'] ) ) . '</p></div></section></main></body></html>';
			return;
		}
		RecipientPage::start( Receive::active( $box ) ? $box['title'] : __( 'This deposit is unavailable.', 'filewarden' ), 'receive' );
		if ( ! Receive::active( $box ) ) {
			echo '<h1>' . esc_html__( 'This deposit is unavailable.', 'filewarden' ) . '</h1>';
		} else {
			echo '<h1>' . esc_html( $box['title'] ) . '</h1><p>' . nl2br( esc_html( $box['message'] ) ) . '</p>';
			$total = $box['received_total'] ?? count( $box['files'] );
			$slots = max( 0, $box['batch'] - $total );
			if ( $message ) {
				echo '<p class="fw-receipt-error" role="alert"><span aria-hidden="true">⚠</span> ' . esc_html( $message ) . '</p>';
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only receipt display.
			} elseif ( $names ) {
				echo '<div class="fw-receipt-good" role="status"><strong><span aria-hidden="true">✓</span> ' . esc_html__( 'Files received', 'filewarden' ) . ' · ' . esc_html( count( $names ) ) . '</strong><ul>';
				foreach ( $names as $name ) {
					echo '<li><img width="24" height="28" alt="" src="' . esc_url( plugins_url( 'assets/icons/' . strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ) . '.svg', FILEWARDEN_PATH . 'filewarden.php' ) ) . '"> ' . esc_html( $name ) . '</li>';
				}
				echo '</ul></div>';
				if ( $slots ) {
					echo '<a class="fw-login" href="' . esc_url( Receive::link( $id ) ) . '">' . esc_html__( 'Make another deposit', 'filewarden' ) . '</a>';
				}
			}
			/* translators: 1: lifetime file count, 2: deposit limit. */
			echo '<p class="fw-deposit-quota">' . esc_html( sprintf( __( 'Files received: %1$d / %2$d.', 'filewarden' ), $total, $box['batch'] ) ) . ' ';
			/* translators: %s: remaining number of files. */
			echo esc_html( $slots ? sprintf( _n( 'You can submit %s more file.', 'You can submit %s more files.', $slots, 'filewarden' ), $slots ) : __( 'This deposit has reached its file limit.', 'filewarden' ) ) . '</p>';
			if ( ! $names && $slots ) {
				$remaining = min( $free, $box['cap'] * MB_IN_BYTES - $box['used'] );
				echo '<form data-max="' . esc_attr( $slots ) . '" data-remaining="' . esc_attr( $remaining ) . '" data-icons="' . esc_url( plugins_url( 'assets/icons/', FILEWARDEN_PATH . 'filewarden.php' ) ) . '" method="post" enctype="multipart/form-data" action="' . esc_url( $preview ? '' : Receive::link( $id ) ) . '">';
				if ( ! $preview ) {
					wp_nonce_field( 'fw-deposit-' . $id, '_wpnonce', false );
				}
				echo '<label class="fw-receive-zone">' . esc_html__( 'Choose files or drop them here', 'filewarden' ) . '<input required type="file" multiple name="documents[]" accept=".' . esc_attr( implode( ',.', Receive::formats( $box ) ) ) . '"></label><p>' . esc_html( strtoupper( implode( ', ', Receive::formats( $box ) ) ) ) . '</p><p>' . esc_html__( 'Available space', 'filewarden' ) . ' · ' . esc_html( size_format( $remaining, 1 ) ) . '</p><div class="fw-selection" hidden data-labels="' . esc_attr( wp_json_encode( array( __( 'Your selection', 'filewarden' ), __( 'Remove', 'filewarden' ), __( 'Total selected', 'filewarden' ), __( 'Files', 'filewarden' ), __( 'File limit reached.', 'filewarden' ), __( 'Unsupported format or insufficient space.', 'filewarden' ), __( 'Submit files', 'filewarden' ) ) ) ) . '"></div><button class="fw-login" ' . disabled( $preview, true, false ) . '>' . esc_html__( 'Submit files', 'filewarden' ) . '</button></form><p>' . esc_html__( 'This link expires on', 'filewarden' ) . ' ' . esc_html( wp_date( __( 'd/m/Y H:i T', 'filewarden' ), $box['until'] ) ) . '</p>';
			}
		}
		if ( ! $preview ) {
			// phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- Standalone recipient page.
			echo '<script defer src="' . esc_url( plugins_url( 'assets/receive.js', FILEWARDEN_PATH . 'filewarden.php' ) ) . '"></script>';
		}
		echo '</div></section></main></body></html>';
	}
}
