<?php
/**
 * Thrown by the wp_die and check_admin_referer stubs in admin tests.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Unit\Admin;

/**
 * The request was stopped (no capability, a bad nonce).
 */
final class Died extends \Exception {}
