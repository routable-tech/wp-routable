<?php
/**
 * No saved connection.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Api;

/**
 * Thrown by {@see ClientFactory::client()} when the endpoint, secret key or account isn't saved.
 */
final class NotConnectedException extends \RuntimeException {}
