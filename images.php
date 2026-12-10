<?php
/**
 * Dark mode for images: duotone filters and background images.
 *
 * @package DarkPalette
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const DARK_PALETTE_IMAGES_OPTION = 'dark_palette_images';

/** Default image settings. */
function dark_palette_default_images() {
	return array(
		// preserve: follow the palette but keep shadows darker than highlights.
		// palette:  follow the palette exactly (a light-on-dark palette inverts the image).
		// off:      leave duotone filters unchanged.
		'duotone' => 'preserve',
		// Percentage of the dark page background laid over background images.
		'dim'     => 60,
	);
}

/** Saved image settings merged with defaults. */
function dark_palette_get_images_settings() {
	$saved = get_option( DARK_PALETTE_IMAGES_OPTION, array() );
	return dark_palette_sanitize_images( wp_parse_args( is_array( $saved ) ? $saved : array(), dark_palette_default_images() ) );
}

/** Sanitize image settings. */
function dark_palette_sanitize_images( $value ) {
	$value    = is_array( $value ) ? $value : array();
	$defaults = dark_palette_default_images();
	$duotone  = isset( $value['duotone'] ) && in_array( $value['duotone'], array( 'preserve', 'palette', 'off' ), true ) ? $value['duotone'] : $defaults['duotone'];
	$dim      = isset( $value['dim'] ) && is_numeric( $value['dim'] ) ? (int) round( (float) $value['dim'] ) : $defaults['dim'];
	return array(
		'duotone' => $duotone,
		'dim'     => max( 0, min( 100, $dim ) ),
	);
}

/**
 * Dark versions of a list of duotone colours, or null when nothing changes.
 *
 * Each colour is matched to the palette like gradient colours are. In
 * "preserve" mode the results are then re-ordered by lightness, so the
 * darkest dark colour still paints the shadows and the lightest paints the
 * highlights. A black-on-white drawing therefore stays a dark drawing on a
 * light ground instead of turning into a negative.
 *
 * @param array $colors Duotone colours, shadows first.
 * @return array|null List of #rrggbb / rgba() strings.
 */
function dark_palette_map_duotone_colors( $colors ) {
	$settings = dark_palette_get_images_settings();
	if ( 'off' === $settings['duotone'] || ! is_array( $colors ) || count( $colors ) < 2 ) {
		return null;
	}

	$originals = array();
	$darks     = array();
	$changed   = false;
	foreach ( array_values( $colors ) as $color ) {
		$rgba = is_string( $color ) ? dark_palette_parse_color( trim( $color ) ) : null;
		if ( ! $rgba ) {
			return null; // Unknown colour syntax: leave the whole filter alone.
		}
		$mapped      = dark_palette_map_color( $rgba );
		$dark        = $mapped ? array( $mapped['dark'][0], $mapped['dark'][1], $mapped['dark'][2], $rgba[3] ) : $rgba;
		$changed     = $changed || (bool) $mapped;
		$originals[] = $rgba;
		$darks[]     = $dark;
	}
	if ( ! $changed ) {
		return null;
	}

	if ( 'preserve' === $settings['duotone'] ) {
		$lightness = function ( $rgba ) {
			$lab = dark_palette_rgb_to_lab( $rgba );
			return $lab[0];
		};
		$order = array_keys( $originals );
		usort(
			$order,
			function ( $a, $b ) use ( $originals, $lightness ) {
				return $lightness( $originals[ $a ] ) <=> $lightness( $originals[ $b ] );
			}
		);
		$sorted = $darks;
		usort(
			$sorted,
			function ( $a, $b ) use ( $lightness ) {
				return $lightness( $a ) <=> $lightness( $b );
			}
		);
		$reordered = array();
		foreach ( $order as $rank => $index ) {
			$reordered[ $index ] = $sorted[ $rank ];
		}
		ksort( $reordered );
		$darks = $reordered;
	}

	$output = array();
	foreach ( $darks as $dark ) {
		$output[] = dark_palette_format_rgba( $dark, $dark[3] );
	}
	return $output;
}

