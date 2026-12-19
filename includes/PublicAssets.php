<?php
/**
 * Local resources for standalone responses and the frames embedded in administration.
 *
 * @package FileWarden
 */

namespace FileWarden;

/** Print only the requested handles. Private responses do not render a theme head or footer. */
final class PublicAssets {
	/** Attach the current response nonce only to the validated appearance stylesheet.
	 *
	 * @param string $name Public stylesheet name, validated by FrontendAppearance.
	 */
	public static function styles( $name ) {
		// WordPress prints a handle once, but each sandboxed srcdoc needs its own copy.
		static $frames = array();
		if ( ! isset( $frames[ $name ] ) ) {
			list( $url, $version ) = FrontendAppearance::stylesheet( $name );
			$handle                = 'filewarden-public-' . $name;
			wp_enqueue_style( $handle, $url, array(), $version );
			wp_add_inline_style( $handle, FrontendAppearance::css() );

			ob_start();
			try {
				wp_print_styles( array( $handle ) );
				$markup = ob_get_contents();
			} finally {
				ob_end_clean();
				wp_dequeue_style( $handle );
			}

			// WP 6.8 does not offer a nonce filter for the inline CSS printed by WP_Styles.
			$tags = new \WP_HTML_Tag_Processor( $markup );
			while ( $tags->next_tag( 'style' ) ) {
				if ( $handle . '-inline-css' === $tags->get_attribute( 'id' ) ) {
					$tags->set_attribute( 'id', 'fw-public-appearance' );
					$tags->set_attribute( 'nonce', FrontendAppearance::nonce() );
					break;
				}
			}
			$frames[ $name ] = $tags->get_updated_html();
		}
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WP_Styles renders the URL and validated CSS. The HTML API escapes the nonce.
		echo $frames[ $name ];
	}

	/** Print one dependency-free public script without running unrelated print hooks.
	 *
	 * @param string $name Public script identifier.
	 * @throws \InvalidArgumentException For an unknown script.
	 */
	public static function script( $name ) {
		$file = match ( $name ) {
			'recipient', 'receive', 'send-text' => 'assets/' . $name . '.js',
			'viewer' => 'assets/viewer.mjs',
			default => throw new \InvalidArgumentException( 'Unknown public script.' ),
		};
		$handle = 'filewarden-public-' . $name;
		$hash   = hash_file( 'sha256', FILEWARDEN_PATH . $file );
		$ver    = FILEWARDEN_VERSION . '-' . substr( $hash ? $hash : 'unavailable', 0, 12 );
		$module = 'viewer' === $name;
		wp_enqueue_script( $handle, plugins_url( $file, FILEWARDEN_PATH . 'filewarden.php' ), array(), $ver, $module ? array() : array( 'strategy' => 'defer' ) );

		// The modules API prints the entire module queue. Keep this isolated response to one entry point.
		if ( $module ) {
			add_filter( 'wp_script_attributes', array( self::class, 'viewer_attributes' ) );
		}
		try {
			wp_scripts()->do_items( array( $handle ) );
		} finally {
			if ( $module ) {
				remove_filter( 'wp_script_attributes', array( self::class, 'viewer_attributes' ) );
			}
		}
	}

	/** Mark the viewer as an ES module for import.meta.url and local PDF.js imports.
	 *
	 * @param array $attributes WordPress script tag attributes.
	 * @return array Filtered attributes.
	 */
	public static function viewer_attributes( $attributes ) {
		if ( 'filewarden-public-viewer-js' === ( $attributes['id'] ?? '' ) ) {
			$attributes['type'] = 'module';
		}
		return $attributes;
	}
}
