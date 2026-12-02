<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Competition;

/**
 * Pure domain policies and invariants for competition configuration.
 */
final class Competition_Config_Policy {

    /**
     * Check if the number of promoted and relegated teams does not exceed teams per club.
     *
     * @param int      $teams_prom_relg Number of promoted/relegated teams.
     * @param int|null $teams_per_club  Maximum teams per club allowed.
     * @return bool True if valid, false if promoted/relegated exceeds teams per club.
     */
    public static function is_valid_promotion_relegation_count( int $teams_prom_relg, ?int $teams_per_club ): bool {
        if ( null !== $teams_per_club && $teams_per_club > 0 && $teams_prom_relg > $teams_per_club ) {
            return false;
        }

        return true;
    }

    /**
     * Check if date is strictly after previous date.
     *
     * @param string $date      Current date string.
     * @param string $prev_date Previous date string.
     * @return bool True if date > prev_date, false otherwise.
     */
    public static function is_chronological_date_order( string $date, string $prev_date ): bool {
        return $date > $prev_date;
    }

    /**
     * Check if start time range is valid (maximum time is greater than or equal to minimum time).
     *
     * @param string $min_time Minimum start time (e.g. '18:00').
     * @param string $max_time Maximum start time (e.g. '19:30').
     * @return bool True if max_time >= min_time.
     */
    public static function is_valid_start_time_range( string $min_time, string $max_time ): bool {
        return $max_time >= $min_time;
    }

    /**
     * Check if fee lead time is required when fees are specified.
     *
     * Uses empty() semantics (null, '' and '0' are all treated as not set), matching the
     * values posted from the admin form.
     *
     * @param string|null $lead_time       Fee lead time.
     * @param string|null $competition_fee Competition fee.
     * @param string|null $event_fee       Event fee.
     * @return bool True if lead time is missing but fee is specified.
     */
    public static function is_fee_lead_time_missing( ?string $lead_time, ?string $competition_fee, ?string $event_fee ): bool {
        $has_fees = ! empty( $competition_fee ) || ! empty( $event_fee );

        return $has_fees && empty( $lead_time );
    }

    /**
     * Check if an event name is unique among existing events.
     *
     * @param string|null       $name Event name to check.
     * @param array<int, mixed> $events List of event objects, arrays, or names.
     *
     * @return bool True if unique, false if already exists.
     */
    public static function is_event_name_unique( ?string $name, array $events ): bool {
        if ( empty( $name ) ) {
            return true;
        }

        if ( array_any( $events, fn( $event ) => self::extract_event_name( $event ) === $name ) ) {
            return false;
        }

        return true;
    }

    /**
     * Extract event name from an event representation (object, array, or string).
     *
     * @param mixed $event Event object, array, or string name.
     * @return string|null Event name if found, null otherwise.
     */
    private static function extract_event_name( mixed $event ): ?string {
        if ( is_object( $event ) ) {
            $name = $event->name ?? null;
        } elseif ( is_array( $event ) ) {
            $name = $event['name'] ?? null;
        } elseif ( is_string( $event ) ) {
            $name = $event;
        }

        return $name ?? null;
    }
}
