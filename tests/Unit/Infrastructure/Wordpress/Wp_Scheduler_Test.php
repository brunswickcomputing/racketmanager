<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Racketmanager\Infrastructure\Wordpress\Wp_Scheduler;

final class Wp_Scheduler_Test extends TestCase {

    protected function setUp(): void {
        parent::setUp();
        $GLOBALS['wp_recurring_events'] = [];
    }

    protected function tearDown(): void {
        unset(
            $GLOBALS['wp_stubs_next_scheduled_callback'],
            $GLOBALS['wp_stubs_clear_scheduled_hook_callback'],
            $GLOBALS['wp_stubs_schedule_event_callback'],
            $GLOBALS['wp_stubs_schedule_single_event_callback'],
            $GLOBALS['wp_recurring_events']
        );
        parent::tearDown();
    }

    public function test_schedule_single_event_returns_true_on_success(): void {
        $seen = null;
        $GLOBALS['wp_stubs_schedule_single_event_callback'] = static function ( int $timestamp, string $hook, array $args ) use ( &$seen ): bool {
            $seen = array( $timestamp, $hook, $args );
            return true;
        };
        $this->assertTrue( ( new Wp_Scheduler() )->schedule_single_event( 123, 'rm_hook', array( 1 ) ) );
        $this->assertSame( array( 123, 'rm_hook', array( 1 ) ), $seen );
    }

    public function test_schedule_single_event_returns_false_on_false(): void {
        $GLOBALS['wp_stubs_schedule_single_event_callback'] = static fn(): bool => false;
        $this->assertFalse( ( new Wp_Scheduler() )->schedule_single_event( 1, 'rm_hook', array() ) );
    }

    public function test_schedule_single_event_returns_false_on_wp_error(): void {
        $GLOBALS['wp_stubs_schedule_single_event_callback'] = static fn() => new \WP_Error( 'fail', 'failed' );
        $this->assertFalse( ( new Wp_Scheduler() )->schedule_single_event( 1, 'rm_hook', array() ) );
    }

