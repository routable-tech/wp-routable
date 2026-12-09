<?php
/**
 * Plugin Name:          Routable
 * Plugin URI:           https://docs.routable.tech
 * Description:          Card payments for WooCommerce through Routable: a hosted payment page, or inline on your checkout.
 * Version:              0.1.3
 * Requires at least:    6.5
 * Requires PHP:         8.2
 * Requires Plugins:     woocommerce
 * Author:               Routable
 * License:              GPLv2 or later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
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

\Routable\Woo\Autoloader::plugin( __DIR__ )->register();

\Routable\Woo\Plugin::boot( __FILE__ );
