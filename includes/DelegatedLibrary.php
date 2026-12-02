<?php
/** Restricted library entry point for explicitly delegated accounts.
 *
 * @package FileWarden
 */

namespace FileWarden;

/** Scoped library interface for delegated accounts. */
final class DelegatedLibrary {
	/** Register the restricted library menu and action handler.
	 *
	 * @param DocumentService $service FileWarden services.
	 */
	public static function register( $service ) {
		add_action(
			'admin_menu',
			static function () use ( $service ) {
				if ( ! current_user_can( 'filewarden_manage_settings' ) && ( Delegations::allows( 'library' ) || Delegations::allows( 'deposit' ) ) ) {
					add_menu_page( 'FileWarden', 'FileWarden', 'read', 'filewarden-library', static fn() => self::page( $service ), 'dashicons-category' );
				}
			}
		);
		add_action( 'admin_post_filewarden_library_action', static fn() => self::submit( $service ) );
	}

	/** Open a nonce-protected form bound to its action and target.
	 *
	 * @param string $op Action identifier.
	 * @param int    $folder Current folder.
	 * @param string $uuid Document identifier.
	 */
	private static function form( $op, $folder, $uuid = '' ) {
		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="filewarden_library_action"><input type="hidden" name="op" value="' . esc_attr( $op ) . '"><input type="hidden" name="folder" value="' . esc_attr( $folder ) . '"><input type="hidden" name="document" value="' . esc_attr( $uuid ) . '">';
		wp_nonce_field( 'fw-delegate-' . $op . '-' . $folder . '-' . $uuid );
	}

	/** Close the form with a localized submit button.
	 *
	 * @param string $label Localized action label.
	 */
	private static function end( $label ) {
		submit_button( $label, 'secondary', 'submit', false );
		echo '</form>';
	}


