<?php
/**
 * Task-oriented document workspace with contextual actions.
 *
 * @package FileWarden
 */

namespace FileWarden;

/** Server-rendered navigation works independently of JavaScript. */
final class AdminWorkspace {
	/**
	 * Shared authorization and document operations.
	 *
	 * @var DocumentService
	 */
	private $service;
	/**
	 * Shared forms.
	 *
	 * @var AdminController
	 */
	private $ui;
	/**
	 * Selected folder.
	 *
	 * @var int
	 */
	private $folder = 0;
	/**
	 * Active task.
	 *
	 * @var string
	 */
	private $tab = 'documents';

	/** Authorized ancestors of the selected folder, for navigation cues only.
	 *
	 * @var array
	 */
	private $ancestors = array();

	/** Readable direct children collected while rendering the tree.
	 *
	 * @var array<int, string>
	 */
	private $folder_children = array();

	/**
	 * Initialize the workspace.
	 *
	 * @param DocumentService $service Shared services.
	 * @param AdminController $ui Shared forms.
	 */
	public function __construct( DocumentService $service, AdminController $ui ) {
		$this->service = $service;
		$this->ui      = $ui;
	}

	/**
	 * Read a scalar display parameter; never authorizes an operation.
	 *
	 * @param string $key Query field.
	 * @param string $fallback Default value.
	 * @return string Sanitized scalar.
	 */
	private function input( $key, $fallback = '' ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display; each object is authorized separately.
		return isset( $_GET[ $key ] ) && is_string( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : $fallback;
	}

	/**
	 * Build a local administration URL.
	 *
	 * @param array $args Overrides.
	 * @return string URL.
	 */
	private function url( array $args = array() ) {
		return add_query_arg(
			array_merge(
				array(
					'page'       => 'filewarden',
					'folder_id'  => $this->folder,
					'tab'        => $this->tab,
					'collection' => $this->input( 'collection' ) === 'unfiled' ? 'unfiled' : false,
				),
				$args
			),
			admin_url( 'admin.php' )
		);
	}

	/** Open a folder in its default documents view.
	 *
	 * @param int $folder Folder ID or zero for the library root.
	 * @return string Folder URL.
	 */
	private function folder_url( $folder ) {
		return $this->url(
			array(
				'folder_id'  => $folder,
				'tab'        => 'documents',
				'collection' => false,
			)
		);
	}

	/**
	 * Render the selected task and an optional action inspector.
	 *
	 * @throws \DomainException Caught locally for unavailable tasks.
	 */
	public function render() {
		ob_start();
		try {
			$this->folder_children = array();

			$this->folder = RestController::integer( $this->input( 'folder_id', '0' ) );
			$this->tab    = $this->input( 'tab', 'documents' );
			if ( 'trash' === $this->tab ) {
				$this->folder = 0; }
			$this->service->require_folder( $this->folder );
			if ( ! in_array( $this->tab, array( 'documents', 'add', 'folder', 'trash' ), true ) ) {
				$this->tab = 'documents';
			}
			if ( $this->input( 'media_id' ) ) {
				$this->tab = 'add';
			}
			$current = $this->folder ? $this->service->repository->folder( $this->folder ) : array(
				'name'      => 'unfiled' === $this->input( 'collection' ) || in_array( $this->tab, array( 'trash', 'add' ), true ) ? __( 'Documents to classify', 'filewarden' ) : __( 'Your folders', 'filewarden' ),
				'policy'    => array( 'type' => 'authenticated' ),
				'parent_id' => 0,
			);
			echo '<div class="wrap filewarden-admin fw-workspace" lang="' . esc_attr( Language::html() ) . '">';
			AdminBrand::heading( __( 'Document library', 'filewarden' ), 'library-big' );
			$this->notices();
			$tabs = array( 'documents' => __( 'Documents', 'filewarden' ) );
			if ( current_user_can( 'filewarden_upload_files' ) && current_user_can( 'filewarden_manage_permissions' ) ) {
				$tabs['add'] = __( 'Add documents', 'filewarden' );
			}
			if ( current_user_can( 'filewarden_manage_permissions' ) ) {
				$tabs['folder'] = __( 'Create folder', 'filewarden' );
			}
			if ( current_user_can( 'filewarden_delete_files' ) ) {
				$tabs['trash'] = __( 'Trash', 'filewarden' );
			}
			$tasks = $tabs;
			unset( $tabs['add'], $tabs['folder'] );
			echo '<nav class="fw-tabs" aria-label="' . esc_attr__( 'Document tasks', 'filewarden' ) . '">';
			$icons = array(
				'documents' => 'files',
				'add'       => 'file-plus-2',
				'folder'    => 'folder-plus',
				'trash'     => 'trash-2',
			);
			foreach ( $tabs as $tab => $label ) {
				echo '<a href="' . esc_url( $this->url( array( 'tab' => $tab ) ) ) . '"' . ( $tab === $this->tab || ( 'documents' === $tab && in_array( $this->tab, array( 'add', 'folder' ), true ) ) ? ' aria-current="page"' : '' ) . '><span class="fw-action-icon fw-icon-' . esc_attr( $icons[ $tab ] ) . '" aria-hidden="true"></span>' . esc_html( $label ) . '</a>';
			}
			echo '</nav>';
			if ( ! isset( $tasks[ $this->tab ] ) ) {
				throw new \DomainException( 'Access denied.' );
			}
			if ( 'trash' === $this->tab ) {
				TrashConsole::page( $this->service, $this->ui );
				echo '</div>';
				ob_end_flush();
				return; }
			$panel    = $this->input( 'panel' );
			$ancestor = $this->folder;
			for ( $depth = 0; $ancestor && $depth < 100 && ! isset( $this->ancestors[ $ancestor ] ); ++$depth ) {
				$this->ancestors[ $ancestor ] = true;
				$ancestor                     = (int) ( $this->service->repository->folder( $ancestor )['parent_id'] ?? 0 );
			}
			$overview       = ! $this->folder && 'unfiled' !== $this->input( 'collection' ) && in_array( $this->tab, array( 'documents', 'folder' ), true );
			$recovery_count = current_user_can( 'filewarden_manage_permissions' ) ? count( DocumentCollection::rows( $this->service, false ) ) : 0;
			/* translators: %s: authorized document count in the recovery collection. */
			$recovery_label = sprintf( _n( '%s document to classify', '%s documents to classify', $recovery_count, 'filewarden' ), number_format_i18n( $recovery_count ) );
			echo '<div class="fw-layout' . ( $panel ? ' has-panel' : '' ) . '"><aside class="fw-tree"><h2>' . esc_html__( 'Folders', 'filewarden' ) . '</h2><a class="fw-root fw-unfiled" href="' . esc_url(
				$this->url(
					array(
						'folder_id'  => 0,
						'collection' => 'unfiled',
						'tab'        => 'documents',
						'panel'      => false,
					)
				)
			) . '"><span class="dashicons dashicons-archive" aria-hidden="true"></span><span>' . esc_html__( 'Documents to classify', 'filewarden' ) . ( $recovery_count > 0 ? ' <span class="fw-recovery-count" aria-label="' . esc_attr( $recovery_label ) . '">' . esc_html( number_format_i18n( $recovery_count ) ) . '</span>' : '' ) . '</span><small class="fw-unfiled-badge">' . esc_html__( 'Not published', 'filewarden' ) . '</small></a>';
			$has_folders = $this->tree( 0, array() );
			if ( isset( $tasks['folder'] ) ) {
				echo '<a class="fw-tree-create" href="' . esc_url(
					$this->url(
						array(
							'tab'        => 'folder',
							'folder_id'  => 0,
							'collection' => false,
						)
					)
				) . '"><span class="fw-action-icon fw-icon-folder-plus" aria-hidden="true"></span>' . esc_html__( 'Create folder', 'filewarden' ) . '</a>';
			}
			echo '</aside><section class="fw-content">';
			$parent = null;
			if ( ! $overview ) {
				$parent = $this->breadcrumbs();
				echo '<div class="fw-folder-heading"><div class="fw-folder-title"><h2>' . esc_html( $current['name'] ) . '</h2>';
				if ( $this->folder ) {
					LibraryConsole::rename_button( 'folder', $this->folder, $current['name'] );
				}
				echo '</div><div class="filewarden-access"><span class="filewarden-policy">' . esc_html( $this->folder ? AccessSummary::effective( $current, $this->service->repository )['label'] : __( 'Not published', 'filewarden' ) ) . '</span>';
				if ( $this->folder && current_user_can( 'filewarden_manage_permissions' ) ) {
					echo '<a class="button" href="' . esc_url( $this->url( array( 'panel' => 'folder_rights' ) ) ) . '"><span class="fw-action-icon fw-icon-shield-check" aria-hidden="true"></span>' . esc_html__( 'Edit access rules', 'filewarden' ) . '</a>';
				}
				if ( $this->folder && $this->can_action( 'delete_folder' ) ) {
					echo '<a class="button" href="' . esc_url( $this->url( array( 'panel' => 'delete_folder' ) ) ) . '"><span class="fw-action-icon fw-icon-trash-2" aria-hidden="true"></span>' . esc_html__( 'Delete folder', 'filewarden' ) . '</a>'; }
				echo '</div></div>';
				$this->search_form();
				$this->creation_actions( $tasks );
			}
			if ( 'documents' === $this->tab || 'trash' === $this->tab ) {
				if ( ! $this->folder && 'unfiled' !== $this->input( 'collection' ) && 'documents' === $this->tab && 'all' !== $this->input( 'scope' ) ) {
					$this->search_form();
					echo '<div class="fw-folder-welcome"><span class="fw-welcome-icon" aria-hidden="true"></span><h2>' . esc_html( $has_folders ? __( 'Open a folder', 'filewarden' ) : __( 'Create your first folder', 'filewarden' ) ) . '</h2><p>' . esc_html__( 'Select a folder in the sidebar to view its documents or create a new folder.', 'filewarden' ) . '</p>';
					if ( isset( $tasks['folder'] ) ) {
						echo '<a class="button button-primary" href="' . esc_url( $this->url( array( 'tab' => 'folder' ) ) ) . '"><span class="fw-action-icon fw-icon-folder-plus" aria-hidden="true"></span>' . esc_html__( 'Create folder', 'filewarden' ) . '</a>'; }
					if ( isset( $tasks['add'] ) ) {
						echo '<a class="button fw-button-accent" href="' . esc_url(
							$this->url(
								array(
									'tab'        => 'add',
									'collection' => 'unfiled',
								)
							)
						) . '"><span class="fw-action-icon fw-icon-file-plus-2" aria-hidden="true"></span>' . esc_html__( 'Add documents to classify', 'filewarden' ) . '</a>';
					}
					echo '</div>';
				} else {
					if ( ! $this->folder && 'unfiled' !== $this->input( 'collection' ) && 'all' === $this->input( 'scope' ) ) {
						$this->search_form(); }
					$folder_view = $this->folder > 0 && 'all' !== $this->input( 'scope' );
					if ( $folder_view ) {
						echo '<div class="fw-folder-panel">';
						$this->folder_navigation( $parent );
						echo '<section class="fw-folder-documents" aria-labelledby="fw-folder-documents-title"><h3 id="fw-folder-documents-title">' . esc_html__( 'Documents', 'filewarden' ) . '</h3>';
					}
					$this->listing( $folder_view );
					if ( $folder_view ) {
						echo '</section></div>';
					}
					$this->listing_footer();
				}
			} elseif ( 'add' === $this->tab ) {
				echo '<section class="fw-task"><h2>' . esc_html__( 'Add documents', 'filewarden' ) . '</h2><p>' . esc_html__( 'Choose a source, then check the destination and access rules.', 'filewarden' ) . '</p>';
				try {
					$this->service->storage->root();
					$this->ui->document_form( $this->folder, true );
				} catch ( \Throwable $error ) {
					Notice::show( __( 'Storage blocked. Check FileWarden settings before uploading.', 'filewarden' ), 'error', __( 'Storage unavailable', 'filewarden' ) );
				}
				$this->cancel_task();
				echo '</section>';
			} else {
				echo '<section class="fw-task"><h2>' . esc_html( ! $this->folder && ! $has_folders ? __( 'Create your first folder', 'filewarden' ) : __( 'Create folder', 'filewarden' ) ) . '</h2>';
				$this->ui->form_start( 'folder' );
				echo '<p><label for="fw-name">' . esc_html__( 'Folder name', 'filewarden' ) . '</label><input id="fw-name" name="name" maxlength="255" required></p>';
				if ( $this->folder ) {
					$this->ui->policy_fields( 'folder', $this->folder );
				} else {
					echo '<input type="hidden" name="folder_id" value="0"><p class="fw-root-location">' . esc_html__( 'Location: library root', 'filewarden' ) . '</p>';
					$this->ui->policy_controls( 'folder', array( 'type' => '' ), false );
				}
				echo '<p class="description">' . esc_html( $this->folder ? __( 'The parent folder rules will be inherited according to FileWarden permissions.', 'filewarden' ) : __( 'Documents can inherit this folder’s access rules. Creating a folder does not publish its content.', 'filewarden' ) ) . '</p>';
				echo '<p class="submit"><button class="button button-primary" type="submit" name="submit"><span class="fw-action-icon fw-icon-folder-plus" aria-hidden="true"></span>' . esc_html__( 'Create folder', 'filewarden' ) . '</button></p>';
				echo '</form>';
				$this->cancel_task();
				echo '</section>';
			}
			echo '</section>';
			if ( $panel ) {
				$this->panel( $panel, $current );
			}
			echo '</div></div>';
			ob_end_flush();
		} catch ( \Throwable $error ) {
			ob_end_clean();
			echo '<div class="wrap fw-workspace"><h1>' . esc_html__( 'Documents', 'filewarden' ) . '</h1>';
			Notice::show( __( 'This folder or action is unavailable. Return to Documents and check your permissions.', 'filewarden' ), 'error' );
			echo '</div>';
		}
	}

	/** Render the unchanged search position above contextual creation actions. */
	private function search_form() {
		echo '<form class="fw-search fw-library-search" method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '"><input type="hidden" name="page" value="filewarden"><input type="hidden" name="collection" value="' . esc_attr( $this->folder ? '' : 'unfiled' ) . '"><input type="hidden" name="folder_id" value="' . esc_attr( $this->folder ) . '"><label class="screen-reader-text" for="fw-search">' . esc_html__( 'Search documents', 'filewarden' ) . '</label><div class="fw-search-main"><div class="fw-search-combined"><input id="fw-search" type="search" name="search" value="' . esc_attr( $this->input( 'search' ) ) . '" placeholder="' . esc_attr__( 'Search this folder', 'filewarden' ) . '">';
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only display filters.
		LibraryConsole::filters(
			LibraryQuery::filters( $_GET ),
			// phpcs:enable WordPress.Security.NonceVerification.Recommended
			true,
			array(
				'page'       => 'filewarden',
				'collection' => $this->folder ? '' : 'unfiled',
				'folder_id'  => $this->folder,
			)
		);
		echo '</form>';
	}

	/** Contextual creation entry points retain existing independent capabilities.
	 *
	 * @param array $tasks Authorized task names.
	 */
	private function creation_actions( array $tasks ) {
		echo '<div class="fw-creation-actions">';
		if ( isset( $tasks['add'] ) ) {
			echo '<a class="button button-primary" href="' . esc_url(
				$this->url(
					array(
						'tab'   => 'add',
						'panel' => false,
					)
				)
			) . '"><span class="fw-action-icon fw-icon-file-plus-2" aria-hidden="true"></span>' . esc_html__( 'Add documents', 'filewarden' ) . '</a>';
		}
		if ( $this->folder && isset( $tasks['folder'] ) ) {
			echo '<a class="button" href="' . esc_url(
				$this->url(
					array(
						'tab'   => 'folder',
						'panel' => false,
					)
				)
			) . '"><span class="fw-action-icon fw-icon-folder-plus" aria-hidden="true"></span>' . esc_html__( 'Create subfolder', 'filewarden' ) . '</a>';
		}
		echo '</div>';
	}

	/** Restore the selected folder or welcome after cancelling a creation form. */
	private function cancel_task() {
		echo '<a class="fw-task-cancel" href="' . esc_url(
			$this->url(
				array(
					'tab'      => 'documents',
					'media_id' => false,
				)
			)
		) . '">' . esc_html__( 'Cancel', 'filewarden' ) . '</a>';
	}

	/** Resolve only authorized ancestors; never expose an unreadable parent.
	 *
	 * @return array|null Immediate authorized parent, virtual root, or null on incomplete ancestry.
	 */
	private function breadcrumbs() {
		$path  = array();
		$next  = $this->folder;
		$seen  = array();
		$depth = 0;
		while ( $next && $depth++ < 100 && ! isset( $seen[ $next ] ) ) {
			$seen[ $next ] = true;
			$row           = $this->service->repository->folder( $next );
			if ( ! $row || ! $this->service->permissions->can_read( $row, wp_get_current_user() ) ) {
				return null;
			}
			$path[] = $row;
			$next   = (int) $row['parent_id'];
		}
		if ( $next || count( $path ) < 1 ) {
			return null;
		}
		echo '<nav class="fw-breadcrumbs" aria-label="' . esc_attr__( 'Folder path', 'filewarden' ) . '"><span class="fw-action-icon fw-icon-folder-open" aria-hidden="true"></span><ol>';
		foreach ( array_reverse( $path ) as $row ) {
			echo '<li>';
			if ( (int) $row['id'] === $this->folder ) {
				echo '<span aria-current="page">' . esc_html( $row['name'] ) . '</span>';
			} else {
				echo '<a href="' . esc_url( $this->folder_url( (int) $row['id'] ) ) . '">' . esc_html( $row['name'] ) . '</a>';
			}
			echo '</li>';
		}
		echo '</ol></nav>';
		return $path[1] ?? array( 'id' => 0 );
	}

	/** Render the one-level navigation using the same readable folders as the tree.
	 *
	 * @param array|null $parent_folder Authorized parent or the virtual library root.
	 */
	private function folder_navigation( ?array $parent_folder ) {
		if ( null !== $parent_folder ) {
			/* translators: %s: name of the parent folder. */
			$label = $parent_folder['id'] ? sprintf( __( 'Go up to %s', 'filewarden' ), $parent_folder['name'] ) : __( 'Go up to the library', 'filewarden' );
			echo '<div class="fw-folder-return"><a class="button fw-button-accent" href="' . esc_url( $this->folder_url( (int) $parent_folder['id'] ) ) . '"><span class="fw-action-icon fw-icon-folder-up" aria-hidden="true"></span>' . esc_html( $label ) . '</a></div>';
		}
		if ( ! $this->folder_children ) {
			return;
		}
		echo '<section class="fw-subfolders" aria-labelledby="fw-subfolders-title"><h3 id="fw-subfolders-title">' . esc_html__( 'Subfolders', 'filewarden' ) . '</h3><ul>';
		foreach ( $this->folder_children as $id => $name ) {
			echo '<li><a class="fw-subfolder-card" href="' . esc_url( $this->folder_url( $id ) ) . '"><span class="fw-action-icon fw-icon-folder-open" aria-hidden="true"></span><span class="fw-subfolder-name">' . esc_html( $name ) . '</span><span class="fw-subfolder-chevron" aria-hidden="true"></span></a></li>';
		}
		echo '</ul></section>';
	}

	/** Render safe post-operation feedback. */
	private function notices() {
		$result = $this->input( 'result' );
		if ( ! $result ) {
			return;
		}
		$messages = array(
			'transaction_metadata' => __( 'FileWarden table metadata is unavailable. Review Storage and security. No folder was deleted.', 'filewarden' ),
			'transaction_missing'  => __( 'A FileWarden database table is missing. Review Storage and security. No folder was deleted.', 'filewarden' ),
			'database_pending'     => __( 'Database repair is pending. FileWarden writes remain paused. Review Storage and security to resume verification.', 'filewarden' ),
			'unsafe_file'          => __( 'File refused: unsafe content or archive limits exceeded. Scripts, macros, encrypted and nested archives are not accepted.', 'filewarden' ),
			'inspection'           => __( 'Secure file inspection is unavailable. Ask your host to check PHP ZIP, XML support and the private temporary directory.', 'filewarden' ),
			'subfolders'           => __( 'Remove the subfolders first. The folder and its documents were preserved.', 'filewarden' ),
			'transaction'          => __( 'This operation requires transactional database tables (InnoDB), including WordPress options when settings are changed. Run Diagnostics and review Storage and security after backing up the site.', 'filewarden' ),
			'recovery'             => __( 'Folder recovery could not be completed. The transaction was rolled back; check the database and retry.', 'filewarden' ),
			'policy_saved'         => __( 'Access rules saved. The most restrictive rules apply immediately.', 'filewarden' ),
			'success'              => __( 'Operation completed.', 'filewarden' ),
			'duplicate'            => __( 'A file with this name exists. Rename it or cancel. Versions arrive in a later milestone.', 'filewarden' ),
			'failed'               => __( 'Operation refused or unavailable. Check permissions, inputs and storage configuration.', 'filewarden' ),
			'storage'              => __( 'The file could not be written or read back from protected storage. No document was added.', 'filewarden' ),
			'database'             => __( 'FileWarden could not confirm that the document was recorded in the selected folder. Check the list before retrying.', 'filewarden' ),
			'audit'                => __( 'The import could not be confirmed because audit logging failed. Reload the folder before retrying.', 'filewarden' ),
			'busy'                 => __( 'Another operation is using this folder. Try again in a moment.', 'filewarden' ),
			'denied'               => __( 'You do not have permission to perform this operation.', 'filewarden' ),
			'size'                 => __( 'The file is empty or exceeds the allowed upload size. Check FileWarden settings and your PHP upload limit.', 'filewarden' ),
			'format'               => __( 'Choose a valid PDF, JPEG, PNG, TXT, CSV, ZIP or supported macro-free Office document.', 'filewarden' ),
			'missing_file'         => __( 'No complete upload was received. Select the file again and check the server upload limit.', 'filewarden' ),
			'media'                => __( 'Choose a local Media Library file that you are allowed to edit.', 'filewarden' ),
			'invalid'              => __( 'Check the folder, access policy and form fields.', 'filewarden' ),
		);

		$success = in_array( $result, array( 'success', 'policy_saved' ), true );
		if ( $success && ! Notice::verified( $result ) ) {
			return; }
		$message = $success ? __( 'Operation completed.', 'filewarden' ) : __( 'Operation refused. Check your permissions, the destination, filename and storage settings.', 'filewarden' );
		$message = $messages[ $result ] ?? $message;
		if ( 'policy_saved' === $result ) {
			$message = __( 'Access rules saved. The most restrictive rules apply immediately.', 'filewarden' );
		} elseif ( 'duplicate' === $result ) {
			$message = __( 'A file with this name already exists. Choose another name or destination.', 'filewarden' );
		} elseif ( 'review' === $result ) {
			$message = __( 'The source or destination rules changed. Review the destination again before confirming.', 'filewarden' );
		}
		$title = $success ? $this->success_title() : __( 'Operation unavailable', 'filewarden' );
		if ( 'delete_folder' === $this->input( 'fw_operation' ) ) {
			if ( $success ) {
				$message = __( 'The folder was deleted. Its documents remain in Documents to classify with their existing access restrictions.', 'filewarden' );
			} else {
				$title = __( 'Folder not deleted', 'filewarden' );
			}
		}
		$uuid = $this->input( 'created' );
		if ( $success && wp_is_uuid( $uuid, 4 ) ) {
			try {
				$row    = $this->service->get( $uuid );
				$labels = $this->service->folder_choices();
				/* translators: 1: document name, 2: destination path. */
				$message = sprintf( __( 'File %1$s saved and verified in %2$s.', 'filewarden' ), $row['name'], $labels[ (int) $row['folder_id'] ] ?? '' );
			} catch ( \Throwable $error ) {
				// Keep generic confirmed feedback without revealing a record whose authorization changed.
				$message = __( 'Operation completed.', 'filewarden' );
			}
		}
		Notice::show( $message, $success ? 'success' : ( in_array( $result, array( 'subfolders', 'duplicate', 'review', 'busy' ), true ) ? 'warning' : 'error' ), $title );
	}

	/** Short operation-specific headings for confirmed results.
	 *
	 * @return string Localized heading.
	 */
	private function success_title() {
		return match ( $this->input( 'fw_operation' ) ) {
			'folder' => __( 'Folder created', 'filewarden' ),
			'upload', 'import' => __( 'Document added', 'filewarden' ),
			'folder_policy', 'document_policy' => __( 'Access rules saved', 'filewarden' ),
			'move' => __( 'Document moved', 'filewarden' ),
			'copy' => __( 'Document copied', 'filewarden' ),
			'trash' => __( 'Document moved to trash', 'filewarden' ),
			'restore' => __( 'Document restored', 'filewarden' ),
			'delete_folder' => __( 'Folder deleted', 'filewarden' ),
			'purge_trash' => __( 'Trash deletion completed', 'filewarden' ),
			default => __( 'Operation completed', 'filewarden' ),
		};
	}

	/**
	 * Render authorized collapsible folders only.
	 *
	 * @param int   $parent_id Parent ID.
	 * @param array $seen Ancestry guard.
	 * @return bool Whether a readable child was displayed.
	 */
	private function tree( $parent_id, array $seen ) {
		if ( count( $seen ) >= 100 || isset( $seen[ $parent_id ] ) ) {
			return false;
		}
		$seen[ $parent_id ] = true;
		$has_folders        = false;
		echo '<ul>';
		for ( $offset = 0; ; $offset += 100 ) {
			$rows = $this->service->repository->folders( $parent_id, $offset );
			foreach ( $rows as $row ) {
				if ( ! $this->service->permissions->can_read( $row, wp_get_current_user() ) ) {
					continue;
				}
				$has_folders = true;
				$id          = (int) $row['id'];
				if ( $parent_id && $this->folder === $parent_id ) {
					$this->folder_children[ $id ] = $row['name'];
				}
				/* translators: %s: authorized folder name. */
				$toggle_label = sprintf( __( 'Toggle subfolders: %s', 'filewarden' ), $row['name'] );
				echo '<li class="fw-tree-node' . ( isset( $this->ancestors[ $id ] ) ? ' fw-tree-ancestor' : '' ) . '"><a class="fw-tree-folder" href="' . esc_url( $this->folder_url( $id ) ) . '"' . ( $this->folder === $id ? ' aria-current="location"' : '' ) . '><span class="fw-folder-icon" aria-hidden="true"></span><span>' . esc_html( $row['name'] ) . '</span></a><details open><summary aria-label="' . esc_attr( $toggle_label ) . '"></summary>';
				$this->tree( $id, $seen );
				echo '</details></li>';
			}
			if ( count( $rows ) < 100 ) {
				break;
			}
		}
		echo '</ul>';
		return $has_folders;
	}

	/** Render authorized file rows and contextual actions.
	 *
	 * @param bool $folder_view Whether the list is inside the current folder's panel.
	 */
	private function listing( $folder_view ) {
		$trash  = 'trash' === $this->tab;
		$offset = RestController::integer( $this->input( 'offset', '0' ) );
		$search = substr( $this->input( 'search' ), 0, 200 );
		if ( $trash ) {
			$this->service->require_capability( 'filewarden_delete_files' );
			$rows = $this->service->repository->documents( $this->folder, $offset, true );
			/* translators: %d: trash retention days. */
			echo '<p class="fw-warning">' . esc_html( sprintf( __( 'Trash for this folder. Restore files before %d days; expired files are permanently removed by scheduled cleanup.', 'filewarden' ), (int) get_option( 'filewarden_trash_days', 30 ) ) ) . '</p>';
		} else {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Authorized read-only filters.
			$filters = LibraryQuery::filters( $_GET );
			$all     = LibraryQuery::rows( $this->service, 'all' === $filters['scope'] ? null : $this->folder, $filters );
			$rows    = array_slice( $all, $offset, 13 );
			if ( $folder_view && ! $all && ! $offset && LibraryQuery::filters( array() ) === $filters ) {
				echo '<p class="fw-folder-empty">' . esc_html__( 'No documents at this level.', 'filewarden' ) . '</p>';
				return;
			}
			echo '<p class="fw-library-count">' . esc_html( number_format_i18n( count( $all ) ) ) . ' ' . esc_html__( 'authorized documents match this view', 'filewarden' ) . '</p>';
			LibraryConsole::selection( $this->service, false, 'all' === $filters['scope'] ? null : $this->folder );
		}
		$sort_context = array(
			'page'       => 'filewarden',
			'folder_id'  => $this->folder,
			'collection' => $this->input( 'collection' ),
			'tab'        => 'documents',
		);
		echo '<div class="fw-table-wrap"><table class="widefat filewarden-documents"><thead><tr><th scope="col"><div class="fw-document-header">';
		LibraryConsole::select_header();
		LibraryConsole::sort_header( __( 'Document', 'filewarden' ), 'name', $sort_context );
		echo '</div></th><th scope="col">';
		LibraryConsole::sort_header( __( 'Size', 'filewarden' ), 'size', $sort_context );
		echo '</th><th scope="col">';
		LibraryConsole::sort_header( __( 'Added on', 'filewarden' ), 'date', $sort_context );
		echo '</th><th scope="col">' . esc_html__( 'File rule', 'filewarden' ) . '</th><th scope="col">' . esc_html__( 'Effective access', 'filewarden' ) . '</th><th scope="col">' . esc_html__( 'Actions', 'filewarden' ) . '</th></tr></thead><tbody>';
		$count = 0;
		$limit = $trash ? 100 : 12;
		foreach ( array_slice( $rows, 0, $limit ) as $row ) {
			$check = $row;
			unset( $check['trashed_at'] );
			if ( ! $this->service->permissions->can_read( $check, wp_get_current_user() ) ) {
				continue;
			}
			++$count;
			$effective = AccessSummary::effective( $row, $this->service->repository );
			$url       = $this->service->metadata( $row )['detail_url'];
			$icon      = plugins_url( 'assets/icons/' . Publication::icon( $row['name'] ) . '.svg', FILEWARDEN_PATH . 'filewarden.php' );
			echo '<tr><th scope="row"><div class="fw-document-name"><input type="checkbox" data-document-selection value="' . esc_attr( $row['uuid'] ) . '" aria-label="' . esc_attr( $row['name'] ) . '"><img src="' . esc_url( $icon ) . '" width="38" height="44" alt="">';
			if ( $trash ) {
				echo esc_html( $row['name'] );
			} else {
				echo '<a class="fw-document-details" href="' . esc_url(
					$this->url(
						array(
							'panel'    => 'details',
							'document' => $row['uuid'],
						)
					)
				) . '">' . esc_html( $row['name'] ) . '</a>';
				if ( ! empty( $row['description_match'] ) ) {
					echo '<small class="fw-description-match">' . esc_html__( 'Description match:', 'filewarden' ) . ' ' . esc_html( wp_trim_words( $row['description'] ?? '', 18 ) ) . '</small>';
				}
			}
			if ( ! $trash && 'all' === $filters['scope'] ) {
				echo '<small class="fw-document-location">' . esc_html( $row['location'] ) . '</small>';
			}
			echo '<details class="fw-mobile-access"><summary>' . esc_html__( 'Access details', 'filewarden' ) . '</summary><p>' . esc_html( AccessSummary::label( $row['policy'] ) ) . '</p><p>' . esc_html( $effective['label'] ) . '</p>' . ( $effective['conflict'] ? '<p>' . esc_html__( 'Not public: restricted by its folder.', 'filewarden' ) . '</p>' : '' ) . '</details>';
			echo '</div></th><td>' . esc_html( size_format( $row['size'] ) ) . '</td><td class="fw-arrival-date">' . ( empty( $row['folder_added_at'] ) ? '<span aria-label="' . esc_attr__( 'Arrival date unavailable for older documents', 'filewarden' ) . '">—</span>' : '<time datetime="' . esc_attr( str_replace( ' ', 'T', $row['folder_added_at'] ) . 'Z' ) . '">' . esc_html( get_date_from_gmt( $row['folder_added_at'], 'd/m/Y' ) ) . '<small>' . esc_html( get_date_from_gmt( $row['folder_added_at'], 'H:i' ) ) . '</small></time>' ) . '</td><td class="filewarden-rules">' . esc_html( AccessSummary::label( $row['policy'] ) ) . '</td><td><div class="fw-access-status"><span class="filewarden-policy">' . esc_html( $trash ? __( 'Unavailable in trash', 'filewarden' ) : $effective['label'] ) . '</span>';
			if ( ! empty( $row['retained_rules'] ) ) {
				echo '<details class="fw-rule-info"><summary aria-label="' . esc_attr__( 'Previous access rules retained', 'filewarden' ) . '"><span class="fw-action-icon fw-icon-info" aria-hidden="true"></span></summary><div class="fw-rule-popup" role="note"><strong>' . esc_html__( 'Previous access rules retained', 'filewarden' ) . '</strong><p>' . esc_html__( 'This file keeps the access rules of its previous location, even after reclassification.', 'filewarden' ) . '</p></div></details>';
			}
			echo '</div>';
			if ( $effective['conflict'] ) {
				echo '<p class="fw-public-warning">' . esc_html__( 'Not public: restricted by its folder.', 'filewarden' ) . '</p>';
			}
			echo '</td><td><div class="fw-row-actions">';
			if ( ! $trash ) {
				echo '<a class="button" data-filewarden-preview target="_blank" rel="noopener noreferrer" href="' . esc_url( $url ) . '" aria-label="' . esc_attr__( 'Preview', 'filewarden' ) . '"><span class="fw-action-icon fw-icon-eye" aria-hidden="true"></span><span class="fw-action-tooltip" aria-hidden="true">' . esc_html__( 'Preview', 'filewarden' ) . '</span></a><a class="button" href="' . esc_url( add_query_arg( 'download', '1', $url ) ) . '" aria-label="' . esc_attr__( 'Download', 'filewarden' ) . '"><span class="fw-action-icon fw-icon-download" aria-hidden="true"></span><span class="fw-action-tooltip" aria-hidden="true">' . esc_html__( 'Download', 'filewarden' ) . '</span></a>';
			}
			if ( ! $trash ) {
				LibraryConsole::rename_button( 'document', $row['uuid'], $row['name'] );
			}
			if ( ! $trash && ! empty( $row['folder_id'] ) && Send::library_allowed() ) {
				Send::shortcut( $row['uuid'] );
			}
			$actions = $trash ? array( 'restore' => __( 'Restore', 'filewarden' ) ) : array(
				'details' => __( 'Information', 'filewarden' ),
				'rights'  => __( 'Edit access rules', 'filewarden' ),
				'move'    => __( 'Move', 'filewarden' ),
				'copy'    => __( 'Copy', 'filewarden' ),
				'trash'   => __( 'Move to trash', 'filewarden' ),
			);
			echo '<details class="fw-context"><summary aria-label="' . esc_attr__( 'More actions', 'filewarden' ) . '">⋯</summary><div class="fw-context-menu">';
			if ( ! $trash ) {
				echo '<div class="fw-mobile-file-actions"><a data-filewarden-preview href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Preview', 'filewarden' ) . '</a><a href="' . esc_url( add_query_arg( 'download', '1', $url ) ) . '">' . esc_html__( 'Download', 'filewarden' ) . '</a>';
				if ( ! empty( $row['folder_id'] ) && Send::library_allowed() ) {
					echo '<a href="' . esc_url( add_query_arg( 'document', $row['uuid'], admin_url( 'admin.php?page=filewarden-send' ) ) ) . '">' . esc_html__( 'New Send', 'filewarden' ) . '</a>';
				}
				echo '</div>';
			}
			foreach ( $actions as $action => $label ) {
				if ( ! $this->can_action( $action ) ) {
					continue;
				}
				echo '<a href="' . esc_url(
					$this->url(
						array(
							'panel'    => $action,
							'document' => $row['uuid'],
						)
					)
				) . '">' . esc_html( $label ) . '</a>';
			}
			echo '</div></details></div></td></tr>';
		}
		if ( ! $count ) {
			echo '<tr><td colspan="6" class="fw-empty">' . esc_html__( 'No documents match this view.', 'filewarden' ) . '</td></tr>';
		}
		echo '</tbody></table></div><nav class="fw-pagination">';
		foreach ( array(
			-1 => __( 'Previous', 'filewarden' ),
			1  => __( 'Next', 'filewarden' ),
		) as $direction => $label ) {
			if ( ( -1 === $direction && $offset > 0 ) || ( 1 === $direction && count( $rows ) >= ( $trash ? 100 : 13 ) ) ) {
				echo '<a class="button" href="' . esc_url(
					$this->url(
						array(
							'offset'   => max( 0, $offset + $direction * $limit ),
							'search'   => $search,
							'scope'    => $filters['scope'] ?? 'folder',
							'sort'     => $filters['sort'] ?? 'date_desc',
							'type'     => $filters['type'] ?? '',
							'after'    => $filters['after'] ?? '',
							'before'   => $filters['before'] ?? '',
							'min_size' => $filters['min_size'] ?? '',
							'max_size' => $filters['max_size'] ?? '',
						)
					)
				) . '">' . esc_html( $label ) . '</a>';
			}
		}
		echo '</nav>';
	}

