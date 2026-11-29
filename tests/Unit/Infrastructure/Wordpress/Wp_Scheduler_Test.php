<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress;

use PHPUnit\Framework\TestCase;
use Racketmanager\Infrastructure\Wordpress\Wp_Scheduler;

final class Wp_Scheduler_Test extends TestCase {

    protected function tearDown(): void {
        unset(
            $GLOBALS['wp_stubs_next_scheduled_callback'],
            $GLOBALS['wp_stubs_clear_scheduled_hook_callback']
        );
        parent::tearDown();
    }

    public function test_clear_scheduled_event_clears_hook_when_scheduled(): void {
        $called_clear = false;
        $hook_name    = 'racketmanager_daily_maintenance';
        $hook_args    = [ 'competition_id' => 42 ];

        $GLOBALS['wp_stubs_next_scheduled_callback'] = function ( string $hook, array $args ) use ( $hook_name, $hook_args ): int|false {
            if ( $hook === $hook_name && $args === $hook_args ) {
                return 1700000000;
            }
            return false;
        };

        $GLOBALS['wp_stubs_clear_scheduled_hook_callback'] = function ( string $hook, array $args ) use ( &$called_clear, $hook_name, $hook_args ): int {
            if ( $hook === $hook_name && $args === $hook_args ) {
                $called_clear = true;
                return 1;
            }
            return 0;
        };

        Wp_Scheduler::clear_scheduled_event( $hook_name, $hook_args );

        $this->assertTrue( $called_clear );
    }

    public function test_clear_scheduled_event_does_nothing_when_not_scheduled(): void {
        $called_clear = false;
        $hook_name    = 'racketmanager_unregistered_hook';
        $hook_args    = [];

        $GLOBALS['wp_stubs_next_scheduled_callback'] = static function ( string $hook, array $args ): bool {
            unset( $hook, $args );
            return false;
        };

        $GLOBALS['wp_stubs_clear_scheduled_hook_callback'] = function () use ( &$called_clear ): int {
            $called_clear = true;
            return 1;
        };

        Wp_Scheduler::clear_scheduled_event( $hook_name, $hook_args );

        $this->assertFalse( $called_clear );
    }
}
