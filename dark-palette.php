<?php
/**
 * Plugin Name:       Dark Palette
 * Plugin URI:        https://github.com/fabiohuwyler/dark-palette
 * Description:       Native dark mode for modern WordPress block themes.
 * Version:           1.3.0
 * Requires at least: 6.7
 * Requires PHP:      7.4
 * Author:            Fabio Huwyler
 * Author URI:        https://fabiohuwyler.ch
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       dark-palette
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const DARK_PALETTE_VERSION       = '1.3.0';
const DARK_PALETTE_OPTION        = 'dark_palette_colors';
const DARK_PALETTE_META          = '_dark_palette_disabled';
const DARK_PALETTE_META_BEHAVIOR = '_dark_palette_disabled_behavior';
const DARK_PALETTE_META_MESSAGE  = '_dark_palette_disabled_message';
const DARK_PALETTE_UI_OPTION     = 'dark_palette_disabled_ui';
const DARK_PALETTE_SCOPE_OPTION  = 'dark_palette_disabled_scopes';

require_once __DIR__ . '/images.php';



/** Load bundled translations for PHP and block metadata. */
function dark_palette_load_textdomain() {
	// phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound -- Loads the translations bundled with the plugin (German, French, Italian, Spanish).
	load_plugin_textdomain( 'dark-palette', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
}
add_action( 'init', 'dark_palette_load_textdomain', 0 );

/** Migrate settings and post metadata from pre-1.0 TT5 Dark Mode builds. */
function dark_palette_maybe_migrate_legacy_data() {
	if ( '1' === get_option( 'dark_palette_migrated_from_tt5', '0' ) ) {
		return;
	}

	$option_map = array(
		'tt5_dark_mode_colors'          => DARK_PALETTE_OPTION,
		'tt5_dark_mode_disabled_ui'     => DARK_PALETTE_UI_OPTION,
		'tt5_dark_mode_disabled_scopes' => DARK_PALETTE_SCOPE_OPTION,
	);

	foreach ( $option_map as $legacy => $current ) {
		if ( false === get_option( $current, false ) ) {
			$value = get_option( $legacy, false );
			if ( false !== $value ) {
				update_option( $current, $value );
			}
		}
	}

	global $wpdb;
	$meta_map = array(
		'_tt5_dark_mode_disabled'          => DARK_PALETTE_META,
		'_tt5_dark_mode_disabled_behavior' => DARK_PALETTE_META_BEHAVIOR,
		'_tt5_dark_mode_disabled_message'  => DARK_PALETTE_META_MESSAGE,
	);
	foreach ( $meta_map as $legacy => $current ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time rename of old meta keys; there is no API for renaming meta keys in bulk.
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->postmeta} SET meta_key = %s WHERE meta_key = %s AND NOT EXISTS (SELECT 1 FROM (SELECT * FROM {$wpdb->postmeta}) AS existing WHERE existing.post_id = {$wpdb->postmeta}.post_id AND existing.meta_key = %s)",
				$current,
				$legacy,
				$current
			)
		);
	}

	// Autoloaded so the check above never costs an extra query per request.
	update_option( 'dark_palette_migrated_from_tt5', '1', true );
}
add_action( 'init', 'dark_palette_maybe_migrate_legacy_data', 1 );

function dark_palette_default_colors() {
	return array(
		'base'     => '#111111',
		'contrast' => '#f7f7f7',
		'accent-1' => '#ffef71',
		'accent-2' => '#5b345a',
		'accent-3' => '#b7a9ff',
		'accent-4' => '#b8b8b8',
		'accent-5' => '#1c1c1c',
		'accent-6' => '#4a4a4a',
	);
}

function dark_palette_default_disabled_ui() {
	return array(
		'behavior' => 'message',
		'message'  => '',
	);
}

function dark_palette_default_unavailable_message() {
	return __( 'Dark mode is not available on this page.', 'dark-palette' );
}

function dark_palette_default_scopes() {
	return array(
		'archives'             => false,
		'search'               => false,
		'404'                  => false,
		'password_protected'   => false,
		'woocommerce_checkout' => false,
		'login'                => false,
		'templates'            => array(),
	);
}

/**
 * Expand a 3- or 6-digit hex colour to lowercase #rrggbb, or return ''.
 *
 * Native <input type="color"> only accepts the 6-digit form.
 *
 * @param string $color Colour value.
 * @return string
 */
function dark_palette_normalize_hex( $color ) {
	$color = sanitize_hex_color( trim( (string) $color ) );
	if ( ! $color ) {
		return '';
	}
	$color = strtolower( $color );
	if ( 4 === strlen( $color ) ) {
		$color = '#' . $color[1] . $color[1] . $color[2] . $color[2] . $color[3] . $color[3];
	}
	return $color;
}

/**
 * Suggest a dark counterpart by mirroring a colour's HSL lightness.
 *
 * Light backgrounds become dark, dark text becomes light, and hue and
 * saturation are kept, so brand accents stay recognisable.
 *
 * @param string $color Original colour.
 * @return string Suggested #rrggbb colour, or '' if the original is not hex.
 */
function dark_palette_suggest_dark_color( $color ) {
	$color = dark_palette_normalize_hex( $color );
	if ( ! $color ) {
		return '';
	}

	$r = hexdec( substr( $color, 1, 2 ) ) / 255;
	$g = hexdec( substr( $color, 3, 2 ) ) / 255;
	$b = hexdec( substr( $color, 5, 2 ) ) / 255;

	$max = max( $r, $g, $b );
	$min = min( $r, $g, $b );
	$l   = ( $max + $min ) / 2;
	$h   = 0;
	$s   = 0;
	$d   = $max - $min;
	if ( $d > 0 ) {
		$s = $l > 0.5 ? $d / ( 2 - $max - $min ) : $d / ( $max + $min );
		if ( $max === $r ) {
			$h = ( $g - $b ) / $d + ( $g < $b ? 6 : 0 );
		} elseif ( $max === $g ) {
			$h = ( $b - $r ) / $d + 2;
		} else {
			$h = ( $r - $g ) / $d + 4;
		}
		$h /= 6;
	}

	$l = 1 - $l;

	$hue_to_rgb = function ( $p, $q, $t ) {
		if ( $t < 0 ) {
			++$t;
		}
		if ( $t > 1 ) {
			--$t;
		}
		if ( $t < 1 / 6 ) {
			return $p + ( $q - $p ) * 6 * $t;
		}
		if ( $t < 1 / 2 ) {
			return $q;
		}
		if ( $t < 2 / 3 ) {
			return $p + ( $q - $p ) * ( 2 / 3 - $t ) * 6;
		}
		return $p;
	};

	if ( 0 == $s ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- float comparison.
		$r = $l;
		$g = $l;
		$b = $l;
	} else {
		$q = $l < 0.5 ? $l * ( 1 + $s ) : $l + $s - $l * $s;
		$p = 2 * $l - $q;
		$r = $hue_to_rgb( $p, $q, $h + 1 / 3 );
		$g = $hue_to_rgb( $p, $q, $h );
		$b = $hue_to_rgb( $p, $q, $h - 1 / 3 );
	}

	return sprintf( '#%02x%02x%02x', (int) round( $r * 255 ), (int) round( $g * 255 ), (int) round( $b * 255 ) );
}

