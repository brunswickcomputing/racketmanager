<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Value_Objects;

use InvalidArgumentException;
use JsonSerializable;
use Stringable;

/**
 * Immutable Value Object representing a match day: either a weekly day-of-week label
 * (e.g. 'Monday', 'Tuesday') or a sequential round/match day index (positive integer).
 */
final readonly class Match_Day implements Stringable, JsonSerializable {

    /**
     * Day of week map for canonical normalisation (lowercase input => TitleCase canonical).
     *
     * @var array<string, string>
     */
    private const array DAY_MAP = [
        'monday'    => 'Monday',
        'mon'       => 'Monday',
        'tuesday'   => 'Tuesday',
        'tue'       => 'Tuesday',
        'wednesday' => 'Wednesday',
        'wed'       => 'Wednesday',
        'thursday'  => 'Thursday',
        'thu'       => 'Thursday',
        'friday'    => 'Friday',
        'fri'       => 'Friday',
        'saturday'  => 'Saturday',
        'sat'       => 'Saturday',
        'sunday'    => 'Sunday',
        'sun'       => 'Sunday',
    ];

    /**
     * Match_Day constructor.
     *
     * @param string|null $day_name Canonical day of week name, or null if round.
     * @param int|null    $round    Positive round index, or null if day of week.
     */
    private function __construct(
        private ?string $day_name,
        private ?int $round
    ) {}

    /**
     * Create a Match_Day from a string representation (e.g. 'Monday', 'Mon', 'Round 3', '3').
     *
     * @param string $day String value.
     * @return self
     * @throws InvalidArgumentException If string cannot be parsed as a valid match day or round.
     */
    public static function from_string( string $day ): self {
        $trimmed = trim( $day );
        if ( '' === $trimmed ) {
            throw new InvalidArgumentException( 'Match day string cannot be empty.' );
        }

        $lower = strtolower( $trimmed );
        if ( isset( self::DAY_MAP[ $lower ] ) ) {
            return new self( self::DAY_MAP[ $lower ], null );
        }

        // Check for round labels such as Round 3, R3, or standalone round number.
        if ( preg_match( '/^(?:round\s*|r\s*)?(\d+)$/i', $trimmed, $matches ) ) {
            $round = (int) $matches[1];
            if ( $round <= 0 ) {
                // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
                throw new InvalidArgumentException( sprintf( 'Match day round must be a positive integer, got %d.', $round ) );
            }
            return new self( null, $round );
        }

        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        throw new InvalidArgumentException( sprintf( 'Invalid match day string: "%s". Must be a valid day of week or round number.', $day ) );
    }

    /**
     * Create a Match_Day from a round index integer.
     *
     * @param int $round Positive round index (1, 2, 3...).
     * @return self
     * @throws InvalidArgumentException If round is non-positive.
     */
    public static function from_int( int $round ): self {
        if ( $round <= 0 ) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            throw new InvalidArgumentException( sprintf( 'Match day round must be a positive integer, got %d.', $round ) );
        }

        return new self( null, $round );
    }

    /**
     * Create the explicit legacy 'unscheduled' match day (stored as 0 for knockout/tournament fixtures).
     *
     * @return self
     */
    public static function unscheduled(): self {
        return new self( null, 0 );
    }

    /**
     * Create a Match_Day from a stored legacy integer: 0 is the unscheduled sentinel, positives are rounds.
     *
     * @param int $value Stored value (0 or positive round).
     * @return self
     * @throws InvalidArgumentException If the value is negative.
     */
    public static function from_stored_int( int $value ): self {
        return 0 === $value ? self::unscheduled() : self::from_int( $value );
    }

    /**
     * Safely attempt to create a Match_Day from mixed input without throwing.
     *
     * @param mixed $value Input value.
     * @return self|null
     */
    public static function try_from( mixed $value ): ?self {
        try {
            return match ( true ) {
                $value instanceof self => $value,
                is_int( $value )       => self::from_int( $value ),
                is_string( $value )    => self::from_string( $value ),
                default                => null,
            };
        } catch ( InvalidArgumentException ) {
            return null;
        }
    }

    /**
     * Check if this match day represents a day of the week.
     *
     * @return bool
     */
    public function is_day_of_week(): bool {
        return null !== $this->day_name;
    }

    /**
     * Check if this match day represents a sequential round index.
     *
     * @return bool
     */
    public function is_round(): bool {
        return null !== $this->round && $this->round > 0;
    }

    /**
     * Check if this is the legacy 'unscheduled' sentinel (round 0).
     *
     * @return bool
     */
    public function is_unscheduled(): bool {
        return 0 === $this->round;
    }

    /**
     * Get the canonical day of week name (e.g. 'Monday'), or null if round.
     *
     * @return string|null
     */
    public function get_day_name(): ?string {
        return $this->day_name;
    }

    /**
     * Get the sequential round index (e.g. 1), or null if day of week.
     *
     * @return int|null
     */
    public function get_round(): ?int {
        return $this->round;
    }

    /**
     * Check equality with another Match_Day value object.
     *
     * @param self $other Other match day.
     * @return bool
     */
    public function equals( self $other ): bool {
        if ( $this->is_day_of_week() && $other->is_day_of_week() ) {
            return $this->day_name === $other->day_name;
        }

        if ( null !== $this->round && null !== $other->round ) {
            return $this->round === $other->round;
        }

        return false;
    }

    /**
     * Get canonical string representation.
     *
     * @return string
     */
    public function to_string(): string {
        return $this->is_day_of_week() ? (string) $this->day_name : (string) $this->round;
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
     * JSON serialization.
     *
     * @return string|int
     */
    public function jsonSerialize(): string|int {
        return $this->is_day_of_week() ? (string) $this->day_name : (int) $this->round;
    }
}
