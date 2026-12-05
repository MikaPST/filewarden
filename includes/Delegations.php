<?php
/** Optional role and account grants for the library.
 *
 * @package FileWarden
 */

namespace FileWarden;

/** Additive site-local grants. */
final class Delegations {
	/** Return the delegable actions and their interface labels. */
	public static function labels() {
		return array(
			'send'         => __( 'Create and manage own Sends', 'filewarden' ),
			'send_library' => __( 'Share accessible library documents via Send', 'filewarden' ),
			'receive'      => __( 'Create and manage own Receive deposits', 'filewarden' ),
			'deposit'      => __( 'Deposit into Documents to classify', 'filewarden' ),
			'library'      => __( 'Open the library', 'filewarden' ),
			'upload'       => __( 'Add documents to accessible folders', 'filewarden' ),
			'edit'         => __( 'Rename and edit descriptions', 'filewarden' ),
			'move'         => __( 'Move or classify documents', 'filewarden' ),
			'trash'        => __( 'Move documents to trash', 'filewarden' ),
			'read_all'     => __( 'Read all private folders', 'filewarden' ),
			'policy'       => __( 'Edit document and folder access rules', 'filewarden' ),
		);
	}

	/** Check the site administrator role and the FileWarden settings capability. */
	public static function admin() {
		return in_array( 'administrator', wp_get_current_user()->roles, true ) && current_user_can( 'filewarden_manage_settings' );
	}

	/** Build the site-specific grant record key.
	 *
	 * @param string     $mode Grant scope.
	 * @param string|int $target Role slug or WordPress account ID.
	 */
	private static function option( $mode, $target ) {
		return 'filewarden_grants_' . $mode . '_' . $target;
	}

	/** Collect additive grants from every membership role.
	 *
	 * @param \WP_User|null $user Account being evaluated.
	 */
	private static function inherited( $user ) {
		$grants = array();
		foreach ( $user->roles as $role ) {
			$grants = array_merge( $grants, (array) get_option( self::option( 'role', $role ), array( 'send' ) ) );
		}
		return array_unique( $grants );
	}

	/** Resolve account and role grants with the library prerequisite.
	 *
	 * @param string        $action Requested action.
	 * @param \WP_User|null $user Account being evaluated.
	 */
	public static function allows( $action, $user = null ) {
		$user ??= wp_get_current_user();
		if ( ! $user->ID ) {
			return false;
		}
		$own    = (array) get_option( self::option( 'user', $user->ID ), array() );
		$grants = array_merge( self::inherited( $user ), $own );
		if ( in_array( $action, array( 'send', 'send_library' ), true ) ) {
			return ! empty( $user->roles ) && ! in_array( 'send_off', $own, true ) && in_array( 'send', $grants, true ) && in_array( $action, $grants, true ) && ! in_array( $action . '_off', $own, true );
		}
		return in_array( $action, $grants, true ) && ( in_array( $action, array( 'deposit', 'send', 'receive' ), true ) || in_array( 'library', $grants, true ) );
	}