/**
 * Dark counterparts suggested by the active theme.
 *
 * A theme can ship its own dark colours in theme.json, keyed by palette slug:
 * "settings": { "custom": { "darkPalette": { "base": "#1e1a16", ... } } }
 * Style variations can override them, so each variation gets matching darks.
 *
 * @return array<string,string>
 */
function dark_palette_get_theme_counterparts() {
	if ( ! function_exists( 'wp_get_global_settings' ) ) {
		return array();
	}
	$suggested = wp_get_global_settings( array( 'custom', 'darkPalette' ) );
	if ( ! is_array( $suggested ) ) {
		return array();
	}
	$output = array();
	foreach ( $suggested as $slug => $color ) {
		$color = is_string( $color ) ? dark_palette_normalize_hex( $color ) : '';
		if ( $color ) {
			$output[ sanitize_key( $slug ) ] = $color;
		}
	}
	return $output;
}

/**
 * Default dark counterparts for every slug in the active palette.
 *
 * Colours the theme suggests in theme.json come first. Twenty Twenty-Five slugs
 * use the hand-tuned defaults. Any other slug gets a lightness-mirrored
 * suggestion of its original colour, so a theme with slugs like "primary" or
 * "foreground" never ends up with every colour replaced by the same near-black
 * (which made text invisible).
 *
 * @return array<string,string>
 */
function dark_palette_get_default_counterparts() {
	$defaults = array_merge( dark_palette_default_colors(), dark_palette_get_theme_counterparts() );
	$original = dark_palette_get_original_colors();
	foreach ( $original as $slug => $color ) {
		if ( isset( $defaults[ $slug ] ) ) {
			continue;
		}
		$suggestion = dark_palette_suggest_dark_color( $color );
		if ( $suggestion ) {
			$defaults[ $slug ] = $suggestion;
		}
	}

	/**
	 * Filters the suggested dark counterparts, before saved settings are applied.
	 *
	 * @param array<string,string> $defaults Dark colour by palette slug (#rrggbb).
	 * @param array<string,string> $original The active palette by slug.
	 */
	$filtered = apply_filters( 'dark_palette_default_colors', $defaults, $original );
	return is_array( $filtered ) ? $filtered : $defaults;
}

function dark_palette_get_colors() {
	$saved  = get_option( DARK_PALETTE_OPTION, array() );
	$colors = wp_parse_args( is_array( $saved ) ? $saved : array(), dark_palette_get_default_counterparts() );
	$output = array();
	foreach ( $colors as $slug => $color ) {
		$color = dark_palette_normalize_hex( $color );
		if ( $color ) {
			$output[ sanitize_key( $slug ) ] = $color;
		}
	}
	return $output;
}

function dark_palette_get_disabled_ui() {
	$saved = get_option( DARK_PALETTE_UI_OPTION, array() );
	$ui    = wp_parse_args( is_array( $saved ) ? $saved : array(), dark_palette_default_disabled_ui() );
	if ( '' === trim( (string) $ui['message'] ) || 'Dark mode is not available on this page.' === $ui['message'] ) {
		$ui['message'] = dark_palette_default_unavailable_message();
	}
	return $ui;
}

function dark_palette_get_scopes() {
	$saved  = get_option( DARK_PALETTE_SCOPE_OPTION, array() );
	$scopes = wp_parse_args( is_array( $saved ) ? $saved : array(), dark_palette_default_scopes() );
	$scopes['templates'] = isset( $scopes['templates'] ) && is_array( $scopes['templates'] )
		? array_values( array_filter( array_map( 'sanitize_key', $scopes['templates'] ) ) )
		: array();
	return $scopes;
}

/**
 * Palette origins the site actually uses.
 *
 * WordPress keeps its default palette in the settings even when the theme turns it
 * off ("defaultPalette": false); those colours are not available on the site, so
 * they are skipped.
 *
 * @param array $settings Global settings.
 * @return string[]
 */
function dark_palette_palette_origins( $settings ) {
	$uses_default = ! isset( $settings['color']['defaultPalette'] ) || false !== $settings['color']['defaultPalette'];
	return $uses_default ? array( 'theme', 'default', 'custom' ) : array( 'theme', 'custom' );
}

/**
 * Keep only the colours of slugs the active palette uses.
 *
 * Falls back to everything when the palette cannot be read, so nothing disappears
 * on sites without theme.json colours.
 *
 * @param array<string,string> $colors Colours by slug.
 * @return array<string,string>
 */
function dark_palette_only_used_slugs( $colors ) {
	$original = dark_palette_get_original_colors();
	if ( ! $original ) {
		return $colors;
	}
	$used = array();
	foreach ( array_keys( $original ) as $slug ) {
		if ( isset( $colors[ $slug ] ) ) {
			$used[ $slug ] = $colors[ $slug ];
		}
	}
	return $used;
}

/** Return the active theme palette keyed by preset slug. */
function dark_palette_get_original_colors() {
	$colors = array();
	if ( ! function_exists( 'wp_get_global_settings' ) ) {
		return $colors;
	}

	$settings = wp_get_global_settings();
	$palettes = isset( $settings['color']['palette'] ) && is_array( $settings['color']['palette'] ) ? $settings['color']['palette'] : array();
	foreach ( dark_palette_palette_origins( $settings ) as $origin ) {
		if ( empty( $palettes[ $origin ] ) || ! is_array( $palettes[ $origin ] ) ) {
			continue;
		}
		foreach ( $palettes[ $origin ] as $item ) {
			if ( empty( $item['slug'] ) || empty( $item['color'] ) ) {
				continue;
			}
			$slug = sanitize_key( $item['slug'] );
			if ( ! isset( $colors[ $slug ] ) ) {
				$colors[ $slug ] = sanitize_text_field( $item['color'] );
			}
		}
	}
	return $colors;
}

/** Register the block and per-entry editor settings. */
function dark_palette_init() {
	register_block_type( __DIR__ );
	wp_set_script_translations( 'dark-palette-appearance-toggle-editor-script', 'dark-palette', __DIR__ . '/languages' );

	// An empty post type registers the meta for every post type, including
	// custom post types registered after this hook runs.
	$can_edit = function ( $allowed, $meta_key, $post_id ) {
		return current_user_can( 'edit_post', $post_id );
	};
	register_post_meta(
		'',
		DARK_PALETTE_META,
		array(
			'type'              => 'boolean',
			'single'            => true,
			'default'           => false,
			'show_in_rest'      => true,
			'sanitize_callback' => 'rest_sanitize_boolean',
			'auth_callback'     => $can_edit,
		)
	);
	register_post_meta(
		'',
		DARK_PALETTE_META_BEHAVIOR,
		array(
			'type'              => 'string',
			'single'            => true,
			'default'           => '',
			'show_in_rest'      => array(
				'schema' => array(
					'type' => 'string',
					'enum' => array( '', 'hide', 'message', 'disabled' ),
				),
			),
			'sanitize_callback' => function ( $value ) {
				return in_array( $value, array( '', 'hide', 'message', 'disabled' ), true ) ? $value : '';
			},
			'auth_callback'     => $can_edit,
		)
	);
	register_post_meta(
		'',
		DARK_PALETTE_META_MESSAGE,
		array(
			'type'              => 'string',
			'single'            => true,
			'default'           => '',
			'show_in_rest'      => true,
			'sanitize_callback' => 'sanitize_textarea_field',
			'auth_callback'     => $can_edit,
		)
	);

	$view = include __DIR__ . '/view.asset.php';
	wp_register_script(
		'dark-palette-view',
		plugins_url( 'view.js', __FILE__ ),
		$view['dependencies'],
		$view['version'],
		array(
			'in_footer' => false,
			'strategy'  => 'defer',
		)
	);
}
add_action( 'init', 'dark_palette_init' );

