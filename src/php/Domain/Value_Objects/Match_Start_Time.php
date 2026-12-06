<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Value_Objects;

use InvalidArgumentException;
use JsonSerializable;
use Stringable;

/**
 * Immutable Value Object representing a match start time.
 */
final readonly class Match_Start_Time implements Stringable, JsonSerializable {

    public const int DEFAULT_HOUR    = 19;
    public const int DEFAULT_MINUTES = 30;

    /**
     * Creates a time value with validated hour and minute components.
     *
     * @param int $hour Hour value from 0 to 23.
     * @param int $minutes Minute value from 0 to 59.
     *
     * @return void
     * @throws InvalidArgumentException If the hour or minutes value is outside the allowed range.
     */
    public function __construct(
        public int $hour,
        public int $minutes
    ) {
        if ( $this->hour < 0 || $this->hour > 23 ) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            throw new InvalidArgumentException( sprintf( 'Hour must be between 0 and 23, got %d.', $this->hour ) );
        }
        if ( $this->minutes < 0 || $this->minutes > 59 ) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            throw new InvalidArgumentException( sprintf( 'Minutes must be between 0 and 59, got %d.', $this->minutes ) );
        }
    }

    /**
     * Create the default match start time (19:30).
     *
     * @return self
     */
    public static function default(): self {
        return new self( self::DEFAULT_HOUR, self::DEFAULT_MINUTES );
    }

    /**
     * Create an instance from array data with 'hour' and 'minutes' keys.
     * Empty array yields default 19:30.
     *
     * @param array $time Array with 'hour' and 'minutes'.
     * @return self
     * @throws InvalidArgumentException If keys are present but invalid or values are not integers.
     */
    public static function from_array( array $time ): self {
        if ( empty( $time ) ) {
            return self::default();
        }

        if ( ! isset( $time['hour'] ) || ! isset( $time['minutes'] ) ) {
            throw new InvalidArgumentException( 'Array must contain both "hour" and "minutes" keys.' );
        }

        if ( ! is_numeric( $time['hour'] ) || ! is_numeric( $time['minutes'] ) ) {
            throw new InvalidArgumentException( '"hour" and "minutes" must be numeric.' );
        }

        return new self( (int) $time['hour'], (int) $time['minutes'] );
    }

    /**
     * Create an instance from a string (e.g. "19:30" or "19:30:00").
     *
     * @param string $time Time string.
     * @return self
     * @throws InvalidArgumentException If string format is invalid.
     */
    public static function from_string( string $time ): self {
        $trimmed = trim( $time );
        if ( '' === $trimmed ) {
            throw new InvalidArgumentException( 'Match start time string cannot be empty.' );
        }
        if ( ! preg_match( '/^(\d{1,2}):(\d{2})(?::\d{2})?$/', $trimmed, $matches ) ) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            throw new InvalidArgumentException( sprintf( 'Invalid match start time string: "%s". Expected format HH:MM.', $time ) );
        }

        return new self( (int) $matches[1], (int) $matches[2] );
    }

    /**
     * Try to create an instance from mixed input.
     *
     * @param mixed $value Input.
     * @return self|null
     */
    public static function try_from( mixed $value ): ?self {
        try {
            return match ( true ) {
                $value instanceof self => $value,
                is_array( $value )     => self::from_array( $value ),
                is_string( $value )    => self::from_string( $value ),
                default                => null,
            };
        } catch ( InvalidArgumentException ) {
            return null;
        }
    }

    /**
     * Strict creation from mixed input, throwing on invalid input.
     *
     * @param mixed $value Input value (Match_Start_Time|array|string).
     * @return self
     * @throws InvalidArgumentException If invalid.
     */
    public static function from_value( mixed $value ): self {
        return match ( true ) {
            $value instanceof self => $value,
            is_array( $value )     => self::from_array( $value ),
            is_string( $value )    => self::from_string( $value ),
            default                => throw new InvalidArgumentException( 'Match start time must be an instance of Match_Start_Time, array, or string.' ),
        };
    }

    /**
     * Equality check.
     *
     * @param self $other Other match start time.
     * @return bool
     */
    public function equals( self $other ): bool {
        return $this->hour === $other->hour && $this->minutes === $other->minutes;
    }

    /**
     * Format as associative array ['hour' => ..., 'minutes' => ...].
     *
     * @return array{hour: int, minutes: int}
     */
    public function to_array(): array {
        return array(
            'hour'    => $this->hour,
            'minutes' => $this->minutes,
        );
    }

    /**
     * Format as HH:MM string.
     *
     * @return string
     */
    public function to_string(): string {
        return sprintf( '%02d:%02d', $this->hour, $this->minutes );
    }

    /**
     * String representation.
     *
     * @return string
     */
    public function __toString(): string {
        return $this->to_string();
    }

    /**
     * JSON serializable representation.
     *
     * @return array{hour: int, minutes: int}
     */
    public function jsonSerialize(): array {
        return $this->to_array();
    }
}
