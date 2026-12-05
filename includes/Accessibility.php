<?php
/** FileWarden display preferences.
 *
 * @package FileWarden
 */

namespace FileWarden;

/** Shared administration and recipient display options. */
final class Accessibility {
	const OPTIONS = array( 'enhanced_focus', 'reduce_motion', 'underline_links', 'large_targets' );

	/** Accessible settings cards and local previews. */
	public static function cards() {
		$cards = array(
			'enhanced_focus'  => array( 'visibility', __( 'Strengthen the active element outline', 'filewarden' ), __( 'Make the active field, button or link easier to locate.', 'filewarden' ) ),
			'reduce_motion'   => array( 'controls-pause', __( 'Reduce motion', 'filewarden' ), __( 'Show alerts and confirmations without animation. Device preferences are always respected.', 'filewarden' ) ),
			'underline_links' => array( 'admin-links', __( 'Underline links', 'filewarden' ), __( 'Underline links in text and lists so they are easier to identify.', 'filewarden' ) ),
			'large_targets'   => array( 'editor-expand', __( 'Enlarge click targets', 'filewarden' ), __( 'Give small action buttons more room and a minimum target size of 44 by 44 pixels.', 'filewarden' ) ),
		);
		echo '<div class="fw-access-grid" data-nonce="' . esc_attr( wp_create_nonce( 'fw_accessibility' ) ) . '">';
		foreach ( $cards as $key => $card ) {
			echo '<label class="fw-access-card"><span class="dashicons dashicons-' . esc_attr( $card[0] ) . '" aria-hidden="true"></span><strong>' . esc_html( $card[1] ) . '</strong><input type="checkbox" role="switch" data-option="' . esc_attr( $key ) . '" value="1" aria-label="' . esc_attr( $card[1] ) . '"' . checked( get_option( 'filewarden_' . $key, 0 ), 1, false ) . '><small>' . esc_html( $card[2] ) . '</small>';
			if ( 'underline_links' === $key ) {
				echo '<span class="fw-access-example-link" aria-hidden="true">' . esc_html__( 'Sample deposit', 'filewarden' ) . '</span>';
			} elseif ( 'large_targets' === $key ) {
				echo '<span class="fw-access-example-actions" aria-hidden="true"><b><i class="fw-action-icon fw-icon-eye"></i></b><b><i class="fw-action-icon fw-icon-chain"></i></b><b><i class="fw-action-icon fw-icon-pencil"></i></b></span>';
			}
			echo '<span class="fw-switch-off">' . esc_html__( 'Disabled', 'filewarden' ) . '</span><span class="fw-switch-on">' . esc_html__( 'Enabled', 'filewarden' ) . '</span></label>';
		}
		echo '</div>';
	}

	/** Save a single display option for an authorized settings manager.
	 *
	 * @param AuditService $audit Audit writer.
	 */
	public static function save( $audit ) {
		check_ajax_referer( 'fw_accessibility', 'nonce' );
		if ( ! current_user_can( 'filewarden_manage_settings' ) ) {
			wp_send_json_error( null, 403 );
		}
		$key   = sanitize_key( wp_unslash( $_POST['option'] ?? '' ) );
		$value = sanitize_key( wp_unslash( $_POST['value'] ?? '' ) );
		if ( ! in_array( $key, self::OPTIONS, true ) || ! in_array( $value, array( '0', '1' ), true ) ) {
			wp_send_json_error( null, 400 );
		}
		$name = 'filewarden_' . $key;
		try {
			LibraryActions::options_transaction(
				array( $name ),
				static function () use ( $name, $value, $audit ) {
					update_option( $name, $value );
					if ( (string) get_option( $name ) !== $value ) {
						throw new \RuntimeException();
					}
					$audit->record( 'accessibility_changed' );
				}
			);
		} catch ( \Throwable $error ) {
			wp_send_json_error( null, 500 );
		}
		wp_send_json_success( array( 'css' => self::styles() ) );
	}

	/** Return scoped preference styles for the current site. */
	public static function styles() {
		$css = get_option( 'filewarden_enhanced_focus', 0 ) ? 'body.fw-pointer-focus .fw-workspace :is(input,textarea,select):focus,body.fw-pointer-focus .filewarden-admin :is(input,textarea,select):focus,.fw-workspace :focus,.filewarden-admin :focus{outline:3px solid currentColor!important;outline-offset:3px!important}' : '';
		if ( get_option( 'filewarden_underline_links', 0 ) ) {
			$css .= ':is(.fw-workspace,.fw-public-theme) :is(p,td,li,.document,.fw-tree,.fw-breadcrumb) :is(a,.button-link),.fw-workspace .fw-deposit-name span:last-child{text-decoration:underline!important}';
		}
		if ( get_option( 'filewarden_large_targets', 0 ) ) {
			$css .= '.wp-core-ui .fw-workspace :is(.fw-row-actions,.fw-send-actions,.fw-received-actions) :is(.button,summary),.fw-public-theme :is(button,.actions a),.fw-workspace .fw-corner-close,.fw-notice-region button{min-width:44px!important;min-height:44px!important}.fw-workspace :is(.fw-row-actions,.fw-send-actions,.fw-received-actions),.fw-public-theme .actions{gap:10px!important}.fw-workspace :is(.fw-row-actions,.fw-send-actions,.fw-received-actions) .fw-action-icon{width:22px;height:22px}';
		}
		if ( get_option( 'filewarden_reduce_motion', 0 ) ) {
			$css .= '.fw-notice-region *,.fw-public-theme *{animation:none!important;transition:none!important}.fw-notice-region .fw-notice-track{display:none}';
		}
		return $css;
	}
}
