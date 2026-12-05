<?php
/**
 * The classic checkout's card fields (inline only).
 *
 * Owner: builder 3. The data attributes are the contract with assets/src/classic: the card fields mount into
 * `[data-routable-card-fields]`; Place order fills `[data-routable-card-token]` with the `otok_…` token before the
 * form submits. Theme overrides go in yourtheme/wp-routable/checkout/card-fields.php.
 *
 * @package Routable\Woo
 *
 * @var string $description The gateway's description, already escaped by wpautop( wptexturize( wp_kses_post() ) ).
 * @var string $token_field The hidden input's name.
 */

defined( 'ABSPATH' ) || exit;
?>
<?php if ( '' !== $description ) : ?>
	<?php echo $description; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the caller (wp_kses_post). ?>
<?php endif; ?>
<div class="routable-card-fields" data-routable-card-fields></div>
<input type="hidden" name="<?php echo esc_attr( $token_field ); ?>" value="" data-routable-card-token />
