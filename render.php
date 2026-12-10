<?php
/**
 * Server-side render for the Appearance Toggle block.
 *
 * @var array $attributes Block attributes.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$dark_palette_show_labels = ! empty( $attributes['showLabels'] );
$dark_palette_show_auto   = ! array_key_exists( 'showAuto', $attributes ) || ! empty( $attributes['showAuto'] );
$dark_palette_label       = isset( $attributes['label'] ) ? sanitize_text_field( $attributes['label'] ) : __( 'Appearance', 'dark-palette' );
if ( '' === trim( $dark_palette_label ) || 'Appearance' === $dark_palette_label ) {
	$dark_palette_label = __( 'Appearance', 'dark-palette' );
}

$dark_palette_disabled = function_exists( 'dark_palette_is_disabled' ) && dark_palette_is_disabled();
$dark_palette_disabled_ui = $dark_palette_disabled && function_exists( 'dark_palette_get_effective_disabled_ui' ) ? dark_palette_get_effective_disabled_ui() : array( 'behavior' => 'hide', 'message' => '' );
if ( $dark_palette_disabled && 'hide' === $dark_palette_disabled_ui['behavior'] ) { return; }


$dark_palette_wrapper_attributes = get_block_wrapper_attributes(
	array(
		'class'             => 'dark-palette-appearance-toggle',
		'data-show-labels'  => $dark_palette_show_labels ? 'true' : 'false',
		'data-show-auto'    => $dark_palette_show_auto ? 'true' : 'false',
	)
);

$dark_palette_options = array(
	'light' => array(
		'label' => __( 'Light', 'dark-palette' ),
		'icon'  => '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="4"></circle><path d="M12 2v2M12 20v2M4.93 4.93l1.42 1.42M17.65 17.65l1.42 1.42M2 12h2M20 12h2M4.93 19.07l1.42-1.42M17.65 6.35l1.42-1.42"></path></svg>',
	),
	'dark' => array(
		'label' => __( 'Dark', 'dark-palette' ),
		'icon'  => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20.4 15.4A8.5 8.5 0 0 1 8.6 3.6 8.5 8.5 0 1 0 20.4 15.4Z"></path></svg>',
	),
	'auto' => array(
		'label' => __( 'Auto', 'dark-palette' ),
		'icon'  => '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="4" width="18" height="13" rx="2"></rect><path d="M8 21h8M12 17v4"></path></svg>',
	),
);
?>
<div <?php echo $dark_palette_wrapper_attributes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
	<?php if ( $dark_palette_disabled && 'message' === $dark_palette_disabled_ui['behavior'] ) : ?>
		<p class="dark-palette-appearance-toggle__notice" role="status"><?php echo esc_html( $dark_palette_disabled_ui['message'] ); ?></p>
	<?php else : ?>
	<span class="dark-palette-appearance-toggle__label"><?php echo esc_html( $dark_palette_label ); ?></span>
	<div class="dark-palette-appearance-toggle__controls" role="group" aria-label="<?php echo esc_attr( $dark_palette_label ); ?>">
		<?php foreach ( $dark_palette_options as $dark_palette_value => $dark_palette_option ) : ?>
			<?php if ( 'auto' === $dark_palette_value && ! $dark_palette_show_auto ) { continue; } ?>
			<button class="dark-palette-appearance-toggle__button" type="button" <?php echo $dark_palette_disabled ? 'disabled aria-disabled="true"' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> data-appearance="<?php echo esc_attr( $dark_palette_value ); ?>" aria-pressed="false" title="<?php echo esc_attr( $dark_palette_option['label'] ); ?>">
				<span class="dark-palette-appearance-toggle__icon"><?php echo $dark_palette_option['icon']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<span class="dark-palette-appearance-toggle__text"><?php echo esc_html( $dark_palette_option['label'] ); ?></span>
			</button>
		<?php endforeach; ?>
	</div>
	<?php if ( $dark_palette_disabled && 'disabled' === $dark_palette_disabled_ui['behavior'] ) : ?><span class="dark-palette-appearance-toggle__notice" role="status"><?php echo esc_html( $dark_palette_disabled_ui['message'] ); ?></span><?php endif; ?>
	<?php endif; ?>
</div>
