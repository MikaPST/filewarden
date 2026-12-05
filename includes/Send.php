<?php
/** Expiring, revocable shares. Management is restricted to site administrators.
 *
 * @package FileWarden
 */

namespace FileWarden;

/** Temporary shares for text and documents. */
final class Send {
	const PREFIX = 'filewarden_send_';

	/** Register private management and recipient routes.
	 *
	 * @param DocumentService $service FileWarden services.
	 */
	public static function register( $service ) {
		add_action( 'admin_post_filewarden_send_manage', static fn() => self::manage( $service ) );
		add_action( 'wp_ajax_filewarden_send_picker', static fn() => self::picker( $service ) );
		foreach ( array( 'admin_post_', 'admin_post_nopriv_' ) as $hook ) {
			add_action( $hook . 'filewarden_send', static fn() => self::receive( $service ) );
		}
		add_action( 'filewarden_audit_cleanup', static fn() => self::cleanup( $service ) );
	}

	/** Bind the public identifier to the site signing secret.
	 *
	 * @param string|int $id Share identifier, account or folder ID.
	 */
	private static function token( $id ) {
		return hash_hmac( 'sha256', 'filewarden/send/link/' . $id, wp_salt( 'auth' ) );
	}

	/** Build the site-local recipient URL.
	 *
	 * @param string|int $id Share identifier, account or folder ID.
	 */
	private static function link( $id ) {
		return add_query_arg(
			array(
				'action' => 'filewarden_send',
				's'      => $id,
				'k'      => self::token( $id ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	/** Derive an independent key for stored text shares. */
	private static function crypt_key() {
		return hash_hmac( 'sha256', 'filewarden/send/text', wp_salt( 'secure_auth' ), true );
	}

	/** Load fresh share state while holding the writer lock.
	 *
	 * @param string|int $id Share identifier, account or folder ID.
	 */
	private static function read( $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Fresh lifecycle state is required for expiry and revocation.
		$json = $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $wpdb->options, self::PREFIX . $id ) );
		return json_decode( (string) $json, true );
	}

	/** List share identifiers for administration and cleanup. */
	private static function ids() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Fresh lifecycle state is required for expiry and revocation.
		$names = $wpdb->get_col( $wpdb->prepare( 'SELECT option_name FROM %i WHERE option_name LIKE %s ORDER BY option_id DESC', $wpdb->options, $wpdb->esc_like( self::PREFIX ) . '%' ) );
		return array_map( static fn( $name ) => substr( $name, strlen( self::PREFIX ) ), $names );
	}

	/** Remove expired shares and personal files during scheduled maintenance.
	 *
	 * @param DocumentService $service FileWarden services.
	 */
	public static function cleanup( $service ) {
		foreach ( self::ids() as $id ) {
			$lock = $service->repository->lock( 'send' );
			try {
				$row = self::read( $id );
				if ( $row && $row['until'] <= time() ) {
					if ( isset( $row['upload'] ) ) {
						$service->storage->remove( $row['upload']['storage_key'] );
					}
					delete_option( self::PREFIX . $id );
				}
			} finally {
				$service->repository->unlock( $lock );
			}
		}
	}

	/** Open an authenticated management form.
	 *
	 * @param string|int $id Share identifier, account or folder ID.
	 */
	private static function form( $id = '' ) {
		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="filewarden_send_manage"><input type="hidden" name="share" value="' . esc_attr( $id ) . '">';
		wp_nonce_field( 'fw-send-' . $id );
	}

	/** Check access to the Send console or a specific stored share.
	 *
	 * @param array|null $row Optional stored share.
	 */
	public static function allowed( $row = null ) {
		return Delegations::admin() || ( Delegations::allows( 'send' ) && ( null === $row || get_current_user_id() === (int) ( $row['owner'] ?? 0 ) ) );
	}

	/** Whether the current user may share readable library files. */
	public static function library_allowed() {
		return Delegations::admin() || Delegations::allows( 'send_library' );
	}

	/** Render a document shortcut after the caller has checked document access.
	 *
	 * @param string $uuid Document identifier.
	 */
	public static function shortcut( $uuid ) {
		if ( ! self::library_allowed() ) {
			return;
		}
		echo '<a class="button fw-send-shortcut" aria-label="' . esc_attr__( 'New Send', 'filewarden' ) . '" title="' . esc_attr__( 'New Send', 'filewarden' ) . '" href="' . esc_url( add_query_arg( 'document', $uuid, admin_url( 'admin.php?page=filewarden-send' ) ) ) . '"><span class="fw-action-icon fw-icon-send" aria-hidden="true"></span></a>';
	}

	/** Render link creation and revocation for administrators.
	 *
	 * @param DocumentService $service FileWarden services.
	 */
	public static function page( $service ) {
		if ( ! self::allowed() ) {
			wp_die( '', '', 403 );
		}
		echo '<div class="wrap filewarden-admin fw-workspace fw-send-console">';
		AdminBrand::heading( 'Send', 'send' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- One-time receipt scoped to the current account after a nonce-verified POST.
		$flash  = 'fw_flash_send_' . get_current_user_id() . '_' . sanitize_key( wp_unslash( $_GET['fw_result'] ?? '' ) );
		$result = get_transient( $flash );
		if ( $result ) {
			delete_transient( $flash );
			$message = __( 'Changes saved.', 'filewarden' );
			if ( isset( $result['created'] ) ) {
				$message = __( 'Share created.', 'filewarden' );
			} elseif ( isset( $result['revoked'] ) ) {
				$message = __( 'Share revoked.', 'filewarden' ) . ' · ' . $result['revoked'];
			}
			Notice::show( $message, 'success' );
		}
		echo '<p class="fw-send-intro"><span class="fw-action-icon fw-icon-info" aria-hidden="true"></span>' . esc_html__( 'Share a document or text with a temporary link. Choose when it expires, limit its uses and optionally protect it with a password.', 'filewarden' ) . '</p>';
		echo '<section class="fw-content fw-send-panel"><div class="fw-send-top"><h2>' . esc_html__( 'Shared links', 'filewarden' ) . '</h2><button type="button" disabled class="button button-primary" id="fw-send-new"><span aria-hidden="true" class="fw-action-icon fw-icon-send"></span>' . esc_html__( 'New Send', 'filewarden' ) . '</button></div><dialog class="fw-send-editor" aria-labelledby="fw-send-heading"><section id="fw-send-create">';
		AdminBrand::editor_heading( 'fw-send-heading', __( 'Create a temporary link', 'filewarden' ), 'fw-icon-send' );
		self::form();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation; modifications use separately authorized POST forms.
		$selected = sanitize_text_field( wp_unslash( $_GET['document'] ?? '' ) );
		echo '<p><label>' . esc_html__( 'Share name', 'filewarden' ) . ' <input type="text" name="title" maxlength="80" required></label></p><p><label>' . esc_html__( 'Share type', 'filewarden' ) . ' <select name="kind"><option value="upload">' . esc_html__( 'File from my computer', 'filewarden' ) . '</option><option value="text">' . esc_html__( 'Text', 'filewarden' ) . '</option>' . ( self::library_allowed() ? '<option value="file"' . selected( (bool) $selected, true, false ) . '>' . esc_html__( 'Library document', 'filewarden' ) . '</option>' : '' ) . '</select></label></p>';
		echo '<p class="fw-send-upload"><label>' . esc_html__( 'Drop a file here or browse your computer', 'filewarden' ) . '<input type="file" name="personal_file" aria-describedby="fw-send-upload-error"></label><span id="fw-send-upload-error" role="alert"></span></p>';
		if ( self::library_allowed() ) {
			self::picker_controls( $service, $selected );
		}
		echo '<p data-file-warning>' . esc_html__( 'Anyone with the link can open this file without a WordPress account. The password, expiration and access limit still apply.', 'filewarden' ) . '</p>';
		echo '<p><label>' . esc_html__( 'Shared text', 'filewarden' ) . '<br><textarea name="text" rows="4" maxlength="8000"></textarea></label></p><p><label>' . esc_html__( 'Send expiration', 'filewarden' ) . ' <select name="hours" required>';
		foreach ( self::expirations() as $hours => $label ) {
			echo '<option value="' . esc_attr( $hours ) . '"' . selected( $hours, 168, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></label> <label>' . esc_html__( 'Maximum accesses', 'filewarden' ) . ' <input type="number" name="limit" min="1" max="1000" value="1" required></label></p>';
		self::password_fields();
		echo '<div class="fw-send-footer"><button type="button" id="fw-send-cancel" hidden class="button">' . esc_html__( 'Cancel', 'filewarden' ) . '</button><button type="submit" class="button button-primary"><span class="fw-action-icon fw-icon-send" aria-hidden="true"></span>' . esc_html__( 'Create link', 'filewarden' ) . '</button></div></form></section></dialog>';
		echo '<div class="fw-send-scroll"><table class="fw-send-table"><thead><tr>';
		foreach ( array( __( 'Share name', 'filewarden' ), __( 'Status', 'filewarden' ), __( 'Expires', 'filewarden' ), __( 'Uses', 'filewarden' ), __( 'Actions', 'filewarden' ) ) as $label ) {
			echo '<th scope="col">' . esc_html( $label ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		$has_rows = false;
		foreach ( self::ids() as $id ) {
			$row = self::read( $id );
			if ( ! $row || ! self::allowed( $row ) ) {
				continue;
			}
			$doc       = $row['uuid'] ? $service->repository->document( $row['uuid'] ) : null;
			$has_rows  = true;
			$readable  = $doc && $service->permissions->can_read( $doc, wp_get_current_user() );
			$subtitle  = isset( $row['upload'] ) ? $row['upload']['name'] : ( $readable ? $doc['name'] : ( $row['uuid'] ? __( 'Document', 'filewarden' ) : __( 'Shared text', 'filewarden' ) ) );
			$icon      = isset( $row['upload'] ) ? Publication::icon( $subtitle ) : ( $readable ? Publication::icon( $doc['name'] ) : ( $row['uuid'] ? 'file' : 'txt' ) );
			$expired   = $row['until'] <= time();
			$remaining = max( 0, $row['limit'] - $row['used'] );
			$status    = $expired ? __( 'Expired', 'filewarden' ) : ( $remaining ? __( 'Active', 'filewarden' ) : __( 'Quota reached', 'filewarden' ) );
			/* translators: %d: remaining access count. */
			$uses = sprintf( 1 === $remaining ? __( '%d access remaining', 'filewarden' ) : __( '%d accesses remaining', 'filewarden' ), $remaining );
			echo '<tr><td><div class="fw-send-identity"><span class="fw-deposit-icon"><i class="fw-action-icon fw-icon-send" aria-hidden="true"></i></span><div><strong>' . esc_html( $row['title'] ?? __( 'Temporary share', 'filewarden' ) ) . '</strong><small><img width="16" height="18" alt="" src="' . esc_url( plugins_url( 'assets/icons/' . $icon . '.svg', FILEWARDEN_PATH . 'filewarden.php' ) ) . '"> ' . esc_html( $subtitle ) . '</small></div></div></td><td><span class="fw-state ' . ( $expired || ! $remaining ? 'closed' : 'live' ) . '">' . esc_html( $status ) . '</span></td><td class="fw-send-expiry" data-order="' . esc_attr( $row['until'] ) . '">' . esc_html( wp_date( __( 'd/m/Y H:i', 'filewarden' ), $row['until'] ) ) . '</td><td data-order="' . esc_attr( $row['used'] ) . '">' . esc_html( $remaining ? $uses : __( 'No accesses remaining', 'filewarden' ) ) . ' <span class="fw-state ' . ( $remaining ? 'live' : 'closed' ) . '">' . esc_html( $row['used'] . ' / ' . $row['limit'] ) . '</span></td><td><div class="fw-send-actions">';
			if ( self::active( $row ) ) {
				self::preview( $id, $row, $subtitle, $icon );
				echo '<div>';
				$attrs = array( 'class' => 'fw-send-copy' );
				if ( ( $result['created'] ?? '' ) === $id ) {
					$attrs['data-auto-copy'] = '1';
				}
				AdminBrand::row_action( __( 'Copy link', 'filewarden' ), 'fw-action-icon fw-icon-chain', $attrs );
				echo '<input type="url" hidden aria-label="' . esc_attr__( 'Share link', 'filewarden' ) . '" readonly value="' . esc_attr( self::link( $id ) ) . '"></div>';
			}
			if ( self::active( $row ) ) {
				AdminBrand::row_action(
					__( 'Edit Send', 'filewarden' ),
					'fw-action-icon fw-icon-pencil',
					array(
						'class' => 'fw-send-edit-link',
						'href'  => add_query_arg( 'edit_send', $id, admin_url( 'admin.php?page=filewarden-send' ) ),
					)
				);
			}
			AdminBrand::confirm_action( 'revoke-' . $id, __( 'Revoke link', 'filewarden' ), $row['title'], __( 'Revoke this share? The recipient link will stop working.', 'filewarden' ), 'fw-icon-trash-2' );
			self::form( $id );
			echo '<button type="button" class="button" data-fw-close autofocus>' . esc_html__( 'Cancel', 'filewarden' ) . '</button><button class="button fw-button-danger" type="submit" name="revoke">' . esc_html__( 'Revoke link', 'filewarden' ) . '</button></form></dialog></div></td></tr>';
		}
		if ( ! $has_rows ) {
			echo '<tr><td colspan="5">' . esc_html__( 'No results', 'filewarden' ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only form selection. The save requires a share-specific nonce.
		$edit = sanitize_text_field( wp_unslash( $_GET['edit_send'] ?? '' ) );
		$row  = wp_is_uuid( $edit, 4 ) ? self::read( $edit ) : null;
		if ( self::active( $row ) && self::allowed( $row ) ) {
			echo '<dialog class="fw-send-editor" aria-labelledby="fw-edit-heading"><section id="fw-send-edit">';
			AdminBrand::editor_heading( 'fw-edit-heading', __( 'Edit Send', 'filewarden' ), 'fw-icon-send' );
			self::form( $edit );
			echo '<input type="hidden" name="edit" value="1"><p><label>' . esc_html__( 'Share name', 'filewarden' ) . '<input name="title" maxlength="80" required value="' . esc_attr( $row['title'] ) . '"></label></p><p><label>' . esc_html__( 'Maximum accesses', 'filewarden' ) . '<input type="number" name="limit" min="' . esc_attr( $row['used'] + 1 ) . '" max="1000" required value="' . esc_attr( $row['limit'] ) . '"></label></p>';
			self::password_fields( ! empty( $row['password'] ) );
			echo '<div class="fw-send-footer"><a class="button" href="' . esc_url( admin_url( 'admin.php?page=filewarden-send' ) ) . '">' . esc_html__( 'Cancel', 'filewarden' ) . '</a><button type="submit" class="button button-primary">' . esc_html__( 'Save changes', 'filewarden' ) . '</button></div></form></section></dialog>';
		}
		echo '</section></div>';
	}

	/** Render a read-only sender preview with the same branding as the recipient page.
	 *
	 * @param string $id Share identifier.
	 * @param array  $row Authorized share metadata.
	 * @param string $subtitle Authorized file label or generic text label.
	 * @param string $icon Validated file icon.
	 */
	private static function preview( $id, $row, $subtitle, $icon ) {
		$heading = __( 'Private share preview', 'filewarden' );
		ob_start();
		if ( $row['password'] ) {
			RecipientPage::gate( '', '', 'send' );
		} else {
			RecipientPage::start( $row['title'], 'send' );
			echo '<h1>' . esc_html( $row['title'] ) . '</h1>';
			if ( $row['uuid'] || isset( $row['upload'] ) ) {
				echo '<div class="fw-shared-document"><img class="fw-send-file-icon" width="56" height="64" alt="" src="' . esc_url( plugins_url( 'assets/icons/' . $icon . '.svg', FILEWARDEN_PATH . 'filewarden.php' ) ) . '"><p>' . esc_html( $subtitle ) . '</p></div>';
			}
			echo '<button class="fw-login" disabled>' . esc_html( $row['uuid'] || isset( $row['upload'] ) ? __( 'Download document', 'filewarden' ) : __( 'Copy text', 'filewarden' ) ) . '</button>';
		}
		self::end_page( $row['until'] );
		$frame = ob_get_clean();
		AdminBrand::row_action( __( 'Preview share', 'filewarden' ), 'fw-action-icon fw-icon-eye', array( 'data-fw-dialog' => 'preview-' . $id ) );
		echo '<dialog id="preview-' . esc_attr( $id ) . '" aria-label="' . esc_attr( $heading ) . '"><h2>' . esc_html( $heading ) . '</h2><iframe loading="lazy" sandbox="" referrerpolicy="no-referrer" class="fw-send-private-preview" title="' . esc_attr( $heading ) . '" srcdoc="' . esc_attr( $frame ) . '"></iframe><button class="button" data-fw-close>' . esc_html__( 'Close', 'filewarden' ) . '</button></dialog>';
	}

	/** Render the on-demand file chooser, optionally with a library selection.
	 *
	 * @param DocumentService $service FileWarden services.
	 * @param string          $selected Requested document UUID.
	 */
	private static function picker_controls( $service, $selected ) {
		$doc = wp_is_uuid( $selected, 4 ) ? $service->repository->document( $selected ) : null;
		if ( ! $doc || empty( $doc['folder_id'] ) || ! $service->permissions->can_read( $doc, wp_get_current_user() ) ) {
			$doc = null;
		}
		echo '<div class="fw-send-picker" data-folders="' . esc_attr__( 'Folders', 'filewarden' ) . '" data-files="' . esc_attr__( 'Files', 'filewarden' ) . '" data-root="' . esc_attr__( 'Library', 'filewarden' ) . '" data-nonce="' . esc_attr( wp_create_nonce( 'fw-send-picker' ) ) . '" data-empty="' . esc_attr__( 'No results', 'filewarden' ) . '" data-error="' . esc_attr__( 'Operation unavailable', 'filewarden' ) . '"><input type="hidden" name="document" value="' . esc_attr( $doc['uuid'] ?? '' ) . '"><strong data-picked>' . esc_html( $doc ? $doc['name'] . ' · ' . DocumentCollection::path( $service->repository, (int) $doc['folder_id'] ) : '' ) . '</strong><button class="button" type="button" data-choose aria-expanded="false"><span class="fw-action-icon fw-icon-folder-open" aria-hidden="true"></span> ' . esc_html__( 'Choose a document', 'filewarden' ) . '</button><div data-picker-panel hidden><label>' . esc_html__( 'Search by filename', 'filewarden' ) . '<input type="search" data-picker-search></label><div data-path></div><div data-results aria-live="polite"></div><button class="button button-primary" type="button" data-confirm-file disabled>' . esc_html__( 'Use this document', 'filewarden' ) . '</button><button class="button" type="button" data-more hidden>' . esc_html__( 'Next', 'filewarden' ) . '</button></div></div>';
	}

	/** List readable children or search filenames across readable folders.
	 *
	 * @param DocumentService $service FileWarden services.
	 */
	public static function picker( $service ) {
		check_ajax_referer( 'fw-send-picker', 'nonce' );
		if ( ! self::library_allowed() ) {
			wp_send_json_error( null, 403 );
		}
		global $wpdb;
		$folder = absint( $_POST['folder'] ?? 0 );
		$cursor = absint( $_POST['cursor'] ?? 0 );
		$query  = substr( sanitize_text_field( wp_unslash( $_POST['query'] ?? '' ) ), 0, 200 );
		$user   = wp_get_current_user();
		$items  = array();
		$dirs   = array();
		if ( '' === $query && $folder ) {
			$current = $service->repository->folder( $folder );
			if ( ! $current || ! $service->permissions->can_read( $current, $user ) ) {
				wp_send_json_error( null, 403 );
			}
		}
		if ( '' === $query && ! $cursor ) {
			for ( $offset = 0; ; $offset += 100 ) {
				$children = $service->repository->folders( $folder, $offset );
				foreach ( $children as $child ) {
					if ( $service->permissions->can_read( $child, $user ) ) {
						$dirs[] = array(
							'id'   => (int) $child['id'],
							'name' => $child['name'],
						);
					}
				}
				if ( count( $children ) < 100 ) {
					break;
				}
			}
		}
		$next = 0;
		while ( $folder || '' !== $query ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Scan matching candidates by primary key, then authorize each before returning metadata.
			$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE id > %d AND folder_id > 0 AND (%s <> %s OR folder_id = %d) AND name LIKE %s AND trashed_at IS NULL AND purging = 0 ORDER BY id LIMIT 100', $wpdb->prefix . 'filewarden_documents', $cursor, $query, '', $folder, '%' . $wpdb->esc_like( $query ) . '%' ) );
			foreach ( $ids as $id ) {
				$doc = $service->repository->document_by_id( (int) $id );
				if ( $doc && $service->permissions->can_read( $doc, $user ) ) {
					if ( count( $items ) === 20 ) {
						$next = $cursor;
						break 2;
					}
					$items[] = array(
						'uuid' => $doc['uuid'],
						'name' => $doc['name'],
						'size' => size_format( $doc['size'], 1 ),
						'path' => DocumentCollection::path( $service->repository, (int) $doc['folder_id'] ),
						'icon' => plugins_url( 'assets/icons/' . Publication::icon( $doc['name'] ) . '.svg', FILEWARDEN_PATH . 'filewarden.php' ),
					);
				}
				$cursor = (int) $id;
			}
			if ( count( $ids ) < 100 ) {
				break;
			}
		}
		wp_send_json_success(
			array(
				'documents' => $items,
				'folders'   => $dirs,
				'next'      => $next,
			)
		);
	}

	/** Available sharing durations in hours. */
	private static function expirations() {
		return array(
			1   => __( '1 hour', 'filewarden' ),
			24  => __( '1 day', 'filewarden' ),
			48  => __( '2 days', 'filewarden' ),
			72  => __( '3 days', 'filewarden' ),
			168 => __( '7 days', 'filewarden' ),
			336 => __( '14 days', 'filewarden' ),
			720 => __( '30 days', 'filewarden' ),
		);
	}

	/** Render the optional password control.
	 *
	 * @param bool $has_password Whether the share already has a password.
	 */
	private static function password_fields( $has_password = false ) {
		echo '<fieldset class="fw-send-password"><label><input type="checkbox" name="protect" value="1"> ' . esc_html( $has_password ? __( 'Change the existing password', 'filewarden' ) : __( 'Protect with a password', 'filewarden' ) ) . '</label><div><label>' . esc_html__( 'Password', 'filewarden' ) . '<input type="password" name="password" maxlength="256" autocomplete="new-password"></label><meter hidden aria-hidden="true" class="fw-password-meter" min="0" max="3" low="2" high="3" optimum="3" value="0"></meter><output aria-live="polite" data-levels="' . esc_attr( wp_json_encode( array( __( 'Weak password', 'filewarden' ), __( 'Moderate password', 'filewarden' ), __( 'Strong password', 'filewarden' ) ) ) ) . '"></output></div></fieldset>';
	}

	/** Hash the supplied password without changing its characters.
	 *
	 * @throws \DomainException If the supplied password is empty or too long.
	 */
	private static function submitted_password() {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Missing -- Authorized caller verified nonce. Preserve exact password bytes before hashing.
		$password = wp_unslash( $_POST['password'] ?? '' );
		if ( ! is_string( $password ) || '' === $password || strlen( $password ) > 256 ) {
			throw new \DomainException();
		}
		return wp_hash_password( hash( 'sha256', $password ) );
	}

	/** Check the expiry and remaining access budget.
	 *
	 * @param array|null $row Share record.
	 */
	public static function active( $row ) {
		return is_array( $row ) && $row['until'] > time() && $row['used'] < $row['limit'];
	}

	/** Create or revoke a share after checking administrator identity and intent.
	 *
	 * @param DocumentService $service FileWarden services.
	 * @throws \DomainException If authorization or input validation fails.
	 * @throws \RuntimeException If the operation cannot be committed.
	 */
	public static function manage( $service ) {
		if ( ! self::allowed() ) {
			wp_die( '', '', 403 );
		}
		$id = sanitize_text_field( wp_unslash( $_POST['share'] ?? '' ) );
		check_admin_referer( 'fw-send-' . $id );
		$lock = $service->repository->lock( 'send' );
		try {
			if ( '' !== $id ) {
				$existing = wp_is_uuid( $id, 4 ) ? self::read( $id ) : null;
				if ( ! $existing || ! self::allowed( $existing ) ) {
					throw new \DomainException();
				}
			}
			if ( wp_is_uuid( $id, 4 ) && isset( $_POST['edit'] ) ) {
				$row = self::read( $id );
				if ( ! self::active( $row ) ) {
					throw new \DomainException();
				}
				$title = sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) );
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- integer() rejects non-scalar and out-of-range values.
				$limit = RestController::integer( wp_unslash( $_POST['limit'] ?? null ) );
				if ( ! preg_match( '/^.{1,80}$/usD', $title ) || $limit <= $row['used'] || $limit > 1000 ) {
					throw new \DomainException();
				}
				$updated          = $row;
				$updated['title'] = $title;
				$updated['limit'] = $limit;
				if ( isset( $_POST['protect'] ) ) {
					$updated['password'] = self::submitted_password();
				}
				if ( $row !== $updated ) {
					LibraryActions::options_transaction(
						array( self::PREFIX . $id ),
						static function () use ( $id, $updated, $service ) {
							if ( ! update_option( self::PREFIX . $id, wp_json_encode( $updated ), false ) ) {
								throw new \RuntimeException( 'Cannot update share.' );
							}
							$service->audit->record( 'send_updated', 0, array( 'context' => $updated['title'] ?? '' ) );
						}
					);
				}
			} elseif ( wp_is_uuid( $id, 4 ) && isset( $_POST['revoke'] ) ) {
				LibraryActions::options_transaction(
					array( self::PREFIX . $id ),
					static function () use ( $service, $id, $existing ) {
						if ( isset( $existing['upload'] ) ) {
							$expired          = $existing;
							$expired['until'] = 0;
							if ( ! update_option( self::PREFIX . $id, wp_json_encode( $expired ), false ) && self::read( $id )['until'] > 0 ) {
								throw new \RuntimeException( 'Share unavailable.' );
							}
						} elseif ( ! delete_option( self::PREFIX . $id ) ) {
							throw new \RuntimeException( 'Share unavailable.' );
						}
						$service->audit->record( 'send_revoked', 0, array( 'context' => $existing['title'] ?? '' ) );
					}
				);
				if ( isset( $existing['upload'] ) ) {
					$service->storage->remove( $existing['upload']['storage_key'] );
					delete_option( self::PREFIX . $id );
				}
			} elseif ( '' === $id ) {
				$id      = wp_generate_uuid4();
				$created = true;
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- integer() rejects non-scalar and out-of-range values.
				$hours = RestController::integer( wp_unslash( $_POST['hours'] ?? null ) );
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- integer() rejects non-scalar and out-of-range values.
				$limit = RestController::integer( wp_unslash( $_POST['limit'] ?? null ) );
				if ( ! isset( self::expirations()[ $hours ] ) || $limit < 1 || $limit > 1000 ) {
					throw new \DomainException();
				}
				$title = sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) );
				if ( '' === $title || ! preg_match( '/^.{1,80}$/usD', $title ) ) {
					throw new \DomainException();
				}
				$row = array(
					'owner'    => get_current_user_id(),
					'title'    => $title,
					'until'    => time() + $hours * HOUR_IN_SECONDS,
					'limit'    => $limit,
					'used'     => 0,
					'uuid'     => '',
					'password' => isset( $_POST['protect'] ) || ! empty( $_POST['password'] ) ? self::submitted_password() : '',
					'external' => false,
				);
				if ( 'file' === sanitize_key( wp_unslash( $_POST['kind'] ?? '' ) ) ) {
					if ( ! self::library_allowed() ) {
						throw new \DomainException();
					}
					$doc = $service->get( sanitize_text_field( wp_unslash( $_POST['document'] ?? '' ) ) );
					if ( empty( $doc['folder_id'] ) ) {
						throw new \DomainException();
					}
					$row['uuid']     = $doc['uuid'];
					$row['binding']  = hash( 'sha256', $doc['storage_key'] );
					$row['external'] = true;
				} elseif ( 'upload' === sanitize_key( wp_unslash( $_POST['kind'] ?? '' ) ) ) {
					// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Validate transport, size, filename and contents before private storage.
					$file = $_FILES['personal_file'] ?? array();
					$temp = $file['tmp_name'] ?? '';
					if ( UPLOAD_ERR_OK !== ( $file['error'] ?? null ) || ! is_string( $temp ) || ! is_uploaded_file( $temp ) ) {
						throw new \DomainException();
					}
					$name = sanitize_file_name( $file['name'] );
					$size = filesize( $temp );
					if ( '' === $name || strlen( $name ) > 255 || ! $size || $size > min( wp_max_upload_size(), max( 1, (int) get_option( 'filewarden_upload_mb', 50 ) ) * MB_IN_BYTES ) ) {
						throw new \DomainException();
					}
					$checking_file = true;
					ImportPolicy::mime( $temp, strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ) );
					$checking_file = false;
					$new_key       = $service->storage->put( $temp, $size );
					$row['upload'] = array(
						'name'        => $name,
						'size'        => $size,
						'storage_key' => $new_key,
					);
				} elseif ( 'text' === sanitize_key( wp_unslash( $_POST['kind'] ?? '' ) ) ) {
					// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Preserve exact input; type and length are validated before use. Text is escaped at output.
					$text = wp_unslash( $_POST['text'] ?? '' );
					if ( ! is_string( $text ) || '' === $text || strlen( $text ) > 32000 || ! preg_match( '//u', $text ) || str_contains( $text, chr( 0 ) ) ) {
						throw new \DomainException();
					}
					$iv     = random_bytes( 12 );
					$cipher = openssl_encrypt( $text, 'aes-256-gcm', self::crypt_key(), OPENSSL_RAW_DATA, $iv, $tag, $id );
					if ( false === $cipher ) {
						throw new \RuntimeException();
					}
					// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- Encode or decode the binary authenticated-encryption envelope for JSON storage.
					$row['cipher'] = base64_encode( $iv . $tag . $cipher );
				} else {
					throw new \DomainException();
				}
				LibraryActions::options_transaction(
					array( self::PREFIX . $id ),
					static function () use ( $service, $id, $row ) {
						if ( ! add_option( self::PREFIX . $id, wp_json_encode( $row ), '', false ) ) {
							throw new \RuntimeException( 'Share creation failed.' );
						}
						$service->audit->record( 'send_created', 0, array( 'context' => $row['title'] ?? '' ) );
					}
				);
			}
		} catch ( \Throwable $error ) {
			if ( isset( $new_key ) && ! self::read( $id ) ) {
				$service->storage->remove( $new_key );
			}
			$message = ! empty( $checking_file ) && $error instanceof \InvalidArgumentException ? __( 'File refused. Its format or contents are not allowed. Choose another file.', 'filewarden' ) : __( 'Operation unavailable', 'filewarden' );
		} finally {
			$service->repository->unlock( $lock );
		}
		if ( isset( $message ) ) {
			if ( isset( $_POST['fw_inline'] ) ) {
				wp_send_json_error( array( 'message' => $message ), 400 );
			}
			wp_die( esc_html( $message ), '', 400 );
		}
		$receipt = wp_generate_uuid4();
		$url     = add_query_arg( 'fw_result', $receipt, admin_url( 'admin.php?page=filewarden-send' ) );
		set_transient( 'fw_flash_send_' . get_current_user_id() . '_' . $receipt, isset( $created ) ? array( 'created' => $id ) : ( isset( $_POST['revoke'] ) ? array( 'revoked' => $existing['title'] ) : array( 'saved' => true ) ), MINUTE_IN_SECONDS );
		if ( isset( $_POST['fw_inline'] ) ) {
			wp_send_json_success( array( 'url' => $url ) );
		}
		wp_safe_redirect( $url );
		exit;
	}

	/** Authorize the current recipient before revealing shared content.
	 *
	 * @param DocumentService $service FileWarden services.
	 * @throws \DomainException If authorization or input validation fails.
	 */
	public static function receive( $service ) {
		global $wpdb;
		nocache_headers();
		AttemptGuard::enforce();
		header( 'Cache-Control: private, no-store' );
		header( 'Referrer-Policy: no-referrer' );
		header( "Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'self' 'nonce-" . FrontendAppearance::nonce() . "'; script-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'" );
		header( 'X-Robots-Tag: noindex, nofollow, noarchive' );
		header( 'X-Content-Type-Options: nosniff' );
		$id           = sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) );
		$key          = sanitize_text_field( wp_unslash( $_GET['k'] ?? '' ) );
		$login_needed = false;
		$pass_error   = '';
		$expired      = false;
		$message      = __( 'Check the link or ask the sender for a new one.', 'filewarden' );
		try {
			if ( wp_is_uuid( $id, 4 ) && '' !== $key && ! hash_equals( self::token( $id ), $key ) ) {
				AttemptGuard::failure( 'send_key' );
				throw new \DomainException();
			}
			if ( ! wp_is_uuid( $id, 4 ) || ! hash_equals( self::token( $id ), $key ) || ! in_array( $_SERVER['REQUEST_METHOD'] ?? '', array( 'GET', 'POST' ), true ) ) {
				throw new \DomainException();
			}
			$lock = $service->repository->lock( 'send' );
			try {
				$row = self::read( $id );
				if ( ! self::active( $row ) ) {
					if ( $row && $row['until'] <= time() ) {
						$expired = true;
						$message = __( 'This link has expired. Ask the sender for a new link.', 'filewarden' );
					} elseif ( $row ) {
						$message = __( 'This link has reached its access limit. Ask the sender for a new link.', 'filewarden' );
					}
					throw new \DomainException();
				}
				$doc   = $row['upload'] ?? null;
				$owner = isset( $row['owner'] ) ? get_userdata( $row['owner'] ) : null;
				if ( isset( $row['owner'] ) ) {
					$is_admin = $owner && in_array( 'administrator', $owner->roles, true ) && $owner->has_cap( 'filewarden_manage_settings' );
					if ( ! $is_admin && ( ! $owner || ( $row['external'] && ! Delegations::allows( 'send_library', $owner ) ) || ! Delegations::allows( 'send', $owner ) ) ) {
						throw new \DomainException();
					}
				}
				if ( $row['uuid'] ) {
					$doc = $service->repository->document( $row['uuid'] );
					if ( ! $doc || empty( $doc['folder_id'] ) || ! empty( $doc['purging'] ) || ! hash_equals( $row['binding'], hash( 'sha256', $doc['storage_key'] ) ) ) {
						throw new \DomainException();
					}
					$service->permissions->rules( $doc );
					if ( $owner && ! $service->permissions->can_read( $doc, $owner ) ) {
						throw new \DomainException();
					}
					if ( ! $row['external'] && ! $service->permissions->can_read( $doc, wp_get_current_user() ) ) {
						$login_needed = ! is_user_logged_in();
						if ( $login_needed ) {
							$message = __( 'Sign in with an authorized account to open this share.', 'filewarden' );
						}
						throw new \DomainException();
					}
				}
				$locked = $row['password'] && ! RecipientPage::grant( $id, $row['password'] );
				$open   = 'POST' === $_SERVER['REQUEST_METHOD'];
				if ( $open ) {
					if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ?? '' ) ), 'fw-open-' . $id ) ) {
						throw new \DomainException();
					}
					if ( $locked ) {
						$throttle = 'fw_send_fail_' . $id;
						$tries    = (int) get_transient( $throttle );
						// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Preserve exact input; type and length are validated before use. Text is escaped at output.
						$pass = wp_unslash( $_POST['password'] ?? '' );
						if ( $tries >= 10 || ! is_string( $pass ) || strlen( $pass ) > 256 ) {
							throw new \DomainException();
						}
						if ( ! wp_check_password( hash( 'sha256', $pass ), $row['password'] ) ) {
							$message = __( 'Incorrect password. Please try again.', 'filewarden' );
							set_transient( $throttle, $tries + 1, 300 );
							AttemptGuard::failure( 'send_password' );
							$pass_error = $message;
							throw new \DomainException();
						}
						delete_transient( $throttle );
						$locked = false;
						if ( $doc && isset( $_POST['unlock'] ) ) {
							RecipientPage::grant( $id, $row['password'], true );
							wp_safe_redirect( self::link( $id ), 303 );
							return;
						}
					}
					if ( $doc ) {
						$stream = $service->storage->open( $doc['storage_key'], $doc['size'] );
					} else {
						// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- Encode or decode the binary authenticated-encryption envelope for JSON storage.
						$bytes = base64_decode( $row['cipher'], true );
						$text  = openssl_decrypt( substr( $bytes, 28 ), 'aes-256-gcm', self::crypt_key(), OPENSSL_RAW_DATA, substr( $bytes, 0, 12 ), substr( $bytes, 12, 16 ), $id );
						if ( false === $text ) {
							throw new \DomainException();
						}
					}
					++$row['used'];
					LibraryActions::options_transaction(
						array( self::PREFIX . $id ),
						static function () use ( $wpdb, $id, $row, $service ) {
						// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Compare the affected row before committing the access and audit together.
							if ( 1 !== $wpdb->update( $wpdb->options, array( 'option_value' => wp_json_encode( $row ) ), array( 'option_name' => self::PREFIX . $id ) ) ) {
								throw new \RuntimeException( 'Cannot count access.' );
							}
							$service->audit->record( 'send_accessed', 0, array( 'context' => $row['title'] ?? '' ) );
						}
					);
					if ( $row['used'] === $row['limit'] ) {
						Notifications::queue( 'send.limit_reached', $id, $row );
					}
				}
			} finally {
				$service->repository->unlock( $lock );
			}
		} catch ( \Throwable $error ) {
			if ( $pass_error ) {
				status_header( 403 );
				RecipientPage::gate( self::link( $id ), 'fw-open-' . $id, 'send', $pass_error );
				self::end_page( $row['until'] );
				exit;
			}
			status_header( 404 );
			RecipientPage::start( $expired ? __( 'Link expired', 'filewarden' ) : __( 'Share unavailable', 'filewarden' ), 'send' );
			echo '<h1>' . esc_html__( 'Share unavailable', 'filewarden' ) . '</h1>';
			echo '<p>' . esc_html( $message ) . '</p>';
			if ( $login_needed ) {
				echo '<a href="' . esc_url( wp_login_url( self::link( $id ) ) ) . '">' . esc_html__( 'Sign in', 'filewarden' ) . '</a>';
			}
			echo '</div></section></main></body></html>';
			exit;
		}
		if ( $open && $doc ) {
			header( 'Content-Type: application/octet-stream' );
			header( "Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode( $doc['name'] ) );
			header( 'Content-Length: ' . (int) $doc['size'] );
			fpassthru( $stream );
			// phpcs:ignore WordPress.WP.AlternativeFunctions -- Release the private read handle returned by StorageService.
			fclose( $stream );
			exit;
		}
		if ( $locked ) {
			RecipientPage::gate( self::link( $id ), 'fw-open-' . $id, 'send' );
			self::end_page( $row['until'] );
			exit;
		}
		$title = $row['title'] ?? __( 'Temporary share', 'filewarden' );
		RecipientPage::start( $title, 'send' );
		echo '<h1>' . esc_html( $title ) . '</h1>';
		if ( $open ) {
			// phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- Standalone recipient page loads only the local copy control.
			echo '<p>' . esc_html__( 'Shared text', 'filewarden' ) . '</p><textarea id="fw-send-text" readonly aria-label="' . esc_attr__( 'Shared text', 'filewarden' ) . '">' . esc_textarea( $text ) . '</textarea><button id="fw-copy-text">' . esc_html__( 'Copy text', 'filewarden' ) . '</button><script src="' . esc_url( plugins_url( 'assets/send.js', FILEWARDEN_PATH . 'filewarden.php' ) ) . '"></script>';
		} else {
			echo '<form method="post"' . ( ! $doc ? ' data-open-text' : '' ) . ' action="' . esc_url( self::link( $id ) ) . '">';
			wp_nonce_field( 'fw-open-' . $id, '_wpnonce', false );
			if ( $doc ) {
				echo '<div class="fw-shared-document"><img class="fw-send-file-icon" width="56" height="64" alt="" src="' . esc_url( plugins_url( 'assets/icons/' . Publication::icon( $doc['name'] ) . '.svg', FILEWARDEN_PATH . 'filewarden.php' ) ) . '">';
				echo '<div><strong>' . esc_html( $doc['name'] ) . '</strong><small>' . esc_html( size_format( $doc['size'] ) ) . '</small></div></div>';
			}
			echo '<button class="fw-login">' . esc_html( $doc ? __( 'Download document', 'filewarden' ) : __( 'Show text', 'filewarden' ) ) . '</button></form>';
		}
		self::end_page( $row['until'] );
		exit;
	}

	/** Close the card with its expiration date.
	 *
	 * @param int $until Expiry timestamp.
	 */
	private static function end_page( $until ) {
		echo '<p class="fw-expiry">' . esc_html__( 'This link expires on', 'filewarden' ) . ' ' . esc_html( wp_date( __( 'd/m/Y H:i T', 'filewarden' ), $until ) ) . '</p></div></section></main></body></html>';
	}
}
