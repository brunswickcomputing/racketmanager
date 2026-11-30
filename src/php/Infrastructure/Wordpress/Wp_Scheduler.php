<?php
declare( strict_types=1 );

/**
 * WordPress cron event scheduler adapter.
 *
 * @package RacketManager
 * @subpackage Infrastructure
 */

namespace Racketmanager\Infrastructure\Wordpress;

/**
 * Encapsulates WordPress cron scheduling and hook clearing operations.
 */
final class Wp_Scheduler {
    /**
     * Clear scheduled event hook.
     *
     * @param string            $name Event hook name.
     * @param array<int, mixed> $args Event arguments.
     *
     * @return void
     */
    public static function clear_scheduled_event( string $name, array $args ): void {
        if ( wp_next_scheduled( $name, $args ) ) {
            wp_clear_scheduled_hook( $name, $args );
        }
    }

    /**
     * Clear several scheduled event hooks that share the same arguments.
     *
     * @param array<int, string> $names Event hook names.
     * @param array<int, mixed>  $args  Event arguments.
     *
     * @return void
     */
    public static function clear_scheduled_events( array $names, array $args ): void {
        foreach ( $names as $name ) {
            self::clear_scheduled_event( $name, $args );
        }
    }

    /**
     * Schedule the daily pending-result and result-confirmation chase events.
     *
     * Each event is scheduled unless its option is the empty string, which mirrors the legacy
     * condition `'' !== $options[ key ]`: a `null` value or a missing key is not treated as empty
     * and still schedules the event.
     * Events start at 19:00 on the current day (in PHP's default timezone) and recur daily. Any existing
     * event with the same hook and arguments is cleared first.
     *
     * @param string               $competition_type Type of competition.
     * @param array<string, mixed> $options          Options using `resultPending` and `confirmationPending`.
     * @param int|null             $now              Reference timestamp (defaults to current time).
     *
     * @return void
     */
    public static function schedule_confirmation_events( string $competition_type, array $options, ?int $now = null ): void {
        $now            = $now ?? time();
        $day            = intval( gmdate( 'd', $now ) );
        $month          = intval( gmdate( 'm', $now ) );
        $year           = intval( gmdate( 'Y', $now ) );
        $schedule_start = mktime( 19, 0, 0, $month, $day, $year );
        $interval       = 'daily';
        $schedule_args  = array( $competition_type );
        $result_pending = array_key_exists( 'resultPending', $options ) ? $options['resultPending'] : null;
        $confirmation   = array_key_exists( 'confirmationPending', $options ) ? $options['confirmationPending'] : null;
        if ( '' !== $result_pending ) {
            $schedule_name = 'rm_resultPending';
            self::clear_scheduled_event( $schedule_name, $schedule_args );
            if ( ! wp_next_scheduled( $schedule_name, $schedule_args ) && ! wp_schedule_event( $schedule_start, $interval, $schedule_name, $schedule_args ) ) {
                error_log( __( 'Error scheduling pending results', 'racketmanager' ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            }
        }
        if ( '' !== $confirmation ) {
            $schedule_name = 'rm_confirmationPending';
            self::clear_scheduled_event( $schedule_name, $schedule_args );
            if ( ! wp_next_scheduled( $schedule_name, $schedule_args ) && ! wp_schedule_event( $schedule_start, $interval, $schedule_name, $schedule_args ) ) {
                error_log( __( 'Error scheduling result confirmations', 'racketmanager' ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            }
        }
    }

    /**
     * Compute a schedule timestamp for a given date string (at 00:00:01).
     *
     * @param string $date Date string parsable by strtotime.
     *
     * @return int Unix timestamp.
     */
    public static function get_schedule_date( string $date ): int {
        $schedule_date = strtotime( $date );
        $day           = intval( gmdate( 'd', $schedule_date ) );
        $month         = intval( gmdate( 'm', $schedule_date ) );
        $year          = intval( gmdate( 'Y', $schedule_date ) );

        return (int) mktime( 0, 0, 1, $month, $day, $year );
    }
}
