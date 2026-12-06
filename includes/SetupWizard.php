<?php
/** First-time configuration and storage review for site administrators.
 *
 * @package FileWarden
 */

namespace FileWarden;

/** Register the administrator-only wizard and validate its submissions. */
final class SetupWizard {
	const FEATURES = array( 'library', 'publication', 'send', 'receive' );
	const GRANTS   = array( 'send', 'send_library', 'receive' );
	/** Server web roots.
	 *
	 * @var array
	 */
	private static $roots;
	/** Currently configured storage.
	 *
	 * @var StorageService
	 */
	private static $storage;

	/** Return the setup entry point.
	 */
	public static function url() {
		return admin_url( 'admin.php?page=filewarden-setup' );
	}

	/** Register first-use navigation and administrative hooks.
	 *
	 * @param array          $roots Known public roots.
	 * @param StorageService $storage Active storage backend.
	 */
	public static function register( $roots, $storage ) {
		self::$roots   = $roots;
		self::$storage = $storage;
		add_action(
			'admin_menu',
			static function () {
				add_submenu_page( 'options.php', esc_html_x( 'FileWarden setup', 'Setup wizard', 'filewarden' ), esc_html_x( 'FileWarden setup', 'Setup wizard', 'filewarden' ), 'filewarden_manage_settings', 'filewarden-setup', array( self::class, 'page' ) );
				$visible = get_option( 'filewarden_visible_features', self::FEATURES );
				foreach ( self::FEATURES as $feature ) {
					if ( ! in_array( $feature, $visible, true ) ) {
						$slug = 'library' === $feature ? 'filewarden' : 'filewarden-' . $feature;
						foreach ( array( 'filewarden', 'filewarden-library', 'filewarden-send', 'filewarden-receive' ) as $parent ) {
							remove_submenu_page( $parent, $slug );
						}
						if ( 'library' === $feature ) {
							remove_menu_page( 'filewarden-library' );
						} else {
							remove_menu_page( $slug );
						}
					}
				}
			},
			100
		);
		add_action(
			'admin_init',
			static function () {
				global $pagenow;
				if ( get_option( 'filewarden_first_setup' ) && Delegations::admin() && ! wp_doing_ajax() && in_array( $pagenow, array( 'index.php', 'plugins.php', 'admin.php' ), true ) && 'GET' === sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) {
					delete_option( 'filewarden_first_setup' );
					if ( 'filewarden-setup' !== sanitize_key( wp_unslash( $_GET['page'] ?? '' ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only administration screen routing.
						wp_safe_redirect( self::url() );
						exit;
					}
				}
			}
		);
		add_action(
			'admin_enqueue_scripts',
			static function () {
				if ( 'filewarden-setup' !== sanitize_key( wp_unslash( $_GET['page'] ?? '' ) ) || ! Delegations::admin() ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only administration screen routing.
					return;
				}
				$base = plugins_url( 'assets/', FILEWARDEN_PATH . 'filewarden.php' );
				wp_enqueue_style( 'filewarden-setup', $base . 'setup.css', array(), FILEWARDEN_VERSION . '-ui4' );
				wp_enqueue_script( 'filewarden-setup', $base . 'setup.js', array(), FILEWARDEN_VERSION . '-ui4', true );
			}
		);
		add_action( 'admin_notices', array( self::class, 'notice' ) );
		add_action( 'wp_ajax_filewarden_setup', array( self::class, 'handle' ) );
	}

	/** Display the current encryption state to administrators.
	 */
	public static function notice() {
		if ( ! Delegations::admin() || ! self::$storage instanceof PrivateStorage || ! in_array( sanitize_key( wp_unslash( $_GET['page'] ?? '' ) ), array( 'filewarden-settings', 'filewarden-setup' ), true ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only administration screen routing.
			return;
		}
		try {
			if ( self::$storage->clear_enabled() ) {
				echo '<div class="notice notice-warning"><p>' . esc_html_x( 'Unencrypted storage is enabled for new files in the private folder.', 'Setup wizard', 'filewarden' ) . '</p></div>';
			} elseif ( self::$storage->legacy( 1 ) ) {
				echo '<div class="notice notice-warning"><p>' . esc_html_x( 'Some existing files still need encryption.', 'Setup wizard', 'filewarden' ) . ' <a href="' . esc_url( self::url() . '&review=1' ) . '">' . esc_html_x( 'Review storage', 'Setup wizard', 'filewarden' ) . '</a></p></div>';
			}
		} catch ( \Throwable $error ) {
			echo '<div class="notice notice-error"><p>' . esc_html_x( 'Private storage is unavailable. Check the path and permissions.', 'Setup wizard', 'filewarden' ) . '</p></div>';
		}
	}

	/** Resolve the configured storage path.
	 */
	private static function path() {
		return defined( 'FILEWARDEN_STORAGE_DIR' ) ? FILEWARDEN_STORAGE_DIR : get_option( 'filewarden_private_path', '' );
	}

	/** Read current settings as the starting configuration.
	 */
	private static function state() {
		$roles  = wp_roles()->get_names();
		$rights = array();
		foreach ( $roles as $role => $label ) {
			$rights[ $role ] = array_values( array_intersect( self::GRANTS, (array) get_option( 'filewarden_grants_role_' . $role, array( 'send' ) ) ) );
			if ( 'administrator' === $role ) {
				$rights[ $role ] = self::GRANTS;
			}
		}
		$n    = Notifications::config();
		$path = self::path();
		return array(
			'step'     => 0,
			'mode'     => false,
			'store'    => $path ? 'custom' : 'managed',
			'path'     => $path,
			'clear'    => $path && is_string( realpath( $path ) ) && get_option( 'filewarden_clear_path', false ) === realpath( $path ),
			'verified' => false,
			'use'      => get_option( 'filewarden_visible_features', self::FEATURES ),
			'rights'   => $rights,
			'formats'  => ImportPolicy::unrestricted(),
			'guard'    => AttemptGuard::rule(),
			'email'    => $n['email'],
			'webhook'  => $n['webhook'],
			'url'      => $n['url'],
			'routes'   => $n['routes'],
		);
	}

	/** Render the setup application.
	 */
	public static function page() {
		if ( ! Delegations::admin() ) {
			wp_die( esc_html_x( 'Access denied.', 'Setup wizard', 'filewarden' ) );
		}
		$config = array(
			'initial'    => self::state(),
			'labels'     => SetupLabels::all(),
			'closeLabel' => __( 'Close', 'filewarden' ),
			'formats'    => array_keys( FileValidator::MIMES ),
			'draft'      => get_user_option( 'fw_setup_draft' ),
			'locked'     => defined( 'FILEWARDEN_STORAGE_DIR' ),
			'roles'      => array_map( 'translate_user_role', wp_roles()->get_names() ),
			'events'     => Notifications::events(),
			'email'      => wp_get_current_user()->user_email,
			'assets'     => plugins_url( 'assets/', FILEWARDEN_PATH . 'filewarden.php' ),
			'nonce'      => wp_create_nonce( 'fw_setup' ),
			'settings'   => admin_url( 'admin.php?page=filewarden-settings#fw-settings-storage' ),
			'review'     => isset( $_GET['review'] ) && self::$storage instanceof PrivateStorage, // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only administration screen routing.
		);
		wp_add_inline_script( 'filewarden-setup', 'window.fwSetup=' . wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';', 'before' );
		echo '<div class="wrap" id="fwsetup"><header><span class="brand"><img src="' . esc_url( $config['assets'] . 'branding/filewarden-logo-512.png' ) . '" alt="" width="34" height="34">FILEWARDEN</span><strong>' . esc_html_x( 'Setup wizard', 'Setup wizard', 'filewarden' ) . '</strong></header><div class="layout"><aside><nav aria-label="' . esc_attr_x( 'Progress', 'Setup wizard', 'filewarden' ) . '"></nav></aside><main></main></div><p id="fwsetup-error" role="alert" hidden></p><dialog aria-label="' . esc_attr_x( 'Storage configuration', 'Setup wizard', 'filewarden' ) . '"></dialog></div>';
	}

	/** Validate the private directory against the public roots.
	 *
	 * @param string $path Local directory or object path.
	 * @throws \DomainException When the operation cannot complete safely.
	 */
	private static function verify( $path ) {
		if ( defined( 'FILEWARDEN_STORAGE_DIR' ) && ( FILEWARDEN_STORAGE_DIR !== $path || ! defined( 'FILEWARDEN_STORAGE_VERIFIED' ) || ! FILEWARDEN_STORAGE_VERIFIED ) ) {
			throw new \DomainException( esc_html_x( 'Check the folder configuration in wp-config.php.', 'Setup wizard', 'filewarden' ) );
		}
		try {
			return ( new StorageService( $path, self::$roots, true ) )->root();
		} catch ( \RuntimeException $error ) {
			throw new \DomainException( esc_html_x( 'Choose a readable and writable private folder outside the web roots.', 'Setup wizard', 'filewarden' ) );
		}
	}

	/** List accessible child directories or create a private child.
	 *
	 * @param array $data Submitted form values.
	 * @param bool  $create Create a child at the selected location.
	 * @throws \DomainException When the operation cannot complete safely.
	 */
	private static function browse( $data, $create ) {
		if ( defined( 'FILEWARDEN_STORAGE_DIR' ) ) {
			throw new \DomainException( esc_html_x( 'The path is fixed in wp-config.php.', 'Setup wizard', 'filewarden' ) );
		}
		$web       = realpath( $_SERVER['DOCUMENT_ROOT'] ?? ABSPATH ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Canonical server path, compared against every public root.
		$base      = $web ? dirname( $web ) : false;
		$requested = empty( $data['dir'] ) ? $base : $data['dir'];
		$dir       = $requested ? realpath( $requested ) : false;
		if ( ! $base || ! $dir || ! StorageService::within( $dir, $base ) || is_link( $requested ) || ! is_dir( $dir ) ) {
			throw new \DomainException( esc_html_x( 'This folder is unavailable.', 'Setup wizard', 'filewarden' ) );
		}
		foreach ( self::$roots as $root ) {
			if ( ! $root || StorageService::within( $dir, realpath( $root ) ? realpath( $root ) : $dir ) ) {
				throw new \DomainException( esc_html_x( 'Choose a location outside the web root.', 'Setup wizard', 'filewarden' ) );
			}
		}
		if ( $create ) {
			$name = $data['name'] ?? '';
			if ( ! is_string( $name ) || ! preg_match( '/^[\pL\pN][\pL\pN _.-]{0,99}$/uD', $name ) || preg_match( '/[. ]$/D', $name ) ) {
				throw new \DomainException( esc_html_x( 'Enter a valid folder name.', 'Setup wizard', 'filewarden' ) );
			}
			$child = $dir . DIRECTORY_SEPARATOR . $name;
			if ( file_exists( $child ) || is_link( $child ) || ! FileIO::attempt( fn() => mkdir( $child, 0700 ) ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions -- Create one canonical private child with mode 0700.
				throw new \DomainException( esc_html_x( 'Could not create the folder. It already exists or FileWarden does not have permission to create it here.', 'Setup wizard', 'filewarden' ) );
			}
			$dir = $child;
		}
		$folders = array();
		foreach ( new \DirectoryIterator( $dir ) as $item ) {
			if ( ! $item->isDot() && ! $item->isLink() && $item->isDir() && $item->isReadable() && '.' !== substr( $item->getFilename(), 0, 1 ) ) {
				foreach ( self::$roots as $root ) {
					if ( StorageService::within( $item->getPathname(), realpath( $root ) ) ) {
						continue 2;
					}
				}
				$folders[] = $item->getFilename();
			}
		}
		natcasesort( $folders );
		return array(
			'dir'     => $dir,
			'base'    => $base,
			'folders' => array_values( $folders ),
		);
	}

	/** Dispatch the nonce-protected administrator request.
	 *
	 * @throws \DomainException When the operation cannot complete safely.
	 */
	public static function handle() {
		check_ajax_referer( 'fw_setup', 'nonce' );
		if ( ! Delegations::admin() ) {
			wp_send_json_error( esc_html_x( 'Access denied.', 'Setup wizard', 'filewarden' ), 403 );
		}
		try {
			$data   = json_decode( wp_unslash( $_POST['data'] ?? '{}' ), true, 16, JSON_THROW_ON_ERROR ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Typed JSON validated for each nonce-protected operation.
			$op     = sanitize_key( $_POST['op'] ?? '' );
			$result = true;
			switch ( $op ) {
				case 'draft':
					update_user_option( get_current_user_id(), 'fw_setup_draft', wp_slash( $data ) );
					break;
				case 'verify':
					$result = self::verify( $data['path'] );
					break;
				case 'browse':
				case 'mkdir':
					$result = self::browse( $data, 'mkdir' === $op );
					break;
				case 'email':
					if ( ! wp_mail( wp_get_current_user()->user_email, Notifications::subject( esc_html_x( 'FileWarden test', 'Setup wizard', 'filewarden' ) ), Notifications::email( Notifications::config(), esc_html_x( 'New files received', 'Setup wizard', 'filewarden' ), esc_html_x( 'Example', 'Setup wizard', 'filewarden' ), 3, true ), array( 'Content-Type: text/html; charset=UTF-8' ) ) ) {
						throw new \DomainException( esc_html_x( 'WordPress could not send the message.', 'Setup wizard', 'filewarden' ) );
					}
					break;
				case 'apply':
					BackupJobs::exclusive( static fn() => self::commit( $data ) );
					delete_user_option( get_current_user_id(), 'fw_setup_draft' );
					break;
				case 'migrate':
				case 'count':
					if ( ! self::$storage instanceof PrivateStorage ) {
						throw new \DomainException( esc_html_x( 'No custom folder is configured.', 'Setup wizard', 'filewarden' ) );
					}
					if ( 'migrate' === $op ) {
						BackupJobs::guard();
						BackupJobs::exclusive( static fn() => self::$storage->migrate_batch() );
					}
					$result = count( self::$storage->legacy() );
					break;
				default:
					throw new \DomainException( esc_html_x( 'Unknown action.', 'Setup wizard', 'filewarden' ) );
			}
			wp_send_json_success( $result );
		} catch ( \Throwable $error ) {
			wp_send_json_error( $error instanceof \DomainException ? $error->getMessage() : esc_html_x( 'Could not complete the operation. Check the path, server permissions and settings.', 'Setup wizard', 'filewarden' ), 400 );
		}
	}

	/** Serialize the wizard with the corresponding settings consoles.
	 *
	 * @param array $data Administrator choices.
	 */
	private static function commit( $data ) {
		$repo  = new Repository();
		$locks = array();
		try {
			foreach ( array( 'settings', 'delegations', 'attempt-guard' ) as $scope ) {
				$locks[] = $repo->lock( $scope );
			}
			self::apply( $data );
		} finally {
			foreach ( array_reverse( $locks ) as $lock ) {
				$repo->unlock( $lock );
			}
		}
	}

	/** Validate all choices before committing the site configuration.
	 *
	 * @param array $s Validated configuration choices.
	 * @throws \DomainException When the operation cannot complete safely.
	 */
	private static function apply( $s ) {
		if ( true !== ( $s['mode'] ?? false ) || ! in_array( $s['store'], array( 'custom', 'managed' ), true ) || get_option( BackupJobs::BARRIER ) || get_option( WordPressTables::CHECKPOINT ) || get_option( DatabaseUpgrade::CHECKPOINT ) ) {
			throw new \DomainException( esc_html_x( 'Configuration cannot be applied at this time.', 'Setup wizard', 'filewarden' ) );
		}
		$custom = 'custom' === $s['store'];
		if ( defined( 'FILEWARDEN_STORAGE_DIR' ) && ! $custom ) {
			throw new \DomainException( esc_html_x( 'The path is fixed in wp-config.php.', 'Setup wizard', 'filewarden' ) );
		}
		$path  = $custom ? self::verify( $s['path'] ) : '';
		$clear = $custom && true === $s['clear'];
		if ( $clear && ( empty( $s['clearConfirmed'] ) || empty( $s['finalConfirmed'] ) ) ) {
			throw new \DomainException( esc_html_x( 'Confirm the unencrypted storage choice.', 'Setup wizard', 'filewarden' ) );
		}
		$current = self::path();
		if ( ( $current ? realpath( $current ) : '' ) !== $path ) {
			$old = $current ? $current : WP_CONTENT_DIR . '/' . ManagedStorage::DIRECTORY;
			if ( file_exists( $old ) ) {
				foreach ( new \DirectoryIterator( $old ) as $item ) {
					if ( preg_match( '/^[a-f0-9]{64}(?:\.bin)?$/D', $item->getFilename() ) || ( 'backups' === $item->getFilename() && count( scandir( $item->getPathname() ) ) > 2 ) ) {
						throw new \DomainException( esc_html_x( 'Current storage contains files. Use backup and restore to change locations.', 'Setup wizard', 'filewarden' ) );
					}
				}
			} elseif ( $current ) {
				throw new \DomainException( esc_html_x( 'The current folder must be accessible before changing locations.', 'Setup wizard', 'filewarden' ) );
			}
			if ( $custom && array_diff( scandir( $path ), array( '.', '..' ) ) ) {
				throw new \DomainException( esc_html_x( 'Choose a new, empty folder dedicated to FileWarden.', 'Setup wizard', 'filewarden' ) );
			}
		}
		$rule = array( 'enabled' => true === $s['guard']['enabled'] );
		foreach ( array(
			'limit'    => 100,
			'window'   => 1440,
			'duration' => 1440,
		) as $key => $max ) {
			$value = $s['guard'][ $key ] ?? 0;
			if ( ! is_int( $value ) || $value < 1 || $value > $max ) {
				throw new \DomainException( esc_html_x( 'Check the temporary blocking parameters.', 'Setup wizard', 'filewarden' ) );
			}
			$rule[ $key ] = $value;
		}
		$previous_formats = ImportPolicy::unrestricted( true );
		if ( $s['formats'] && ! $previous_formats && true !== ( $s['formatsConfirmed'] ?? false ) ) {
			throw new \DomainException( esc_html_x( 'Allow more file types?', 'Setup wizard', 'filewarden' ) );
		}
		$options = array(
			'filewarden_clear_path'       => $clear ? $path : '',
			'filewarden_visible_features' => array_values( array_intersect( self::FEATURES, $s['use'] ) ),
			'filewarden_allow_all_types'  => $s['formats'] ? '1' : '0',
			AttemptGuard::RULE            => $rule,
		);
		if ( ! defined( 'FILEWARDEN_STORAGE_DIR' ) ) {
			$options['filewarden_private_path'] = $path;
		}
		foreach ( wp_roles()->get_names() as $role => $label ) {
			if ( 'administrator' === $role ) {
				continue;
			}
			$name             = 'filewarden_grants_role_' . $role;
			$grants           = (array) get_option( $name, array( 'send' ) );
			$rights           = array_intersect( self::GRANTS, $s['rights'][ $role ] ?? array() );
			$options[ $name ] = array_values( array_merge( array_diff( $grants, self::GRANTS ), $rights ) );
		}
		$n            = Notifications::config();
		$n['email']   = true === $s['email'];
		$n['webhook'] = true === $s['webhook'];
		if ( $n['webhook'] ) {
			$url = esc_url_raw( $s['url'], array( 'https' ) );
			if ( 'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) || ! wp_http_validate_url( $url ) ) {
				throw new \DomainException( esc_html_x( 'Enter a valid public HTTPS URL.', 'Setup wizard', 'filewarden' ) );
			}
			if ( $url !== $n['url'] || ! $n['secret'] ) {
				$n['secret'] = base64_encode( random_bytes( 32 ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- Generate an interoperable random webhook signing key.
			}
			$n['url'] = $url;
		}
		foreach ( Notifications::events() as $event => $label ) {
			$n['routes'][ $event ] = array_values( array_intersect( array( 'email', 'webhook' ), $s['routes'][ $event ] ?? array() ) );
		}
		$options[ Notifications::OPTION ] = $n;
		if ( ! $clear ) {
			$backend = new ManagedStorage( $custom ? new StorageService( $path, self::$roots, true ) : null );
			$backend->root();
			$backend->key( str_repeat( '0', 64 ), true );
		}
		LibraryActions::options_transaction(
			array_keys( $options ),
			static function () use ( $options, $previous_formats ) {
				global $wpdb;
				$audit = new AuditService();
				foreach ( $options as $name => $value ) {
					$before = get_option( $name, false );
					if ( $before === $value ) {
						continue;
					}
					if ( ! update_option( $name, $value, false ) && get_option( $name ) !== $value ) {
						throw new \RuntimeException( 'Settings write failed.' );
					}
					if ( 'filewarden_allow_all_types' === $name && ( '1' === $value ) !== $previous_formats ) {
						$audit->record( '1' === $value ? 'all_file_types_enabled' : 'all_file_types_disabled' );
					} elseif ( str_starts_with( $name, 'filewarden_grants_role_' ) ) {
						$audit->record( 'delegation_changed', 0, array( 'context' => substr( $name, strlen( 'filewarden_grants_role_' ) ) ) );
					} elseif ( AttemptGuard::RULE === $name ) {
						if ( ! $value['enabled'] && ! empty( $before['enabled'] ) ) {
							// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Release temporary blocks when disabling the rule under its write lock.
							if ( false === $wpdb->query( $wpdb->prepare( "DELETE FROM $wpdb->options WHERE option_name LIKE %s", $wpdb->esc_like( AttemptGuard::PREFIX ) . '%' ) ) ) {
								throw new \RuntimeException( 'Cannot release temporary blocks.' );
							}
						}
						$audit->record( 'attempt_rule_changed' );
					} elseif ( Notifications::OPTION === $name ) {
						$old     = is_array( $before ) ? $before : array();
						$routes  = static fn( $rules ) => array_keys( array_filter( $rules, static fn( $channels ) => in_array( 'webhook', $channels, true ) ) );
						$changed = ( $old['webhook'] ?? false ) !== $value['webhook'] || ( $old['url'] ?? '' ) !== $value['url'] || $routes( $value['routes'] ) !== $routes( $old['routes'] ?? array() );
						$audit->record( $changed ? 'webhook_configuration_changed' : 'notifications_updated' );
					}
				}
				$audit->record( 'settings_changed' );
			}
		);
	}
}
