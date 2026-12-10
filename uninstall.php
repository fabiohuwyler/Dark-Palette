<?php
/**
 * Uninstall Dark Palette.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/** Remove the plugin's options and post meta from the current site. */
function dark_palette_uninstall_site() {
	foreach ( array(
		'dark_palette_colors',
		'dark_palette_disabled_ui',
		'dark_palette_disabled_scopes',
		'dark_palette_images',
		'dark_palette_migrated_from_tt5',
		'tt5_dark_mode_colors',
		'tt5_dark_mode_disabled_ui',
		'tt5_dark_mode_disabled_scopes',
	) as $option ) {
		delete_option( $option );
	}

	foreach ( array(
		'_dark_palette_disabled',
		'_dark_palette_disabled_behavior',
		'_dark_palette_disabled_message',
		'_tt5_dark_mode_disabled',
		'_tt5_dark_mode_disabled_behavior',
		'_tt5_dark_mode_disabled_message',
	) as $meta_key ) {
		delete_post_meta_by_key( $meta_key );
	}
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $dark_palette_site_id ) {
		switch_to_blog( $dark_palette_site_id );
		dark_palette_uninstall_site();
		restore_current_blog();
	}
} else {
	dark_palette_uninstall_site();
}