	/** Render only permitted folders, records and actions.
	 *
	 * @param DocumentService $service FileWarden services.
	 */
	public static function page( $service ) {
		$library = Delegations::allows( 'library' );
		if ( ! $library && ! Delegations::allows( 'deposit' ) ) {
			wp_die( '', '', 403 );
		}
		echo '<div class="wrap filewarden-admin"><h1>' . esc_html__( 'Library', 'filewarden' ) . '</h1>';
		if ( Delegations::allows( 'deposit' ) ) {
			self::form( 'deposit', 0 );
			echo '<p><label>' . esc_html__( 'Deposit into Documents to classify', 'filewarden' ) . ' <input type="file" name="file" required></label></p>';
			self::end( __( 'Add document', 'filewarden' ) );
		}
		if ( ! $library ) {
			echo '</div>';
			return;
		}
		$folders = $service->folder_choices();
		unset( $folders[0] );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation; modifications use separately authorized POST forms.
		$id = absint( $_GET['folder'] ?? array_key_first( $folders ) );
		echo '<form method="get"><input type="hidden" name="page" value="filewarden-library"><label>' . esc_html__( 'Folder', 'filewarden' ) . ' <select name="folder">';
		foreach ( $folders as $key => $name ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $key, $id, false ) . '>' . esc_html( $name ) . '</option>';
		}
		echo '</select></label> <button class="button">' . esc_html__( 'Open', 'filewarden' ) . '</button></form>';
		if ( ! isset( $folders[ $id ] ) ) {
			echo '</div>';
			return;
		}
		if ( Delegations::allows( 'policy' ) ) {
			echo '<details><summary>' . esc_html__( 'Edit folder access rules', 'filewarden' ) . '</summary>';
			self::form( 'policy', $id );
			$folder = $service->repository->folder( $id );
			( new AdminController( $service ) )->policy_controls( 'folder', $folder['policy'], (bool) $folder['parent_id'] );
			self::end( __( 'Save permissions', 'filewarden' ) );
			echo '</details>';
		}
		if ( Delegations::allows( 'upload' ) ) {
			self::form( 'upload', $id );
			echo '<label>' . esc_html__( 'Add documents', 'filewarden' ) . ' <input type="file" name="file" required></label> ';
			self::end( __( 'Add document', 'filewarden' ) );
		}
		$offset = 0;
		do {
			$rows = $service->repository->documents( $id, $offset );
			foreach ( $rows as $row ) {
				if ( ! $service->permissions->can_read( $row, wp_get_current_user() ) ) {
					continue;
				}
				$uuid = $row['uuid'];
				echo '<hr><h3><a href="' . esc_url( $service->metadata( $row )['detail_url'] ) . '">' . esc_html( $row['name'] ) . '</a></h3>';
				if ( Send::allowed() ) {
					Send::shortcut( $uuid );
				}
				foreach ( array( 'edit', 'move', 'policy', 'trash' ) as $op ) {
					if ( ! Delegations::allows( $op ) ) {
						continue;
					}
					$label = Delegations::labels()[ $op ];
					echo '<details><summary>' . esc_html( $label ) . '</summary>';
					self::form( $op, $id, $uuid );
					if ( 'edit' === $op ) {
						echo '<label>' . esc_html__( 'Name', 'filewarden' ) . ' <input required name="name" value="' . esc_attr( $row['name'] ) . '"></label> <label>' . esc_html__( 'Description', 'filewarden' ) . ' <textarea maxlength="400" name="description">' . esc_textarea( $row['description'] ?? '' ) . '</textarea></label>';
					} elseif ( 'move' === $op ) {
						echo '<label>' . esc_html__( 'Destination folder', 'filewarden' ) . ' <select required name="destination">';
						foreach ( $folders as $key => $name ) {
							if ( $key !== $id ) {
								echo '<option value="' . esc_attr( $key ) . '">' . esc_html( $name ) . '</option>';
							}
						}
						echo '</select></label>';
					} elseif ( 'policy' === $op ) {
						( new AdminController( $service ) )->policy_controls( 'doc-' . $uuid, $row['policy'], true );
					}
					self::end( __( 'Confirm', 'filewarden' ) );
					echo '</details>';
				}
			}
			$count   = count( $rows );
			$offset += $count;
		} while ( 100 === $count );
		echo '</div>';
	}

	/** Dispatch a delegated action after verifying the current grant.
	 *
	 * @param DocumentService $service FileWarden services.
	 */
	public static function submit( $service ) {
		$op   = sanitize_key( wp_unslash( $_POST['op'] ?? '' ) );
		$id   = absint( $_POST['folder'] ?? 0 );
		$uuid = sanitize_text_field( wp_unslash( $_POST['document'] ?? '' ) );
		check_admin_referer( 'fw-delegate-' . $op . '-' . $id . '-' . $uuid );
		if ( ! isset( Delegations::labels()[ $op ] ) || ! Delegations::allows( $op ) || ( 0 === $id ) !== ( 'deposit' === $op ) ) {
			wp_die( '', '', 403 );
		}
		try {
			$service->require_folder( $id );
			if ( 'deposit' === $op || 'upload' === $op ) {
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- DocumentService validates upload provenance, format, size and file contents.
				$service->upload( $_FILES['file'] ?? array(), $id, array( 'type' => 'inherit' ) );
			} elseif ( 'policy' === $op ) {
				$service->change_policy(
					$uuid ? 'document' : 'folder',
					$uuid ? $uuid : $id,
					array(
						'type'  => sanitize_key( $_POST['policy_type'] ?? '' ),
						'roles' => array_map( 'sanitize_key', (array) ( $_POST['roles'] ?? array() ) ),
					)
				);
			} else {
				$row       = $service->get( $uuid );
				$lifecycle = new Lifecycle( $service );
				if ( 'edit' === $op ) {
					// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The called document validator checks the original value.
					$description = DocumentDescription::validate( wp_unslash( $_POST['description'] ?? '' ) );
					// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The called document validator checks the original value.
					$name = LibraryActions::name( wp_unslash( $_POST['name'] ?? '' ), $row['name'] );
					if ( $name !== $row['name'] ) {
						LibraryActions::rename( $service, 'document', $uuid, $name );
					}
					DocumentDescription::save( $service, $uuid, $description );
				} elseif ( 'move' === $op ) {
					$dest = absint( $_POST['destination'] ?? 0 );
					$plan = $lifecycle->plan( $uuid, $dest );
					$lifecycle->transfer( 'move', $uuid, $dest, $row['name'], $plan['proof'] );
				} elseif ( 'trash' === $op ) {
					$lifecycle->trash( $uuid );
				}
			}
		} catch ( \Throwable $error ) {
			wp_die( esc_html__( 'Operation refused or unavailable. Check permissions, inputs and storage configuration.', 'filewarden' ), '', 400 );
		}
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'   => 'filewarden-library',
					'folder' => $id,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}
}
