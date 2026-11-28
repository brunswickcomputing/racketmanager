<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Value_Objects;

use InvalidArgumentException;
use JsonSerializable;
use Stringable;

/**
 * Immutable Value Object representing a sports season (e.g. '2025' or '2025-2026').
 */
final readonly class Season implements Stringable, JsonSerializable {

    /**
     * Maximum allowed multi-year span in years (cross-year sports seasons span consecutive years).
     *
     * @var int
     */
    public const int MAX_SPAN = 1;

    private string $season;
    private int $start_year;
    private ?int $end_year;

    /**
     * Season constructor.
     *
     * @param string $season Season identifier string.
     * @throws InvalidArgumentException If the season string is invalid.
     */
    public function __construct( string $season ) {
        $parsed = self::parse_season_string( $season );

        $this->season     = $parsed['canonical'];
        $this->start_year = $parsed['start_year'];
        $this->end_year   = $parsed['end_year'];
    }

    /**
     * Create a Season from a string representation.
     *
     * @param string $season Season string (e.g. '2025', '2025-2026', '2025/2026').
     * @return self
     * @throws InvalidArgumentException If the season string is invalid.
     */
    public static function from_string( string $season ): self {
        return new self( $season );
    }

    /**
     * Safely attempt to create a Season from mixed input without throwing.
     *
     * @param mixed $season Input value.
     * @return self|null
     */
    public static function try_from( mixed $season ): ?self {
        if ( $season instanceof self ) {
            return $season;
        }

        if ( is_string( $season ) || is_int( $season ) ) {
            try {
                return new self( (string) $season );
            } catch ( InvalidArgumentException ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
                // Invalid season representations fall through to null.
            }
        }

        return null;
    }

    /**
     * Create a Season from explicit start and end years.
     *
     * @param int      $start_year Four-digit start year.
     * @param int|null $end_year   Optional four-digit end year.
     * @return self
     * @throws InvalidArgumentException If years are invalid.
     */
    public static function from_years( int $start_year, ?int $end_year = null ): self {
        self::assert_year_in_range( $start_year, 'Start year' );

        if ( null === $end_year ) {
            return new self( (string) $start_year );
        }

        self::assert_year_in_range( $end_year, 'End year' );
        self::assert_year_span( $start_year, $end_year );

        return new self( sprintf( '%d-%d', $start_year, $end_year ) );
    }

    /**
     * Get the four-digit start year.
     *
     * @return int
     */
    public function get_start_year(): int {
        return $this->start_year;
    }

    /**
     * Get the four-digit end year, or null for single-year seasons.
     *
     * @return int|null
     */
    public function get_end_year(): ?int {
        return $this->end_year;
    }

    /**
     * Whether this is a multi-year season.
     *
     * @return bool
     */
    public function is_multi_year(): bool {
        return null !== $this->end_year;
    }

    /**
     * Check equality with another Season value object.
     *
     * @param self $other Other season.
     * @return bool
     */
    public function equals( self $other ): bool {
        return $this->season === $other->season;
    }

    /**
     * Check if this season covers or contains the given calendar year.
     *
     * @param int $year Calendar year to check.
     * @return bool
     */
    public function contains_year( int $year ): bool {
        if ( null === $this->end_year ) {
            return $year === $this->start_year;
        }

        return $year >= $this->start_year && $year <= $this->end_year;
    }

    /**
     * Get the next sequential season.
     *
     * @return self
     */
    public function next(): self {
        if ( null === $this->end_year ) {
            return self::from_years( $this->start_year + 1 );
        }

        $span = $this->end_year - $this->start_year;
        return self::from_years( $this->start_year + 1, $this->start_year + 1 + $span );
    }

    /**
     * Get the previous sequential season.
     *
     * @return self
     */
    public function previous(): self {
        if ( null === $this->end_year ) {
            return self::from_years( $this->start_year - 1 );
        }

        $span = $this->end_year - $this->start_year;
        return self::from_years( $this->start_year - 1, $this->start_year - 1 + $span );
    }

    /**
     * Get canonical string representation.
     *
     * @return string
     */
    public function to_string(): string {
        return $this->season;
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
     * @return string
     */
    public function jsonSerialize(): string {
        return $this->to_string();
    }

    /**
     * Compare temporal ordering with another Season.
     *
     * @param self $other Other season.
     * @return int Negative if this season is earlier, 0 if equal, positive if later.
     */
    public function compare_to( self $other ): int {
        if ( $this->start_year !== $other->start_year ) {
            return $this->start_year <=> $other->start_year;
        }

        return ( $this->end_year ?? $this->start_year ) <=> ( $other->end_year ?? $other->start_year );
    }

    /**
     * Check if this season is temporally before another season.
     *
     * @param self $other Other season.
     * @return bool
     */
    public function is_before( self $other ): bool {
        return $this->compare_to( $other ) < 0;
    }

    /**
     * Check if this season is temporally after another season.
     *
     * @param self $other Other season.
     * @return bool
     */
    public function is_after( self $other ): bool {
        return $this->compare_to( $other ) > 0;
    }

    /**
     * Assert that a calendar year is a 4-digit positive integer between 1000 and 9999.
     *
     * @param int    $year  Year.
     * @param string $label Label ('Start year', 'End year', or 'Year').
     * @return void
     * @throws InvalidArgumentException If out of range.
     */
    private static function assert_year_in_range( int $year, string $label ): void {
        if ( $year < 1000 || $year > 9999 ) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            throw new InvalidArgumentException( sprintf( '%s must be a 4-digit positive integer between 1000 and 9999, got %d.', $label, $year ) );
        }
    }

    /**
     * Assert that end year is greater than start year and within MAX_SPAN.
     *
     * @param int         $start_year Start year.
     * @param int         $end_year   End year.
     * @param string|null $raw_season Original raw season string (optional).
     * @return void
     * @throws InvalidArgumentException If span invariant violated.
     */
    private static function assert_year_span( int $start_year, int $end_year, ?string $raw_season = null ): void {
        if ( $end_year <= $start_year ) {
            $msg = null !== $raw_season
                ? sprintf( 'Invalid season "%s": end year (%d) must be greater than start year (%d).', $raw_season, $end_year, $start_year )
                : sprintf( 'End year (%d) must be greater than start year (%d).', $end_year, $start_year );
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            throw new InvalidArgumentException( $msg );
        }

        if ( ( $end_year - $start_year ) > self::MAX_SPAN ) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            throw new InvalidArgumentException( sprintf( 'Season span cannot exceed %d year(s), got %d (%d-%d).', self::MAX_SPAN, $end_year - $start_year, $start_year, $end_year ) );
        }
    }

    /**
     * Resolve four-digit end year from raw string token (supports 2-digit or 4-digit).
     *
     * @param int    $start   Four-digit start year.
     * @param string $raw_end 2-digit or 4-digit end year token.
     * @return int
     */
    private static function resolve_end_year( int $start, string $raw_end ): int {
        if ( 2 === strlen( $raw_end ) ) {
            $century = (int) substr( (string) $start, 0, 2 );
            $end     = ( $century * 100 ) + (int) $raw_end;
            // Handle century wrap ONLY when start year ends in 99 e.g. 1999-00 -> 2000.
            if ( 99 === ( $start % 100 ) && 0 === (int) $raw_end ) {
                $end = ( ( $century + 1 ) * 100 ) + (int) $raw_end;
            }
            return $end;
        }

        return (int) $raw_end;
    }

    /**
     * Parse and validate season string into components.
     *
     * @param string $season Raw season string.
     * @return array{canonical: string, start_year: int, end_year: ?int}
     * @throws InvalidArgumentException If parsing fails.
     */
    private static function parse_season_string( string $season ): array {
        $trimmed = trim( $season );
        if ( '' === $trimmed ) {
            throw new InvalidArgumentException( 'Season string cannot be empty.' );
        }

        // Single year: 4 digits.
        if ( preg_match( '/^(\d{4})$/', $trimmed, $matches ) ) {
            $year = (int) $matches[1];
            self::assert_year_in_range( $year, 'Year' );

            return [
                'canonical'  => (string) $year,
                'start_year' => $year,
                'end_year'   => null,
            ];
        }

        // Multi-year: e.g. 2025-2026, 2025/2026, 2025-26, 2025/26.
        if ( preg_match( '/^(\d{4})\s*[-\/]\s*(\d{2,4})$/', $trimmed, $matches ) ) {
            $start = (int) $matches[1];
            self::assert_year_in_range( $start, 'Start year' );

            $end = self::resolve_end_year( $start, $matches[2] );
            self::assert_year_in_range( $end, 'End year' );
            self::assert_year_span( $start, $end, $season );

            return [
                'canonical'  => sprintf( '%d-%d', $start, $end ),
                'start_year' => $start,
                'end_year'   => $end,
            ];
        }

        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        throw new InvalidArgumentException( sprintf( 'Invalid season string format: "%s".', $season ) );
    }
}