    public function test_clear_event_delegates_to_clear_scheduled_event(): void {
        $cleared = false;
        $GLOBALS['wp_stubs_next_scheduled_callback']       = static fn(): int => 1700000000;
        $GLOBALS['wp_stubs_clear_scheduled_hook_callback'] = static function () use ( &$cleared ): int {
            $cleared = true;
            return 1;
        };
        ( new Wp_Scheduler() )->clear_event( 'rm_hook', array( 5 ) );
        $this->assertTrue( $cleared );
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

    public function test_get_schedule_date_returns_start_of_date_at_one_second_past_midnight(): void {
        $date_timestamp = strtotime( '2026-03-08' );
        $expected       = mktime(
            0,
            0,
            1,
            (int) gmdate( 'm', $date_timestamp ),
            (int) gmdate( 'd', $date_timestamp ),
            (int) gmdate( 'Y', $date_timestamp )
        );

        $this->assertSame( $expected, Wp_Scheduler::get_schedule_date( '2026-03-08' ) );
    }

    public function test_schedule_confirmation_events_schedules_both_daily_events_at_1900(): void {
        $now      = 1700000000;
        $expected = mktime( 19, 0, 0, (int) gmdate( 'm', $now ), (int) gmdate( 'd', $now ), (int) gmdate( 'Y', $now ) );

        Wp_Scheduler::schedule_confirmation_events(
            'league',
            [
                'resultPending'       => '48',
                'confirmationPending' => '24',
            ],
            $now
        );

        $this->assertSame(
            [
                [
                    'timestamp'  => $expected,
                    'recurrence' => 'daily',
                    'hook'       => 'rm_resultPending',
                    'args'       => [ 'league' ],
                ],
                [
                    'timestamp'  => $expected,
                    'recurrence' => 'daily',
                    'hook'       => 'rm_confirmationPending',
                    'args'       => [ 'league' ],
                ],
            ],
            $GLOBALS['wp_recurring_events']
        );
    }

    public function test_schedule_confirmation_events_skips_only_empty_string_options(): void {
        Wp_Scheduler::schedule_confirmation_events(
            'cup',
            [
                'resultPending'       => '',
                'confirmationPending' => '24',
            ],
            1700000000
        );

        $this->assertCount( 1, $GLOBALS['wp_recurring_events'] );
        $this->assertSame( 'rm_confirmationPending', $GLOBALS['wp_recurring_events'][0]['hook'] );
        $this->assertSame( [ 'cup' ], $GLOBALS['wp_recurring_events'][0]['args'] );

        $GLOBALS['wp_recurring_events'] = [];
        Wp_Scheduler::schedule_confirmation_events( 'cup', [ 'resultPending' => '', 'confirmationPending' => '' ], 1700000000 );
        $this->assertSame( [], $GLOBALS['wp_recurring_events'] );
    }

    public function test_schedule_confirmation_events_schedules_null_and_missing_options_like_legacy(): void {
        Wp_Scheduler::schedule_confirmation_events(
            'league',
            [
                'resultPending'       => null,
                'confirmationPending' => null,
            ],
            1700000000
        );

        $this->assertSame(
            [ 'rm_resultPending', 'rm_confirmationPending' ],
            array_column( $GLOBALS['wp_recurring_events'], 'hook' )
        );

        $GLOBALS['wp_recurring_events'] = [];
        Wp_Scheduler::schedule_confirmation_events( 'league', [], 1700000000 );

        $this->assertSame(
            [ 'rm_resultPending', 'rm_confirmationPending' ],
            array_column( $GLOBALS['wp_recurring_events'], 'hook' )
        );
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: array<int, string>}>
     */
    public static function scheduleOptionProvider(): array {
        return [
            'normal values'        => [ [ 'resultPending' => '48', 'confirmationPending' => '24' ], [ 'rm_resultPending', 'rm_confirmationPending' ] ],
            'empty strings'        => [ [ 'resultPending' => '', 'confirmationPending' => '' ], [] ],
            'zero strings'         => [ [ 'resultPending' => '0', 'confirmationPending' => '0' ], [ 'rm_resultPending', 'rm_confirmationPending' ] ],
            'null values'          => [ [ 'resultPending' => null, 'confirmationPending' => null ], [ 'rm_resultPending', 'rm_confirmationPending' ] ],
            'empty and null mixed' => [ [ 'resultPending' => '', 'confirmationPending' => null ], [ 'rm_confirmationPending' ] ],
            'missing keys'         => [ [], [ 'rm_resultPending', 'rm_confirmationPending' ] ],
            'result pending only'  => [ [ 'resultPending' => '1' ], [ 'rm_resultPending', 'rm_confirmationPending' ] ],
            'confirmation only'    => [ [ 'confirmationPending' => '1' ], [ 'rm_resultPending', 'rm_confirmationPending' ] ],
        ];
    }

    /**
     * @param array<string, mixed> $options
     * @param array<int, string>   $expected_hooks
     */
    #[DataProvider( 'scheduleOptionProvider' )]
    public function test_schedule_confirmation_events_matches_expected_hooks( array $options, array $expected_hooks ): void {
        $GLOBALS['wp_recurring_events'] = [];
        Wp_Scheduler::schedule_confirmation_events( 'league', $options, 1700000000 );
        $scheduled = array_column( $GLOBALS['wp_recurring_events'], 'hook' );

        $this->assertSame( $expected_hooks, $scheduled );
    }

    public function test_schedule_confirmation_events_clears_existing_event_before_scheduling(): void {
        $calls = [];

        $GLOBALS['wp_stubs_next_scheduled_callback'] = static function ( string $hook, array $args ) use ( &$calls ): int|false {
            unset( $args );
            $calls[] = 'next:' . $hook;
            // Scheduled on first check only; cleared afterwards.
            return 1 === count( array_keys( $calls, 'next:' . $hook, true ) ) ? 1700000000 : false;
        };
        $GLOBALS['wp_stubs_clear_scheduled_hook_callback'] = static function ( string $hook, array $args ) use ( &$calls ): int {
            unset( $args );
            $calls[] = 'clear:' . $hook;
            return 1;
        };
        $GLOBALS['wp_stubs_schedule_event_callback'] = static function ( int $timestamp, string $recurrence, string $hook ) use ( &$calls ): bool {
            unset( $timestamp, $recurrence );
            $calls[] = 'schedule:' . $hook;
            return true;
        };

        Wp_Scheduler::schedule_confirmation_events( 'league', [ 'resultPending' => '1', 'confirmationPending' => '' ], 1700000000 );

        $this->assertSame(
            [ 'next:rm_resultPending', 'clear:rm_resultPending', 'next:rm_resultPending', 'schedule:rm_resultPending' ],
            $calls
        );
    }

    public function test_schedule_confirmation_events_logs_error_when_scheduling_fails(): void {
        // phpcs:disable WordPress.PHP.IniSet.Risky, WordPress.WP.AlternativeFunctions
        $log_file     = tempnam( sys_get_temp_dir(), 'rm_sched' );
        $previous_log = ini_set( 'error_log', $log_file );

        $GLOBALS['wp_stubs_schedule_event_callback'] = static fn(): bool => false;

        try {
            Wp_Scheduler::schedule_confirmation_events(
                'league',
                [
                    'resultPending'       => '1',
                    'confirmationPending' => '1',
                ],
                1700000000
            );
            $log = (string) file_get_contents( $log_file );
        } finally {
            ini_set( 'error_log', false === $previous_log ? '' : $previous_log );
            unlink( $log_file );
        }
        // phpcs:enable WordPress.PHP.IniSet.Risky, WordPress.WP.AlternativeFunctions

        $this->assertStringContainsString( 'Error scheduling pending results', $log );
        $this->assertStringContainsString( 'Error scheduling result confirmations', $log );
    }
}
