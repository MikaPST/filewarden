<?php
/** Notification channel and mail appearance controls.
 *
 * @package FileWarden
 */

namespace FileWarden;

/** Administrator notification settings. */
final class NotificationConsole {
	/** Render the selected notification tab.
	 *
	 * @param array $c Settings.
	 */
	public static function render( $c ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only tab selection.
		$design = isset( $_GET['fw_notice_design'] );
		$url    = admin_url( 'admin.php?page=filewarden-settings' );
		echo '<section class="fw-settings-panel" id="fw-settings-notifications"><h2 tabindex="-1"><span class="fw-action-icon fw-icon-bell" aria-hidden="true"></span>' . esc_html__( 'Notifications', 'filewarden' ) . '</h2><nav class="fw-tabs">';
		foreach ( array( __( 'Channels and events', 'filewarden' ), __( 'Customize emails', 'filewarden' ) ) as $i => $label ) {
			echo '<a ' . ( (bool) $i === $design ? 'aria-current="page"' : '' ) . ' href="' . esc_url( ( $i ? add_query_arg( 'fw_notice_design', 1, $url ) : $url ) . '#fw-settings-notifications' ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</nav>';
		$key    = 'filewarden_notification_result_' . get_current_user_id();
		$result = get_transient( $key );
		if ( $result ) {
			delete_transient( $key );
			$messages = array(
				'saved'  => __( 'Changes saved.', 'filewarden' ),
				'tested' => __( 'Test accepted by the delivery service.', 'filewarden' ),
				'failed' => __( 'Check the settings and save the channel before testing.', 'filewarden' ),
			);
			Notice::show( $messages[ $result ], 'failed' === $result ? 'error' : 'success' );
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="filewarden_channels">';
		wp_nonce_field( 'fw-notifications' );
		if ( $design ) {
			self::appearance( $c );
		} else {
			self::channels( $c );
		}
		echo '<p><button class="button button-primary" name="operation" value="save">' . esc_html__( 'Save settings', 'filewarden' ) . '</button></p></form></section>';
	}

	/** Render routing and test controls.
	 *
	 * @param array $c Settings.
	 */
	private static function channels( $c ) {
		echo '<h3><i aria-hidden="true" class="fw-action-icon fw-icon-radio"></i> ' . esc_html__( 'Notification channels', 'filewarden' ) . '</h3><div class="fw-channel-grid"><section class="fw-channel"><label><span class="dashicons dashicons-email-alt" aria-hidden="true"></span>' . esc_html__( 'WordPress email', 'filewarden' ) . '<input type="checkbox" name="email"' . checked( $c['email'], true, false ) . '></label><p>' . esc_html__( 'Uses the email service configured in WordPress.', 'filewarden' ) . '</p><div class="fw-test-recipient"><strong>' . esc_html__( 'Test recipient', 'filewarden' ) . '</strong><span>' . esc_html( wp_get_current_user()->user_email ) . '</span></div><button class="button fw-secondary" name="operation" value="email"><span class="dashicons dashicons-email" aria-hidden="true"></span>' . esc_html__( 'Send me a test email', 'filewarden' ) . '</button></section><section class="fw-channel"><label><span class="dashicons dashicons-admin-links" aria-hidden="true"></span>Webhook<input type="checkbox" name="webhook"' . checked( $c['webhook'], true, false ) . '></label><p>' . esc_html__( 'Send selected events to an external service.', 'filewarden' ) . '</p><div data-fw-hook-fields><label for="fw-hook-url">' . esc_html__( 'Destination URL (HTTPS)', 'filewarden' ) . '</label><input id="fw-hook-url" type="url" name="url" value="' . esc_attr( $c['url'] ) . '" autocomplete="off" aria-describedby="fw-hook-help"><small id="fw-hook-help" data-off="' . esc_attr__( 'Enable Webhook to enter the destination address.', 'filewarden' ) . '">' . esc_html__( 'Enter the HTTPS address supplied by the receiving service and save before testing.', 'filewarden' ) . '</small>';
		if ( $c['url'] && $c['secret'] ) {
			echo '<details><summary>' . esc_html__( 'Webhook signing key', 'filewarden' ) . '</summary><code>' . esc_html( 'whsec_' . $c['secret'] ) . '</code> <button type="button" class="button fw-secondary" data-copy-secret>' . esc_html__( 'Copy', 'filewarden' ) . '</button><output aria-live="polite"></output></details><button class="button fw-secondary" name="operation" value="webhook">' . esc_html__( 'Test webhook', 'filewarden' ) . '</button>';
		}
		echo '</div></section></div><h3><i aria-hidden="true" class="fw-action-icon fw-icon-bolt"></i> ' . esc_html__( 'Events', 'filewarden' ) . '</h3><table class="widefat striped fw-event-table"><thead><tr><th>' . esc_html__( 'Event', 'filewarden' ) . '</th><th>E-mail</th><th>Webhook</th></tr></thead><tbody>';
		foreach ( Notifications::events() as $type => $label ) {
			$label = ( str_starts_with( $type, 'send.' ) ? 'Send · ' : 'Receive · ' ) . $label;
			echo '<tr><th scope="row">' . esc_html( $label ) . '</th>';
			foreach ( array( 'email', 'webhook' ) as $channel ) {
				echo '<td><input type="checkbox" name="route_' . esc_attr( str_replace( '.', '_', $type ) ) . '[]" value="' . esc_attr( $channel ) . '" aria-label="' . esc_attr( $label . ' · ' . $channel ) . '"' . checked( in_array( $channel, $c['routes'][ $type ] ?? array(), true ), true, false ) . '></td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table>';
	}

	/** Render branding and a preview of the same sample sent by the test button.
	 *
	 * @param array $c Settings.
	 */
	private static function appearance( $c ) {
		$a       = $c['appearance'] ?? FrontendAppearance::current();
		$presets = FrontendAppearance::presets();
		echo '<input type="hidden" name="design" value="1"><div class="fw-mail-layout"><div><p><label><input type="checkbox" name="custom"' . checked( null !== $c['appearance'], true, false ) . '> ' . esc_html__( 'Use a separate email appearance', 'filewarden' ) . '</label></p><p>' . esc_html__( 'Emails follow the public appearance by default.', 'filewarden' ) . '</p><fieldset class="fw-appearance" data-fw-mail-custom><label>' . esc_html__( 'Public name', 'filewarden' ) . '<input name="brand" maxlength="64" value="' . esc_attr( $a['name'] ) . '"></label><h3>' . esc_html__( 'Color palette', 'filewarden' ) . '</h3><div class="fw-appearance-presets">';
		AppearanceConsole::palette_buttons( $a );
		echo '</div><input type="hidden" name="palette" value="' . esc_attr( $a['preset'] ) . '"><div data-fw-mail-colors>';
		foreach ( $a['colors'] as $name => $color ) {
			echo '<label>' . esc_html( AppearanceConsole::color_labels()[ $name ] ?? $name ) . '<input type="color" name="colors[' . esc_attr( $name ) . ']" value="' . esc_attr( $color ) . '"></label>';
		}
		echo '</div><input name="logo_id" type="hidden" value="' . esc_attr( $a['logo_id'] ) . '"><button class="button fw-secondary" type="button" data-fw-mail-logo>' . esc_html__( 'Choose logo', 'filewarden' ) . '</button> <button class="button fw-secondary" type="button" data-fw-mail-reset>' . esc_html__( 'Use FileWarden logo', 'filewarden' ) . '</button>';
		foreach ( array(
			'show_logo' => __( 'Show the logo', 'filewarden' ),
			'show_name' => __( 'Show the name', 'filewarden' ),
		) as $key => $label ) {
			echo '<label><input type="checkbox" name="' . esc_attr( $key ) . '"' . checked( $a[ $key ], true, false ) . '> ' . esc_html( $label ) . '</label>';
		}
		echo '</fieldset></div><div><h3>' . esc_html__( 'Preview', 'filewarden' ) . '</h3>';
		$custom_preview                            = $c;
		$custom_preview['appearance']              = $a;
		$custom_preview['appearance']['show_logo'] = true;
		$custom_preview['appearance']['show_name'] = true;
		$preview                                   = Notifications::email( $custom_preview, __( 'New files received', 'filewarden' ), __( 'Sample deposit', 'filewarden' ), 3, true );
		$public                                    = Notifications::email( array( 'appearance' => null ), __( 'New files received', 'filewarden' ), __( 'Sample deposit', 'filewarden' ), 3, true );
		echo '<div class="fw-mail-window"><div class="fw-mail-bar"><span class="dashicons dashicons-email-alt" aria-hidden="true"></span> ' . esc_html__( 'Inbox', 'filewarden' ) . '</div><div class="fw-mail-envelope"><strong>' . esc_html( Notifications::subject( __( 'New files received', 'filewarden' ) ) ) . '</strong><div>' . esc_html( get_bloginfo( 'name' ) ) . '</div><small>' . esc_html__( 'Test recipient', 'filewarden' ) . ' · ' . esc_html( wp_get_current_user()->user_email ) . '</small></div>';
		echo '<iframe title="' . esc_attr__( 'Preview', 'filewarden' ) . '" sandbox="allow-same-origin" class="fw-mail-preview" data-presets="' . esc_attr( wp_json_encode( $presets ) ) . '" data-template="' . esc_attr( $preview ) . '" data-public="' . esc_attr( $public ) . '" data-default-logo="' . esc_url( FrontendAppearance::logo_url() ) . '" srcdoc="' . esc_attr( $c['appearance'] ? Notifications::email( $c, __( 'New files received', 'filewarden' ), __( 'Sample deposit', 'filewarden' ), 3, true ) : $public ) . '"></iframe></div><div class="fw-example-action"><button class="button fw-button-accent" name="operation" value="email"><span class="dashicons dashicons-email" aria-hidden="true"></span>' . esc_html__( 'Send me this example', 'filewarden' ) . '</button></div></div></div>';
	}
}
