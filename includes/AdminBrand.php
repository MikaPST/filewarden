<?php
/** Shared official identity for FileWarden administration screens.
 *
 * @package FileWarden
 */

namespace FileWarden;

/** Keep the official artwork separate from functional navigation icons. */
final class AdminBrand {
	/** Render the shared Send and Receive editor heading.
	 *
	 * @param string $id Heading identifier.
	 * @param string $title Localized heading.
	 * @param string $icon Icon class.
	 */
	public static function editor_heading( $id, $title, $icon ) {
		echo '<header class="fw-editor-heading"><h2 id="' . esc_attr( $id ) . '"><span class="fw-action-icon ' . esc_attr( $icon ) . '" aria-hidden="true"></span> ' . esc_html( $title ) . '</h2><button type="button" class="button fw-modal-close" data-editor-close aria-label="' . esc_attr__( 'Close', 'filewarden' ) . '">×</button></header>';
	}

	/** Render a compact action with its accessible name available at first paint.
	 *
	 * @param string $label Localized action.
	 * @param string $icon Icon class.
	 * @param array  $attrs Internal link or button attributes.
	 */
	public static function row_action( $label, $icon, $attrs ) {
		$tag                 = isset( $attrs['href'] ) ? 'a' : 'button';
		$attrs['class']      = 'button fw-compact-action ' . ( $attrs['class'] ?? '' );
		$attrs['aria-label'] = $label;
		if ( 'button' === $tag ) {
			$attrs['type'] = 'button';
		}
		echo 'a' === $tag ? '<a' : '<button';
		foreach ( $attrs as $key => $value ) {
			echo ' ' . esc_attr( $key ) . '="' . ( 'href' === $key ? esc_url( $value ) : esc_attr( $value ) ) . '"';
		}
		echo '><span class="' . esc_attr( $icon ) . '" aria-hidden="true"></span><span class="fw-action-tooltip" aria-hidden="true">' . esc_html( $label ) . '</span>';
		echo 'a' === $tag ? '</a>' : '</button>';
	}

	/** Open an accessible confirmation; the caller supplies the protected form.
	 *
	 * @param string $id Dialog identifier.
	 * @param string $label Action label.
	 * @param string $name Share or deposit name.
	 * @param string $message Consequences.
	 * @param string $icon Existing icon class.
	 */
	public static function confirm_action( $id, $label, $name, $message, $icon ) {
		self::row_action(
			$label,
			'fw-action-icon ' . $icon,
			array(
				'data-fw-dialog' => $id,
				'class'          => 'fw-icon-lock-keyhole' === $icon ? 'fw-close-deposit' : 'fw-button-danger',
			)
		);
		echo '<dialog class="fw-confirm-action" id="' . esc_attr( $id ) . '" aria-labelledby="' . esc_attr( $id . '-heading' ) . '"><h2 id="' . esc_attr( $id . '-heading' ) . '"><i class="fw-action-icon ' . esc_attr( $icon ) . '" aria-hidden="true"></i> ' . esc_html( $label . ' · ' . $name ) . '</h2><p>' . esc_html( $message ) . '</p>';
	}

	/** Render the localized expiry independently of quota and closure.
	 *
	 * @param int $until UTC timestamp.
	 */
	public static function expiry_badge( $until ) {
		$future = time() < $until;
		return '<span class="fw-state ' . ( $future ? 'live' : 'closed' ) . '">' . esc_html( ( $future ? __( 'Expires on', 'filewarden' ) : __( 'Expired on', 'filewarden' ) ) . ' ' . wp_date( __( 'd/m/Y H:i T', 'filewarden' ), $until ) ) . '</span>';
	}

	/** Preserve the outline and use WordPress's native menu-state colors. */
	public static function menu_style() {
		$icon = plugins_url( 'assets/branding/filewarden-menu-bouclier-cadenas.svg', FILEWARDEN_PATH . 'filewarden.php' );
		wp_add_inline_style( 'admin-menu', '#adminmenu #toplevel_page_filewarden .wp-menu-image:before{content:"";display:inline-block;width:20px;height:20px;padding:0;margin-top:7px;background:currentColor;mask:url("' . esc_url( $icon ) . '") center/contain no-repeat;-webkit-mask:url("' . esc_url( $icon ) . '") center/contain no-repeat}' );
	}

	/** Render the shared header.
	 *
	 * @param string $title Translated page title.
	 * @param string $icon Page icon basename.
	 */
	public static function heading( $title, $icon ) {
		$logo = plugins_url( 'assets/branding/filewarden-logo-512.png', FILEWARDEN_PATH . 'filewarden.php' );
		echo '<header class="fw-heading"><div class="fw-heading-identity"><div class="fw-brand-row"><img class="fw-brand-logo" src="' . esc_url( $logo ) . '" width="56" height="56" alt=""><span class="fw-brand">FILEWARDEN</span></div><h1><span class="fw-heading-icon" aria-hidden="true" style="' . esc_attr( '--fw-heading-mask:url(' . plugins_url( 'assets/icons/' . $icon . '.svg', FILEWARDEN_PATH . 'filewarden.php' ) . ')' ) . '"></span>' . esc_html( $title ) . '</h1></div><span class="fw-version">' . esc_html( FILEWARDEN_VERSION ) . '</span></header>';
	}
}
