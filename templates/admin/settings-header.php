<?php
/**
 * The settings screen's title, tabs and notices.
 *
 * @package Routable\Woo
 *
 * @var array{title: string, back_url: string, tabs: array<string, array{label: string, url: string}>, current: string, notices: list<array{type: string, message: string}>} $args
 */

defined( 'ABSPATH' ) || exit;
?>
<h2>
	<?php echo esc_html( $args['title'] ); ?>
	<small class="wc-admin-breadcrumb"><a href="<?php echo esc_url( $args['back_url'] ); ?>" aria-label="<?php esc_attr_e( 'Return to payments', 'wp-routable' ); ?>">&#x2934;&#xfe0e;</a></small>
</h2>
<nav class="nav-tab-wrapper woo-nav-tab-wrapper" aria-label="<?php esc_attr_e( 'Routable settings', 'wp-routable' ); ?>">
	<?php foreach ( $args['tabs'] as $routable_slug => $routable_tab ) : ?>
		<?php if ( '' === $routable_tab['url'] ) : ?>
			<span class="nav-tab" aria-disabled="true" style="opacity:.5;cursor:default"><?php echo esc_html( $routable_tab['label'] ); ?></span>
		<?php elseif ( $routable_slug === $args['current'] ) : ?>
			<a class="nav-tab nav-tab-active" aria-current="page" href="<?php echo esc_url( $routable_tab['url'] ); ?>"><?php echo esc_html( $routable_tab['label'] ); ?></a>
		<?php else : ?>
			<a class="nav-tab" href="<?php echo esc_url( $routable_tab['url'] ); ?>"><?php echo esc_html( $routable_tab['label'] ); ?></a>
		<?php endif; ?>
	<?php endforeach; ?>
</nav>
<?php
\Routable\Woo\Admin\View::render( 'notices', array( 'notices' => $args['notices'] ) );