/**
 * SVG duotone filter markup, matching the one WordPress core generates.
 *
 * @param string $id     Filter id.
 * @param array  $colors Colours, shadows first.
 * @return string
 */
function dark_palette_duotone_svg( $id, $colors ) {
	$channels = array( array(), array(), array(), array() );
	foreach ( $colors as $color ) {
		$rgba = dark_palette_parse_color( $color );
		if ( ! $rgba ) {
			return '';
		}
		for ( $i = 0; $i < 3; $i++ ) {
			$channels[ $i ][] = round( $rgba[ $i ] / 255, 4 );
		}
		$channels[3][] = round( $rgba[3], 4 );
	}
	$funcs = '';
	foreach ( array( 'R', 'G', 'B', 'A' ) as $i => $channel ) {
		$funcs .= sprintf( '<feFunc%s type="table" tableValues="%s"/>', $channel, esc_attr( implode( ' ', $channels[ $i ] ) ) );
	}
	return sprintf(
		'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 0 0" width="0" height="0" focusable="false" role="none" aria-hidden="true" style="visibility:hidden;position:absolute;left:-9999px;overflow:hidden"><defs><filter id="%s"><feColorMatrix color-interpolation-filters="sRGB" type="matrix" values=".299 .587 .114 0 0 .299 .587 .114 0 0 .299 .587 .114 0 0 .299 .587 .114 0 0"/><feComponentTransfer color-interpolation-filters="sRGB">%s</feComponentTransfer><feComposite in2="SourceGraphic" operator="in"/></filter></defs></svg>',
		esc_attr( $id ),
		$funcs
	);
}

/**
 * Request-wide registry of dark duotone filters and CSS rules.
 *
 * @param string|null $id    Filter id to add.
 * @param array|null  $data  { colors, css }.
 * @return array
 */
function dark_palette_duotone_registry( $id = null, $data = null ) {
	static $registry = array();
	if ( null !== $id && ! isset( $registry[ $id ] ) ) {
		$registry[ $id ] = array_merge( array( 'printed_css' => false, 'printed_svg' => false ), $data );
	}
	return $registry;
}

/** Track which registry entries have been printed (pass null to read). */
function dark_palette_duotone_registry_update( $id, $what ) {
	static $flags = array();
	if ( null !== $id ) {
		$flags[ $id ][ $what ] = true;
	}
	return $flags;
}

/** Whether a registry entry has been printed. */
function dark_palette_duotone_is_printed( $id, $what ) {
	$flags = dark_palette_duotone_registry_update( null, $what );
	return ! empty( $flags[ $id ][ $what ] );
}

/** Duotone presets from theme.json, keyed by slug. */
function dark_palette_get_duotone_presets() {
	$presets = array();
	if ( ! function_exists( 'wp_get_global_settings' ) ) {
		return $presets;
	}
	$settings = wp_get_global_settings();
	$groups   = isset( $settings['color']['duotone'] ) && is_array( $settings['color']['duotone'] ) ? $settings['color']['duotone'] : array();
	foreach ( array( 'theme', 'default', 'custom' ) as $origin ) {
		if ( empty( $groups[ $origin ] ) || ! is_array( $groups[ $origin ] ) ) {
			continue;
		}
		foreach ( $groups[ $origin ] as $item ) {
			if ( empty( $item['slug'] ) || empty( $item['colors'] ) || ! is_array( $item['colors'] ) ) {
				continue;
			}
			$slug = sanitize_key( $item['slug'] );
			if ( ! isset( $presets[ $slug ] ) ) {
				$presets[ $slug ] = $item['colors'];
			}
		}
	}
	return $presets;
}

/**
 * Declarations for the dark :root rule: point preset duotone variables at
 * dark filters. This also covers duotone set in Styles (global styles).
 *
 * @return string
 */