/**
 * Template slugs that describe the current request.
 *
 * Block themes record the template actually chosen by the template
 * hierarchy in $_wp_current_template_id ("theme//slug") before wp_head
 * runs, so templates such as "home", "category" or "single-product" can be
 * matched on any request, not only on singular views. The legacy pseudo
 * slugs (page, single, attachment) and custom page templates are kept so
 * settings saved by earlier versions keep working.
 *
 * @return string[]
 */
function dark_palette_current_template_slugs() {
	global $_wp_current_template_id;

	$slugs = array();
	if ( is_string( $_wp_current_template_id ) && false !== strpos( $_wp_current_template_id, '//' ) ) {
		$parts   = explode( '//', $_wp_current_template_id, 2 );
		$slugs[] = sanitize_key( $parts[1] );
	}

	if ( is_singular() ) {
		$template = get_page_template_slug( get_queried_object_id() );
		if ( $template && 'default' !== $template ) {
			$template = str_replace( '\\', '/', $template );
			$slugs[]  = sanitize_key( basename( $template, '.html' ) );
		} elseif ( is_page() ) {
			$slugs[] = 'page';
		} elseif ( is_attachment() ) {
			$slugs[] = 'attachment';
		} else {
			$slugs[] = 'single';
		}
	}

	return array_values( array_unique( array_filter( $slugs ) ) );
}

/** Back-compat wrapper: the most specific template slug for this request. */
function dark_palette_current_template_slug() {
	$slugs = dark_palette_current_template_slugs();
	return $slugs ? $slugs[0] : '';
}

/** Whether dark mode is disabled in the current frontend context. */
function dark_palette_is_disabled() {
	static $cache = array();

	// Cache per queried object; this runs once in <head> and once per toggle block.
	$key = (string) get_queried_object_id() . '|' . ( is_singular() ? 's' : 'n' );
	if ( isset( $cache[ $key ] ) ) {
		return $cache[ $key ];
	}

	$disabled = dark_palette_compute_is_disabled();

	/**
	 * Filter whether dark mode is disabled for the current request.
	 *
	 * @param bool $disabled Whether dark mode is disabled.
	 */
	$disabled = (bool) apply_filters( 'dark_palette_is_disabled', $disabled );

	$cache[ $key ] = $disabled;
	return $disabled;
}

/** Evaluate every configured opt-out for the current request. */
function dark_palette_compute_is_disabled() {
	$scopes = dark_palette_get_scopes();

	if ( is_singular() && (bool) get_post_meta( get_queried_object_id(), DARK_PALETTE_META, true ) ) {
		return true;
	}
	if ( is_singular() && ! empty( $scopes['password_protected'] ) && post_password_required( get_queried_object_id() ) ) {
		return true;
	}
	if ( ! empty( $scopes['search'] ) && is_search() ) {
		return true;
	}
	if ( ! empty( $scopes['404'] ) && is_404() ) {
		return true;
	}
	if ( ! empty( $scopes['archives'] ) && is_archive() ) {
		return true;
	}
	if ( ! empty( $scopes['woocommerce_checkout'] ) && function_exists( 'is_checkout' ) && is_checkout() ) {
		return true;
	}

	return (bool) array_intersect( dark_palette_current_template_slugs(), $scopes['templates'] );
}

function dark_palette_get_effective_disabled_ui() {
	$global = dark_palette_get_disabled_ui();
	if ( ! is_singular() ) {
		return $global;
	}

	$post_id  = get_queried_object_id();
	$behavior = get_post_meta( $post_id, DARK_PALETTE_META_BEHAVIOR, true );
	$message  = get_post_meta( $post_id, DARK_PALETTE_META_MESSAGE, true );
	if ( ! in_array( $behavior, array( 'hide', 'message', 'disabled' ), true ) ) {
		$behavior = $global['behavior'];
	}
	if ( '' === trim( (string) $message ) ) {
		$message = $global['message'];
	}
	return array( 'behavior' => $behavior, 'message' => $message );
}

/** Apply the stored/system preference before the page paints. */
function dark_palette_print_boot_script() {
	$disabled = dark_palette_is_disabled();
	$script   = '(function(){'
		. 'var disabled=' . wp_json_encode( $disabled ) . ';'
		. 'var preference="auto";'
		. 'try{var stored=window.localStorage.getItem("dark-palette-preference");if(stored==="light"||stored==="dark"||stored==="auto"){preference=stored;}}catch(e){}'
		. 'var dark=!disabled&&(preference==="dark"||(preference==="auto"&&!!window.matchMedia&&window.matchMedia("(prefers-color-scheme: dark)").matches));'
		. 'var root=document.documentElement;'
		. 'root.dataset.darkPaletteDisabled=disabled?"true":"false";'
		. 'root.dataset.darkPaletteAppearance=dark?"dark":"light";'
		. 'root.dataset.darkPalettePreference=preference;'
		. 'root.style.colorScheme=dark?"dark":"light";'
		. '})();';
	wp_print_inline_script_tag( $script, array( 'id' => 'dark-palette-boot' ) );
}
add_action( 'wp_head', 'dark_palette_print_boot_script', 0 );

/** Load the small runtime that powers toggles and follows system changes. */
function dark_palette_enqueue_view_script() {
	// Loaded on every frontend page (not only where the block is) so pages in
	// Auto mode follow live OS appearance changes and stay in sync across tabs.
	wp_enqueue_script( 'dark-palette-view' );
}
add_action( 'wp_enqueue_scripts', 'dark_palette_enqueue_view_script' );

