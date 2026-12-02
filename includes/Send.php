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
		add_action( 'filewarden_audit_cleanup', array( self::class, 'cleanup' ) );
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

	/** Remove expired shares during scheduled maintenance. */
	public static function cleanup() {
		foreach ( self::ids() as $id ) {
			$row = self::read( $id );
			if ( $row && $row['until'] <= time() ) {
				delete_option( self::PREFIX . $id );
			}
		}
	}

	/** Open an authenticated management form.
	 *
	 * @param string|int $id Share identifier, account or folder ID.
	 */
	private static function form( $id = '' ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="filewarden_send_manage"><input type="hidden" name="share" value="' . esc_attr( $id ) . '">';
		wp_nonce_field( 'fw-send-' . $id );
	}

	/** Check access to the Send console or a specific stored share.
	 *
	 * @param array|null $row Optional stored share.
	 */
	public static function allowed( $row = null ) {
		return Delegations::admin() || ( Delegations::allows( 'send' ) && ( null === $row || get_current_user_id() === (int) ( $row['owner'] ?? 0 ) ) );
	}

	/** Render a document shortcut after the caller has checked document access.
	 *
	 * @param string $uuid Document identifier.
	 */
	public static function shortcut( $uuid ) {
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
		AdminBrand::heading( 'Send' );
		echo '<p class="fw-send-intro"><span class="fw-action-icon fw-icon-info" aria-hidden="true"></span>' . esc_html__( 'Share a document or text with a temporary link. Choose when it expires, limit its uses and optionally protect it with a password.', 'filewarden' ) . '</p>';
		echo '<section class="fw-content fw-send-panel"><div class="fw-send-top"><h2>' . esc_html__( 'Shared links', 'filewarden' ) . '</h2><button type="button" hidden class="button button-primary" id="fw-send-new"><span aria-hidden="true" class="fw-action-icon fw-icon-send"></span>' . esc_html__( 'New Send', 'filewarden' ) . '</button></div><section id="fw-send-create"><h2 id="fw-send-heading"><span class="fw-action-icon fw-icon-send" aria-hidden="true"></span>' . esc_html__( 'Create a temporary link', 'filewarden' ) . '</h2>';
		self::form();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation; modifications use separately authorized POST forms.
		$selected = sanitize_text_field( wp_unslash( $_GET['document'] ?? '' ) );
		echo '<p><label>' . esc_html__( 'Share name', 'filewarden' ) . ' <input type="text" name="title" maxlength="80" required></label></p><p><label>' . esc_html__( 'Share type', 'filewarden' ) . ' <select name="kind"><option value="file">' . esc_html__( 'Document', 'filewarden' ) . '</option><option value="text">' . esc_html__( 'Text', 'filewarden' ) . '</option></select></label></p>';
		self::picker_controls( $service, $selected );
		if ( Delegations::admin() ) {
			echo '<p data-file-warning>' . esc_html__( 'Anyone with the link can open this file without a WordPress account. The password, expiration and access limit still apply.', 'filewarden' ) . '</p>';
		}
		echo '<p><label>' . esc_html__( 'Shared text', 'filewarden' ) . '<br><textarea name="text" rows="4" maxlength="8000"></textarea></label></p><p><label>' . esc_html__( 'Send expiration', 'filewarden' ) . ' <select name="hours" required>';
		foreach ( self::expirations() as $hours => $label ) {
			echo '<option value="' . esc_attr( $hours ) . '"' . selected( $hours, 168, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></label> <label>' . esc_html__( 'Maximum accesses', 'filewarden' ) . ' <input type="number" name="limit" min="1" max="1000" value="1" required></label></p>';
		self::password_fields();
		echo '<div class="fw-send-footer"><button type="button" id="fw-send-cancel" hidden class="button">' . esc_html__( 'Cancel', 'filewarden' ) . '</button><button type="submit" class="button button-primary"><span class="fw-action-icon fw-icon-send" aria-hidden="true"></span>' . esc_html__( 'Create link', 'filewarden' ) . '</button></div></form></section>';
		echo '<div class="fw-send-scroll"><table class="fw-send-table"><thead><tr>';
		foreach ( array( __( 'Share name', 'filewarden' ), __( 'Expires', 'filewarden' ), __( 'Maximum accesses', 'filewarden' ), __( 'Actions', 'filewarden' ) ) as $label ) {
			echo '<th scope="col">' . esc_html( $label ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		$has_rows = false;
		foreach ( self::ids() as $id ) {
			$row = self::read( $id );
			if ( ! $row || ! self::allowed( $row ) ) {
				continue;
			}
			$doc      = $row['uuid'] ? $service->repository->document( $row['uuid'] ) : null;
			$has_rows = true;
			$readable = $doc && $service->permissions->can_read( $doc, wp_get_current_user() );
			$subtitle = $readable ? $doc['name'] : ( $row['uuid'] ? __( 'Document', 'filewarden' ) : __( 'Shared text', 'filewarden' ) );
			$icon     = $readable ? Publication::icon( $doc['name'] ) : ( $row['uuid'] ? 'file' : 'txt' );
			echo '<tr><td><div class="fw-send-identity"><img width="32" height="38" alt="" src="' . esc_url( plugins_url( 'assets/icons/' . $icon . '.svg', FILEWARDEN_PATH . 'filewarden.php' ) ) . '"><div><strong>' . esc_html( $row['title'] ?? __( 'Temporary share', 'filewarden' ) ) . '</strong><small>' . esc_html( $subtitle ) . '</small></div></div></td><td>' . esc_html( wp_date( 'd/m/Y H:i', $row['until'] ) ) . '</td><td>' . esc_html( $row['used'] . ' / ' . $row['limit'] ) . '</td><td><div class="fw-send-actions">';
			if ( self::active( $row ) ) {
				self::preview( $id, $row, $subtitle, $icon );
				echo '<div><button type="button" class="button fw-send-copy"><span class="fw-action-icon fw-icon-files" aria-hidden="true"></span>' . esc_html__( 'Copy link', 'filewarden' ) . '</button><input type="url" aria-label="' . esc_attr__( 'Share link', 'filewarden' ) . '" readonly value="' . esc_attr( self::link( $id ) ) . '"></div>';
			}
			if ( self::active( $row ) ) {
				echo '<a class="button fw-send-edit-link" href="' . esc_url( add_query_arg( 'edit_send', $id, admin_url( 'admin.php?page=filewarden-send' ) ) ) . '"><span class="fw-action-icon fw-icon-pencil" aria-hidden="true"></span>' . esc_html__( 'Edit Send', 'filewarden' ) . '</a>';
			}
			self::form( $id );
			echo '<button class="button fw-button-danger" type="submit" name="revoke"><span class="fw-action-icon fw-icon-trash-2" aria-hidden="true"></span>' . esc_html__( 'Revoke link', 'filewarden' ) . '</button></form></div></td></tr>';
		}
		if ( ! $has_rows ) {
			echo '<tr><td colspan="4">' . esc_html__( 'No results', 'filewarden' ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only form selection. The save requires a share-specific nonce.
		$edit = sanitize_text_field( wp_unslash( $_GET['edit_send'] ?? '' ) );
		$row  = wp_is_uuid( $edit, 4 ) ? self::read( $edit ) : null;
		if ( self::active( $row ) && self::allowed( $row ) ) {
			echo '<section id="fw-send-edit"><h2 id="fw-edit-heading"><span class="fw-action-icon fw-icon-pencil" aria-hidden="true"></span>' . esc_html__( 'Edit Send', 'filewarden' ) . '</h2>';
			self::form( $edit );
			echo '<input type="hidden" name="edit" value="1"><p><label>' . esc_html__( 'Share name', 'filewarden' ) . '<input name="title" maxlength="80" required value="' . esc_attr( $row['title'] ) . '"></label></p><p><label>' . esc_html__( 'Maximum accesses', 'filewarden' ) . '<input type="number" name="limit" min="' . esc_attr( $row['used'] + 1 ) . '" max="1000" required value="' . esc_attr( $row['limit'] ) . '"></label></p>';
			self::password_fields( ! empty( $row['password'] ) );
			echo '<div class="fw-send-footer"><a class="button" href="' . esc_url( admin_url( 'admin.php?page=filewarden-send' ) ) . '">' . esc_html__( 'Cancel', 'filewarden' ) . '</a><button type="submit" class="button button-primary">' . esc_html__( 'Save changes', 'filewarden' ) . '</button></div></form></section>';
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
		// phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- The isolated preview uses the same local stylesheet as the standalone recipient page.
		$frame  = '<!doctype html><html lang="' . esc_attr( Language::html() ) . '"><head><meta charset="utf-8"><link rel="stylesheet" href="' . esc_url( FrontendAppearance::stylesheet_url( 'publication' ) ) . '">' . FrontendAppearance::style() . '</head><body class="fw-public-theme"><main class="fw-denied-wrap fw-send-recipient">' . FrontendAppearance::brand() . '<section class="fw-denied fw-denied-centered"><div><span class="fw-feature-mark fw-mark-send" aria-hidden="true"></span>';
		$frame .= '<h1>' . esc_html( $row['password'] ? __( 'Temporary share', 'filewarden' ) : $row['title'] ) . '</h1>';
		if ( $row['password'] ) {
			$frame .= '<label>' . esc_html__( 'Password', 'filewarden' ) . ' <input type="password" disabled></label>';
		} elseif ( $row['uuid'] ) {
			$frame .= '<img class="fw-send-file-icon" width="56" height="64" alt="" src="' . esc_url( plugins_url( 'assets/icons/' . $icon . '.svg', FILEWARDEN_PATH . 'filewarden.php' ) ) . '"><p>' . esc_html( $subtitle ) . '</p>';
		}
		$frame .= '<button class="fw-login" disabled>' . esc_html( $row['uuid'] ? __( 'Download', 'filewarden' ) : __( 'Show text', 'filewarden' ) ) . '</button><p>' . esc_html__( 'This link expires on', 'filewarden' ) . ' ' . esc_html( wp_date( 'd/m/Y H:i T', $row['until'] ) ) . '</p></div></section><footer class="fw-tagline" lang="en">Your files. Your control.</footer></main></body></html>';
		echo '<button type="button" class="button" data-fw-dialog="preview-' . esc_attr( $id ) . '"><span class="fw-action-icon fw-icon-eye" aria-hidden="true"></span>' . esc_html__( 'Preview share', 'filewarden' ) . '</button><dialog id="preview-' . esc_attr( $id ) . '" aria-label="' . esc_attr( $heading ) . '"><h2>' . esc_html( $heading ) . '</h2><iframe loading="lazy" sandbox="" referrerpolicy="no-referrer" class="fw-send-private-preview" title="' . esc_attr( $heading ) . '" srcdoc="' . esc_attr( $frame ) . '"></iframe><button class="button" data-fw-close>' . esc_html__( 'Close', 'filewarden' ) . '</button></dialog>';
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
		echo '<div class="fw-send-picker" data-root="' . esc_attr__( 'Library', 'filewarden' ) . '" data-nonce="' . esc_attr( wp_create_nonce( 'fw-send-picker' ) ) . '" data-empty="' . esc_attr__( 'No results', 'filewarden' ) . '" data-error="' . esc_attr__( 'Operation unavailable', 'filewarden' ) . '"><input type="hidden" name="document" value="' . esc_attr( $doc['uuid'] ?? '' ) . '"><strong data-picked>' . esc_html( $doc ? $doc['name'] . ' · ' . DocumentCollection::path( $service->repository, (int) $doc['folder_id'] ) : '' ) . '</strong><button class="button" type="button" data-choose aria-expanded="false">' . esc_html__( 'Choose a document', 'filewarden' ) . '</button><div data-picker-panel hidden><label>' . esc_html__( 'Search by filename', 'filewarden' ) . '<input type="search" data-picker-search></label><div data-path></div><div data-results aria-live="polite"></div><button class="button" type="button" data-more hidden>' . esc_html__( 'Next', 'filewarden' ) . '</button></div></div>';
	}

	/** List readable children or search filenames across readable folders.
	 *
	 * @param DocumentService $service FileWarden services.
	 */
	public static function picker( $service ) {
		check_ajax_referer( 'fw-send-picker', 'nonce' );
		if ( ! self::allowed() ) {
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
		echo '<fieldset class="fw-send-password"><label><input type="checkbox" name="protect" value="1"> ' . esc_html( $has_password ? __( 'Change the existing password', 'filewarden' ) : __( 'Protect with a password', 'filewarden' ) ) . '</label><div><label>' . esc_html__( 'Password', 'filewarden' ) . '<input type="password" name="password" maxlength="256" autocomplete="new-password"></label><output aria-live="polite" data-levels="' . esc_attr( wp_json_encode( array( __( 'Weak password', 'filewarden' ), __( 'Moderate password', 'filewarden' ), __( 'Strong password', 'filewarden' ) ) ) ) . '"></output></div></fieldset>';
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
							$service->audit->record( 'send_updated' );
						}
					);
				}
			} elseif ( wp_is_uuid( $id, 4 ) && isset( $_POST['revoke'] ) ) {
				LibraryActions::options_transaction(
					array( self::PREFIX . $id ),
					static function () use ( $service, $id ) {
						if ( ! delete_option( self::PREFIX . $id ) ) {
							throw new \RuntimeException( 'Share unavailable.' );
						}
						$service->audit->record( 'send_revoked' );
					}
				);
			} elseif ( '' === $id ) {
				$id = wp_generate_uuid4();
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
					$doc = $service->get( sanitize_text_field( wp_unslash( $_POST['document'] ?? '' ) ) );
					if ( empty( $doc['folder_id'] ) ) {
						throw new \DomainException();
					}
					$row['uuid']     = $doc['uuid'];
					$row['binding']  = hash( 'sha256', $doc['storage_key'] );
					$row['external'] = Delegations::admin();
					if ( ! Delegations::admin() && ! empty( $_POST['external'] ) ) {
						throw new \DomainException();
					}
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
						$service->audit->record( 'send_created' );
					}
				);
			}
		} catch ( \Throwable $error ) {
			wp_die( esc_html__( 'Operation unavailable', 'filewarden' ), '', 400 );
		} finally {
			$service->repository->unlock( $lock );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=filewarden-send' ) );
		exit;
	}

	/** Render the branded standalone recipient page. */
	private static function page_start() {
		// phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet,WordPress.Security.EscapeOutput.OutputNotEscaped -- Standalone page; the appearance component validates CSS and escapes branding markup.
		echo '<!doctype html><html lang="' . esc_attr( Language::html() ) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>Send</title><link rel="stylesheet" href="' . esc_url( FrontendAppearance::stylesheet_url( 'publication' ) ) . '">' . FrontendAppearance::style() . '</head><body class="fw-public-theme"><main class="fw-denied-wrap fw-send-recipient">' . FrontendAppearance::brand() . '<section class="fw-denied fw-denied-centered"><div><span class="fw-feature-mark fw-mark-send" aria-hidden="true"></span>';
	}

	/** Authorize the current recipient before revealing shared content.
	 *
	 * @param DocumentService $service FileWarden services.
	 * @throws \DomainException If authorization or input validation fails.
	 */
	public static function receive( $service ) {
		global $wpdb;
		nocache_headers();
		header( 'Cache-Control: private, no-store' );
		header( 'Referrer-Policy: no-referrer' );
		header( "Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'self' 'nonce-" . FrontendAppearance::nonce() . "'; script-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'" );
		header( 'X-Robots-Tag: noindex, nofollow, noarchive' );
		header( 'X-Content-Type-Options: nosniff' );
		$id           = sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) );
		$key          = sanitize_text_field( wp_unslash( $_GET['k'] ?? '' ) );
		$login_needed = false;
		$message      = __( 'Check the link or ask the sender for a new one.', 'filewarden' );
		try {
			if ( ! wp_is_uuid( $id, 4 ) || ! hash_equals( self::token( $id ), $key ) || ! in_array( $_SERVER['REQUEST_METHOD'] ?? '', array( 'GET', 'POST' ), true ) ) {
				throw new \DomainException();
			}
			$lock = $service->repository->lock( 'send' );
			try {
				$row = self::read( $id );
				if ( ! self::active( $row ) ) {
					if ( $row && $row['until'] <= time() ) {
						$message = __( 'This link has expired. Ask the sender for a new link.', 'filewarden' );
					} elseif ( $row ) {
						$message = __( 'This link has reached its access limit. Ask the sender for a new link.', 'filewarden' );
					}
					throw new \DomainException();
				}
				$doc   = null;
				$owner = isset( $row['owner'] ) ? get_userdata( $row['owner'] ) : null;
				if ( isset( $row['owner'] ) ) {
					$is_admin = $owner && in_array( 'administrator', $owner->roles, true ) && $owner->has_cap( 'filewarden_manage_settings' );
					if ( ! $is_admin && ( ! $owner || $row['external'] || ! Delegations::allows( 'send', $owner ) ) ) {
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
				$open = 'POST' === $_SERVER['REQUEST_METHOD'];
				if ( $open ) {
					if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ?? '' ) ), 'fw-open-' . $id ) ) {
						throw new \DomainException();
					}
					if ( $row['password'] ) {
						$throttle = 'fw_send_fail_' . $id;
						$tries    = (int) get_transient( $throttle );
						// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Preserve exact input; type and length are validated before use. Text is escaped at output.
						$pass = wp_unslash( $_POST['password'] ?? '' );
						if ( $tries >= 10 || ! is_string( $pass ) || strlen( $pass ) > 256 ) {
							throw new \DomainException();
						}
						if ( ! wp_check_password( hash( 'sha256', $pass ), $row['password'] ) ) {
							$message = __( 'Incorrect password. Open the link again to retry.', 'filewarden' );
							set_transient( $throttle, $tries + 1, 300 );
							throw new \DomainException();
						}
						delete_transient( $throttle );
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
							$service->audit->record( 'send_accessed' );
						}
					);
				}
			} finally {
				$service->repository->unlock( $lock );
			}
		} catch ( \Throwable $error ) {
			status_header( 404 );
			self::page_start();
			echo '<h1>' . esc_html__( 'Share unavailable', 'filewarden' ) . '</h1>';
			echo '<p>' . esc_html( $message ) . '</p>';
			if ( $login_needed ) {
				echo '<a href="' . esc_url( wp_login_url( self::link( $id ) ) ) . '">' . esc_html__( 'Sign in', 'filewarden' ) . '</a>';
			}
			echo '</div></section><footer class="fw-tagline" lang="en">Your files. Your control.</footer></main></body></html>';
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
		self::page_start();
		echo '<h1>' . esc_html( ( $open || ! $row['password'] ) ? ( $row['title'] ?? __( 'Temporary share', 'filewarden' ) ) : __( 'Temporary share', 'filewarden' ) ) . '</h1>';
		if ( $open ) {
			// phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- Standalone recipient page loads only the local copy control.
			echo '<textarea id="fw-send-text" readonly aria-label="' . esc_attr__( 'Shared text', 'filewarden' ) . '">' . esc_textarea( $text ) . '</textarea><button id="fw-copy-text">' . esc_html__( 'Copy text', 'filewarden' ) . '</button><script src="' . esc_url( plugins_url( 'assets/send.js', FILEWARDEN_PATH . 'filewarden.php' ) ) . '"></script>';
		} else {
			echo '<form method="post" action="' . esc_url( self::link( $id ) ) . '">';
			wp_nonce_field( 'fw-open-' . $id, '_wpnonce', false );
			if ( $row['password'] ) {
				echo '<p><label>' . esc_html__( 'Password', 'filewarden' ) . ' <input required type="password" name="password" autocomplete="current-password"></label></p>';
			} elseif ( $doc ) {
				echo '<img class="fw-send-file-icon" width="56" height="64" alt="" src="' . esc_url( plugins_url( 'assets/icons/' . Publication::icon( $doc['name'] ) . '.svg', FILEWARDEN_PATH . 'filewarden.php' ) ) . '">';
				echo '<p>' . esc_html( $doc['name'] . ' · ' . size_format( $doc['size'] ) ) . '</p>';
			}
			echo '<button class="fw-login">' . esc_html( $doc ? __( 'Download', 'filewarden' ) : __( 'Show text', 'filewarden' ) ) . '</button></form>';
		}
		echo '<p>' . esc_html__( 'This link expires on', 'filewarden' ) . ' ' . esc_html( wp_date( 'd/m/Y H:i T', $row['until'] ) ) . '</p></div></section><footer class="fw-tagline" lang="en">Your files. Your control.</footer></main></body></html>';
		exit;
	}
}
