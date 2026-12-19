<?php
/**
 * Minimal foundation UI; the visual document manager is a later milestone.
 *
 * @package FileWarden
 */

namespace FileWarden;

/**
 * AdminController implementation.
 */
final class AdminController {
	/**
	 * Service state.
	 *
	 * @var DocumentService
	 */
	private $service;

	/**
	 * Authorized folder labels for this administration screen.
	 *
	 * @var array|null
	 */
	private $folder_labels;

	/**
	 * Initialize service dependencies.
	 *
	 * @param DocumentService $service service value.
	 * @return mixed Operation result.
	 */
	public function __construct( DocumentService $service ) {
		$this->service = $service;
	}

	/**
	 * Register the foundation administration page.
	 *
	 * @return mixed Operation result.
	 */
	public function menu() {
		$visible      = get_option( 'filewarden_visible_features', SetupWizard::FEATURES );
		$library_menu = in_array( 'library', $visible, true ) && ( Delegations::allows( 'library' ) || Delegations::allows( 'deposit' ) );
		$send_menu    = in_array( 'send', $visible, true ) && Delegations::allows( 'send' );
		add_menu_page( 'FileWarden', 'FileWarden', 'filewarden_manage_settings', 'filewarden', array( $this, 'page' ), 'none' );
		add_action( 'admin_enqueue_scripts', array( AdminBrand::class, 'menu_style' ) );
		add_submenu_page( 'filewarden', __( 'Library', 'filewarden' ), __( 'Library', 'filewarden' ), 'filewarden_manage_settings', 'filewarden', array( $this, 'page' ) );
		if ( Delegations::admin() ) {
			add_submenu_page( 'filewarden', 'Send', 'Send', 'filewarden_manage_settings', 'filewarden-send', fn() => Send::page( $this->service ) );
			add_submenu_page( 'filewarden', 'Receive', 'Receive', 'filewarden_manage_settings', 'filewarden-receive', fn() => ReceiveConsole::page( $this->service ) );
		} elseif ( Delegations::allows( 'send' ) ) {
			if ( current_user_can( 'filewarden_manage_settings' ) || $library_menu ) {
				$parent = current_user_can( 'filewarden_manage_settings' ) ? 'filewarden' : 'filewarden-library';
				add_submenu_page( $parent, 'Send', 'Send', 'read', 'filewarden-send', fn() => Send::page( $this->service ) );
			} else {
				add_menu_page( 'FileWarden Send', 'FileWarden Send', 'read', 'filewarden-send', fn() => Send::page( $this->service ), 'dashicons-share' );
			}
		}
		if ( ! Delegations::admin() && Delegations::allows( 'receive' ) ) {
			$parent = current_user_can( 'filewarden_manage_settings' ) ? 'filewarden' : ( $library_menu ? 'filewarden-library' : 'filewarden-send' );
			if ( 'filewarden-send' === $parent && ! $send_menu ) {
				add_menu_page( 'FileWarden Receive', 'FileWarden Receive', 'read', 'filewarden-receive', fn() => ReceiveConsole::page( $this->service ), plugins_url( 'assets/icons/inbox.svg', FILEWARDEN_PATH . 'filewarden.php' ) );
			} else {
				add_submenu_page( $parent, 'Receive', 'Receive', 'read', 'filewarden-receive', fn() => ReceiveConsole::page( $this->service ) );
			}
		}
		add_submenu_page( 'filewarden', __( 'Publication', 'filewarden' ), __( 'Publication', 'filewarden' ), 'filewarden_manage_settings', 'filewarden-publication', array( $this, 'publish_page' ) );
		add_submenu_page( 'filewarden', __( 'Settings', 'filewarden' ), __( 'Settings', 'filewarden' ), 'filewarden_manage_settings', 'filewarden-settings', array( $this, 'settings_page' ) );
		add_submenu_page( 'filewarden', __( 'Audit log', 'filewarden' ), __( 'Audit log', 'filewarden' ), 'filewarden_view_audit', 'filewarden-audit', array( $this, 'audit_page' ) );
	}

	/**
	 * Identify asset contents even when replacing a development ZIP of the same version.
	 *
	 * @param string $relative Plugin-owned relative asset path.
	 * @return string Version and content digest.
	 */
	private static function asset_version( $relative ) {
		$hash = hash_file( 'sha256', FILEWARDEN_PATH . $relative );
		return FILEWARDEN_VERSION . '-' . substr( $hash ? $hash : 'unavailable', 0, 12 );
	}

