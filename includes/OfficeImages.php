<?php
/** Restricted embedded Office images; never render or expose them separately.
 *
 * @package FileWarden
 */

namespace FileWarden;

// phpcs:disable WordPress.NamingConventions.ValidVariableName -- DOM exposes fixed camelCase properties.

/** Validate a static SVG subset or bounded JPEG XR container metadata. */
final class OfficeImages {

	/** Inspect an already bounded, private, CRC-checked package member.
	 *
	 * @param string $path Private temporary member.
	 * @param string $extension svg or wdp.
	 * @throws \InvalidArgumentException On unsupported or active content.
	 */
	public static function validate( $path, $extension ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions -- Read only the bounded private member, never extract publicly.
		$bytes = file_get_contents( $path );
		if ( ! is_string( $bytes ) ) {
			throw new \InvalidArgumentException( 'Unreadable Office image.' );
		}
		if ( 'wdp' === $extension ) {
			self::wdp( $bytes );
		} elseif ( 'svg' === $extension && strlen( $bytes ) <= 2097152 ) {
			self::svg( $bytes );
		} else {
			throw new \InvalidArgumentException( 'Unsupported Office image.' );
		}
	}

	/** Parse without entities/network, then accept only static drawing primitives.
	 *
	 * @param string $bytes Image XML.
	 * @throws \InvalidArgumentException On active, malformed or unsupported SVG.
	 */
	private static function svg( $bytes ) {
		if ( ! class_exists( '\DOMDocument' ) || preg_match( '/<!DOCTYPE|<!ENTITY/i', $bytes ) ) {
			throw new \InvalidArgumentException( 'Invalid Office SVG.' );
		}
		$previous = libxml_use_internal_errors( true );
		try {
			$document                     = new \DOMDocument();
			$document->resolveExternals   = false;
			$document->substituteEntities = false;
			if ( ! $document->loadXML( $bytes, LIBXML_NONET ) || $document->doctype || 'svg' !== $document->documentElement->localName ) {
				throw new \InvalidArgumentException( 'Invalid Office SVG.' );
			}
			$xpath = new \DOMXPath( $document );
			if ( $xpath->query( '//processing-instruction()' )->length ) {
				throw new \InvalidArgumentException( 'Active Office SVG is not allowed.' );
			}
			$elements   = array( 'svg', 'g', 'defs', 'path', 'rect', 'circle', 'ellipse', 'line', 'polyline', 'polygon', 'title', 'desc', 'style' );
			$attributes = array( 'id', 'class', 'viewBox', 'width', 'height', 'x', 'y', 'x1', 'y1', 'x2', 'y2', 'cx', 'cy', 'r', 'rx', 'ry', 'd', 'points', 'transform', 'fill', 'fill-opacity', 'fill-rule', 'stroke', 'stroke-width', 'stroke-opacity', 'stroke-linecap', 'stroke-linejoin', 'stroke-miterlimit', 'opacity', 'overflow', 'version', 'preserveAspectRatio' );
			foreach ( $document->getElementsByTagName( '*' ) as $element ) {
				if ( 'http://www.w3.org/2000/svg' !== $element->namespaceURI || ! in_array( $element->localName, $elements, true ) ) {
					throw new \InvalidArgumentException( 'Unsupported Office SVG element.' );
				}
				foreach ( $element->attributes as $attribute ) {
					// A narrow lexical alphabet excludes CSS escapes, URLs, entities and declarations.
					if ( $attribute->namespaceURI || ! in_array( $attribute->name, $attributes, true ) || ! preg_match( '/\A[a-zA-Z0-9_#.,+%()\s-]*\z/D', $attribute->value ) || preg_match( '/url\s*\(/i', $attribute->value ) ) {
						throw new \InvalidArgumentException( 'Unsupported Office SVG attribute.' );
					}
				}
				if ( 'style' === $element->localName ) {
					self::css( $element->textContent );
				}
			}
		} finally {
			libxml_clear_errors();
			libxml_use_internal_errors( $previous );
		}
	}

