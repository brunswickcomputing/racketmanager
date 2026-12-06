<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Value_Objects;

use InvalidArgumentException;
use JsonSerializable;
use Stringable;

/**
 * Immutable Value Object identifying the season a fixture belongs to.
 *
 * Either a calendar season (e.g. '2025' or '2025-2026', see Season) or a box-league
 * round number (positive integer of at most three digits, e.g. '1', '2').
 * Four-digit numbers are always calendar years, so the two forms never overlap.
 */
final readonly class Season_Identifier implements Stringable, JsonSerializable {

    /**
     * Highest accepted round number (three digits).
     *
     * @var int
     */
    public const int MAX_ROUND = 999;

    /**
     * Season_Identifier constructor.
     *
     * @param Season|null $calendar_season Calendar season, or null if round.
     * @param int|null    $round           Round number, or null if calendar season.
     */
    private function __construct(
        private ?Season $calendar_season,
        private ?int $round
    ) {}

    /**
     * Create from a calendar Season.
     *
     * @param Season $season Calendar season.
     * @return self
     */
    public static function from_season( Season $season ): self {
        return new self( $season, null );
    }

    /**
     * Create from a box-league round number.
     *
     * @param int $round Round number (1-999).
     * @return self
     * @throws InvalidArgumentException If the round is out of range.
     */
    public static function from_round( int $round ): self {
        if ( $round < 1 || $round > self::MAX_ROUND ) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            throw new InvalidArgumentException( sprintf( 'Season round must be between 1 and %d, got %d.', self::MAX_ROUND, $round ) );
        }

        return new self( null, $round );
    }

    /**
     * Create from a string such as '2025', '2025-2026' or '2'.
     *
     * @param string $value Season or round string.
     * @return self
     * @throws InvalidArgumentException If the value is neither a calendar season nor a valid round.
     */
    public static function from_string( string $value ): self {
        $trimmed = trim( $value );
        if ( '' === $trimmed ) {
            throw new InvalidArgumentException( 'Season identifier cannot be empty.' );
        }

        if ( preg_match( '/^\d{1,3}$/', $trimmed ) ) {
            return self::from_round( (int) $trimmed );
        }

        try {
            return new self( Season::from_string( $trimmed ), null );
        } catch ( InvalidArgumentException ) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            throw new InvalidArgumentException( sprintf( 'Invalid season identifier: "%s". Must be a calendar season or a round number.', $value ) );
        }
    }

    /**
     * Create from mixed input, throwing on anything invalid.
     *
     * @param Season|self|string|int $value Input value.
     * @return self
     * @throws InvalidArgumentException If the value cannot be represented.
     */
    public static function from_value( Season|self|string|int $value ): self {
        return match ( true ) {
            $value instanceof self   => $value,
            $value instanceof Season => self::from_season( $value ),
            default                  => self::from_string( (string) $value ),
        };
    }

    /**
     * Whether this identifies a box-league round.
     *
     * @return bool
     */
    public function is_round(): bool {
        return null !== $this->round;
    }

    /**
     * Round number, or null for calendar seasons.
     *
     * @return int|null
     */
    public function get_round(): ?int {
        return $this->round;
    }

    /**
     * Calendar season, or null for rounds.
     *
     * @return Season|null
     */
    public function get_calendar_season(): ?Season {
        return $this->calendar_season;
    }

    /**
     * Equality check.
     *
     * @param self $other Other identifier.
     * @return bool
     */
    public function equals( self $other ): bool {
        return $this->to_string() === $other->to_string();
    }

    /**
     * Canonical string form.
     *
     * @return string
     */
    public function to_string(): string {
        return $this->is_round() ? (string) $this->round : (string) $this->calendar_season?->to_string();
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
     * JSON representation.
     *
     * @return string
     */
    public function jsonSerialize(): string {
        return $this->to_string();
    }
}
