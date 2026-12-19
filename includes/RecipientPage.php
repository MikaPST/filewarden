<?php
/** Shared presentation and short-lived proof for recipient pages.
 *
 * @package FileWarden
 */

namespace FileWarden;

/** Standalone public page; never derive its title from unverified request data. */
final class RecipientPage {
	/** Open a themed card.
	 *
	 * @param string $title Safe title for the current authorization state.
	 * @param string $feature Send, Receive or document.
	 * @param string $badge Optional lock or clock.
	 */
	public static function start( $title, $feature, $badge = '' ) {
		$favicon = get_site_icon_url( 32 );
		if ( ! $favicon ) {
			$favicon = plugins_url( 'assets/branding/filewarden-logo-512.png', FILEWARDEN_PATH . 'filewarden.php' );
		}
		echo '<!doctype html><html lang="' . esc_attr( Language::html() ) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>' . esc_html( $title . ' · ' . get_option( 'blogname' ) ) . '</title><link rel="icon" href="' . esc_url( $favicon ) . '">';
		PublicAssets::styles( 'publication' );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- FrontendAppearance::brand escapes each public identity field.
		echo '</head><body class="fw-public-theme"><main class="fw-denied-wrap fw-send-recipient">' . FrontendAppearance::brand() . '<section class="fw-denied fw-denied-centered fw-recipient-card"><div>';
		echo '<div class="fw-recipient-mark" aria-hidden="true"><span class="fw-feature-mark fw-mark-' . esc_attr( $feature ) . '"></span>';
		if ( $badge ) {
			echo '<span class="fw-mark-badge fw-badge-' . esc_attr( $badge ) . '"></span>';
		}
		echo '</div>';
		if ( 'clock' === $badge ) {
			PublicAssets::script( 'recipient' );
		}
	}

	/** Display the protected share or deposit form.
	 *
	 * @param string $action Form URL.
	 * @param string $nonce Nonce action.
	 * @param string $feature Recipient context.
	 * @param string $error Failed attempt feedback.
	 */
	public static function gate( $action, $nonce, $feature, $error = '' ) {
		$title = 'send' === $feature ? __( 'This share is password protected', 'filewarden' ) : __( 'This deposit is password protected', 'filewarden' );
		self::start( 'send' === $feature ? __( 'Protected share', 'filewarden' ) : __( 'Protected deposit', 'filewarden' ), $feature, 'lock' );
		echo '<h1>' . esc_html( $title ) . '</h1><p>' . esc_html__( 'Enter the password supplied by the person who sent you this link.', 'filewarden' ) . '</p><form class="fw-recipient-gate" method="post" action="' . esc_url( $action ) . '">';
		if ( $action ) {
			wp_nonce_field( $nonce, '_wpnonce', false );
		}
		echo '<input type="hidden" name="unlock" value="1"><label for="fw-recipient-pass">' . esc_html__( 'Password', 'filewarden' ) . '</label><div class="fw-password-entry"><input id="fw-recipient-pass" name="password" type="password" required maxlength="256" autocomplete="current-password"' . ( $error ? ' aria-invalid="true" aria-describedby="fw-pass-error" autofocus' : '' ) . '><button type="button" class="fw-pass-eye" hidden data-show="' . esc_attr__( 'Show password', 'filewarden' ) . '" data-hide="' . esc_attr__( 'Hide password', 'filewarden' ) . '" aria-label="' . esc_attr__( 'Show password', 'filewarden' ) . '"></button></div>';
		if ( $error ) {
			echo '<p id="fw-pass-error" class="fw-receipt-error" role="alert">' . esc_html( $error ) . '</p>';
		}
		echo '<button class="fw-login" type="submit"' . disabled( ! $action, true, false ) . '>' . esc_html( 'send' === $feature ? __( 'Open share', 'filewarden' ) : __( 'Open deposit', 'filewarden' ) ) . '</button></form>';
		if ( $action ) {
			PublicAssets::script( 'recipient' );
		}
	}

	/** Only valid for this link, its current password hash, and a short period.
	 *
	 * @param string $channel Resource type.
	 * @param string $id Link UUID.
	 * @param array  $record Verified resource.
	 * @param bool   $issue Issue only after successful password verification.
	 */
	public static function grant( $channel, $id, array $record, $issue = false ) {
		$name    = 'filewarden_unlock_' . $channel . '_' . $id;
		$hash    = $record['password'];
		$context = 'filewarden/unlock/' . $channel . '/' . $id . '|' . $hash . '|';
		if ( $issue ) {
			$until = time() + 15 * MINUTE_IN_SECONDS;
			$value = $until . '.' . wp_hash( $context . $until, 'nonce', 'sha256' );
			return setcookie(
				$name,
				$value,
				array(
					'expires'  => $until,
					'path'     => wp_parse_url( admin_url( 'admin-post.php' ), PHP_URL_PATH ),
					'secure'   => is_ssl(),
					'httponly' => true,
					'samesite' => 'Lax',
				)
			);
		}
		// Read a pre-upgrade grant only for its original resource and remaining lifetime.
		$legacy = ! isset( $_COOKIE[ $name ] ) && ! array_key_exists( 'link_seed', $record );
		if ( $legacy ) {
			$name    = 'fw_unlock_' . $id;
			$context = $id . '|' . $hash . '|';
		}
		$value = sanitize_text_field( wp_unslash( $_COOKIE[ $name ] ?? '' ) );
		if ( ! preg_match( '/^([0-9]{10})\.([a-f0-9]{64})$/D', $value, $parts ) || (int) $parts[1] <= time() ) {
			return false;
		}
		return hash_equals( wp_hash( $context . $parts[1], $legacy ? 'auth' : 'nonce', 'sha256' ), $parts[2] );
	}
}