/** Print the configured palette after block styles are available. */
function dark_palette_print_palette() {
	$colors = dark_palette_only_used_slugs( dark_palette_get_colors() );
	$css    = 'html[data-dark-palette-appearance="dark"][data-dark-palette-disabled="false"]{';
	foreach ( $colors as $slug => $color ) {
		// Both values are already constrained to sanitize_key() / #rrggbb.
		$css .= '--wp--preset--color--' . $slug . ':' . $color . ';';
	}
	if ( dark_palette_should_remap_gradients() ) {
		foreach ( dark_palette_get_preset_gradients() as $slug => $gradient ) {
			$remapped = dark_palette_remap_gradient_colors( $gradient, 'dark' );
			if ( $remapped !== $gradient && ! preg_match( '/[{};<>]/', $remapped ) ) {
				$css .= '--wp--preset--gradient--' . $slug . ':' . $remapped . ';';
			}
		}
	}
	$css .= dark_palette_duotone_preset_declarations();
	$css .= '}';
	$css .= dark_palette_images_css();
	// Block themes render the page before <head>, so custom duotone rules are usually known here.
	$css .= dark_palette_pending_duotone_css();
	// esc_html() would turn the selector quotes into entities, so strip tags instead.
	printf( "<style id=\"dark-palette-palette\">%s</style>\n", wp_strip_all_tags( $css ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}
add_action( 'wp_head', 'dark_palette_print_palette', 20 );

/**
 * Whether gradient colours should follow the dark palette.
 *
 * @return bool
 */
function dark_palette_should_remap_gradients() {
	/**
	 * Filter whether gradients that use palette colours follow the dark palette.
	 *
	 * @param bool $remap Default true.
	 */
	return (bool) apply_filters( 'dark_palette_remap_gradients', true );
}

/**
 * Map "r,g,b" of every hex colour in the active palette to its slug.
 *
 * @return array<string,string>
 */
function dark_palette_get_color_lookup() {
	static $lookup = null;
	if ( null !== $lookup ) {
		return $lookup;
	}
	$lookup = array();
	foreach ( dark_palette_get_original_colors() as $slug => $color ) {
		$hex = dark_palette_normalize_hex( $color );
		if ( ! $hex ) {
			continue;
		}
		$key = hexdec( substr( $hex, 1, 2 ) ) . ',' . hexdec( substr( $hex, 3, 2 ) ) . ',' . hexdec( substr( $hex, 5, 2 ) );
		if ( ! isset( $lookup[ $key ] ) ) {
			$lookup[ $key ] = $slug;
		}
	}
	return $lookup;
}

/** Preset gradients from theme.json, keyed by slug. */
function dark_palette_get_preset_gradients() {
	$gradients = array();
	if ( ! function_exists( 'wp_get_global_settings' ) ) {
		return $gradients;
	}
	$settings = wp_get_global_settings();
	$presets  = isset( $settings['color']['gradients'] ) && is_array( $settings['color']['gradients'] ) ? $settings['color']['gradients'] : array();
	// Same as for colours: skip WordPress's default gradients when the theme turns them off.
	$origins  = ( isset( $settings['color']['defaultGradients'] ) && false === $settings['color']['defaultGradients'] ) ? array( 'theme', 'custom' ) : array( 'theme', 'default', 'custom' );
	foreach ( $origins as $origin ) {
		if ( empty( $presets[ $origin ] ) || ! is_array( $presets[ $origin ] ) ) {
			continue;
		}
		foreach ( $presets[ $origin ] as $item ) {
			if ( empty( $item['slug'] ) || empty( $item['gradient'] ) || ! is_string( $item['gradient'] ) ) {
				continue;
			}
			$slug = sanitize_key( $item['slug'] );
			if ( ! isset( $gradients[ $slug ] ) ) {
				$gradients[ $slug ] = $item['gradient'];
			}
		}
	}
	return $gradients;
}

/**
 * Replace palette-like colours inside CSS gradients.
 *
 * The gradient picker stores literal values such as rgba(232,228,214,0)
 * even when a palette colour was chosen, and hand-picked colours are often
 * only close to a palette colour. Each colour is matched to the nearest
 * palette colour by perceptual distance (CIE Lab):
 *
 * - Exact match: becomes var(--wp--preset--color--slug), or
 *   color-mix(in srgb, var(...) N%, transparent) when it has transparency.
 * - Near match: shifted the same way its palette neighbour is shifted, and
 *   written as light-dark(original, dark) in mode-independent contexts.
 * - Anything further away is left alone, so deliberate colours stay put.
 *
 * @param string $css     Any CSS text, e.g. a style attribute or gradient.
 * @param string $context 'inline' (rendered in both modes) or 'dark'
 *                        (only applies in dark mode, so concrete values).
 * @return string
 */
function dark_palette_remap_gradient_colors( $css, $context = 'inline' ) {
	if ( false === stripos( $css, 'gradient(' ) || ! dark_palette_get_color_lookup() ) {
		return $css;
	}

	// A gradient function, allowing two levels of nested parentheses (rgba(), var()).
	$gradient_pattern = '/(?:repeating-)?(?:linear|radial|conic)-gradient\((?:[^()]|\((?:[^()]|\([^()]*\))*\))*\)/i';

	return preg_replace_callback(
		$gradient_pattern,
		function ( $match ) use ( $context ) {
			return preg_replace_callback(
				'/#[0-9a-f]{8}\b|#[0-9a-f]{6}\b|#[0-9a-f]{3,4}\b|rgba?\([^()]*\)/i',
				function ( $color ) use ( $context ) {
					return dark_palette_remap_single_color( $color[0], $context );
				},
				$match[0]
			);
		},
		$css
	);
}

/**
 * Turn one colour token into its dark-aware replacement, if it is close
 * enough to a palette colour.
 *
 * @param string $token   Colour token.
 * @param string $context 'inline' or 'dark'.
 * @return string
 */
function dark_palette_remap_single_color( $token, $context = 'inline' ) {
	$rgba = dark_palette_parse_color( $token );
	if ( ! $rgba ) {
		return $token;
	}
	$mapped = dark_palette_map_color( $rgba );
	if ( ! $mapped ) {
		return $token;
	}

	$dark = dark_palette_format_rgba( $mapped['dark'], $rgba[3] );
	if ( 'dark' === $context ) {
		return $dark;
	}

	if ( $mapped['exact'] ) {
		$var = 'var(--wp--preset--color--' . $mapped['slug'] . ')';
		if ( $rgba[3] >= 1 ) {
			return $var;
		}
		$percent = rtrim( rtrim( number_format( max( 0, $rgba[3] ) * 100, 2, '.', '' ), '0' ), '.' );
		return 'color-mix(in srgb, ' . $var . ' ' . $percent . '%, transparent)';
	}

	// The boot script sets color-scheme on <html>, which light-dark() follows.
	return 'light-dark(' . dark_palette_format_rgba( $rgba, $rgba[3] ) . ', ' . $dark . ')';
}

/**
 * Find the nearest palette colour and derive the dark equivalent.
 *
 * @param array $rgba [r, g, b, alpha].
 * @return array|null { slug, exact, dark: [r, g, b] }
 */
function dark_palette_map_color( $rgba ) {
	static $palette = null;
	if ( null === $palette ) {
		$palette   = array();
		$originals = dark_palette_get_original_colors();
		$darks     = dark_palette_get_colors();
		foreach ( $originals as $slug => $color ) {
			$hex  = dark_palette_normalize_hex( $color );
			$dark = isset( $darks[ $slug ] ) ? $darks[ $slug ] : '';
			if ( ! $hex || ! $dark ) {
				continue;
			}
			$palette[ $slug ] = array(
				'lab'  => dark_palette_rgb_to_lab( dark_palette_hex_to_rgb( $hex ) ),
				'dark' => dark_palette_rgb_to_lab( dark_palette_hex_to_rgb( $dark ) ),
			);
		}
	}
	if ( ! $palette ) {
		return null;
	}

	$lab       = dark_palette_rgb_to_lab( $rgba );
	$best_slug = '';
	$best_dist = INF;
	foreach ( $palette as $slug => $entry ) {
		$dist = sqrt( pow( $lab[0] - $entry['lab'][0], 2 ) + pow( $lab[1] - $entry['lab'][1], 2 ) + pow( $lab[2] - $entry['lab'][2], 2 ) );
		if ( $dist < $best_dist ) {
			$best_dist = $dist;
			$best_slug = $slug;
		}
	}

	/**
	 * Maximum CIE76 distance (ΔE) at which a gradient colour still counts as
	 * a variant of a palette colour. Around 2 is barely visible; 20 covers
	 * clearly related tints and shades. Return 0 to allow exact matches only.
	 *
	 * @param float $distance Default 20.
	 */
	$max = (float) apply_filters( 'dark_palette_gradient_match_distance', 20 );
	if ( $best_dist > max( 0.5, $max ) ) {
		return null;
	}

	$entry = $palette[ $best_slug ];
	if ( $best_dist <= 0.5 ) {
		return array(
			'slug'  => $best_slug,
			'exact' => true,
			'dark'  => dark_palette_lab_to_rgb( $entry['dark'] ),
		);
	}

	// Apply the colour's offset from its palette neighbour to the dark
	// counterpart. When the counterpart flips lightness (light ↔ dark), the
	// lightness offset flips too, so "a bit darker than the light cream"
	// becomes "a bit lighter than the dark brown".
	$delta_l = $lab[0] - $entry['lab'][0];
	if ( ( $entry['lab'][0] - 50 ) * ( $entry['dark'][0] - 50 ) < 0 ) {
		$delta_l = -$delta_l;
	}
	$dark_lab = array(
		max( 0, min( 100, $entry['dark'][0] + $delta_l ) ),
		$entry['dark'][1] + ( $lab[1] - $entry['lab'][1] ),
		$entry['dark'][2] + ( $lab[2] - $entry['lab'][2] ),
	);

	return array(
		'slug'  => $best_slug,
		'exact' => false,
		'dark'  => dark_palette_lab_to_rgb( $dark_lab ),
	);
}

/** Convert #rrggbb to [r, g, b]. */
function dark_palette_hex_to_rgb( $hex ) {
	return array( hexdec( substr( $hex, 1, 2 ) ), hexdec( substr( $hex, 3, 2 ) ), hexdec( substr( $hex, 5, 2 ) ) );
}

/** Format [r, g, b] plus alpha as #rrggbb or rgba(). */
function dark_palette_format_rgba( $rgb, $alpha ) {
	if ( $alpha >= 1 ) {
		return sprintf( '#%02x%02x%02x', $rgb[0], $rgb[1], $rgb[2] );
	}
	$alpha = rtrim( rtrim( number_format( max( 0, $alpha ), 3, '.', '' ), '0' ), '.' );
	return 'rgba(' . (int) $rgb[0] . ',' . (int) $rgb[1] . ',' . (int) $rgb[2] . ',' . ( '' === $alpha ? '0' : $alpha ) . ')';
}

/** sRGB [r, g, b] (0–255) to CIE Lab (D65). */
function dark_palette_rgb_to_lab( $rgb ) {
	$lin = array();
	for ( $i = 0; $i < 3; $i++ ) {
		$c       = $rgb[ $i ] / 255;
		$lin[ $i ] = $c <= 0.04045 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 );
	}
	$x = ( $lin[0] * 0.4124 + $lin[1] * 0.3576 + $lin[2] * 0.1805 ) / 0.95047;
	$y = ( $lin[0] * 0.2126 + $lin[1] * 0.7152 + $lin[2] * 0.0722 );
	$z = ( $lin[0] * 0.0193 + $lin[1] * 0.1192 + $lin[2] * 0.9505 ) / 1.08883;
	$f = function ( $t ) {
		return $t > 0.008856 ? pow( $t, 1 / 3 ) : ( 7.787 * $t + 16 / 116 );
	};
	return array( 116 * $f( $y ) - 16, 500 * ( $f( $x ) - $f( $y ) ), 200 * ( $f( $y ) - $f( $z ) ) );
}

/** CIE Lab (D65) to sRGB [r, g, b], clamped to the displayable range. */
function dark_palette_lab_to_rgb( $lab ) {
	$fy = ( $lab[0] + 16 ) / 116;
	$fx = $fy + $lab[1] / 500;
	$fz = $fy - $lab[2] / 200;
	$g  = function ( $t ) {
		return pow( $t, 3 ) > 0.008856 ? pow( $t, 3 ) : ( $t - 16 / 116 ) / 7.787;
	};
	$x = $g( $fx ) * 0.95047;
	$y = $g( $fy );
	$z = $g( $fz ) * 1.08883;
	$lin = array(
		$x * 3.2406 + $y * -1.5372 + $z * -0.4986,
		$x * -0.9689 + $y * 1.8758 + $z * 0.0415,
		$x * 0.0557 + $y * -0.2040 + $z * 1.0570,
	);
	$out = array();
	foreach ( $lin as $c ) {
		$c     = $c <= 0.0031308 ? 12.92 * $c : 1.055 * pow( max( 0, $c ), 1 / 2.4 ) - 0.055;
		$out[] = (int) round( max( 0, min( 1, $c ) ) * 255 );
	}
	return $out;
}

/**
 * Parse a hex or rgb()/rgba() colour into [r, g, b, alpha].
 *
 * @param string $token Colour token.
 * @return array|null
 */
function dark_palette_parse_color( $token ) {
	$token = is_string( $token ) ? trim( $token ) : '';
	if ( '' === $token ) {
		return null;
	}
	if ( '#' === $token[0] ) {
		if ( ! preg_match( '/^#(?:[0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/i', $token ) ) {
			return null;
		}
		$hex = substr( $token, 1 );
		if ( 3 === strlen( $hex ) || 4 === strlen( $hex ) ) {
			$hex = preg_replace( '/(.)/', '$1$1', $hex );
		}
		$alpha = 8 === strlen( $hex ) ? hexdec( substr( $hex, 6, 2 ) ) / 255 : 1;
		return array( hexdec( substr( $hex, 0, 2 ) ), hexdec( substr( $hex, 2, 2 ) ), hexdec( substr( $hex, 4, 2 ) ), $alpha );
	}

	// Accept both rgba(1, 2, 3, 0.5) and the modern rgb(1 2 3 / 50%).
	if ( ! preg_match( '/^rgba?\(\s*([\d.]+)\s*[ ,]\s*([\d.]+)\s*[ ,]\s*([\d.]+)\s*(?:[,\/]\s*([\d.]+)(%?)\s*)?\)$/i', $token, $m ) ) {
		return null;
	}
	$alpha = 1;
	if ( isset( $m[4] ) && '' !== $m[4] ) {
		$alpha = (float) $m[4];
		if ( '%' === $m[5] ) {
			$alpha /= 100;
		}
	}
	return array( (int) round( (float) $m[1] ), (int) round( (float) $m[2] ), (int) round( (float) $m[3] ), min( 1, $alpha ) );
}

/**
 * Rewrite gradients in a block's inline styles to use palette variables.
 *
 * @param string $block_content Rendered block HTML.
 * @return string
 */
function dark_palette_filter_block_gradients( $block_content ) {
	if ( is_admin() || false === stripos( $block_content, 'gradient(' ) || ! dark_palette_should_remap_gradients() ) {
		return $block_content;
	}

	$processor = new WP_HTML_Tag_Processor( $block_content );
	$changed   = false;
	while ( $processor->next_tag() ) {
		$style = $processor->get_attribute( 'style' );
		if ( ! is_string( $style ) || false === stripos( $style, 'gradient(' ) ) {
			continue;
		}
		$remapped = dark_palette_remap_style_gradients( $style );
		if ( $remapped !== $style ) {
			$processor->set_attribute( 'style', $remapped );
			$changed = true;
		}
	}
	return $changed ? $processor->get_updated_html() : $block_content;
}

/**
 * Remap gradients in a style attribute, keeping each original declaration
 * in front of its replacement. Browsers without color-mix() or light-dark()
 * drop the new declaration and keep showing the original gradient.
 *
 * @param string $style Inline style.
 * @return string
 */
function dark_palette_remap_style_gradients( $style ) {
	// Data URIs can contain semicolons, so don't split those styles.
	if ( false !== stripos( $style, 'url(' ) ) {
		return dark_palette_remap_gradient_colors( $style );
	}
	$declarations = array_filter( array_map( 'trim', explode( ';', $style ) ), 'strlen' );
	$output       = array();
	foreach ( $declarations as $declaration ) {
		$output[] = $declaration;
		$remapped = dark_palette_remap_gradient_colors( $declaration );
		if ( $remapped !== $declaration ) {
			$output[] = $remapped;
		}
	}
	return implode( ';', $output ) . ';';
}
add_filter( 'render_block', 'dark_palette_filter_block_gradients' );

function dark_palette_enqueue_editor_sidebar() {
	$asset = include __DIR__ . '/post-editor.asset.php';
	wp_enqueue_script( 'dark-palette-post-editor', plugins_url( 'post-editor.js', __FILE__ ), $asset['dependencies'], $asset['version'], true );
	wp_set_script_translations( 'dark-palette-post-editor', 'dark-palette', __DIR__ . '/languages' );
}
add_action( 'enqueue_block_editor_assets', 'dark_palette_enqueue_editor_sidebar' );

/** Force the WordPress login screen to light mode when configured. */
function dark_palette_login_boot_script() {
	$scopes = dark_palette_get_scopes();
	if ( empty( $scopes['login'] ) ) {
		return;
	}
	wp_print_inline_script_tag(
		'document.documentElement.dataset.darkPaletteDisabled="true";document.documentElement.dataset.darkPaletteAppearance="light";document.documentElement.style.colorScheme="light";',
		array( 'id' => 'dark-palette-login-boot' )
	);
}
add_action( 'login_head', 'dark_palette_login_boot_script', 0 );

function dark_palette_sanitize_colors( $value ) {
	$defaults = dark_palette_get_default_counterparts();
	$output   = array();
	$value    = is_array( $value ) ? $value : array();
	// Colours of slugs the current theme does not use are not shown on the settings
	// screen. Keep their saved values, so switching back to another theme loses nothing.
	$saved = get_option( DARK_PALETTE_OPTION, array() );
	$saved = is_array( $saved ) ? $saved : array();

	foreach ( array_unique( array_merge( array_keys( $defaults ), array_keys( $saved ) ) ) as $slug ) {
		$slug  = sanitize_key( $slug );
		$color = isset( $value[ $slug ] ) ? dark_palette_normalize_hex( $value[ $slug ] ) : '';
		if ( ! $color && isset( $saved[ $slug ] ) ) {
			$color = dark_palette_normalize_hex( $saved[ $slug ] );
		}
		if ( ! $color && isset( $defaults[ $slug ] ) ) {
			$color = $defaults[ $slug ];
		}
		if ( $color ) {
			$output[ $slug ] = $color;
		}
	}
	return $output;
}

function dark_palette_sanitize_disabled_ui( $value ) {
	$defaults = dark_palette_default_disabled_ui();
	$value    = is_array( $value ) ? $value : array();
	$behavior = isset( $value['behavior'] ) && in_array( $value['behavior'], array( 'hide', 'message', 'disabled' ), true ) ? $value['behavior'] : $defaults['behavior'];
	$message  = isset( $value['message'] ) ? sanitize_textarea_field( $value['message'] ) : '';
	return array( 'behavior' => $behavior, 'message' => $message );
}

function dark_palette_sanitize_scopes( $value ) {
	$value = is_array( $value ) ? $value : array();
	$out   = dark_palette_default_scopes();
	foreach ( array( 'archives', 'search', '404', 'password_protected', 'woocommerce_checkout', 'login' ) as $key ) {
		$out[ $key ] = ! empty( $value[ $key ] );
	}
	$out['templates'] = isset( $value['templates'] ) && is_array( $value['templates'] )
		? array_values( array_unique( array_filter( array_map( 'sanitize_key', $value['templates'] ) ) ) )
		: array();
	return $out;
}

function dark_palette_admin_init() {
	register_setting( 'dark_palette_settings', DARK_PALETTE_OPTION, array( 'type' => 'array', 'sanitize_callback' => 'dark_palette_sanitize_colors', 'default' => dark_palette_default_colors() ) );
	register_setting( 'dark_palette_settings', DARK_PALETTE_UI_OPTION, array( 'type' => 'array', 'sanitize_callback' => 'dark_palette_sanitize_disabled_ui', 'default' => dark_palette_default_disabled_ui() ) );
	register_setting( 'dark_palette_settings', DARK_PALETTE_IMAGES_OPTION, array( 'type' => 'array', 'sanitize_callback' => 'dark_palette_sanitize_images', 'default' => dark_palette_default_images() ) );
	register_setting( 'dark_palette_settings', DARK_PALETTE_SCOPE_OPTION, array( 'type' => 'array', 'sanitize_callback' => 'dark_palette_sanitize_scopes', 'default' => dark_palette_default_scopes() ) );
}
add_action( 'admin_init', 'dark_palette_admin_init' );

/**
 * Let anyone who can open the settings screen also save it.
 *
 * options.php requires manage_options by default, while the screen itself
 * is gated on edit_theme_options.
 */
function dark_palette_settings_capability() {
	return 'edit_theme_options';
}
add_filter( 'option_page_capability_dark_palette_settings', 'dark_palette_settings_capability' );

/** Add a Settings shortcut to the Plugins screen. */
function dark_palette_action_links( $links ) {
	if ( current_user_can( 'edit_theme_options' ) ) {
		array_unshift(
			$links,
			sprintf(
				'<a href="%s">%s</a>',
				esc_url( admin_url( 'themes.php?page=dark-palette' ) ),
				esc_html__( 'Settings', 'dark-palette' )
			)
		);
	}
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'dark_palette_action_links' );

function dark_palette_admin_menu() {
	add_theme_page( __( 'Dark Palette', 'dark-palette' ), __( 'Dark Palette', 'dark-palette' ), 'edit_theme_options', 'dark-palette', 'dark_palette_render_settings_page' );
}
add_action( 'admin_menu', 'dark_palette_admin_menu' );

function dark_palette_get_template_choices() {
	$choices = array(
		'page'       => __( 'Default Page template', 'dark-palette' ),
		'single'     => __( 'Default Single Post template', 'dark-palette' ),
		'attachment' => __( 'Attachment template', 'dark-palette' ),
	);
	if ( function_exists( 'get_block_templates' ) ) {
		foreach ( get_block_templates( array(), 'wp_template' ) as $template ) {
			if ( empty( $template->slug ) ) {
				continue;
			}
			$slug = sanitize_key( $template->slug );
			$title = ! empty( $template->title ) ? $template->title : $slug;
			$choices[ $slug ] = $title;
		}
	}
	return $choices;
}

function dark_palette_render_settings_page() {
	if ( ! current_user_can( 'edit_theme_options' ) ) {
		return;
	}

	$colors          = dark_palette_only_used_slugs( dark_palette_get_colors() );
	$suggested       = dark_palette_get_default_counterparts();
	$original_colors = dark_palette_get_original_colors();
	$disabled_ui     = dark_palette_get_disabled_ui();
	$scopes          = dark_palette_get_scopes();
	$template_choices = dark_palette_get_template_choices();
	$known_labels = array(
		'base'     => __( 'Base', 'dark-palette' ),
		'contrast' => __( 'Contrast', 'dark-palette' ),
		'accent-1' => __( 'Accent 1', 'dark-palette' ),
		'accent-2' => __( 'Accent 2', 'dark-palette' ),
		'accent-3' => __( 'Accent 3', 'dark-palette' ),
		'accent-4' => __( 'Accent 4', 'dark-palette' ),
		'accent-5' => __( 'Accent 5', 'dark-palette' ),
		'accent-6' => __( 'Accent 6', 'dark-palette' ),
	);
	$theme_names = array();
	foreach ( dark_palette_get_theme_swatches() as $swatch ) {
		$theme_names[ $swatch['slug'] ] = $swatch['name'];
	}
	$labels = array();
	foreach ( array_keys( $colors ) as $slug ) {
		if ( isset( $theme_names[ $slug ] ) ) {
			$labels[ $slug ] = $theme_names[ $slug ];
		} else {
			$labels[ $slug ] = isset( $known_labels[ $slug ] ) ? $known_labels[ $slug ] : ucwords( str_replace( '-', ' ', $slug ) );
		}
	}
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Dark Palette', 'dark-palette' ); ?></h1>
		<form method="post" action="options.php">
			<?php settings_fields( 'dark_palette_settings' ); ?>

			<h2><?php esc_html_e( 'Colour counterparts', 'dark-palette' ); ?></h2>
			<p><?php esc_html_e( 'The original theme colour is shown beside the colour that replaces it in dark mode.', 'dark-palette' ); ?></p>
			<table class="widefat striped dark-palette-colors" style="max-width:900px">
				<thead><tr><th><?php esc_html_e( 'Colour', 'dark-palette' ); ?></th><th><?php esc_html_e( 'Original colour', 'dark-palette' ); ?></th><th><?php esc_html_e( 'Dark counterpart', 'dark-palette' ); ?></th></tr></thead>
				<tbody>
				<?php foreach ( $labels as $slug => $label ) :
					$original = isset( $original_colors[ $slug ] ) ? $original_colors[ $slug ] : '';
				?>
				<tr>
					<th scope="row"><label id="dark-palette-label-<?php echo esc_attr( $slug ); ?>" for="dark-palette-dark-<?php echo esc_attr( $slug ); ?>"><?php echo esc_html( $label ); ?></label></th>
					<td>
						<span aria-hidden="true" style="display:inline-block;width:34px;height:34px;border:1px solid #8c8f94;border-radius:4px;vertical-align:middle;background:<?php echo esc_attr( $original ?: 'transparent' ); ?>"></span>
						<code><?php echo esc_html( $original ?: __( 'Not found', 'dark-palette' ) ); ?></code>
					</td>
					<td><input id="dark-palette-dark-<?php echo esc_attr( $slug ); ?>" type="color" name="<?php echo esc_attr( DARK_PALETTE_OPTION ); ?>[<?php echo esc_attr( $slug ); ?>]" value="<?php echo esc_attr( $colors[ $slug ] ); ?>"> <span class="dark-palette-color-control" data-slug="<?php echo esc_attr( $slug ); ?>"></span> <code><?php echo esc_html( $colors[ $slug ] ); ?></code>
						<?php if ( isset( $suggested[ $slug ] ) ) : ?>
							<button type="button" class="button button-small dark-palette-use-suggestion" data-target="dark-palette-dark-<?php echo esc_attr( $slug ); ?>" data-colour="<?php echo esc_attr( $suggested[ $slug ] ); ?>"<?php disabled( $suggested[ $slug ], $colors[ $slug ] ); ?>><?php esc_html_e( 'Use suggestion', 'dark-palette' ); ?></button>
						<?php endif; ?>
					</td>
				</tr>
				<?php endforeach; ?>
				</tbody>
			</table>

			<h2><?php esc_html_e( 'Live preview', 'dark-palette' ); ?></h2>
			<p><?php esc_html_e( 'Changes appear here immediately. Save the settings when you are happy with the palette.', 'dark-palette' ); ?></p>
			<div id="dark-palette-live-preview" class="dark-palette-live-preview">
				<div class="dark-palette-live-preview__card">
					<p class="dark-palette-live-preview__eyebrow"><?php esc_html_e( 'Preview', 'dark-palette' ); ?></p>
					<h3><?php esc_html_e( 'A page in dark mode', 'dark-palette' ); ?></h3>
					<p><?php esc_html_e( 'This preview uses the dark counterparts currently selected above.', 'dark-palette' ); ?></p>
					<p><a href="#"><?php esc_html_e( 'Example link', 'dark-palette' ); ?></a></p>
					<button type="button"><?php esc_html_e( 'Example button', 'dark-palette' ); ?></button>
					<div class="dark-palette-live-preview__accents" aria-label="<?php esc_attr_e( 'Accent colours', 'dark-palette' ); ?>">
						<?php foreach ( array_keys( $colors ) as $slug ) : ?>
							<span data-preview-colour="<?php echo esc_attr( $slug ); ?>" title="<?php echo esc_attr( $labels[ $slug ] ); ?>"></span>
						<?php endforeach; ?>
					</div>
				</div>
			</div>

			<h2><?php esc_html_e( 'Unavailable-state display', 'dark-palette' ); ?></h2>
			<table class="form-table" role="presentation"><tbody>
			<tr><th scope="row"><?php esc_html_e( 'Default behaviour', 'dark-palette' ); ?></th><td><select name="<?php echo esc_attr( DARK_PALETTE_UI_OPTION ); ?>[behavior]">
				<option value="hide" <?php selected( $disabled_ui['behavior'], 'hide' ); ?>><?php esc_html_e( 'Hide the toggle', 'dark-palette' ); ?></option>
				<option value="message" <?php selected( $disabled_ui['behavior'], 'message' ); ?>><?php esc_html_e( 'Show an information message', 'dark-palette' ); ?></option>
				<option value="disabled" <?php selected( $disabled_ui['behavior'], 'disabled' ); ?>><?php esc_html_e( 'Show a disabled toggle and message', 'dark-palette' ); ?></option>
			</select></td></tr>
			<tr><th scope="row"><label for="dark-palette-disabled-message"><?php esc_html_e( 'Default message', 'dark-palette' ); ?></label></th><td><textarea id="dark-palette-disabled-message" class="large-text" rows="3" name="<?php echo esc_attr( DARK_PALETTE_UI_OPTION ); ?>[message]"><?php echo esc_textarea( $disabled_ui['message'] ); ?></textarea><p class="description"><?php esc_html_e( 'Used unless an individual post or page supplies its own text.', 'dark-palette' ); ?></p></td></tr>
			</tbody></table>

			<h2><?php esc_html_e( 'Disable dark mode by context', 'dark-palette' ); ?></h2>
			<p><?php esc_html_e( 'These contexts are forced to light mode and use the unavailable-state display chosen above.', 'dark-palette' ); ?></p>
			<fieldset style="display:grid;gap:10px;max-width:760px">
			<?php
			$scope_labels = array(
				'archives' => __( 'All archive pages', 'dark-palette' ),
				'search' => __( 'Search results', 'dark-palette' ),
				'404' => __( '404 pages', 'dark-palette' ),
				'password_protected' => __( 'Password-protected posts and pages', 'dark-palette' ),
				'woocommerce_checkout' => __( 'WooCommerce checkout', 'dark-palette' ),
				'login' => __( 'WordPress login pages', 'dark-palette' ),
			);
			foreach ( $scope_labels as $key => $scope_label ) : ?>
				<label><input type="checkbox" name="<?php echo esc_attr( DARK_PALETTE_SCOPE_OPTION ); ?>[<?php echo esc_attr( $key ); ?>]" value="1" <?php checked( ! empty( $scopes[ $key ] ) ); ?>> <?php echo esc_html( $scope_label ); ?></label>
			<?php endforeach; ?>
			</fieldset>

			<h3><?php esc_html_e( 'Templates', 'dark-palette' ); ?></h3>
			<p><?php esc_html_e( 'Select templates whose pages should always remain in light mode.', 'dark-palette' ); ?></p>
			<fieldset style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:10px;max-width:900px">
			<?php foreach ( $template_choices as $slug => $title ) : ?>
				<label><input type="checkbox" name="<?php echo esc_attr( DARK_PALETTE_SCOPE_OPTION ); ?>[templates][]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( in_array( $slug, $scopes['templates'], true ) ); ?>> <?php echo esc_html( $title ); ?> <code><?php echo esc_html( $slug ); ?></code></label>
			<?php endforeach; ?>
			</fieldset>

			<?php $images = dark_palette_get_images_settings(); ?>
			<h2><?php esc_html_e( 'Images', 'dark-palette' ); ?></h2>
			<table class="form-table" role="presentation"><tbody>
			<tr><th scope="row"><label for="dark-palette-duotone"><?php esc_html_e( 'Duotone filters', 'dark-palette' ); ?></label></th><td>
				<select id="dark-palette-duotone" name="<?php echo esc_attr( DARK_PALETTE_IMAGES_OPTION ); ?>[duotone]">
					<option value="preserve" <?php selected( $images['duotone'], 'preserve' ); ?>><?php esc_html_e( 'Use dark colours, keep shadows dark and highlights light', 'dark-palette' ); ?></option>
					<option value="palette" <?php selected( $images['duotone'], 'palette' ); ?>><?php esc_html_e( 'Use dark colours exactly (images can look inverted)', 'dark-palette' ); ?></option>
					<option value="off" <?php selected( $images['duotone'], 'off' ); ?>><?php esc_html_e( 'Leave unchanged', 'dark-palette' ); ?></option>
				</select>
			</td></tr>
			<tr><th scope="row"><label for="dark-palette-dim"><?php esc_html_e( 'Darken background images', 'dark-palette' ); ?></label></th><td>
				<input id="dark-palette-dim" class="small-text" type="number" min="0" max="100" step="5" name="<?php echo esc_attr( DARK_PALETTE_IMAGES_OPTION ); ?>[dim]" value="<?php echo esc_attr( $images['dim'] ); ?>"> %
				<p class="description"><?php esc_html_e( 'Lays the dark page background over block background images so text on them stays readable. Use 0 to turn this off.', 'dark-palette' ); ?></p>
			</td></tr>
			</tbody></table>

			<?php submit_button(); ?>
		</form>
	</div>
	<?php
}


/** Load the settings-screen styles and live preview script. */
function dark_palette_admin_preview_assets( $hook_suffix ) {
	if ( 'appearance_page_dark-palette' !== $hook_suffix ) {
		return;
	}
	// wp-components supplies the same colour palette UI as the block editor.
	wp_enqueue_style( 'dark-palette-admin', plugins_url( 'admin.css', __FILE__ ), array( 'wp-components' ), DARK_PALETTE_VERSION . '.' . filemtime( __DIR__ . '/admin.css' ) );
	wp_enqueue_script(
		'dark-palette-admin',
		plugins_url( 'admin.js', __FILE__ ),
		array( 'wp-element', 'wp-components' ),
		DARK_PALETTE_VERSION . '.' . filemtime( __DIR__ . '/admin.js' ),
		array(
			'in_footer' => true,
			'strategy'  => 'defer',
		)
	);
	wp_add_inline_script(
		'dark-palette-admin',
		'window.darkPaletteSettings = ' . wp_json_encode(
			array(
				'themeColors' => dark_palette_get_theme_swatches(),
				'labels'      => array(
					'theme' => __( 'Original colour', 'dark-palette' ),
					'dark'  => __( 'Dark counterpart', 'dark-palette' ),
				),
			)
		) . ';',
		'before'
	);
}

/**
 * The active theme palette as editor swatches (name + #rrggbb).
 *
 * @return array<int,array{name:string,slug:string,color:string}>
 */
function dark_palette_get_theme_swatches() {
	$swatches = array();
	if ( ! function_exists( 'wp_get_global_settings' ) ) {
		return $swatches;
	}
	$settings = wp_get_global_settings();
	$palettes = isset( $settings['color']['palette'] ) && is_array( $settings['color']['palette'] ) ? $settings['color']['palette'] : array();
	$seen     = array();
	foreach ( dark_palette_palette_origins( $settings ) as $origin ) {
		if ( empty( $palettes[ $origin ] ) || ! is_array( $palettes[ $origin ] ) ) {
			continue;
		}
		foreach ( $palettes[ $origin ] as $item ) {
			$slug  = isset( $item['slug'] ) ? sanitize_key( $item['slug'] ) : '';
			$color = isset( $item['color'] ) ? dark_palette_normalize_hex( $item['color'] ) : '';
			if ( ! $slug || ! $color || isset( $seen[ $slug ] ) ) {
				continue;
			}
			$seen[ $slug ] = true;
			$swatches[]    = array(
				'name'  => ! empty( $item['name'] ) ? sanitize_text_field( $item['name'] ) : $slug,
				'slug'  => $slug,
				'color' => $color,
			);
		}
	}
	return $swatches;
}
add_action( 'admin_enqueue_scripts', 'dark_palette_admin_preview_assets' );