	/** Keep the permission explanation and publication action outside the folder panel. */
	private function listing_footer() {
		echo '<p class="fw-explanation">' . esc_html__( 'A file can restrict access, never broaden the access allowed by its folder. Global-read administrators remain an explicit exception.', 'filewarden' ) . '</p>';
		if ( 'trash' !== $this->tab && $this->folder ) {
			echo '<a class="button button-primary" href="' . esc_url(
				add_query_arg(
					array(
						'page'      => 'filewarden-publication',
						'folder_id' => $this->folder,
					),
					admin_url( 'admin.php' )
				)
			) . '">' . esc_html__( 'Publish this folder', 'filewarden' ) . '</a>';
		}
	}

	/**
	 * Match menu visibility to the separate mutation capabilities.
	 *
	 * @param string $action Action name.
	 * @return bool Allowed capability set.
	 */
	private function can_action( $action ) {
		return match ( $action ) {
			'details' => current_user_can( 'filewarden_manage_settings' ),
			'rights', 'folder_rights' => current_user_can( 'filewarden_manage_permissions' ),
			'move' => current_user_can( 'filewarden_edit_files' ) && current_user_can( 'filewarden_manage_permissions' ),
			'copy' => current_user_can( 'filewarden_upload_files' ) && current_user_can( 'filewarden_manage_permissions' ),
			'delete_folder' => current_user_can( 'filewarden_delete_files' ) && current_user_can( 'filewarden_manage_permissions' ),
			'trash', 'restore' => current_user_can( 'filewarden_delete_files' ),
			default => false,
		};
	}

