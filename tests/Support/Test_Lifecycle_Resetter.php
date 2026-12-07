<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Support;

use Closure;
use Racketmanager\Admin;
use Racketmanager\Public_Api;

/**
 * Test helper for resetting static singleton / cache state without exposing
 * testing seams on production classes.
 */
final class Test_Lifecycle_Resetter {
    /**
     * Resets the cached Admin singleton instance.
     */
    public static function reset_admin(): void {
        $reset = Closure::bind(
            static function (): void {
                Admin::$instance = null;
            },
            null,
            Admin::class
        );
        $reset();
    }

    /**
     * Resets the cached Public_Api DI container instance.
     */
    public static function reset_public_api(): void {
        $reset = Closure::bind(
            static function (): void {
                Public_Api::$container = null;
            },
            null,
            Public_Api::class
        );
        $reset();
    }

    /**
     * Resets both Admin and Public_Api test seams.
     */
    public static function reset_all(): void {
        self::reset_admin();
        self::reset_public_api();
    }
}