	/** Accept simple class colour rules only, without imports, escapes or resources.
	 *
	 * @param string $css Embedded stylesheet.
	 * @throws \InvalidArgumentException On unsupported stylesheet syntax.
	 */
	private static function css( $css ) {
		$rest = preg_replace_callback(
			'/\.[a-zA-Z_][a-zA-Z0-9_-]*\s*\{([^{}]*)\}/',
			static function ( $rule ) {
				$declarations = explode( ';', $rule[1] );
				foreach ( $declarations as $declaration ) {
					if ( '' !== trim( $declaration ) && ! preg_match( '/\A\s*(?:fill|stroke|fill-opacity|stroke-opacity|stroke-width|opacity)\s*:\s*(?:#[a-fA-F0-9]{3,8}|[a-zA-Z]+|[0-9.]+%?)\s*\z/D', $declaration ) ) {
						throw new \InvalidArgumentException( 'Unsupported Office SVG stylesheet.' );
					}
				}
				return '';
			},
			$css
		);
		if ( null === $rest || '' !== trim( $rest ) ) {
			throw new \InvalidArgumentException( 'Unsupported Office SVG stylesheet.' );
		}
	}

	/** Check JPEG XR signature and directory/plane bounds without invoking a codec.
	 *
	 * @param string $bytes WDP container.
	 * @throws \InvalidArgumentException On malformed container metadata.
	 */
	private static function wdp( $bytes ) {
		$size = strlen( $bytes );
		if ( $size < 10 || "II\xBC\x01" !== substr( $bytes, 0, 4 ) ) {
			throw new \InvalidArgumentException( 'Invalid Office WDP.' );
		}
		$offset = unpack( 'V', substr( $bytes, 4, 4 ) )[1];
		if ( $offset < 8 || $offset > $size - 2 ) {
			throw new \InvalidArgumentException( 'Invalid Office WDP directory.' );
		}
		$count = unpack( 'v', substr( $bytes, $offset, 2 ) )[1];
		$end   = $offset + 2 + 12 * $count;
		if ( $count < 1 || $count > 256 || $end > $size - 4 || 0 !== unpack( 'V', substr( $bytes, $end, 4 ) )[1] ) {
			throw new \InvalidArgumentException( 'Invalid Office WDP directory.' );
		}
		$tags   = array();
		$widths = array(
			1  => 1,
			2  => 1,
			3  => 2,
			4  => 4,
			5  => 8,
			6  => 1,
			7  => 1,
			8  => 2,
			9  => 4,
			10 => 8,
			11 => 4,
			12 => 8,
		);
		for ( $index = 0; $index < $count; ++$index ) {
			$entry = unpack( 'vtag/vtype/Vcount/Vvalue', substr( $bytes, $offset + 2 + 12 * $index, 12 ) );
			if ( isset( $tags[ $entry['tag'] ] ) || ! isset( $widths[ $entry['type'] ] ) || $entry['count'] < 1 ) {
				throw new \InvalidArgumentException( 'Invalid Office WDP entry.' );
			}
			$length = $entry['count'] * $widths[ $entry['type'] ];
			if ( $length > 4 && ( $entry['value'] < $end + 4 || $length > $size - $entry['value'] ) ) {
				throw new \InvalidArgumentException( 'Invalid Office WDP entry bounds.' );
			}
			$tags[ $entry['tag'] ] = $entry;
		}
		foreach ( array( 0xbcc0, 0xbcc2 ) as $tag ) {
			if ( 0xbcc2 === $tag && ! isset( $tags[ $tag ], $tags[ $tag + 1 ] ) ) {
				if ( isset( $tags[ $tag ] ) || isset( $tags[ $tag + 1 ] ) ) {
					throw new \InvalidArgumentException( 'Invalid Office WDP alpha plane.' );
				}
				continue;
			}
			if ( ! isset( $tags[ $tag ], $tags[ $tag + 1 ] ) ) {
				throw new \InvalidArgumentException( 'Missing Office WDP image plane.' );
			}
			$plane  = $tags[ $tag ];
			$length = $tags[ $tag + 1 ];
			if ( 4 !== $plane['type'] || 1 !== $plane['count'] || 4 !== $length['type'] || 1 !== $length['count'] || $plane['value'] < $end + 4 || $length['value'] < 8 || $length['value'] > $size - $plane['value'] || "WMPHOTO\0" !== substr( $bytes, $plane['value'], 8 ) ) {
				throw new \InvalidArgumentException( 'Invalid Office WDP image plane.' );
			}
		}
	}
}