	/**
	 * Render the requested action without exposing unrelated private records.
	 *
	 * @param string $action Action name.
	 * @param array  $current Current folder.
	 * @throws \DomainException Caught locally for unavailable actions.
	 */
	private function panel( $action, array $current ) {
		echo '<aside class="fw-inspector" aria-label="' . esc_attr__( 'Document action', 'filewarden' ) . '"><a class="fw-close button fw-modal-close" href="' . esc_url( $this->url() ) . '" aria-label="' . esc_attr__( 'Close panel', 'filewarden' ) . '">×</a>';
		try {
			if ( ! $this->can_action( $action ) ) {
				throw new \DomainException( 'Access denied.' );
			}
			$lifecycle = new Lifecycle( $this->service );
			$is_folder = in_array( $action, array( 'folder_rights', 'delete_folder' ), true );
			if ( $is_folder && ! $this->folder ) {
				throw new \DomainException( 'Root has no editable rule.' );
			}
			$row = $is_folder ? $current : $lifecycle->record( $this->input( 'document' ), 'restore' === $action );
			echo '<h2 tabindex="-1" class="fw-inspector-title"><img width="32" height="38" alt="" src="' . esc_url( plugins_url( 'assets/icons/' . ( $is_folder ? 'folder' : Publication::icon( $row['name'] ) ) . '.svg', FILEWARDEN_PATH . 'filewarden.php' ) ) . '">' . esc_html( $row['name'] ) . '</h2>';
			$effective = AccessSummary::effective( $row, $this->service->repository );
			if ( 'details' !== $action ) {
				echo '<p class="fw-eyebrow">' . esc_html__( 'Effective access', 'filewarden' ) . '</p><p class="filewarden-policy">' . esc_html( ( 'restore' === $action ? __( 'Unavailable in trash', 'filewarden' ) : $effective['label'] ) ) . '</p>';
			}
			if ( 'details' === $action ) {
				DocumentSheet::render(
					$this->service,
					$this->ui,
					$row,
					$this->url(
						array(
							'panel'    => 'rights',
							'document' => $row['uuid'],
						)
					)
				);
			} elseif ( 'delete_folder' === $action ) {
				if ( $this->service->repository->folders( $this->folder ) ) {
					echo '<p class="fw-warning">' . esc_html__( 'Remove subfolders first. No files have been changed.', 'filewarden' ) . '</p>'; } else {
					$this->ui->form_start( 'delete_folder' );
					$this->hidden( 'folder_id', $this->folder );
					echo '<p class="fw-warning">' . esc_html__( 'Delete this folder? Its files will be recovered in Documents to classify, unpublished and without automatic deletion. Existing file restrictions will be retained.', 'filewarden' ) . '</p>';
					echo '<button class="button button-primary fw-button-danger" type="submit" name="confirm_action"><span class="fw-action-icon fw-icon-trash-2" aria-hidden="true"></span>' . esc_html__( 'Confirm folder deletion', 'filewarden' ) . '</button>';
					echo '</form>';
					}
			} elseif ( 'rights' === $action || $is_folder ) {
				if ( ! $is_folder ) {
					DocumentSheet::access( $this->service, $row );
					if ( ! empty( $row['retained_rules'] ) ) {
						echo '<p class="fw-warning">' . esc_html__( 'The new rules will replace previous restrictions, while respecting the current folder rules.', 'filewarden' ) . '</p>';
					}
				}
				$parent                   = $row;
				$parent['policy']         = array( 'type' => 'inherit' );
				$parent['retained_rules'] = array();
				$parent_rules             = AccessSummary::effective( $parent, $this->service->repository );
				$restricted               = __( 'Public', 'filewarden' ) !== $parent_rules['label'];
				echo '<p>' . esc_html__( 'Folder restrictions:', 'filewarden' ) . ' <strong>' . esc_html( $parent_rules['label'] ) . '</strong></p><div data-public-restricted="' . ( $restricted ? 'true' : 'false' ) . '">';
				$this->ui->form_start( $is_folder ? 'folder_policy' : 'document_policy' );
				$this->hidden( 'folder_id', $is_folder ? $this->folder : $row['folder_id'] );
				if ( ! $is_folder ) {
					$this->hidden( 'document', $row['uuid'] );
				}
				$this->ui->policy_controls( 'inspector', $row['policy'], ! $is_folder || (int) $row['parent_id'] > 0 );
				if ( $is_folder ) {
					echo '<p class="description">' . esc_html__( 'Changing this folder immediately changes access to its documents. File-specific restrictions are preserved.', 'filewarden' ) . '</p>';
				}
				echo '<p class="fw-warning fw-public-warning"' . ( $effective['conflict'] ? '' : ' hidden' ) . '>' . esc_html( $is_folder ? __( 'This folder cannot be made public while an ancestor is restricted. All ancestor restrictions remain in force.', 'filewarden' ) : __( 'This file cannot be made public here. Its folder is restricted. Selecting Public does not remove the folder restrictions: unauthorized visitors will still not see or download this file.', 'filewarden' ) ) . '</p>';
				echo '<button class="button button-primary" type="submit" name="save_policy"><span class="fw-action-icon fw-icon-shield-check" aria-hidden="true"></span>' . esc_html__( 'Save access rules', 'filewarden' ) . '</button>';
				echo '</form></div>';
			} elseif ( 'move' === $action || 'copy' === $action ) {
				$this->transfer_panel( $action, $row, $lifecycle );
			} else {
				$this->ui->form_start( $action );
				$this->hidden( 'document', $row['uuid'] );
				$this->hidden( 'folder_id', $row['folder_id'] );
				echo '<p>' . esc_html( 'restore' === $action ? __( 'Restore this file in its original folder with its existing rules.', 'filewarden' ) : __( 'The file will disappear from listings and its preview/download links will stop working. You can restore it from Trash before retention expires.', 'filewarden' ) ) . '</p>';
				submit_button( 'restore' === $action ? __( 'Restore', 'filewarden' ) : __( 'Move to trash', 'filewarden' ), 'restore' === $action ? 'primary' : 'primary fw-button-danger', 'confirm_action', false );
				echo '</form>';
			}
		} catch ( \Throwable $error ) {
			echo '<p class="fw-warning">' . esc_html__( 'This action is unavailable. Check permissions and select an available document or destination.', 'filewarden' ) . '</p>';
		}
		echo '<a class="fw-cancel" href="' . esc_url( $this->url() ) . '">' . esc_html__( 'Cancel', 'filewarden' ) . '</a></aside>';
	}