	/** Render role and account assignment forms for site administrators. */
	public static function settings() {
		if ( ! self::admin() ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation; modifications use separately authorized POST forms.
		$mode = sanitize_key( wp_unslash( $_GET['fw_mode'] ?? '' ) ) === 'user' ? 'user' : 'role';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation; modifications use separately authorized POST forms.
		$target = sanitize_key( wp_unslash( $_GET['fw_target'] ?? '' ) );
		$base   = admin_url( 'admin.php?page=filewarden-settings' );
		echo '<section id="fw-settings-roles" class="fw-settings-panel"><h2 tabindex="-1"><span class="fw-action-icon fw-icon-users" aria-hidden="true"></span>' . esc_html__( 'Roles and access', 'filewarden' ) . '</h2><nav class="fw-tabs">';
		foreach ( array(
			'role' => __( 'By role', 'filewarden' ),
			'user' => __( 'By user', 'filewarden' ),
		) as $key => $label ) {
			echo '<a ' . ( $key === $mode ? 'aria-current="page" ' : '' ) . 'href="' . esc_url( add_query_arg( 'fw_mode', $key, $base ) . '#fw-settings-roles' ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</nav><form action="' . esc_url( admin_url( 'admin.php' ) . '#fw-settings-roles' ) . '" method="get"><input type="hidden" name="page" value="filewarden-settings"><input type="hidden" name="fw_mode" value="' . esc_attr( $mode ) . '"><p>';
		$user = null;
		if ( 'user' === $mode ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation; modifications use separately authorized POST forms.
			$query = sanitize_text_field( wp_unslash( $_GET['fw_search'] ?? '' ) );
			echo '<label for="fw-user-search">' . esc_html__( 'Find a WordPress user', 'filewarden' ) . '</label><span class="fw-directory-search"><input id="fw-user-search" type="search" name="fw_search" value="' . esc_attr( $query ) . '"><button class="button"><span class="fw-action-icon fw-icon-search" aria-hidden="true"></span>' . esc_html__( 'Search', 'filewarden' ) . '</button></span></p></form>';
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination.
			$page = max( 1, absint( $_GET['fw_page'] ?? 1 ) );
			$args = array(
				'number'  => 20,
				'paged'   => $page,
				'orderby' => array(
					'display_name' => 'ASC',
					'ID'           => 'ASC',
				),
			);
			if ( '' !== $query ) {
				$args['search']         = '*' . $query . '*';
				$args['search_columns'] = array( 'display_name', 'user_login' );
			}
			$directory = new \WP_User_Query( $args );
			$names     = wp_roles()->get_names();
			$url       = add_query_arg(
				array(
					'fw_mode'   => 'user',
					'fw_search' => $query,
				),
				$base
			);
			echo '<table class="fw-directory"><thead><tr><th scope="col">' . esc_html__( 'WordPress username', 'filewarden' ) . '</th><th scope="col">' . esc_html__( 'WordPress role', 'filewarden' ) . '</th></tr></thead><tbody>';
			foreach ( $directory->get_results() as $item ) {
				$label = $item->display_name . ' · ' . $item->user_login;
				echo '<tr><td>';
				if ( in_array( 'administrator', $item->roles, true ) ) {
					echo esc_html( $label );
				} else {
					echo '<a href="' . esc_url(
						add_query_arg(
							array(
								'fw_target' => $item->ID,
								'fw_page'   => $page,
							),
							$url
						) . '#fw-settings-roles'
					) . '">' . esc_html( $label ) . '</a>';
				}
				echo '</td><td>';
				foreach ( $item->roles as $role ) {
					echo '<span class="fw-role-chip">' . esc_html( translate_user_role( $names[ $role ] ?? $role ) ) . '</span> ';
				}
				echo '</td></tr>';
			}
			if ( ! $directory->get_results() ) {
				echo '<tr><td colspan="2">' . esc_html__( 'No results', 'filewarden' ) . '</td></tr>';
			}
			echo '</tbody></table><div class="fw-directory-pages">';
			if ( $page > 1 ) {
				echo '<a href="' . esc_url( add_query_arg( 'fw_page', $page - 1, $url ) . '#fw-settings-roles' ) . '">' . esc_html__( 'Previous', 'filewarden' ) . '</a>';
			}
			if ( $page * 20 < $directory->get_total() ) {
				echo '<a href="' . esc_url( add_query_arg( 'fw_page', $page + 1, $url ) . '#fw-settings-roles' ) . '">' . esc_html__( 'Next', 'filewarden' ) . '</a>';
			}
			echo '</div>';
			$user = get_userdata( absint( $target ) );
			if ( ! $user || in_array( 'administrator', $user->roles, true ) ) {
				echo '</section>';
				return;
			}
			$name        = $user->display_name;
			$own         = (array) get_option( self::option( 'user', $user->ID ), array() );
			$base_grants = self::inherited( $user );
		} else {
			$roles = wp_roles()->get_names();
			unset( $roles['administrator'] );
			$target = isset( $roles[ $target ] ) ? $target : array_key_first( $roles );
			echo '<select name="fw_target" aria-label="' . esc_attr__( 'WordPress role', 'filewarden' ) . '">';
			foreach ( $roles as $key => $label ) {
				echo '<option value="' . esc_attr( $key ) . '"' . selected( $key, $target, false ) . '>' . esc_html( translate_user_role( $label ) ) . '</option>';
			}
			echo '</select> <button class="button">' . esc_html__( 'Select', 'filewarden' ) . '</button></p></form>';
			if ( ! $target ) {
				echo '</section>';
				return;
			}
			$name        = translate_user_role( $roles[ $target ] );
			$own         = get_option( self::option( $mode, $target ), array( 'send' ) );
			$base_grants = array();
		}
		echo '<h3>' . esc_html( $name ) . '</h3><form data-fw-grants method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="filewarden_grants"><input type="hidden" name="mode" value="' . esc_attr( $mode ) . '"><input type="hidden" name="target" value="' . esc_attr( $target ) . '">';
		wp_nonce_field( 'fw-grants-' . $mode . '-' . $target );
		foreach ( self::labels() as $key => $label ) {
			$personal_send = $user && in_array( $key, array( 'send', 'send_library' ), true );
			$inherited     = ! $personal_send && in_array( $key, $base_grants, true );
			echo '<p><label><input type="checkbox" name="grant[]" value="' . esc_attr( $key ) . '"' . checked( $personal_send ? self::allows( $key, $user ) : $inherited || in_array( $key, $own, true ), true, false ) . disabled( $inherited, true, false ) . '> ' . esc_html( $label ) . ( $inherited ? ' · ' . esc_html__( 'Inherited from role', 'filewarden' ) : '' ) . '</label></p>';
		}
		echo '<p class="description">' . esc_html__( 'Personal files and text can be shared via Send. Library sharing also requires read access to the document.', 'filewarden' ) . '</p>';
		echo '<aside class="fw-effective-grants" hidden><h3>' . esc_html__( 'Access after saving', 'filewarden' ) . '</h3><ul aria-live="polite"></ul></aside>';
		echo '<div class="fw-permission-buttons">';
		submit_button( __( 'Save permissions', 'filewarden' ), 'primary', 'save', false );
		if ( $user ) {
			submit_button( __( 'Remove delegation', 'filewarden' ), 'secondary', 'remove', false );
		}
		echo '</div></form></section>';
	}

	/** Save allowlisted grants and the audit event atomically.
	 *
	 * @param DocumentService $service FileWarden services.
	 */
	public static function save( $service ) {
		if ( ! self::admin() ) {
			wp_die( '', '', 403 );
		}
		$mode = sanitize_key( wp_unslash( $_POST['mode'] ?? '' ) );
		$id   = sanitize_key( wp_unslash( $_POST['target'] ?? '' ) );
		check_admin_referer( 'fw-grants-' . $mode . '-' . $id );
		$grants = isset( $_POST['remove'] ) ? array() : array_values( array_intersect( array_keys( self::labels() ), array_map( 'sanitize_key', (array) wp_unslash( $_POST['grant'] ?? array() ) ) ) );
		$user   = 'user' === $mode && ctype_digit( $id ) ? get_userdata( (int) $id ) : false;
		$role   = 'role' === $mode && 'administrator' !== $id ? get_role( $id ) : false;
		if ( ! $role && ( ! $user || in_array( 'administrator', $user->roles, true ) ) ) {
			wp_die( '', '', 400 );
		}
		if ( ! in_array( 'library', array_merge( $grants, $user ? self::inherited( $user ) : array() ), true ) ) {
			$grants = array_values( array_intersect( $grants, array( 'deposit', 'send', 'send_library', 'receive' ) ) );
		}
		if ( $user && ! isset( $_POST['remove'] ) ) {
			foreach ( array( 'send', 'send_library' ) as $action ) {
				if ( ! in_array( $action, $grants, true ) && in_array( $action, self::inherited( $user ), true ) ) {
					$grants[] = $action . '_off';
				} elseif ( in_array( $action, self::inherited( $user ), true ) ) {
					$grants = array_values( array_diff( $grants, array( $action ) ) );
				}
			}
		}
		$lock = $service->repository->lock( 'delegations' );
		try {
			$option = self::option( $mode, $id );
			LibraryActions::options_transaction(
				array( $option ),
				static function () use ( $service, $user, $id, $option, $grants ) {
					if ( get_option( $option, false ) !== $grants && ! update_option( $option, $grants, false ) ) {
						throw new \RuntimeException( 'Permission update failed.' );
					}
					$service->audit->record( 'delegation_changed', $user ? $user->ID : 0, array( 'context' => $user ? $user->user_login : $id ) );
				}
			);
		} finally {
			$service->repository->unlock( $lock );
		}
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'      => 'filewarden-settings',
					'fw_mode'   => $mode,
					'fw_target' => $id,
				),
				admin_url( 'admin.php' )
			) . '#fw-settings-roles'
		);
		exit;
	}
}
