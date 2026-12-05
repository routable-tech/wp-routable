<?php
/**
 * Runs when the plugin is deleted: {@see \Routable\Woo\Uninstaller}. WordPress doesn't load the plugin first.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/src/Autoloader.php';

\Routable\Woo\Autoloader::plugin( __DIR__ )->register();

\Routable\Woo\Uninstaller::run();
