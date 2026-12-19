<?php
/** Site-local event notifications.
 *
 * @package FileWarden
 */

namespace FileWarden;

/** Deliver authorized manager notices outside the public request. */
final class Notifications {
	const OPTION = 'filewarden_notification_channels';
	const HOOK   = 'filewarden_deliver_notification';

	/** Register admin and deferred delivery handlers. */
	public static function register() {
		add_action( self::HOOK, array( self::class, 'deliver' ), 10, 4 );
		add_action( 'admin_post_filewarden_channels', array( self::class, 'submit' ) );
	}

	/** User-facing event names. */
	public static function events() {
		return array(
			'receive.files_received'   => __( 'New files received', 'filewarden' ),
			'receive.capacity_reached' => __( 'Deposit capacity reached', 'filewarden' ),
			'send.limit_reached'       => __( 'Share access limit reached', 'filewarden' ),
		);
	}

	/** Resolve site-local settings. */
	public static function config() {
		return get_option( self::OPTION, array() ) + array(
			'email'      => true,
			'webhook'    => false,
			'url'        => '',
			'secret'     => '',
			'routes'     => array( 'receive.files_received' => array( 'email' ) ),
			'appearance' => null,
		);
	}

	/** Schedule one submission after the business operation has committed.
	 *
	 * @param string $type Event type.
	 * @param string $id Resource UUID.
	 * @param array  $row Current resource.
	 * @param int    $count Files in this submission.
	 */
	public static function queue( $type, $id, $row, $count = 0 ) {
		$c    = self::config();
		$data = array( 'resource_id' => $id );
		if ( 'receive.files_received' === $type ) {
			$data['file_count'] = $count;
		}
		$event = array(
			'id'        => wp_generate_uuid4(),
			'type'      => $type,
			'timestamp' => gmdate( 'c' ),
			'data'      => $data,
		);
		foreach ( $c['routes'][ $type ] ?? array() as $channel ) {
			if ( empty( $c[ $channel ] ) || ( 'email' === $channel && str_starts_with( $type, 'receive.' ) && empty( $row['notify'] ) ) ) {
				continue;
			}
			$context = array(
				'owner'       => (int) ( $row['owner'] ?? 0 ),
				'destination' => hash( 'sha256', $c['url'] ),
			);
			wp_schedule_single_event( time() + 1, self::HOOK, array( $event, $channel, $context, 0 ) );
		}
	}

	/** Build the interoperable Standard Webhooks v1 signature.
	 *
	 * @param string $id Message ID.
	 * @param int    $time Attempt timestamp.
	 * @param string $body Exact serialized bytes.
	 * @param string $secret Base64-encoded signing key without the presentation prefix.
	 */
	public static function signature( $id, $time, $body, $secret ) {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- Standard Webhooks v1 uses base64 for signatures and key material.
		return 'v1,' . base64_encode( hash_hmac( 'sha256', $id . '.' . $time . '.' . $body, base64_decode( $secret, true ), true ) );
	}

	/** Send one signed webhook attempt.
	 *
	 * @param array $c Settings.
	 * @param array $event Minimal event envelope.
	 */
	private static function post( $c, $event ) {
		if ( ! $c['secret'] || 'https' !== wp_parse_url( $c['url'], PHP_URL_SCHEME ) || ! wp_http_validate_url( $c['url'] ) ) {
			return false;
		}
		$time     = time();
		$body     = wp_json_encode( $event );
		$response = wp_safe_remote_post(
			$c['url'],
			array(
				'redirection'         => 0,
				'timeout'             => 5,
				'limit_response_size' => 1024,
				'headers'             => array(
					'Content-Type'      => 'application/json',
					'webhook-id'        => $event['id'],
					'webhook-timestamp' => (string) $time,
					'webhook-signature' => self::signature( $event['id'], $time, $body, $c['secret'] ),
				),
				'body'                => $body,
			)
		);
		$status   = wp_remote_retrieve_response_code( $response );
		return $status >= 200 && $status < 300;
	}

