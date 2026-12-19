<?php
/** First-time configuration and storage review for site administrators.
 *
 * @package FileWarden
 */

namespace FileWarden;

/** Register the administrator-only wizard and validate its submissions. */
final class SetupWizard {
	const DRAFT    = 'filewarden_setup_draft';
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
		add_action( 'admin_notices', array( self::class, 'invitation' ) );
		add_action( 'admin_post_filewarden_setup_invitation', array( self::class, 'respond' ) );
		add_action(
			'admin_enqueue_scripts',
			static function ( $hook ) {
				if ( ! str_ends_with( $hook, '_page_filewarden-setup' ) || ! Delegations::admin() ) {
					return;
				}
				$base = plugins_url( 'assets/', FILEWARDEN_PATH . 'filewarden.php' );

				$dependencies = array();
				if ( current_user_can( 'manage_options' ) ) {
					WordPressTableConsole::assets( true );
					$dependencies[] = 'filewarden-wp-tables';
				}
				wp_enqueue_style( 'filewarden-setup', $base . 'setup.css', array(), FILEWARDEN_VERSION . '-ui7' );
				wp_enqueue_script( 'filewarden-setup', $base . 'setup.js', $dependencies, FILEWARDEN_VERSION . '-ui7', true );
			}
		);
		add_action( 'admin_notices', array( self::class, 'notice' ) );
		add_action( 'wp_ajax_filewarden_setup', array( self::class, 'handle' ) );
	}

	/** Offer setup only on the native Plugins screen. Viewing a page changes nothing. */
	public static function invitation() {
		if ( 'plugins' !== ( get_current_screen()->id ?? '' ) || ! Delegations::admin() || ! get_option( 'filewarden_first_setup' ) ) {
			return;
		}
		?>
		<div class="notice notice-info" id="filewarden-setup-invitation">
			<p><strong><?php esc_html_e( 'Welcome to FileWarden', 'filewarden' ); ?></strong></p>
			<p><?php esc_html_e( 'Set up your document library and choose your security settings. You can also start the wizard later from FileWarden settings.', 'filewarden' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="filewarden_setup_invitation">
				<?php wp_nonce_field( 'filewarden_setup_invitation', '_wpnonce', false ); ?>
				<p>
					<button class="button button-primary" type="submit" name="choice" value="start"><?php esc_html_e( 'Set up FileWarden', 'filewarden' ); ?></button>
					<button class="button" type="submit" name="choice" value="later"><?php esc_html_e( 'Later', 'filewarden' ); ?></button>
				</p>
			</form>
		</div>
		<?php
	}

	/** Acknowledge the site invitation without touching settings or saved drafts. */
	public static function respond() {
		if ( ! Delegations::admin() || 'POST' !== sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) {
			wp_die( esc_html_x( 'Access denied.', 'Setup wizard', 'filewarden' ), '', 403 );
		}
		check_admin_referer( 'filewarden_setup_invitation' );
		$choice = isset( $_POST['choice'] ) && is_string( $_POST['choice'] ) ? sanitize_key( wp_unslash( $_POST['choice'] ) ) : '';
		if ( ! in_array( $choice, array( 'start', 'later' ), true ) ) {
			wp_die( esc_html_x( 'Unknown action.', 'Setup wizard', 'filewarden' ), '', 400 );
		}
		delete_option( 'filewarden_first_setup' );
		wp_safe_redirect( 'start' === $choice ? self::url() : admin_url( 'plugins.php' ), 303 );
		exit;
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
			'draft'      => self::draft(),
			'locked'     => defined( 'FILEWARDEN_STORAGE_DIR' ),
			'roles'      => array_map( 'translate_user_role', wp_roles()->get_names() ),
			'events'     => Notifications::events(),
			'email'      => wp_get_current_user()->user_email,
			'assets'     => plugins_url( 'assets/', FILEWARDEN_PATH . 'filewarden.php' ),
			'nonce'      => wp_create_nonce( 'fw_setup' ),
			'settings'   => admin_url( 'admin.php?page=filewarden-settings#fw-settings-storage' ),
			'diagnostic' => admin_url( 'admin.php?page=filewarden-settings#fw-settings-diagnostic' ),
			'review'     => isset( $_GET['review'] ) && self::$storage instanceof PrivateStorage, // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only administration screen routing.
		);
		wp_add_inline_script( 'filewarden-setup', 'window.fwSetup=' . wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';', 'before' );
		echo '<div class="wrap" id="fwsetup"><header><span class="brand"><img src="' . esc_url( $config['assets'] . 'branding/filewarden-logo-512.png' ) . '" alt="" width="34" height="34">FILEWARDEN</span><strong>' . esc_html_x( 'Setup wizard', 'Setup wizard', 'filewarden' ) . '</strong></header><div class="layout"><aside><nav aria-label="' . esc_attr_x( 'Progress', 'Setup wizard', 'filewarden' ) . '"></nav></aside><main></main></div><p id="fwsetup-error" role="alert" hidden></p><dialog aria-label="' . esc_attr_x( 'Storage configuration', 'Setup wizard', 'filewarden' ) . '"></dialog>';
		if ( current_user_can( 'manage_options' ) ) {
			echo '<template id="fwsetup-conversion-template">';
			WordPressTableConsole::render( true );
			echo '</template>';
		}
		echo '</div>';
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
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validate the exact filesystem path before resolving it.
		$root      = wp_unslash( $_SERVER['DOCUMENT_ROOT'] ?? ABSPATH );
		$web       = is_string( $root ) && '' !== $root && ! preg_match( '/[\x00-\x1f\x7f]/', $root ) ? realpath( $root ) : false;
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

	/** Never merge arbitrary stored properties into the browser's setup state. */
	private static function draft() {
		$data = get_user_option( self::DRAFT );
		if ( false === $data ) {
			$data = get_user_option( 'fw_setup_draft' );
		}
		try {
			return is_array( $data ) ? self::choices( $data, true ) : false;
		} catch ( \InvalidArgumentException $error ) {
			return false;
		}
	}

	/** Validate lists before passing them to array operations or the browser.
	 *
	 * @param mixed $items Submitted values.
	 * @param array $allowed Known identifiers.
	 * @throws \InvalidArgumentException On malformed or unrecognized values.
	 */
	private static function selection( $items, array $allowed ) {
		if ( ! is_array( $items ) || ! array_is_list( $items ) || count( $items ) > count( $allowed ) ) {
			throw new \InvalidArgumentException();
		}
		foreach ( $items as $item ) {
			if ( ! in_array( $item, $allowed, true ) ) {
				throw new \InvalidArgumentException();
			}
		}
		return array_values( array_unique( $items ) );
	}

	/** Rebuild the known fields. An incomplete draft never authorizes a storage change.
	 *
	 * @param array $input Untrusted setup data.
	 * @param bool  $draft Whether to discard verification and final confirmation.
	 * @throws \InvalidArgumentException On invalid field shape.
	 */
	private static function choices( array $input, $draft ) {
		$step  = $input['step'] ?? 0;
		$store = $input['store'] ?? '';
		if ( ! is_int( $step ) || $step < 0 || $step > 7 || ! in_array( $store, array( 'managed', 'custom' ), true ) ) {
			throw new \InvalidArgumentException();
		}
		$out = array(
			'step'  => $step,
			'store' => $store,
			'use'   => self::selection( $input['use'] ?? null, self::FEATURES ),
		);
		foreach ( array( 'mode', 'clear', 'formats', 'email', 'webhook' ) as $flag ) {
			if ( ! is_bool( $input[ $flag ] ?? null ) ) {
				throw new \InvalidArgumentException();
			}
			$out[ $flag ] = $input[ $flag ];
		}
		$out['formatsConfirmed'] = true === ( $input['formatsConfirmed'] ?? false );
		if ( ! $draft ) {
			$out['clearConfirmed'] = true === ( $input['clearConfirmed'] ?? false );
			$out['finalConfirmed'] = true === ( $input['finalConfirmed'] ?? false );
		}
		foreach ( array(
			'path' => 4096,
			'url'  => 2048,
		) as $key => $limit ) {
			$value = $input[ $key ] ?? '';
			if ( ! is_string( $value ) || strlen( $value ) > $limit || preg_match( '/[\x00-\x1f\x7f]/', $value ) ) {
				throw new \InvalidArgumentException();
			}
			$out[ $key ] = $value;
		}
		if ( $draft && '' !== $out['url'] ) {
			$out['url'] = sanitize_url( $out['url'], array( 'https' ) );
		}
		$guard = $input['guard'] ?? null;
		if ( ! is_array( $guard ) || ! is_bool( $guard['enabled'] ?? null ) ) {
			throw new \InvalidArgumentException();
		}
		$out['guard'] = array( 'enabled' => $guard['enabled'] );
		foreach ( array( 'limit', 'window', 'duration' ) as $key ) {
			if ( ! is_int( $guard[ $key ] ?? null ) ) {
				throw new \InvalidArgumentException();
			}
			$out['guard'][ $key ] = $guard[ $key ];
		}
		foreach ( array(
			'rights' => wp_roles()->get_names(),
			'routes' => Notifications::events(),
		) as $key => $known ) {
			if ( ! is_array( $input[ $key ] ?? null ) ) {
				throw new \InvalidArgumentException();
			}
			$allowed     = 'rights' === $key ? self::GRANTS : array( 'email', 'webhook' );
			$out[ $key ] = array();
			foreach ( array_intersect_key( $input[ $key ], $known ) as $name => $values ) {
				$out[ $key ][ $name ] = self::selection( $values, $allowed );
			}
		}
		return $out;
	}

	/** Dispatch the nonce-protected administrator request.
	 *
	 * @throws \InvalidArgumentException On malformed request data.
	 * @throws \RuntimeException When the draft cannot be saved.
	 * @throws \DomainException When the operation cannot complete safely.
	 */
	public static function handle() {
		check_ajax_referer( 'fw_setup', 'nonce' );
		if ( ! Delegations::admin() || 'POST' !== sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) {
			wp_send_json_error( esc_html_x( 'Access denied.', 'Setup wizard', 'filewarden' ), 403 );
		}
		$op = sanitize_key( wp_unslash( $_POST['op'] ?? '' ) );
		try {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Bounded object decoded before operation-specific validation.
			$json = wp_unslash( $_POST['data'] ?? '{}' );
			if ( ! is_string( $json ) || strlen( $json ) > 262144 || ! str_starts_with( ltrim( $json ), '{' ) ) {
				throw new \InvalidArgumentException();
			}
			$data   = json_decode( $json, true, 16, JSON_THROW_ON_ERROR );
			$result = true;
			switch ( $op ) {
				case 'draft':
					$draft = self::choices( $data, true );
					if ( ! update_user_option( get_current_user_id(), self::DRAFT, wp_slash( $draft ) ) && get_user_option( self::DRAFT ) !== $draft ) {
						throw new \RuntimeException();
					}
					delete_user_option( get_current_user_id(), 'fw_setup_draft' );
					break;
				case 'verify':
					$result = self::verify( $data['path'] ?? '' );
					break;
				case 'preflight':
					self::check_database();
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
					$choices = self::choices( $data, false );
					BackupJobs::exclusive( static fn() => self::commit( $choices ) );
					delete_user_option( get_current_user_id(), self::DRAFT );
					delete_option( 'filewarden_first_setup' );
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
			if ( in_array( $op, array( 'apply', 'preflight' ), true ) ) {
				$issue = self::application_issue( $error );
				wp_send_json_error( $issue->feedback(), 400 );
			}
			wp_send_json_error( $error instanceof \DomainException ? $error->getMessage() : esc_html_x( 'Could not complete the operation. Check the path, server permissions and settings.', 'Setup wizard', 'filewarden' ), 400 );
		}
	}

	/** Translate known failures without disclosing raw exception details.
	 *
	 * @param \Throwable $error Application failure.
	 * @return SetupIssue Safe feedback.
	 */
	private static function application_issue( $error ) {
		if ( $error instanceof SetupIssue ) {
			return $error;
		}
		if ( $error instanceof OptionsTableUnavailable ) {
			$engines = self::conversion_engines();
			return new SetupIssue(
				$engines ? _x( 'The WordPress options table must use InnoDB before FileWarden can save these settings. Review the conversion here to continue.', 'Setup wizard', 'filewarden' ) : _x( 'FileWarden needs a WordPress options table using InnoDB to save these settings. Open Diagnostics to check the database.', 'Setup wizard', 'filewarden' ),
				title: _x( 'Database · WordPress options', 'Setup wizard', 'filewarden' ),
				diagnostic: true,
				conversion: $engines
			);
		}
		return new SetupIssue( _x( 'The server could not save the settings. Run Diagnostics before trying again.', 'Setup wizard', 'filewarden' ), diagnostic: true );
	}

	// phpcs:disable WordPress.Security.EscapeOutput -- SetupIssue text is passed as JSON and HTML escaped by the wizard.
	/** Check the database before asking the administrator to configure the rest of the site.
	 *
	 * @throws SetupIssue When database work must be completed first.
	 */
	private static function check_database() {
		if ( get_option( BackupJobs::BARRIER ) || get_option( DatabaseUpgrade::CHECKPOINT ) ) {
			throw new SetupIssue( _x( 'Finish the backup, restore or database maintenance before applying your settings again.', 'Setup wizard', 'filewarden' ), diagnostic: true );
		}
		try {
			Repository::require_transactions();
		} catch ( \RuntimeException $error ) {
			throw new SetupIssue( _x( 'FileWarden needs its database tables to be present and use InnoDB. Open Diagnostics to verify them.', 'Setup wizard', 'filewarden' ), title: _x( 'Database · FileWarden tables', 'Setup wizard', 'filewarden' ), diagnostic: true );
		}
		self::guard_pending_conversion();
		LibraryActions::require_options_table();
	}

	/** Expose only logical names and engines to an administrator who can use the helper.
	 *
	 * @return array Engine list when the helper applies.
	 */
	private static function conversion_engines() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return array();
		}
		$pending = get_option( WordPressTables::CHECKPOINT );
		if ( $pending && ( ! is_array( $pending ) || true !== ( $pending['options_only'] ?? false ) || (int) ( $pending['owner'] ?? 0 ) !== get_current_user_id() ) ) {
			return array();
		}
		try {
			$engines = WordPressTables::status( false, true )['engines'];
			return 'myisam' === $engines['options'] || $pending ? $engines : array();
		} catch ( \RuntimeException $error ) {
			return array();
		}
	}

	/** Guide the operator back to the existing, resumable conversion.
	 *
	 * @throws SetupIssue When a conversion is pending.
	 */
	private static function guard_pending_conversion() {
		if ( ! get_option( WordPressTables::CHECKPOINT ) ) {
			return;
		}
		$engines = self::conversion_engines();
		throw new SetupIssue(
			$engines ? _x( 'Resume the WordPress table conversion, then check the database again.', 'Setup wizard', 'filewarden' ) : _x( 'A WordPress table conversion is pending. Open Diagnostics before continuing.', 'Setup wizard', 'filewarden' ),
			title: _x( 'Database prerequisites', 'Setup wizard', 'filewarden' ),
			diagnostic: true,
			conversion: $engines
		);
	}
	// phpcs:enable WordPress.Security.EscapeOutput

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

	// phpcs:disable WordPress.Security.EscapeOutput -- Structured issue strings are JSON data; the wizard escapes them before inserting any HTML.
	/** Validate all choices before committing the site configuration.
	 *
	 * @param array $s Validated configuration choices.
	 * @throws SetupIssue When the operation cannot complete safely.
	 */
	private static function apply( $s ) {
		if ( true !== ( $s['mode'] ?? false ) ) {
			throw new SetupIssue( _x( 'Select FileWarden WordPress as the installation mode.', 'Setup wizard', 'filewarden' ), 'installation' );
		}
		if ( ! in_array( $s['store'] ?? '', array( 'custom', 'managed' ), true ) ) {
			throw new SetupIssue( _x( 'Choose a storage location.', 'Setup wizard', 'filewarden' ), 'storage' );
		}
		if ( get_option( BackupJobs::BARRIER ) || get_option( DatabaseUpgrade::CHECKPOINT ) ) {
			throw new SetupIssue( _x( 'Finish the backup, restore or database maintenance before applying your settings again.', 'Setup wizard', 'filewarden' ), diagnostic: true );
		}
		self::guard_pending_conversion();
		$custom = 'custom' === $s['store'];
		if ( defined( 'FILEWARDEN_STORAGE_DIR' ) && ! $custom ) {
			throw new SetupIssue( _x( 'The path is fixed in wp-config.php.', 'Setup wizard', 'filewarden' ), 'storage' );
		}
		$path = '';
		if ( $custom ) {
			try {
				$path = self::verify( $s['path'] );
			} catch ( \DomainException $error ) {
				throw new SetupIssue( $error->getMessage(), 'storage', 'path' );
			}
		}
		$clear = $custom && true === $s['clear'];
		if ( $clear && ( empty( $s['clearConfirmed'] ) || empty( $s['finalConfirmed'] ) ) ) {
			throw new SetupIssue( _x( 'Confirm the unencrypted storage choice.', 'Setup wizard', 'filewarden' ), 'storage', 'clear' );
		}
		$current = self::path();
		if ( ( $current ? realpath( $current ) : '' ) !== $path ) {
			$old = $current;
			if ( ! $current ) {
				try {
					$occupied = StorageMigration::occupied();
				} catch ( \Throwable $error ) {
					$occupied = true;
				}
				if ( $occupied ) {
					throw new SetupIssue( _x( 'Current storage contains files. Use backup and restore to change locations.', 'Setup wizard', 'filewarden' ), 'storage' );
				}
			} elseif ( file_exists( $old ) ) {
				foreach ( new \DirectoryIterator( $old ) as $item ) {
					if ( preg_match( '/^[a-f0-9]{64}(?:\.bin)?$/D', $item->getFilename() ) || ( 'backups' === $item->getFilename() && count( scandir( $item->getPathname() ) ) > 2 ) ) {
						throw new SetupIssue( _x( 'Current storage contains files. Use backup and restore to change locations.', 'Setup wizard', 'filewarden' ), 'storage' );
					}
				}
			} elseif ( $current ) {
				throw new SetupIssue( _x( 'The current folder must be accessible before changing locations.', 'Setup wizard', 'filewarden' ), 'storage', diagnostic: true );
			}
			if ( $custom && array_diff( scandir( $path ), array( '.', '..' ) ) ) {
				throw new SetupIssue( _x( 'Choose a new, empty folder dedicated to FileWarden.', 'Setup wizard', 'filewarden' ), 'storage', 'path' );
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
				throw new SetupIssue( _x( 'Check the temporary blocking parameters.', 'Setup wizard', 'filewarden' ), 'protection', $key );
			}
			$rule[ $key ] = $value;
		}
		$previous_formats = ImportPolicy::unrestricted( true );
		if ( $s['formats'] && ! $previous_formats && true !== ( $s['formatsConfirmed'] ?? false ) ) {
			throw new SetupIssue( _x( 'Confirm that you want to allow additional file types.', 'Setup wizard', 'filewarden' ), 'formats', 'formats' );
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
				throw new SetupIssue( _x( 'Enter a valid public HTTPS URL.', 'Setup wizard', 'filewarden' ), 'notifications', 'url' );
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
			self::check_encrypted_storage( $path );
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

	/** Verify the chosen encrypted backend before writing the settings.
	 *
	 * @param string $path Verified custom path, or empty for managed storage.
	 * @throws SetupIssue When storage cannot be prepared safely.
	 */
	private static function check_encrypted_storage( $path ) {
		try {
			$backend = new ManagedStorage( $path ? new StorageService( $path, self::$roots, true ) : null );
			$backend->root();
			$backend->key( str_repeat( '0', 64 ), true );
		} catch ( StorageCheckFailed $error ) {
			$message = match ( $error->reason ) {
				'migration' => __( 'Your encrypted files need to be migrated. Open Storage and security to copy and verify them before resuming file operations.', 'filewarden' ),
				'identity', 'space' => StorageMigrationConsole::message( $error ),
				'https'       => _x( 'FileWarden could not confirm through HTTPS that the storage directory is inaccessible from the Internet. Check the site HTTPS configuration and the server rules for this directory.', 'Setup wizard', 'filewarden' ),
				'sodium'      => __( 'Enable the PHP Sodium extension for this site, then reload this page.', 'filewarden' ),
				'directory'   => _x( 'The managed storage directory is invalid. Ask your host to check its location and make sure it is a regular directory.', 'Setup wizard', 'filewarden' ),
				'permissions' => __( 'PHP cannot create or write the FileWarden storage directory. Check permissions for the WordPress uploads directory with your host.', 'filewarden' ),
				'key'         => _x( 'The encryption key could not be verified. Run Diagnostics and check your WordPress backup before changing the storage.', 'Setup wizard', 'filewarden' ),
				default       => _x( 'Private storage is unavailable. Check the path and permissions.', 'Setup wizard', 'filewarden' ),
			};
			$title = 'https' === $error->reason ? _x( 'HTTPS check inconclusive', 'Setup wizard', 'filewarden' ) : '';
			throw new SetupIssue( $message, 'storage', title: $title, diagnostic: true );
		} catch ( \Throwable $error ) {
			throw new SetupIssue( _x( 'Private storage is unavailable. Check the path and permissions.', 'Setup wizard', 'filewarden' ), 'storage', diagnostic: true );
		}
	}
	// phpcs:enable WordPress.Security.EscapeOutput
}
