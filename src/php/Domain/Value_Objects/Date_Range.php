<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Value_Objects;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;
use JsonSerializable;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are not HTML output.

/**
 * Immutable Value Object representing a temporal date range window (e.g. tournament or season dates).
 */
final readonly class Date_Range implements JsonSerializable {

    /**
     * Create a date range.
     *
     * @param DateTimeImmutable $start Range start.
     * @param DateTimeImmutable $end   Range end.
     *
     * @throws InvalidArgumentException When start is after end.
     */
    public function __construct(
        private DateTimeImmutable $start,
        private DateTimeImmutable $end
    ) {
        if ( $this->start > $this->end ) {
            throw new InvalidArgumentException(
                sprintf(
                    'Invalid date range: start date "%s" cannot be after end date "%s".',
                    $this->start->format( 'Y-m-d' ),
                    $this->end->format( 'Y-m-d' )
                )
            );
        }
    }

    /**
     * Create a Date_Range from strings or DateTimeInterface instances.
     *
     * @param DateTimeInterface|string $start Range start.
     * @param DateTimeInterface|string $end   Range end.
     * @return self
     * @throws InvalidArgumentException When a date is invalid or start is after end.
     */
    public static function create( DateTimeInterface|string $start, DateTimeInterface|string $end ): self {
        $start_dt = self::parse_date( $start, 'start' );
        $end_dt   = self::parse_date( $end, 'end' );

        return new self( $start_dt, $end_dt );
    }

    /**
     * Safely attempt to create a Date_Range from strings or DateTimeInterface instances.
     * Returns null if either date is empty, zero ('0000-00-00'), invalid, or if start > end.
     *
     * @param DateTimeInterface|string|null $start Range start.
     * @param DateTimeInterface|string|null $end   Range end.
     * @return self|null
     */
    public static function try_create( DateTimeInterface|string|null $start, DateTimeInterface|string|null $end ): ?self {
        if ( null === $start || null === $end ) {
            return null;
        }
        $start_dt = self::try_parse_date( $start );
        $end_dt   = self::try_parse_date( $end );

        if ( null === $start_dt || null === $end_dt || $start_dt > $end_dt ) {
            return null;
        }

        return new self( $start_dt, $end_dt );
    }

    /**
     * Get the range start.
     *
     * @return DateTimeImmutable
     */
    public function get_start(): DateTimeImmutable {
        return $this->start;
    }

    /**
     * Get the range end.
     *
     * @return DateTimeImmutable
     */
    public function get_end(): DateTimeImmutable {
        return $this->end;
    }

    /**
     * Get the formatted range start.
     *
     * @param string $format Date format.
     * @return string
     */
    public function get_start_string( string $format = 'Y-m-d' ): string {
        return $this->start->format( $format );
    }

    /**
     * Get the formatted range end.
     *
     * @param string $format Date format.
     * @return string
     */
    public function get_end_string( string $format = 'Y-m-d' ): string {
        return $this->end->format( $format );
    }

    /**
     * Check if a given date falls within the range (inclusive).
     *
     * @param DateTimeInterface|string $date Date to test.
     * @return bool
     * @throws InvalidArgumentException When the date is invalid.
     */
    public function contains( DateTimeInterface|string $date ): bool {
        $dt = self::parse_date( $date, 'contains' );
        return $dt >= $this->start && $dt <= $this->end;
    }

    /**
     * Check if the date range has already elapsed.
     *
     * Callers wanting day granularity must pass a UTC-midnight value.
     *
     * @param DateTimeImmutable $now Current time.
     */
    public function is_past( DateTimeImmutable $now ): bool {
        return $this->end < $now;
    }

    /**
     * Whether another range covers the same days.
     *
     * @param self $other Range to compare.
     * @return bool
     */
    public function equals( self $other ): bool {
        return $this->start->format( 'Y-m-d' ) === $other->start->format( 'Y-m-d' )
            && $this->end->format( 'Y-m-d' ) === $other->end->format( 'Y-m-d' );
    }

    /**
     * Parse and strictly validate a date in Y-m-d format or from DateTimeInterface.
     *
     * @param DateTimeInterface|string $date       Date to parse.
     * @param string                   $field_name Field label for error messages.
     * @return DateTimeImmutable
     * @throws InvalidArgumentException When the date is invalid.
     */
    public static function parse_date( DateTimeInterface|string $date, string $field_name ): DateTimeImmutable {
        $dt = self::try_parse_date( $date );
        if ( null === $dt ) {
            $val_str = $date instanceof DateTimeInterface ? $date->format( 'Y-m-d' ) : (string) $date;
            throw new InvalidArgumentException( sprintf( 'Invalid date value for %s: "%s".', $field_name, $val_str ) );
        }
        return $dt;
    }

    /**
     * Determine if a date value is considered an empty or legacy null sentinel.
     *
     * Returns true for null, empty strings (or whitespace-only), and '0000-00-00'.
     *
     * @param mixed $date Value to test.
     * @return bool
     */
    public static function is_empty_sentinel( mixed $date ): bool {
        if ( null === $date ) {
            return true;
        }
        if ( ! is_scalar( $date ) && ! $date instanceof \Stringable ) {
            return false;
        }
        $trimmed = trim( (string) $date );
        return '' === $trimmed || '0000-00-00' === $trimmed;
    }

    /**
     * Safely parse a date, enforcing strict Y-m-d roundtrip validation without exception.
     *
     * @param DateTimeInterface|string|null $date Date to parse.
     * @return DateTimeImmutable|null
     */
    public static function try_parse_date( DateTimeInterface|string|null $date ): ?DateTimeImmutable {
        if ( null === $date ) {
            return null;
        }
        if ( $date instanceof DateTimeImmutable ) {
            return $date;
        }
        if ( $date instanceof DateTimeInterface ) {
            return DateTimeImmutable::createFromInterface( $date );
        }
        $trimmed = trim( (string) $date );
        if ( '' === $trimmed || '0000-00-00' === $trimmed ) {
            return null;
        }

        $dt = DateTimeImmutable::createFromFormat( '!Y-m-d', $trimmed, new DateTimeZone( 'UTC' ) );
        if ( false !== $dt && $dt->format( 'Y-m-d' ) === $trimmed ) {
            return $dt;
        }

        return null;
    }

    /**
     * Assert that labelled dates are in non-decreasing chronological order.
     *
     * Empty, null, and zero-date (`0000-00-00`) values are skipped so incomplete
     * or legacy hydration states remain valid. Equal dates are allowed.
     *
     * @param array<string, DateTimeInterface|string|int|float|null> $labeled_dates Ordered map of label => date.
     * @return void
     * @throws InvalidArgumentException When a later labelled date is before an earlier one.
     */
    public static function assert_ordered( array $labeled_dates ): void {
        $previous_label = null;
        $previous_dt    = null;

        foreach ( $labeled_dates as $label => $value ) {
            if ( self::is_empty_sentinel( $value ) ) {
                continue;
            }
            $candidate = $value instanceof DateTimeInterface || is_string( $value )
                ? $value
                : ( is_scalar( $value ) ? (string) $value : null );
            $dt        = self::try_parse_date( $candidate );
            if ( null === $dt ) {
                $val_str = is_scalar( $value ) ? (string) $value : gettype( $value );
                throw new InvalidArgumentException(
                    sprintf( 'Invalid date value for %s: "%s". Must be Y-m-d format.', $label, $val_str )
                );
            }
            if ( null !== $previous_dt && $dt < $previous_dt ) {
                throw new InvalidArgumentException(
                    sprintf(
                        'Invalid date range: %s date "%s" cannot be before %s date "%s".',
                        $label,
                        $dt->format( 'Y-m-d' ),
                        $previous_label,
                        $previous_dt->format( 'Y-m-d' )
                    )
                );
            }
            $previous_label = (string) $label;
            $previous_dt    = $dt;
        }
    }

    /**
     * Serialise to JSON.
     *
     * @return array<string, string>
     */
    public function jsonSerialize(): array {
        return [
            'start' => $this->get_start_string(),
            'end'   => $this->get_end_string(),
        ];
    }
}