	/** Deliver only still-enabled events and preserve their identity across retries.
	 *
	 * @param array  $event Public payload.
	 * @param string $channel Transport.
	 * @param array  $context Private delivery routing.
	 * @param int    $attempt Retry index.
	 */
	public static function deliver( $event, $channel, $context, $attempt ) {
		$c    = self::config();
		$type = $event['type'];
		if ( empty( $c[ $channel ] ) || ! in_array( $channel, $c['routes'][ $type ] ?? array(), true ) ) {
			return;
		}
		if ( 'webhook' === $channel ) {
			if ( ! hash_equals( $context['destination'], hash( 'sha256', $c['url'] ) ) ) {
				return;
			}
			$ok = self::post( $c, $event );
		} else {
			$receive = str_starts_with( $type, 'receive.' );
			$row     = json_decode( (string) get_option( ( $receive ? Receive::PREFIX : Send::PREFIX ) . $event['data']['resource_id'], '' ), true );
			$user    = get_userdata( $context['owner'] );
			if ( ! $row || ! $user || (int) ( $row['owner'] ?? 0 ) !== (int) $user->ID || ( $receive && empty( $row['notify'] ) ) || ( ! ( in_array( 'administrator', $user->roles, true ) && $user->has_cap( 'filewarden_manage_settings' ) ) && ! Delegations::allows( $receive ? 'receive' : 'send', $user ) ) ) {
				return;
			}
			$title     = 'receive.files_received' === $type && 1 === (int) ( $event['data']['file_count'] ?? 0 ) ? __( 'New file received', 'filewarden' ) : self::events()[ $type ];
			$recipient = $receive && ! empty( $row['notify_email'] ) ? $row['notify_email'] : $user->user_email;
			$ok        = is_email( $recipient ) && wp_mail( $recipient, self::subject( $title ), self::email( $c, $title, $row['title'], $event['data']['file_count'] ?? 0, $receive, $event['data']['resource_id'] ), array( 'Content-Type: text/html; charset=UTF-8' ) );
		}
		$delays = array( 60, 300, 1800, 7200, 86400 );
		if ( ! $ok && isset( $delays[ $attempt ] ) ) {
			wp_schedule_single_event( time() + $delays[ $attempt ] + wp_rand( 0, 15 ), self::HOOK, array( $event, $channel, $context, $attempt + 1 ) );
		}
		( new AuditService() )->record( $channel . ( $ok ? '_accepted' : '_failed' ) );
	}

