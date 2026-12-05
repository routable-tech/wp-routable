<?php
/**
 * The release workflow's gate: php tools/release-check.php <X.Y.Z> <notes file> <tags file>. See
 * {@see \Routable\Woo\Tools\ReleaseCheck::run()}.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

require __DIR__ . '/ReleaseCheck.php';

exit( \Routable\Woo\Tools\ReleaseCheck::run( array_slice( (array) ( $_SERVER['argv'] ?? array() ), 1 ), dirname( __DIR__ ), STDOUT, STDERR ) );