	/**
	 * Two-stage transfer: inspect destination, then submit a bound confirmation.
	 *
	 * @param string    $action Move or copy.
	 * @param array     $row Source.
	 * @param Lifecycle $lifecycle Transfer operations.
	 */
	private function transfer_panel( $action, array $row, Lifecycle $lifecycle ) {
		$destination = RestController::integer( $this->input( 'folder_id', '0' ) );
		if ( '' !== $this->input( 'destination_id' ) ) {
			$destination = RestController::integer( $this->input( 'destination_id' ) );
		}
		echo '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '">';
		foreach ( array(
			'page'      => 'filewarden',
			'tab'       => 'documents',
			'folder_id' => $this->folder,
			'panel'     => $action,
			'document'  => $row['uuid'],
		) as $key => $value ) {
			$this->hidden( $key, $value );
		}
		$choices = $this->service->folder_choices();
		foreach ( $choices as $id => $label ) {
			if ( ( 'move' === $action && (int) $row['folder_id'] === $id ) || ( ! $id && ( 'move' !== $action || ! current_user_can( 'filewarden_manage_settings' ) ) ) ) {
				unset( $choices[ $id ] );
			}
		}
		if ( ! isset( $choices[ $destination ] ) && $choices ) {
			$destination = array_key_first( $choices );
		}
		echo '<p class="fw-destination-field"><label for="fw-destination">' . esc_html__( 'Destination folder', 'filewarden' ) . '</label><select id="fw-destination" name="destination_id">';
		foreach ( $choices as $id => $label ) {
			if ( ! $id && ( 'move' !== $action || ! current_user_can( 'filewarden_manage_settings' ) ) ) {
				continue; }
			if ( ! $id ) {
				$label = __( 'Documents to classify — Not published', 'filewarden' ); }
			echo '<option value="' . esc_attr( $id ) . '"' . selected( $destination, $id, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></p>';
		if ( ! $choices ) {
			echo '<p class="fw-empty-destination">' . esc_html__( 'No other destination folder is available. Create a folder or check your permissions.', 'filewarden' ) . '</p>';
		}
		echo '<div class="fw-transfer-actions"><button class="button button-primary"' . ( $choices ? '' : ' disabled' ) . '><span class="fw-action-icon fw-icon-folder-check" aria-hidden="true"></span>' . esc_html__( 'Review destination', 'filewarden' ) . '</button>';
		if ( 'move' === $action && (int) $row['folder_id'] > 0 && isset( $choices[0] ) ) {
			echo '<button class="button fw-classify-later" name="destination_id" value="0" data-classify-later><span class="dashicons dashicons-archive" aria-hidden="true"></span>' . esc_html__( 'Classify later', 'filewarden' ) . '</button>';
		}
		echo '</div></form>';
		if ( '' === $this->input( 'destination_id' ) || ! $choices || ( 'move' === $action && RestController::integer( $this->input( 'destination_id' ) ) === (int) $row['folder_id'] ) ) {
			return;
		}
		$plan = $lifecycle->plan( $row['uuid'], $destination );
		if ( 0 === $destination ) {
			echo '<h3>' . esc_html__( 'Remove this document from publication?', 'filewarden' ) . '</h3><p class="fw-warning">' . esc_html__( 'The document will no longer be accessible from FileWarden publications. It will remain available in Documents to classify for authorized users.', 'filewarden' ) . '</p>'; }
		$effective = AccessSummary::effective( $plan['record'], $this->service->repository );
		echo '<div class="fw-destination-review"><h3>' . esc_html__( 'Access at destination', 'filewarden' ) . '</h3><p class="filewarden-policy">' . esc_html( $effective['label'] ) . '</p><p>' . esc_html__( 'The file rule is preserved; inherited rules change with the destination. Moving or copying into a public folder can broaden access. Check this result before confirming.', 'filewarden' ) . '</p></div>';
		$this->ui->form_start( $action );
		foreach ( array(
			'document'       => $row['uuid'],
			'folder_id'      => $this->folder,
			'destination_id' => $destination,
			'proof'          => $plan['proof'],
		) as $key => $value ) {
			$this->hidden( $key, $value );
		}
		echo '<p><label for="fw-transfer-name">' . esc_html__( 'Filename', 'filewarden' ) . '</label><input id="fw-transfer-name" name="name" value="' . esc_attr( $row['name'] ) . '" maxlength="255" required></p>';
		submit_button( 'move' === $action ? ( 0 === $destination ? __( 'Confirm classification', 'filewarden' ) : __( 'Confirm move', 'filewarden' ) ) : __( 'Confirm copy', 'filewarden' ), 'primary', 'confirm_action', false );
		echo '</form>';
	}

	/**
	 * Escape hidden form fields consistently.
	 *
	 * @param string $name Field name.
	 * @param mixed  $value Field value.
	 */
	private function hidden( $name, $value ) {
		echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '">';
	}
}