function dark_palette_duotone_preset_declarations() {
	$css = '';
	foreach ( dark_palette_get_duotone_presets() as $slug => $colors ) {
		$dark = dark_palette_map_duotone_colors( $colors );
		if ( ! $dark ) {
			continue;
		}
		$id = 'dark-palette-duotone-' . $slug;
		dark_palette_duotone_registry( $id, array( 'colors' => $dark, 'css' => '' ) );
		$css .= '--wp--preset--duotone--' . $slug . ':url(#' . $id . ');';
	}
	return $css;
}

/**
 * The colour of the page background in dark mode, as [r, g, b].
 *
 * @return array
 */
function dark_palette_dark_page_background() {
	$colors = dark_palette_get_colors();
	$value  = '';
	if ( function_exists( 'wp_get_global_styles' ) ) {
		$value = wp_get_global_styles( array( 'color', 'background' ) );
	}
	if ( is_string( $value ) && preg_match( '/color(?:--|\|)([a-z0-9_-]+)/i', $value, $m ) ) {
		$slug = sanitize_key( $m[1] );
		if ( isset( $colors[ $slug ] ) ) {
			return dark_palette_hex_to_rgb( $colors[ $slug ] );
		}
	}
	if ( is_string( $value ) && ( $rgba = dark_palette_parse_color( trim( $value ) ) ) ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.Found
		$mapped = dark_palette_map_color( $rgba );
		return $mapped ? $mapped['dark'] : array( $rgba[0], $rgba[1], $rgba[2] );
	}
	if ( isset( $colors['base'] ) ) {
		return dark_palette_hex_to_rgb( $colors['base'] );
	}
	return array( 0, 0, 0 );
}

/** Standalone CSS rules for images (dimmed background images). */
function dark_palette_images_css() {
	$settings = dark_palette_get_images_settings();
	if ( $settings['dim'] <= 0 ) {
		return '';
	}
	$veil = dark_palette_format_rgba( dark_palette_dark_page_background(), $settings['dim'] / 100 );
	return 'html[data-dark-palette-appearance="dark"][data-dark-palette-disabled="false"] .dark-palette-bg-image{background-image:linear-gradient(' . $veil . ',' . $veil . '),var(--dark-palette-bg-image)!important}';
}

/** CSS rules for custom duotone filters registered so far and not yet printed. */
function dark_palette_pending_duotone_css() {
	$css = '';
	foreach ( dark_palette_duotone_registry() as $id => $entry ) {
		if ( '' === $entry['css'] || dark_palette_duotone_is_printed( $id, 'css' ) ) {
			continue;
		}
		$css .= $entry['css'];
		dark_palette_duotone_registry_update( $id, 'css' );
	}
	return $css;
}

/**
 * Scope a block's duotone selector to one rendered block.
 *
 * @param WP_Block_Type $block_type Block type.
 * @param string        $class_name Class added to the block wrapper.
 * @return string Empty when the block has no duotone selector.
 */
function dark_palette_scoped_duotone_selector( $block_type, $class_name ) {
	if ( ! function_exists( 'wp_get_block_css_selector' ) ) {
		return '';
	}
	$selector = wp_get_block_css_selector( $block_type, array( 'filter', 'duotone' ) );
	$root     = wp_get_block_css_selector( $block_type );
	if ( ! $selector && isset( $block_type->supports['color']['__experimentalDuotone'] ) && is_string( $block_type->supports['color']['__experimentalDuotone'] ) ) {
		$selector = $root . ' ' . $block_type->supports['color']['__experimentalDuotone'];
	}
	if ( ! $selector || ! $root ) {
		return '';
	}

	$parts = array();
	foreach ( explode( ',', $selector ) as $part ) {
		$part = trim( $part );
		if ( '' === $part ) {
			continue;
		}
		if ( 0 === strpos( $part, $root ) ) {
			$parts[] = $root . '.' . $class_name . substr( $part, strlen( $root ) );
		} else {
			$parts[] = '.' . $class_name . ' ' . $part;
		}
	}
	return implode( ',', $parts );
}

