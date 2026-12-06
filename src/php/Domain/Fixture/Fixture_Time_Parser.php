<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Fixture;

use InvalidArgumentException;

/**
 * Utility for parsing, validating, normalising, and merging fixture dates and start times.
 */
final class Fixture_Time_Parser {

    private const string DEFAULT_DATE = '0000-00-00';
    /**
     * Regex pattern for date-only format (YYYY-MM-DD).
     */
    private const string DATE_PATTERN = '/^(\d{4})-(\d{2})-(\d{2})$/';

    /**
     * Regex pattern for datetime format (YYYY-MM-DD HH:MM[:SS][timezone]).
     */
    private const string DATETIME_PATTERN = '/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})(?::(\d{2}))?(?:Z|[+-]\d{2}:?\d{2})?$/';

    /**
     * Determine whether a time value is null, empty, or exactly midnight.
     *
     * @param string|null $time The time value to inspect.
     *
     * @return bool True when the value is null, empty after trimming, "00:00", or "00:00:00"; otherwise false.
     */
    public static function is_midnight_or_empty( ?string $time ): bool {
        if ( null === $time ) {
            return true;
        }

        $trimmed = trim( $time );
        return '' === $trimmed || '00:00' === $trimmed || '00:00:00' === $trimmed;
    }

    /**
     * Validate whether a string uses 24-hour time format with optional seconds.
     *
     * @param string $time Time string to validate.
     *
     * @return bool True when the trimmed value matches HH:MM or HH:MM:SS format; otherwise false.
     */
    public static function is_valid_time_format( string $time ): bool {
        $trimmed = trim( $time );
        return (bool) preg_match( '/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/', $trimmed );
    }

    /**
     * Validate whether a string represents an accepted date or datetime value.
     *
     * Treats null, empty strings, and values beginning with "0000-00-00" as valid.
     * Accepts YYYY-MM-DD and datetime variants with optional seconds and timezone suffixes.
     *
     * @param string|null $datetime Date or datetime value to validate.
     *
     * @return bool True when the value is accepted as valid, false otherwise.
     */
    public static function is_valid_datetime( ?string $datetime ): bool {
        $trimmed = trim( (string) $datetime );
        if ( '' === $trimmed || str_starts_with( $trimmed, self::DEFAULT_DATE ) ) {
            return true;
        }

        if ( ( ! preg_match( self::DATETIME_PATTERN, $trimmed, $matches ) && ! preg_match( self::DATE_PATTERN, $trimmed, $matches ) )
            || ! self::is_valid_date( (int) $matches[1], (int) $matches[2], (int) $matches[3] ) ) {
            return false;
        }

        $second = isset( $matches[6] ) && '' !== $matches[6] ? (int) $matches[6] : 0;
        return ! isset( $matches[4], $matches[5] ) || self::is_valid_time( (int) $matches[4], (int) $matches[5], $second );
    }

    /**
     * Extracts a non-midnight time value from a valid datetime string.
     *
     * Returns null for null, empty, zero-date, invalid, or midnight datetime values.
     *
     * @param string|null $datetime The datetime string to inspect.
     *
     * @return string|null The extracted time in HH:MM format, or null when no non-midnight time is available.
     */
    public static function extract_time_from_datetime( ?string $datetime ): ?string {
        $trimmed = trim( (string) $datetime );
        if ( '' === $trimmed || str_starts_with( $trimmed, self::DEFAULT_DATE ) ) {
            return null;
        }

        if ( preg_match( self::DATETIME_PATTERN, $trimmed, $matches ) ) {
            $year   = (int) $matches[1];
            $month  = (int) $matches[2];
            $day    = (int) $matches[3];
            $hour   = (int) $matches[4];
            $minute = (int) $matches[5];
            $second = isset( $matches[6] ) && '' !== $matches[6] ? (int) $matches[6] : 0;

            if ( checkdate( $month, $day, $year ) && $hour >= 0 && $hour <= 23 && $minute >= 0 && $minute <= 59 && $second >= 0 && $second <= 59 ) {
                $time = sprintf( '%02d:%02d', $hour, $minute );
                if ( '00:00' !== $time ) {
                    return $time;
                }
            }
        }

        return null;
    }