	/**
	 * Load the native Media Library picker on the documents screen.
	 *
	 * @param string $hook Administration screen hook.
	 */
	public function media_assets( $hook ) {
		if ( ! preg_match( '/_page_filewarden(?:-(?:library|send|receive|publication|settings|audit|setup))?$/D', $hook ) ) {
			return;
		}
		wp_enqueue_style( 'filewarden-admin', plugins_url( 'assets/admin.css', FILEWARDEN_PATH . 'filewarden.php' ), array(), self::asset_version( 'assets/admin.css' ) );
		wp_enqueue_style( 'filewarden-controls', plugins_url( 'assets/admin-controls.css', FILEWARDEN_PATH . 'filewarden.php' ), array( 'filewarden-admin' ), self::asset_version( 'assets/admin-controls.css' ) );
		wp_add_inline_style( 'filewarden-controls', Accessibility::styles() );
		wp_enqueue_script( 'filewarden-notices', plugins_url( 'assets/notices.js', FILEWARDEN_PATH . 'filewarden.php' ), array(), self::asset_version( 'assets/notices.js' ), true );
		wp_localize_script(
			'filewarden-notices',
			'filewardenNotices',
			array(
				'close'    => __( 'Close', 'filewarden' ),
				'copied'   => __( 'Link copied to clipboard.', 'filewarden' ),
				'manual'   => __( 'Copy the link manually.', 'filewarden' ),
				'failed'   => __( 'Changes could not be saved. Check the values and try again.', 'filewarden' ),
				'dismiss'  => __( 'Dismiss notification', 'filewarden' ),
				'label'    => __( 'FileWarden notifications', 'filewarden' ),
				'duration' => Notice::duration(),
				'titles'   => Notice::titles(),
				'more'     => __( 'Show other notifications', 'filewarden' ),
				'less'     => __( 'Show three notifications', 'filewarden' ),
				'critical' => __( 'Persistent notifications waiting', 'filewarden' ),
			)
		);
		if ( str_ends_with( $hook, '_page_filewarden-send' ) || str_ends_with( $hook, '_page_filewarden-receive' ) ) {
			wp_enqueue_script( 'filewarden-send', plugins_url( 'assets/send.js', FILEWARDEN_PATH . 'filewarden.php' ), array(), self::asset_version( 'assets/send.js' ), true );
		}
		if ( 'toplevel_page_filewarden' === $hook ) {
			LibraryConsole::assets();
		}
		if ( 'filewarden_page_filewarden-settings' === $hook ) {
			if ( Delegations::admin() && current_user_can( 'upload_files' ) ) {
				wp_enqueue_media();
			}
			BackupConsole::assets( $this->service );
			DiagnosticConsole::assets();
			WordPressTableConsole::assets();
			wp_enqueue_script( 'filewarden-settings', plugins_url( 'assets/settings.js', FILEWARDEN_PATH . 'filewarden.php' ), array( 'filewarden-notices' ), self::asset_version( 'assets/settings.js' ), true ); }
		if ( 'toplevel_page_filewarden' !== $hook ) {
			if ( 'filewarden_page_filewarden-publication' === $hook ) {
				wp_enqueue_script( 'filewarden-publisher', plugins_url( 'assets/publisher.js', FILEWARDEN_PATH . 'filewarden.php' ), array( 'filewarden-notices' ), self::asset_version( 'assets/publisher.js' ), true );
				wp_localize_script( 'filewarden-publisher', 'filewardenPublication', array( 'leave' => __( 'Leave this form without saving your changes?', 'filewarden' ) ) );
				if ( current_user_can( 'upload_files' ) ) {
					wp_enqueue_media();
				}
				wp_enqueue_script( 'filewarden-appearance', plugins_url( 'assets/appearance.js', FILEWARDEN_PATH . 'filewarden.php' ), array( 'filewarden-publisher' ), self::asset_version( 'assets/appearance.js' ), true );
				wp_localize_script( 'filewarden-appearance', 'filewardenAppearance', AppearanceConsole::configuration() );
			}
			if ( 'filewarden_page_filewarden-audit' === $hook ) {
				wp_enqueue_script( 'filewarden-audit-filters', plugins_url( 'assets/audit-filters.js', FILEWARDEN_PATH . 'filewarden.php' ), array(), self::asset_version( 'assets/audit-filters.js' ), true );
				wp_enqueue_script( 'filewarden-workspace', plugins_url( 'assets/workspace.js', FILEWARDEN_PATH . 'filewarden.php' ), array( 'filewarden-notices' ), self::asset_version( 'assets/workspace.js' ), true ); }
			return;
		}
		wp_enqueue_script( 'filewarden-preview', plugins_url( 'assets/preview.js', FILEWARDEN_PATH . 'filewarden.php' ), array(), self::asset_version( 'assets/preview.js' ), true );
		wp_localize_script(
			'filewarden-preview',
			'filewardenPreview',
			array(
				'title' => __( 'Document preview', 'filewarden' ),
				'close' => __( 'Close preview', 'filewarden' ),
			)
		);
		wp_enqueue_script( 'filewarden-workspace', plugins_url( 'assets/workspace.js', FILEWARDEN_PATH . 'filewarden.php' ), array( 'filewarden-notices' ), self::asset_version( 'assets/workspace.js' ), true );
		wp_localize_script( 'filewarden-workspace', 'filewardenWorkspace', array( 'leave' => __( 'Leave this form without saving your changes?', 'filewarden' ) ) );
		wp_enqueue_script( 'filewarden-upload', plugins_url( 'assets/admin.js', FILEWARDEN_PATH . 'filewarden.php' ), array( 'filewarden-notices' ), self::asset_version( 'assets/admin.js' ), true );
		wp_enqueue_script( 'filewarden-upload-queue', plugins_url( 'assets/upload-queue.js', FILEWARDEN_PATH . 'filewarden.php' ), array( 'filewarden-upload' ), self::asset_version( 'assets/upload-queue.js' ), true );
		wp_localize_script(
			'filewarden-upload-queue',
			'filewardenQueue',
			array(
				'description'   => __( 'Description (optional)', 'filewarden' ),
				'duplicate'     => __( 'This document already exists', 'filewarden' ),
				'duplicateHelp' => __( 'A file with identical content is already available. You can keep an independent copy.', 'filewarden' ),
				'viewExisting'  => __( 'View the existing document', 'filewarden' ),
				'keepCopy'      => __( 'Import anyway', 'filewarden' ),
				'importAs'      => __( 'Copy filename:', 'filewarden' ),
				'remove'        => __( 'Remove from selection', 'filewarden' ),
				'maxBytes'      => min( (int) get_option( 'filewarden_upload_mb', 50 ) * MB_IN_BYTES, wp_max_upload_size() ),
				'allowAllTypes' => ImportPolicy::unrestricted(),
				'kilobytes'     => __( 'KB', 'filewarden' ),
				'invalid'       => __( 'Invalid extension, empty file or size limit exceeded.', 'filewarden' ),
				'ready'         => __( 'Ready for server validation', 'filewarden' ),
				'sending'       => __( 'Uploading and validating…', 'filewarden' ),
				'saved'         => __( 'Saved and verified', 'filewarden' ),
				'failed'        => __( 'Upload failed. Check the file, permissions and connection, then retry.', 'filewarden' ),
				'savedTitle'    => __( 'Document added', 'filewarden' ),
				'failedTitle'   => __( 'Document not added', 'filewarden' ),
			)
		);
		wp_localize_script(
			'filewarden-upload',
			'filewardenUpload',
			array(
				'sending'   => __( 'Sending file…', 'filewarden' ),
				'verifying' => __( 'Transfer complete. Encrypting and verifying the document in its destination folder…', 'filewarden' ),
				'failed'    => __( 'The server did not confirm saving the file. Check the folder before retrying. HTTP status:', 'filewarden' ),
				'network'   => __( 'Connection interrupted. Check the folder before retrying; the server may still be processing the file.', 'filewarden' ),
				'media'     => __( 'Choose a file from the Media Library first.', 'filewarden' ),
			)
		);
		if ( ! current_user_can( 'upload_files' ) ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_script( 'filewarden-media', plugins_url( 'assets/media.js', FILEWARDEN_PATH . 'filewarden.php' ), array( 'media-views' ), self::asset_version( 'assets/media.js' ), true );
		wp_localize_script(
			'filewarden-media',
			'filewardenMedia',
			array(
				'types'         => array_values( array_unique( DocumentService::TYPES ) ),
				'allowAllTypes' => ImportPolicy::unrestricted(),
			)
		);
	}

	/**
	 * Link supported media items to the FileWarden import form.
	 *
	 * @param array    $actions Row actions.
	 * @param \WP_Post $post Attachment.
	 * @return array Row actions.
	 */
	public function media_action( $actions, $post ) {
		if ( current_user_can( 'filewarden_manage_settings' ) && current_user_can( 'filewarden_manage_permissions' )
			&& current_user_can( 'filewarden_upload_files' ) && current_user_can( 'upload_files' )
			&& current_user_can( 'edit_post', $post->ID ) && ( ImportPolicy::unrestricted() || in_array( $post->post_mime_type, DocumentService::TYPES, true ) ) ) {
			$url                   = add_query_arg(
				array(
					'page'     => 'filewarden',
					'media_id' => $post->ID,
				),
				admin_url( 'admin.php' )
			) . '#fw-add-document';
			$actions['filewarden'] = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Copy to FileWarden', 'filewarden' ) . '</a>';
		}
		return $actions;
	}

	/**
	 * Handle nonce-protected administration mutations.
	 *
	 * @throws \InvalidArgumentException When the operation cannot be completed safely.
	 * @return mixed Operation result.
	 */
	public function submit() {
		$folder    = 0;
		$page      = 'filewarden';
		$created   = null;
		$operation = '';
		try {
			$this->service->require_capability( 'filewarden_manage_settings' );
			check_admin_referer( 'filewarden_admin' );
			$operation = isset( $_POST['operation'] ) && is_string( $_POST['operation'] ) ? sanitize_key( $_POST['operation'] ) : '';
			if ( 'add_document' === $operation ) {
				$source = isset( $_POST['source'] ) && is_string( $_POST['source'] ) ? sanitize_key( $_POST['source'] ) : '';
				if ( ! in_array( $source, array( 'upload', 'import' ), true ) ) {
					throw new \InvalidArgumentException( 'Invalid document source.' );
				}
				$operation = $source;
			}
			if ( 'database_repair' === $operation ) {
				$page = 'filewarden-settings';
				DatabaseUpgrade::repair( isset( $_POST['backup_confirmed'] ) && '1' === $_POST['backup_confirmed'] );
			} elseif ( 'settings' === $operation ) {
				$page = 'filewarden-settings';
				SettingsConsole::save( $_POST, $this->service->audit );
			} elseif ( 'publication_login' === $operation ) {
				$page = 'filewarden-publication';
				if ( ! isset( $_POST['publication_login'] ) || ! is_array( $_POST['publication_login'] ) ) {
					throw new \InvalidArgumentException( 'Invalid login destination.' );
				}
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- PublicationLogin validates the complete mode and URL before persistence.
				PublicationLogin::save( wp_unslash( $_POST['publication_login'] ), $this->service->audit );
			} elseif ( 'appearance' === $operation ) {
				$page = 'filewarden-publication';
				if ( ! isset( $_POST['appearance'] ) || ! is_array( $_POST['appearance'] ) ) {
					throw new \InvalidArgumentException( 'Invalid appearance.' );
				}
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Complete schema, colors, name and logo are validated by FrontendAppearance.
				FrontendAppearance::save( wp_unslash( $_POST['appearance'] ), $this->service->audit );
			} else {
				$type   = isset( $_POST['policy_type'] ) && is_string( $_POST['policy_type'] ) ? sanitize_key( $_POST['policy_type'] ) : '';
				$roles  = isset( $_POST['roles'] ) && is_array( $_POST['roles'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['roles'] ) ) : array();
				$policy = array(
					'type'  => $type,
					'roles' => 'roles' === $type ? $roles : array(),
				);
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- integer() strictly validates scalar nonnegative integers.
				$folder = RestController::integer( wp_unslash( $_POST['folder_id'] ?? null ) );
				if ( 'purge_trash' === $operation ) {
					$uuid  = isset( $_POST['document'] ) && is_string( $_POST['document'] ) ? sanitize_text_field( wp_unslash( $_POST['document'] ) ) : '';
					$proof = isset( $_POST['proof'] ) && is_string( $_POST['proof'] ) ? sanitize_text_field( wp_unslash( $_POST['proof'] ) ) : '';
					if ( '1' !== sanitize_text_field( wp_unslash( $_POST['confirm'] ?? '' ) ) ) {
						throw new \InvalidArgumentException( 'Confirmation required.' ); }
					TrashService::purge( $this->service, $uuid, $proof );
				} elseif ( in_array( $operation, array( 'move', 'copy', 'trash', 'restore' ), true ) ) {
					$uuid = isset( $_POST['document'] ) && is_string( $_POST['document'] ) ? sanitize_text_field( wp_unslash( $_POST['document'] ) ) : '';
					if ( ! wp_is_uuid( $uuid, 4 ) ) {
						throw new \InvalidArgumentException( 'Invalid document.' ); }
					$lifecycle = new Lifecycle( $this->service );
					if ( in_array( $operation, array( 'trash', 'restore' ), true ) ) {
						// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Strict integer validation.
						$destination = isset( $_POST['destination_id'] ) ? RestController::integer( wp_unslash( $_POST['destination_id'] ) ) : null;
						$folder      = $lifecycle->trash( $uuid, 'restore' === $operation, $destination );
					} else {
                        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Strict integer validation.
						$destination = RestController::integer( wp_unslash( $_POST['destination_id'] ?? null ) );
						$name        = isset( $_POST['name'] ) && is_string( $_POST['name'] ) ? sanitize_file_name( wp_unslash( $_POST['name'] ) ) : '';
						$proof       = isset( $_POST['proof'] ) && is_string( $_POST['proof'] ) ? sanitize_text_field( wp_unslash( $_POST['proof'] ) ) : '';
						$created     = $lifecycle->transfer( $operation, $uuid, $destination, $name, $proof );
						$folder      = $destination;
					}
				} elseif ( 'delete_folder' === $operation ) {
					FolderLifecycle::remove( $this->service, $folder );
					$folder = 0;
				} elseif ( 'description' === $operation ) {
					// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- DocumentDescription validates UTF-8, length and plain text before writing.
					DocumentDescription::save( $this->service, sanitize_text_field( wp_unslash( $_POST['document'] ?? '' ) ), wp_unslash( $_POST['description'] ?? '' ) );
				} elseif ( 'folder_policy' === $operation ) {
					$folder = $this->service->change_policy( 'folder', $folder, $policy );
				} elseif ( 'document_policy' === $operation ) {
					$uuid = isset( $_POST['document'] ) && is_string( $_POST['document'] ) ? sanitize_text_field( wp_unslash( $_POST['document'] ) ) : '';
					if ( ! wp_is_uuid( $uuid, 4 ) ) {
						throw new \InvalidArgumentException( 'Invalid document.' ); }
					$folder = $this->service->change_policy( 'document', $uuid, $policy );
				} elseif ( 'folder' === $operation ) {
					$name   = isset( $_POST['name'] ) && is_string( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
					$folder = $this->service->create_folder( $name, $folder, $policy );
				} elseif ( 'upload' === $operation ) {
					// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Upload service validates the original PHP upload structure, provenance, MIME and size.
					$created = $this->service->upload( $_FILES['file'] ?? array(), $folder, $policy, $this->import_options() );
				} elseif ( 'import' === $operation ) {
					// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- integer() strictly validates the attachment ID.
					$id      = RestController::integer( wp_unslash( $_POST['media_id'] ?? null ) );
					$created = $this->service->import_media( $id, $folder, $policy, $this->import_options() );
				} else {
					throw new \InvalidArgumentException( 'Invalid operation.' );
				}
			}
			if ( in_array( $operation, array( 'upload', 'import' ), true ) && isset( $_POST['fw_queue'] ) && '1' === $_POST['fw_queue'] ) {
				nocache_headers();
				wp_send_json( array( 'saved' => true ) );
			}
			$result = 'database_repair' === $operation ? 'database_repaired' : ( in_array( $operation, array( 'folder_policy', 'document_policy' ), true ) ? 'policy_saved' : 'success' );
		} catch ( DuplicateContent $error ) {
			nocache_headers();
			if ( isset( $_POST['fw_queue'] ) && '1' === $_POST['fw_queue'] ) {
				wp_send_json( array( 'duplicate' => $error->review ) );
			}
			set_transient( 'filewarden_duplicate_' . get_current_user_id(), $error->review, 5 * MINUTE_IN_SECONDS );
			$result = 'duplicate';
		} catch ( \UnexpectedValueException $error ) {
			if ( in_array( $operation, array( 'upload', 'import' ), true ) && isset( $_POST['fw_queue'] ) && '1' === $_POST['fw_queue'] ) {
				nocache_headers();
				wp_send_json( array( 'error' => __( 'This filename is already used in this folder. Choose another name before importing. No existing document was replaced.', 'filewarden' ) ) );
			}
			$result = 'duplicate';
		} catch ( \DomainException $error ) {
			$result = 'Remove subfolders first.' === $error->getMessage() ? 'subfolders' : 'denied';
		} catch ( \InvalidArgumentException $error ) {
			$result = match ( $error->getMessage() ) {
				'Transactional storage required.', 'Transactional WordPress options required.' => 'transaction',
				'Recovery transaction unavailable.', 'Recovery read failed.', 'Recovery write failed.', 'Folder deletion failed.', 'Recovery commit failed.', 'Recovery rules invalid.' => 'recovery',
				'Destination rules changed. Review again.' => 'review',
				'Invalid filename or file size.', 'Upload exceeds server limit.' => 'size',
				'Unsupported file type.', 'Invalid image.', 'Invalid PDF.' => 'format',
				'Invalid upload.' => 'missing_file',
				'Active text content is not allowed.', 'Active spreadsheet formulas are not allowed.', 'Nested ZIP archives are not allowed.', 'Invalid ZIP container.', 'Archive entry limit exceeded.', 'Unsafe archive path.', 'Encrypted archives and symbolic links are not allowed.', 'Archive expansion limit exceeded.', 'Active archive content is not allowed.', 'Unreadable archive member.', 'Archive integrity check failed.', 'Unsupported Office container member.', 'Active Office content is not allowed.', 'Office container does not match its extension.', 'Invalid Office container.', 'Invalid Office XML.' => 'unsafe_file',
				'ZIP validation requires the PHP ZIP extension.', 'Private archive inspection unavailable.', 'Archive inspection write failed.' => 'inspection',
				'Media unavailable.', 'Media is not a readable local file in WordPress uploads.' => 'media',
				default => 'invalid',
			};
		} catch ( \RuntimeException $error ) {
			$result = match ( $error->getMessage() ) {
				'Table metadata unavailable.' => 'transaction_metadata',
				'Plugin table missing.' => 'transaction_missing',
				'Database repair pending.' => 'database_pending',
				'Transactional storage required.', 'Transactional WordPress options required.' => 'transaction',
				'Recovery transaction unavailable.', 'Recovery read failed.', 'Recovery write failed.', 'Folder deletion failed.', 'Recovery commit failed.', 'Recovery rules invalid.' => 'recovery',
				'Upload failed at storage.' => 'storage',
				'Upload failed at database.' => 'database',
				'Upload failed at audit.' => 'audit',
				'Document is busy.', 'Library backup in progress.' => 'busy',
				default => 'failed',
			};
		} catch ( \Throwable $error ) {
			$result = 'failed';
		}
		if ( 'database_repair' === $operation && 'database_repaired' !== $result ) {
			$result = 'database_failed'; }
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'         => $page,
					'folder_id'    => $folder,
					'result'       => $result,
					'created'      => $created['id'] ?? false,
					'fw_operation' => $operation,
					'fw_feedback'  => Notice::receipt( $result, $operation, $folder, $created['id'] ?? '' ),
					'collection'   => 0 === $folder ? 'unfiled' : false,
					'tab'          => in_array( $operation, array( 'restore', 'purge_trash' ), true ) ? 'trash' : ( ! in_array( $result, array( 'success', 'policy_saved' ), true ) && in_array( $operation, array( 'upload', 'import' ), true ) ? 'add' : 'documents' ),
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Render a form with its action and CSRF nonce.
	 *
	 * @param mixed $operation operation value.
	 * @param mixed $multipart multipart value.
	 * @return mixed Operation result.
	 */
	public function form_start( $operation, $multipart = false ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . ( 'database_repair' === $operation ? ' id="fw-database-repair"' : '' ) . ( $multipart ? ' enctype="multipart/form-data" data-filewarden-upload="true"' : '' ) . '>';
		echo '<input type="hidden" name="action" value="filewarden_admin"><input type="hidden" name="operation" value="' . esc_attr( $operation ) . '">';
		wp_nonce_field( 'filewarden_admin' );
	}

	/** Read import options after submit() checked its nonce.
	 *
	 * @return array Values validated by the service.
	 */
	private function import_options() {
		// phpcs:disable WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput -- Service validates types, UTF-8, length and proof; submit() verifies the nonce.
		return array(
			'description'     => wp_unslash( $_POST['description'] ?? '' ),
			'duplicate_proof' => wp_unslash( $_POST['duplicate_proof'] ?? '' ),
			'import_name'     => wp_unslash( $_POST['import_name'] ?? '' ),
		);
		// phpcs:enable WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput
	}

	/**
	 * Render the parent and access-policy controls.
	 *
	 * @param mixed $prefix prefix value.
	 * @param mixed $folder folder value.
	 * @return mixed Operation result.
	 */
	public function policy_fields( $prefix, $folder ) {
		echo '<p>';
		$this->folder_picker( $prefix . '-parent', $folder, 'folder' === $prefix ? __( 'Parent folder', 'filewarden' ) : __( 'Destination folder', 'filewarden' ) );
		echo '</p>';
		$document = 'document' === $prefix;
		$this->policy_controls(
			$prefix,
			array(
				'type'  => $document || $folder > 0 ? 'inherit' : 'authenticated',
				'roles' => array(),
			),
			true
		);
	}

	/**
	 * Render policy controls shared by creation and editing forms.
	 *
	 * @param string $prefix Unique input prefix.
	 * @param array  $policy Current explicit rule.
	 * @param bool   $document Whether inheritance may be selected.
	 */
	public function policy_controls( $prefix, array $policy, $document ) {
		$choices  = $document ? array( 'inherit' => __( 'Inherit from folder', 'filewarden' ) ) : array();
		$choices += array(
			'public'        => __( 'Public', 'filewarden' ),
			'authenticated' => __( 'Authenticated users', 'filewarden' ),
			'roles'         => __( 'Selected roles', 'filewarden' ),
		);
		echo '<p><label for="' . esc_attr( $prefix ) . '-policy">' . esc_html__( 'Access policy', 'filewarden' ) . '</label> <select name="policy_type" id="' . esc_attr( $prefix ) . '-policy" required>';
		if ( empty( $policy['type'] ) ) {
			echo '<option value="" selected disabled>' . esc_html__( 'Choose an access policy', 'filewarden' ) . '</option>';
		}
		foreach ( $choices as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '"' . selected( $policy['type'] ?? '', $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></p><fieldset class="fw-role-options"><legend>' . esc_html__( 'Roles (only for selected-role policies)', 'filewarden' ) . '</legend>';
		foreach ( wp_roles()->roles as $key => $role ) {
			echo '<label><input type="checkbox" name="roles[]" value="' . esc_attr( $key ) . '"' . checked( in_array( $key, $policy['roles'] ?? array(), true ), true, false ) . '> ' . esc_html( translate_user_role( $role['name'] ) ) . '</label> ';
		}
		echo '</fieldset><p class="description">' . esc_html__( 'The most restrictive rules apply: those of the file and its folder. A Public file stays private when its folder is restricted.', 'filewarden' ) . '</p>';
		if ( $document ) {
			echo '<p class="description">' . esc_html__( 'Inherit: automatically follow the folder rules.', 'filewarden' ) . '</p>';
		}
	}

	/**
	 * Render visible folders by name, including their hierarchy.
	 *
	 * @param string $id Input ID.
	 * @param int    $folder Selected folder.
	 * @param string $label Input label.
	 */
	public function folder_picker( $id, $folder, $label ) {
		echo '<label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label> <select id="' . esc_attr( $id ) . '" name="folder_id">';
		$this->folder_labels ??= $this->service->folder_choices();
		foreach ( $this->folder_labels as $value => $name ) {
			if ( 0 === $value ) {
				$name = 'folder-parent' === $id ? __( 'No parent folder', 'filewarden' ) : __( 'Documents to classify — Not published', 'filewarden' ); }
			echo '<option value="' . esc_attr( $value ) . '"' . selected( $folder, $value, false ) . '>' . esc_html( $name ) . '</option>';
		}
		echo '</select>';
	}

	/**
	 * Render authorized diagnostics and foundation controls.
	 *
	 * @return mixed Operation result.
	 */
	public function page() {
		if ( ! current_user_can( 'filewarden_manage_settings' ) ) {
			return; }
		( new AdminWorkspace( $this->service, $this ) )->render();
	}

	/**
	 * Render one document form with a shared destination and two source options.
	 *
	 * @param int  $folder Current folder.
	 * @param bool $contextual Whether the destination is fixed by the open folder.
	 */
	public function document_form( $folder, $contextual = false ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only preselection; the POST has its own nonce.
		$id    = isset( $_GET['media_id'] ) ? absint( $_GET['media_id'] ) : 0;
		$title = current_user_can( 'upload_files' ) && $id && 'attachment' === get_post_type( $id ) && current_user_can( 'edit_post', $id ) ? get_the_title( $id ) : '';
		$this->form_start( 'add_document', true );
		echo '<fieldset class="filewarden-sources"><legend>' . esc_html__( 'Choose a source', 'filewarden' ) . '</legend>';
		echo '<label><input type="radio" name="source" value="upload"' . checked( ! $title, true, false ) . '><span class="fw-action-icon fw-icon-laptop-minimal" aria-hidden="true"></span>' . esc_html__( 'From my computer', 'filewarden' ) . '</label>';
		if ( current_user_can( 'upload_files' ) ) {
			echo '<label><input type="radio" name="source" value="import"' . checked( (bool) $title, true, false ) . '><span class="fw-action-icon fw-icon-library-big" aria-hidden="true"></span>' . esc_html__( 'From the Media Library', 'filewarden' ) . '</label>';
		}
		echo '</fieldset>';
		if ( ! ImportPolicy::unrestricted() ) {
			echo '<aside class="fw-format-notice"><details><summary><span class="fw-action-icon fw-icon-info" aria-hidden="true"></span>' . esc_html__( 'Accepted formats', 'filewarden' ) . '</summary><div class="fw-format-tags">';
			foreach ( array( 'PDF', 'JPEG', 'PNG', 'TXT', 'CSV', 'ZIP', 'DOCX', 'XLSX', 'PPTX', 'ODT', 'ODS', 'ODP' ) as $format ) {
				echo '<span>' . esc_html( $format ) . '</span>';
			}
			echo '</div></details><p><span class="fw-action-icon fw-icon-shield-check" aria-hidden="true"></span>' . esc_html__( 'ZIPs are kept without extraction; macros and active content are refused.', 'filewarden' ) . '</p></aside>';
		}
		echo '<fieldset data-filewarden-source="upload" class="fw-dropzone"><legend>' . esc_html__( 'Drop your documents here or select files', 'filewarden' ) . '</legend>';
		/* translators: %s: effective maximum file size. */
		echo '<p>' . esc_html( sprintf( __( 'Maximum file size: %s. Saving is confirmed only after storage and destination verification.', 'filewarden' ), size_format( min( max( 1, (int) get_option( 'filewarden_upload_mb', 50 ) ) * MB_IN_BYTES, wp_max_upload_size() ) ) ) ) . '</p>';
		echo '<p><label for="fw-file">' . esc_html__( 'File', 'filewarden' ) . '</label> <input type="file" id="fw-file" name="file" ' . ( ImportPolicy::unrestricted() ? '' : 'accept=".pdf,.jpg,.jpeg,.png,.txt,.csv,.zip,.docx,.xlsx,.pptx,.odt,.ods,.odp"' ) . '></p><ul class="fw-upload-selection" aria-live="polite"></ul></fieldset>';
		if ( current_user_can( 'upload_files' ) ) {
			echo '<fieldset data-filewarden-source="import"><legend>' . esc_html__( 'Choose an existing document', 'filewarden' ) . '</legend>';
			echo '<p>' . esc_html__( 'FileWarden creates a protected copy. The original stays in WordPress Media and may remain publicly accessible.', 'filewarden' ) . '</p>';
			echo '<input type="hidden" id="fw-media-id" name="media_id" value="' . esc_attr( $title ? $id : 0 ) . '">';
			echo '<p><button type="button" class="button fw-button-accent" id="fw-media-picker"><span class="fw-action-icon fw-icon-library-big" aria-hidden="true"></span>' . esc_html__( 'Choose a media file', 'filewarden' ) . '</button> <span id="fw-media-title" role="status">' . esc_html( $title ) . '</span></p></fieldset>';
		}
		if ( $contextual ) {
			echo '<input type="hidden" name="folder_id" value="' . esc_attr( $folder ) . '">';
			$this->policy_controls( 'document', array( 'type' => 'inherit' ), true );
		} else {
			$this->policy_fields( 'document', $folder );
		}
		echo '<details class="fw-import-description"><summary>' . esc_html__( 'Description (optional)', 'filewarden' ) . '</summary><label for="fw-import-description" class="screen-reader-text">' . esc_html__( 'Description (optional)', 'filewarden' ) . '</label><textarea id="fw-import-description" name="description" data-description rows="3"></textarea><output class="fw-description-count">0 / 400</output></details>';
		$duplicate = get_transient( 'filewarden_duplicate_' . get_current_user_id() );
		$existing  = is_array( $duplicate ) ? $this->service->repository->document( $duplicate['uuid'] ?? '' ) : null;
		if ( ! $existing || ! $this->service->permissions->can_read( $existing, wp_get_current_user() ) ) {
			$duplicate = null;
		}
		if ( is_array( $duplicate ) ) {
			delete_transient( 'filewarden_duplicate_' . get_current_user_id() );
			if ( isset( $duplicate['import_name'] ) ) {
				echo '<p>' . esc_html__( 'Copy filename:', 'filewarden' ) . ' <strong>' . esc_html( $duplicate['import_name'] ) . '</strong><input type="hidden" name="import_name" value="' . esc_attr( $duplicate['import_name'] ) . '"></p>';
			}
			echo '<div class="fw-warning"><strong>' . esc_html__( 'This document already exists', 'filewarden' ) . '</strong><p>' . esc_html( $duplicate['name'] ) . '</p><p>' . esc_html__( 'Select the same file again and submit to import an independent copy.', 'filewarden' ) . '</p><input type="hidden" name="duplicate_proof" value="' . esc_attr( $duplicate['proof'] ) . '"></div>';
		}
		echo '<p class="submit"><button class="button button-primary" type="submit" name="filewarden_save"><span class="fw-action-icon fw-icon-file-plus-2" aria-hidden="true"></span>' . esc_html__( 'Add to this folder', 'filewarden' ) . '</button></p>';
		echo '</form>';
	}

	/**
	 * Show the shortcode and its current-session preview.
	 */
	public function publish_page() {
		Publisher::page( $this->service );
	}

	/**
	 * Render settings in their own administration screen.
	 */
	public function settings_page() {
		SettingsConsole::page( $this->service, $this ); }

	/**
	 * Render the restricted audit screen.
	 */
	public function audit_page() {
		AuditConsole::page();
	}
}
