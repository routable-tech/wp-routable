<?php
/**
 * Stops a page where WordPress would exit.
 *
 * @package Routable\Woo
 */

declare(strict_types=1);

namespace Routable\Woo\Tests\Unit\Frontend;

/**
 * Thrown by the mocked redirect and footer so the test goes on after `exit`.
 */
final class Halt extends \RuntimeException {}