    /**
     * Normalise a fixture start time to HH:MM format.
     *
     * Returns null for empty values or midnight-equivalent times, and rejects values that are not in HH:MM or HH:MM:SS format.
     *
     * @param string|null $start_time Start time to normalize.
     *
     * @return string|null Normalized HH:MM time, or null for empty or midnight-equivalent input.
     * @throws InvalidArgumentException If the start time is not in a supported time format.
     */
    public static function normalize_start_time( ?string $start_time ): ?string {
        if ( self::is_midnight_or_empty( $start_time ) ) {
            return null;
        }

        $trimmed = trim( (string) $start_time );
        if ( self::is_valid_time_format( $trimmed ) ) {
            return substr( $trimmed, 0, 5 );
        }

        throw new InvalidArgumentException(
            sprintf( 'Invalid fixture start time: "%s". Expected format HH:MM or HH:MM:SS.', $start_time ) // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        );
    }

    /**
     * Merge an optional start time into the date portion of a date string.
     *
     * Returns null for a null date, preserves empty and zero-date values, and returns
     * unrecognised date formats unchanged; the start time is appended without validation.
     *
     * @param string|null $date Date or datetime string to normalize.
     * @param string|null $start_time Time string to append to the date, typically in H:i format.
     *
     * @return string|null Date string with merged time, normalized date part, original value, or null.
     */
    public static function merge_time_into_date( ?string $date, ?string $start_time ): ?string {
        if ( null === $date ) {
            return null;
        }

        $trimmed_date = trim( $date );
        if ( '' === $trimmed_date || str_starts_with( $trimmed_date, self::DEFAULT_DATE ) ) {
            return $date;
        }

        if ( preg_match( '/^(\d{4}-\d{2}-\d{2})/', $trimmed_date, $matches ) ) {
            $date_part = $matches[1];
            if ( null !== $start_time ) {
                $date = sprintf( '%s %s:00', $date_part, $start_time );
            } else {
                $date = strlen( $trimmed_date ) > 10 ? sprintf( '%s 00:00:00', $date_part ) : $date_part;
            }
        }

        return $date;
    }

    /**
     * Converts a fixture date/time string to a MySQL DATETIME value.
     *
     * @param string|null $datetime Date/time string in YYYY-MM-DD or YYYY-MM-DD HH:MM:SS format, or null.
     *
     * @return string|null Normalized MySQL DATETIME string, the zero-date sentinel, or null for null/blank input.
     *
     * @throws InvalidArgumentException If the value is not in an accepted format or contains an invalid date/time component.
     */
    public static function to_mysql_datetime( ?string $datetime ): ?string {
        $trimmed = trim( (string) $datetime );
        if ( '' === $trimmed ) {
            return null;
        }

        if ( str_starts_with( $trimmed, self::DEFAULT_DATE ) ) {
            return '0000-00-00 00:00:00';
        }

        if ( ! preg_match( self::DATETIME_PATTERN, $trimmed, $matches ) && ! preg_match( self::DATE_PATTERN, $trimmed, $matches ) ) {
            throw new InvalidArgumentException(
                sprintf( 'Invalid fixture datetime: "%s". Expected format YYYY-MM-DD or YYYY-MM-DD HH:MM:SS.', $datetime ) // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            );
        }

        $year  = (int) $matches[1];
        $month = (int) $matches[2];
        $day   = (int) $matches[3];

        if ( ! self::is_valid_date( $year, $month, $day ) ) {
            throw new InvalidArgumentException(
                sprintf( 'Invalid fixture datetime: "%s". Date is not a valid calendar date.', $datetime ) // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            );
        }

        $hour   = isset( $matches[4] ) ? (int) $matches[4] : 0;
        $minute = isset( $matches[5] ) ? (int) $matches[5] : 0;
        $second = isset( $matches[6] ) && '' !== $matches[6] ? (int) $matches[6] : 0;

        if ( ! self::is_valid_time( $hour, $minute, $second ) ) {
            throw new InvalidArgumentException(
                sprintf( 'Invalid fixture datetime: "%s". Time component is out of range.', $datetime ) // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            );
        }

        return sprintf( '%04d-%02d-%02d %02d:%02d:%02d', $year, $month, $day, $hour, $minute, $second );
    }

    /**
     * Validate that the given year, month, and day form a valid calendar date.
     *
     * @param int $year Calendar year.
     * @param int $month Calendar month.
     * @param int $day Calendar day.
     *
     * @return bool True when the date is valid, false otherwise.
     */
    private static function is_valid_date( int $year, int $month, int $day ): bool {
        return checkdate( $month, $day, $year );
    }

    /**
     * Validate that the hour, minute, and second components fall within valid 24-hour ranges.
     *
     * @param int $hour Hour component (0-23).
     * @param int $minute Minute component (0-59).
     * @param int $second Second component (0-59), defaults to 0.
     *
     * @return bool True when all time components are within range, false otherwise.
     */
    private static function is_valid_time( int $hour, int $minute, int $second = 0 ): bool {
        return $hour >= 0 && $hour <= 23
            && $minute >= 0 && $minute <= 59
            && $second >= 0 && $second <= 59;
    }
}
