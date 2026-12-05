<?php
/**
 * The zip's gate in CI: php tools/zip-check.php <zip>. See {@see \Routable\Woo\Tools\ZipCheck::run()}.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

require __DIR__ . '/ZipCheck.php';

exit( \Routable\Woo\Tools\ZipCheck::run( array_slice( (array) ( $_SERVER['argv'] ?? array() ), 1 ), STDOUT, STDERR ) );
