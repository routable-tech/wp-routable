<?php
/**
 * Plugin Name:          Routable
 * Plugin URI:           https://docs.routable.tech
 * Description:          Card payments for WooCommerce through Routable: a hosted payment page, or inline on your checkout.
 * Version:              0.1.0
 * Requires at least:    6.5
 * Requires PHP:         8.2
 * Requires Plugins:     woocommerce
 * Author:               Routable
 * Text Domain:          wp-routable
 * Domain Path:          /languages
 * WC requires at least: 8.5
 * WC tested up to:      10.3
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/src/Autoloader.php';

( new \Routable\Woo\Autoloader(
	array(
		'Routable\\Woo\\' => __DIR__ . '/src',
		'Routable\\'      => __DIR__ . '/lib/routable-php/src',
	)
) )->register();

\Routable\Woo\Plugin::boot( __FILE__ );