/**
 * Add dark-mode handling to a rendered block: custom duotone filters and
 * background images.
 *
 * @param string $block_content Rendered block.
 * @param array  $block         Parsed block.
 * @return string
 */
function dark_palette_filter_block_images( $block_content, $block ) {
	if ( is_admin() || '' === $block_content ) {
		return $block_content;
	}
	$settings = dark_palette_get_images_settings();

	// Custom duotone (a list of colours). Presets are handled with variables.
	$duotone = isset( $block['attrs']['style']['color']['duotone'] ) ? $block['attrs']['style']['color']['duotone'] : null;
	$duotone_class = '';
	if ( is_array( $duotone ) && 'off' !== $settings['duotone'] && ! empty( $block['blockName'] ) ) {
		$dark       = dark_palette_map_duotone_colors( $duotone );
		$block_type = WP_Block_Type_Registry::get_instance()->get_registered( $block['blockName'] );
		if ( $dark && $block_type ) {
			$id       = 'dark-palette-duotone-' . substr( md5( implode( '|', $dark ) . '|' . implode( '|', $duotone ) ), 0, 10 );
			$selector = dark_palette_scoped_duotone_selector( $block_type, $id );
			if ( $selector ) {
				$css = 'html[data-dark-palette-appearance="dark"][data-dark-palette-disabled="false"] :is(' . $selector . '){filter:url(#' . $id . ')!important}';
				dark_palette_duotone_registry( $id, array( 'colors' => $dark, 'css' => $css ) );
				$duotone_class = $id;
			}
		}
	}

	$has_bg_image = $settings['dim'] > 0 && false !== stripos( $block_content, 'url(' );
	if ( ! $duotone_class && ! $has_bg_image ) {
		return $block_content;
	}

	$processor = new WP_HTML_Tag_Processor( $block_content );
	$first     = true;
	while ( $processor->next_tag() ) {
		if ( $first && $duotone_class ) {
			$processor->add_class( $duotone_class );
		}
		$first = false;
		if ( ! $has_bg_image ) {
			break;
		}
		$style = $processor->get_attribute( 'style' );
		if ( ! is_string( $style ) || false !== strpos( $style, '--dark-palette-bg-image' ) || false !== stripos( $style, 'data:' ) ) {
			continue;
		}
		// Use the last declaration: the gradient filter may have added a dark-aware copy.
		if ( preg_match_all( '/(?:^|;)\s*background-image\s*:\s*([^;]*url\([^;]*)/i', $style, $m ) ) {
			$value = trim( preg_replace( '/\s*!important\s*$/i', '', end( $m[1] ) ) );
			$processor->add_class( 'dark-palette-bg-image' );
			$processor->set_attribute( 'style', rtrim( trim( $style ), ';' ) . ';--dark-palette-bg-image:' . $value );
		}
	}
	return $processor->get_updated_html();
}
add_filter( 'render_block', 'dark_palette_filter_block_images', 20, 2 );

/** Print dark duotone filters (and any duotone CSS registered after <head>). */
function dark_palette_print_footer_images() {
	$css = dark_palette_pending_duotone_css();
	if ( $css ) {
		printf( "<style id=\"dark-palette-duotone-footer\">%s</style>\n", wp_strip_all_tags( $css ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
	foreach ( dark_palette_duotone_registry() as $id => $entry ) {
		if ( dark_palette_duotone_is_printed( $id, 'svg' ) ) {
			continue;
		}
		dark_palette_duotone_registry_update( $id, 'svg' );
		echo dark_palette_duotone_svg( $id, $entry['colors'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from sanitized colours.
	}
}
add_action( 'wp_footer', 'dark_palette_print_footer_images', 20 );
