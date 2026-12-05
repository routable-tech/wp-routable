<?php
/**
 * Runs when the plugin is deleted: {@see \Routable\Woo\Uninstaller}. WordPress doesn't load the plugin first.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/src/Autoloader.php';

( new \Routable\Woo\Autoloader(
	array(
		'Routable\\Woo\\' => __DIR__ . '/src',
		'Routable\\'      => __DIR__ . '/lib/routable-php/src',
	)
) )->register();

\Routable\Woo\Uninstaller::run();