	/** Build the subject from the site identity and event.
	 *
	 * @param string $title Event label.
	 */
	public static function subject( $title ) {
		$name = sanitize_text_field( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
		return '[' . ( $name ? $name : 'FileWarden' ) . '] ' . $title;
	}

	/** Render the mail and its admin preview with the same template.
	 *
	 * @param array  $config Settings.
	 * @param string $title Event label.
	 * @param string $resource_name Deposit or share title.
	 * @param int    $count Number of files.
	 * @param bool   $receive Receive management destination.
	 * @param string $id Optional resource identifier for an authenticated management link.
	 */
	public static function email( $config, $title, $resource_name, $count, $receive, $id = '' ) {
		$a           = $config['appearance'] ?? FrontendAppearance::current();
		$p           = array_map( 'sanitize_hex_color', $a['colors'] );
		$logo_width  = 34;
		$logo_height = 34;
		try {
			$logo = FrontendAppearance::logo_url( $a['logo_id'] );
			$meta = $a['logo_id'] ? wp_get_attachment_metadata( $a['logo_id'] ) : array();
			if ( ! empty( $meta['width'] ) && ! empty( $meta['height'] ) ) {
				$scale       = min( 96 / $meta['width'], 34 / $meta['height'] );
				$logo_width  = max( 1, (int) round( $meta['width'] * $scale ) );
				$logo_height = max( 1, (int) round( $meta['height'] * $scale ) );
			}
		} catch ( \Exception $error ) {
			$logo = FrontendAppearance::logo_url();
		}
		$brand = '';
		if ( $a['show_logo'] ) {
			$brand .= '<td valign="middle" style="vertical-align:middle"><img alt="" style="display:block;border:0" width="' . esc_attr( $logo_width ) . '" height="' . esc_attr( $logo_height ) . '" src="' . esc_url( $logo ) . '"></td>';
		}
		if ( $a['show_name'] ) {
			$brand .= '<td valign="middle" style="vertical-align:middle;padding-left:' . ( $a['show_logo'] ? '8px' : '0' ) . ';font: bold 16px/20px Arial,sans-serif"><b>' . esc_html( $a['name'] ) . '</b></td>';
		}
		$count  = (int) $count;
		$area   = $receive ? 'Receive' : 'Send';
		$cta    = $receive ? ( $count ? __( 'View received files', 'filewarden' ) : __( 'Manage deposit', 'filewarden' ) ) : __( 'Manage share', 'filewarden' );
		$url    = admin_url( 'admin.php?page=filewarden-' . ( $receive ? 'receive' : 'send' ) . ( $receive && wp_is_uuid( $id, 4 ) ? '#files-' . $id : '' ) );
		$layout = 'role="presentation" cellpadding="0" cellspacing="0" border="0"';
		$body   = '<table ' . $layout . ' width="100%" data-mail-background style="background-color:' . $p['background'] . ';font:16px/1.5 Arial,sans-serif"><tr><td align="center" style="padding:24px 12px">';
		$body  .= '<!--[if mso]><table role="presentation" width="530" align="center"><tr><td><![endif]-->';
		$body  .= '<table ' . $layout . ' width="100%" data-mail-card style="font-family:Arial,sans-serif;max-width:530px;background-color:' . $p['surface'] . ';color:' . $p['text'] . ';border:1px solid ' . $p['border'] . ';border-top:4px solid ' . $p['button'] . ';border-radius:14px">';
		if ( $brand ) {
			$body .= '<tr><td style="font-family:Arial,sans-serif;padding:16px 24px;border-bottom:1px solid ' . $p['border'] . '"><table ' . $layout . ' style="border-collapse:collapse"><tr>' . $brand . '</tr></table></td></tr>';
		}
		$body .= '<tr><td style="font-family:Arial,sans-serif;padding:24px"><small>' . esc_html( $area ) . '</small><h2 style="margin:6px 0 18px;font-size:23px">' . esc_html( $title ) . '</h2>';
		$body .= '<table ' . $layout . ' width="100%" data-mail-detail style="background-color:' . $p['background'] . ';border-radius:8px"><tr><td style="padding:10px 12px">' . esc_html( $receive ? __( 'Deposit', 'filewarden' ) : __( 'Share name', 'filewarden' ) ) . '</td><td align="right" style="padding:10px 12px"><strong>' . esc_html( $resource_name ) . '</strong></td></tr>';
		if ( $count ) {
			$body .= '<tr><td style="padding:10px 12px">' . esc_html__( 'Files received in this submission', 'filewarden' ) . '</td><td align="right" style="padding:10px 12px"><strong>' . esc_html( number_format_i18n( $count ) ) . '</strong></td></tr>';
		}
		$body .= '</table></td></tr><tr><td align="center" style="padding:0 20px 24px">';
		// Classic Outlook draws rounded buttons with Word's vector renderer.
		$body .= '<!--[if mso]><v:roundrect xmlns:v="urn:schemas-microsoft-com:vml" xmlns:w="urn:schemas-microsoft-com:office:word" href="' . esc_url( $url ) . '" style="height:36pt;width:192pt;v-text-anchor:middle" arcsize="20%" stroked="f" fillcolor="' . $p['button'] . '"><w:anchorlock/><center style="font: bold 12pt Arial;color:' . $p['button_text'] . '">' . esc_html( $cta ) . '</center></v:roundrect><![endif]-->';
		$body .= '<!--[if !mso]><!--><table ' . $layout . ' align="center"><tr><td data-mail-button bgcolor="' . $p['button'] . '" style="border-radius:10px"><a style="display:inline-block;padding:12px 20px;background-color:' . $p['button'] . ';color:' . $p['button_text'] . ';border-radius:10px;font-weight:bold;text-decoration:none" href="' . esc_url( $url ) . '">' . esc_html( $cta ) . '</a></td></tr></table><!--<![endif]--></td></tr>';
		$body .= '<tr><td align="center" style="font-family:Arial,sans-serif;font-size:12px;padding:12px;border-top:1px solid ' . $p['border'] . '">' . esc_html__( 'Automatic notification', 'filewarden' ) . ' · ' . esc_html( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ) . '</td></tr></table>';
		return $body . '<!--[if mso]></td></tr></table><![endif]--></td></tr></table>';
	}

	/** Validate the admin form and perform the chosen test or save.
	 *
	 * @throws \DomainException Caught locally for invalid destinations.
	 */
	public static function submit() {
		if ( ! Delegations::admin() ) {
			wp_die( '', '', 403 );
		}
		check_admin_referer( 'fw-notifications' );
		$c      = self::config();
		$before = $c;
		$op     = sanitize_key( wp_unslash( $_POST['operation'] ?? '' ) );
		$design = isset( $_POST['design'] );
		$ok     = true;
		try {
			if ( $design ) {
				$c['appearance'] = null;
				if ( isset( $_POST['custom'] ) ) {
					$a               = FrontendAppearance::defaults();
					$a['preset']     = sanitize_key( wp_unslash( $_POST['palette'] ?? '' ) );
					$a['name']       = sanitize_text_field( wp_unslash( $_POST['brand'] ?? '' ) );
					$a['show_logo']  = isset( $_POST['show_logo'] );
					$a['show_name']  = isset( $_POST['show_name'] );
					$a['logo_id']    = absint( $_POST['logo_id'] ?? 0 );
					$a['colors']     = FrontendAppearance::presets()[ $a['preset'] ] ?? array_map( 'sanitize_hex_color', (array) wp_unslash( $_POST['colors'] ?? array() ) );
					$c['appearance'] = FrontendAppearance::validate( $a );
					FrontendAppearance::logo_url( $a['logo_id'], true );
				}
			} else {
				$c['email']   = isset( $_POST['email'] );
				$c['webhook'] = isset( $_POST['webhook'] );
				$url          = $c['webhook'] ? esc_url_raw( wp_unslash( $_POST['url'] ?? '' ), array( 'https' ) ) : $c['url'];
				if ( ( $c['webhook'] || $url ) && ( 'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) || ! wp_http_validate_url( $url ) ) ) {
					throw new \DomainException();
				}
				if ( $url !== $c['url'] || ! $c['secret'] ) {
					// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- Interoperable signing key representation.
					$c['secret'] = base64_encode( random_bytes( 32 ) );
				}
				$c['url'] = $url;
				foreach ( array_keys( self::events() ) as $type ) {
					$field                = 'route_' . str_replace( '.', '_', $type );
					$c['routes'][ $type ] = array_values( array_intersect( array( 'email', 'webhook' ), array_map( 'sanitize_key', (array) wp_unslash( $_POST[ $field ] ?? array() ) ) ) );
				}
			}
			if ( 'save' === $op ) {
				$hook_routes = static fn( $config ) => array_keys( array_filter( $config['routes'], static fn( $channels ) => in_array( 'webhook', $channels, true ) ) );
				$changed     = $before['webhook'] !== $c['webhook'] || $before['url'] !== $c['url'] || $hook_routes( $before ) !== $hook_routes( $c );
				LibraryActions::options_transaction(
					array( self::OPTION ),
					static function () use ( $c, $changed ) {
						if ( ! update_option( self::OPTION, $c, false ) && get_option( self::OPTION ) !== $c ) {
							throw new \RuntimeException();
						}
						( new AuditService() )->record( $changed ? 'webhook_configuration_changed' : 'notifications_updated' );
					}
				);
			} elseif ( 'email' === $op ) {
				$title = __( 'New files received', 'filewarden' );
				$ok    = wp_mail( wp_get_current_user()->user_email, self::subject( $title ), self::email( $c, $title, __( 'Sample deposit', 'filewarden' ), 3, true ), array( 'Content-Type: text/html; charset=UTF-8' ) );
			} elseif ( 'webhook' === $op && $c['webhook'] && hash_equals( self::config()['url'], $c['url'] ) ) {
				$ok = self::post(
					$c,
					array(
						'type'      => 'notification.test',
						'id'        => wp_generate_uuid4(),
						'timestamp' => gmdate( 'c' ),
						'data'      => (object) array(),
					)
				);
			} else {
				$ok = false;
			}
			if ( in_array( $op, array( 'email', 'webhook' ), true ) ) {
				( new AuditService() )->record( $op . ( $ok ? '_test_accepted' : '_test_failed' ) );
			}
		} catch ( \Throwable $error ) {
			$ok = false;
		}
		set_transient( 'filewarden_notification_result_' . get_current_user_id(), $ok ? ( 'save' === $op ? 'saved' : 'tested' ) : 'failed', 60 );
		wp_safe_redirect( admin_url( 'admin.php?page=filewarden-settings' . ( $design ? '&fw_notice_design=1' : '' ) . '#fw-settings-notifications' ) );
		exit;
	}

	/** Render settings for site administrators. */
	public static function settings() {
		if ( Delegations::admin() ) {
			NotificationConsole::render( self::config() );
		}
	}
}
