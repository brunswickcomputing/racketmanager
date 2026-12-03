<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Scoring;

use InvalidArgumentException;
use JsonSerializable;
use Racketmanager\Domain\Enums\Match_Outcome;
use Stringable;

/**
 * Immutable Value Object representing a match score, encapsulating set collections,
 * rubber/fixture points, walkover/retirement status, and formatted presentation.
 */
final readonly class Score implements Stringable, JsonSerializable {

    /**
     * @var Set_Score[]
     */
    private array $sets;
    private ?float $home_points;
    private ?float $away_points;

    /**
     * Score constructor.
     *
     * @param Set_Score[]        $sets        Collection of set scores.
     * @param float|null         $home_points Points won by home side.
     * @param float|null         $away_points Points won by away side.
     * @param bool               $is_walkover Whether match is a walkover/concession.
     * @param bool               $is_retired  Whether match ended in a retirement.
     * @param Match_Outcome|null $winner      Optional winning side for walkovers/retirements.
     * @throws InvalidArgumentException If any item in $sets is not a Set_Score instance,
     *                                  if points are negative, or if point pairs are incomplete.
     */
    public function __construct(
        array $sets = [],
        ?float $home_points = null,
        ?float $away_points = null,
        private bool $is_walkover = false,
        private bool $is_retired = false,
        private ?Match_Outcome $winner = null
    ) {
        $this->sets = self::validate_sets( $sets );

        self::validate_points( $home_points, $away_points );

        [ $this->home_points, $this->away_points ] = ( null === $home_points && null === $away_points )
            ? self::default_points( $this->sets, $this->is_walkover, $this->is_retired, $this->winner )
            : [ $home_points, $away_points ];
    }

    /**
     * Validate and filter played set scores.
     *
     * @param array $sets Raw set scores array.
     * @return Set_Score[]
     * @throws InvalidArgumentException If any element is not a Set_Score instance.
     */
    private static function validate_sets( array $sets ): array {
        $played_sets = [];
        foreach ( $sets as $set ) {
            if ( ! $set instanceof Set_Score ) {
                throw new InvalidArgumentException( 'All set score items must be instances of Set_Score.' );
            }

            if ( '' !== $set->format() ) {
                $played_sets[] = $set;
            }
        }
        return $played_sets;
    }

    /**
     * Validate home and away points consistency and non-negativity.
     *
     * @param float|null $home_points Home points.
     * @param float|null $away_points Away points.
     * @return void
     * @throws InvalidArgumentException If point pair is invalid.
     */
    private static function validate_points( ?float $home_points, ?float $away_points ): void {
        if ( ( null === $home_points ) !== ( null === $away_points ) ) {
            throw new InvalidArgumentException( 'Both home points and away points must be provided, or both must be null.' );
        }

        if ( null !== $home_points && $home_points < 0.0 ) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            throw new InvalidArgumentException( sprintf( 'Home points cannot be negative, got %f.', $home_points ) );
        }

        if ( null !== $away_points && $away_points < 0.0 ) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            throw new InvalidArgumentException( sprintf( 'Away points cannot be negative, got %f.', $away_points ) );
        }
    }

    /**
     * Compute default points when none are explicitly provided.
     *
     * @param Set_Score[]        $sets        Played sets.
     * @param bool               $is_walkover Walkover flag.
     * @param bool               $is_retired  Retirement flag.
     * @param Match_Outcome|null $winner      Declared winner.
     * @return array{0: ?float, 1: ?float}
     */
    private static function default_points( array $sets, bool $is_walkover, bool $is_retired, ?Match_Outcome $winner ): array {
        if ( ! empty( $sets ) && ! $is_walkover && ! $is_retired ) {
            $tally = self::tally_set_points( $sets );
            return [ $tally['home_points'], $tally['away_points'] ];
        }

        return match ( $winner ) {
            Match_Outcome::HOME => [ 1.0, 0.0 ],
            Match_Outcome::AWAY => [ 0.0, 1.0 ],
            default             => [ null, null ],
        };
    }

    /**
     * Calculate home and away points tally from an array of set scores.
     *
     * @param Set_Score[] $sets Array of Set_Score instances.
     * @return array{home_points: float, away_points: float}
     */
    public static function tally_set_points( array $sets ): array {
        $home_points = 0.0;
        $away_points = 0.0;

        foreach ( $sets as $set ) {
            if ( $set instanceof Set_Score ) {
                match ( $set->winner_outcome() ) {
                    Match_Outcome::HOME => $home_points += 1.0,
                    Match_Outcome::AWAY => $away_points += 1.0,
                    default             => null,
                };
            }
        }

        return [
            'home_points' => $home_points,
            'away_points' => $away_points,
        ];
    }

    /**
     * Create Score from an array of Set_Score instances.
     *
     * @param Set_Score ...$sets Set scores.
     * @return self
     */
    public static function from_sets( Set_Score ...$sets ): self {
        return new self( array_values( $sets ) );
    }

    /**
     * Create Score from explicit match/rubber points.
     *
     * @param float $home Home side points.
     * @param float $away Away side points.
     * @return self
     */
    public static function from_points( float $home, float $away ): self {
        return new self( [], $home, $away );
    }

    /**
     * Create Score representing a walkover (conceded match).
     *
     * @param Match_Outcome|null $winner Optional winning side.
     * @return self
     */
    public static function walkover( ?Match_Outcome $winner = null ): self {
        return new self(
            sets: [],
            is_walkover: true,
            winner: $winner
        );
    }

    /**
     * Create Score representing a retirement.
     *
     * @param Match_Outcome|null $winner Winning side of the match, or null if unknown.
     * @param Set_Score          ...$sets Completed or partial sets played before retirement.
     * @return self
     */
    public static function retired( ?Match_Outcome $winner = null, Set_Score ...$sets ): self {
        return new self(
            sets: array_values( $sets ),
            is_retired: true,
            winner: $winner
        );
    }

    /**
     * Parse Score from string (e.g. '6-4, 3-6, 10-8', '2 - 1', 'Walkover', 'W/O (away)', '6-4, 2-1 ret').
     *
     * @param string $score_string Raw score string.
     * @return self
     * @throws InvalidArgumentException If score string cannot be parsed.
     */
    public static function from_string( string $score_string ): self {
        $trimmed = trim( $score_string );
        if ( '' === $trimmed ) {
            return new self();
        }

        $score = self::parse_walkover( $trimmed )
            ?? self::parse_retired( $trimmed )
            ?? self::parse_points( $trimmed )
            ?? self::parse_sets( $trimmed );

        if ( null !== $score ) {
            return $score;
        }

        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        throw new InvalidArgumentException( sprintf( 'Invalid score string format: "%s".', $score_string ) );
    }

    /**
     * Parse walkover representation: e.g. "Walkover", "W/O", "W/O (home)", "W/O (away)".
     *
     * @param string $str Trimmed score string.
     * @return self|null
     */
    private static function parse_walkover( string $str ): ?self {
        if ( ! preg_match( '/^(?:walkover|w[.\/]?o\.?)\s*(.*)$/i', $str, $matches ) ) {
            return null;
        }

        $rest = trim( $matches[1] );
        if ( '' === $rest ) {
            return self::walkover();
        }

        $winner_str = strtolower( trim( $rest, "()[] \t\n\r\0\x0B" ) );
        $winner     = Match_Outcome::tryFrom( $winner_str );

        return null !== $winner ? self::walkover( $winner ) : null;
    }

    /**
     * Parse retirement representation: e.g. "6-4, 2-1 ret", "6-4, 2-1 ret (away)", "ret", "retired (home)".
     *
     * @param string $str Trimmed score string.
     * @return self|null
     */
    private static function parse_retired( string $str ): ?self {
        if ( ! preg_match( '/\b(?:ret|retired)\b/i', $str ) ) {
            return null;
        }

        $winner = null;
        if ( preg_match( '/\b(?:ret|retired)\s*[(\[]?\s*(home|away)\s*[)\]]?/i', $str, $w_matches ) ) {
            $winner = Match_Outcome::tryFrom( strtolower( $w_matches[1] ) );
        }

        $clean_str = trim( (string) preg_replace( '/\b(?:retired|ret)\b(?:\s*[(\[]?\s*(?:home|away)\s*[)\]]?)?/i', '', $str ) );
        $clean_str = rtrim( $clean_str, ", \t\n\r\0\x0B" );

        $sets = '' !== $clean_str
            ? self::parse_set_tokens( self::tokenize_sets( $clean_str ) )
            : [];

        return self::retired( $winner, ...$sets );
    }

    /**
     * Parse points representation (e.g. "6 - 3", "2 - 1", "3.5 - 1.5").
     *
     * @param string $str Trimmed score string.
     * @return self|null
     */
    private static function parse_points( string $str ): ?self {
        if (
            preg_match( '/^(\d+(?:\.\d+)?)\s+[-:]\s+(\d+(?:\.\d+)?)$/', $str, $matches )
            || preg_match( '/^(\d+\.\d+)\s*[-:]\s*(\d+(?:\.\d+)?)$/', $str, $matches )
            || preg_match( '/^(\d+(?:\.\d+)?)\s*[-:]\s*(\d+\.\d+)$/', $str, $matches )
        ) {
            return self::from_points( (float) $matches[1], (float) $matches[2] );
        }

        return null;
    }

    /**
     * Parse set sequences (e.g. "6-4, 3-6", "7-6(5)", "6-4", "6-4 3-6 10-8").
     *
     * @param string $str Trimmed score string.
     * @return self|null
     */
    private static function parse_sets( string $str ): ?self {
        if ( preg_match( '/^(\d+)[-:](\d+)$/', $str, $matches ) ) {
            return self::from_sets( new Set_Score( (int) $matches[1], (int) $matches[2] ) );
        }

        $delimited = str_contains( $str, ',' ) || str_contains( $str, ';' );

        $tokens = match ( true ) {
            $delimited => self::tokenize_sets( $str ),
            str_contains( $str, '(' ) || str_contains( $str, '[' ) => [ $str ],
            default => (array) preg_split( '/\s+/', $str ),
        };

        return ( $delimited || count( $tokens ) > 1 || str_contains( $str, '(' ) || str_contains( $str, '[' ) )
            ? self::from_sets( ...self::parse_set_tokens( $tokens ) )
            : null;
    }

    /**
     * Parse multiple set string tokens into Set_Score instances.
     *
     * @param string[] $tokens String tokens representing set scores.
     * @return Set_Score[]
     */
    private static function parse_set_tokens( array $tokens ): array {
        return array_map( static fn( string $tok ): Set_Score => Set_Score::from_string( $tok ), $tokens );
    }

    /**
     * Tokenise set score string by commas or semicolons.
     *
     * @param string $raw_sets Raw set scores string.
     * @return string[]
     */
    private static function tokenize_sets( string $raw_sets ): array {
        $delimiter = str_contains( $raw_sets, ';' ) ? ';' : ',';
        return array_values( array_filter( array_map( 'trim', explode( $delimiter, $raw_sets ) ) ) );
    }

    /**
     * Get collection of Set_Score objects.
     *
     * @return Set_Score[]
     */
    public function get_sets(): array {
        return $this->sets;
    }

    /**
     * Get home points.
     *
     * @return float|null
     */
    public function get_home_points(): ?float {
        return $this->home_points;
    }

    /**
     * Get away points.
     *
     * @return float|null
     */
    public function get_away_points(): ?float {
        return $this->away_points;
    }

    /**
     * Check if score represents a walkover.
     *
     * @return bool
     */
    public function is_walkover(): bool {
        return $this->is_walkover;
    }

    /**
     * Check if score represents a retirement.
     *
     * @return bool
     */
    public function is_retired(): bool {
        return $this->is_retired;
    }

    /**
     * Resolve outcome from a home/away numeric comparison.
     *
     * @param float|null $home Home points.
     * @param float|null $away Away points.
     * @return Match_Outcome|null
     */
    private static function outcome_from_points( ?float $home, ?float $away ): ?Match_Outcome {
        if ( null === $home || null === $away ) {
            return null;
        }

        return match ( $home <=> $away ) {
            1       => Match_Outcome::HOME,
            -1      => Match_Outcome::AWAY,
            default => null,
        };
    }

    /**
     * Determine winner outcome (HOME, AWAY, or null for draw/unresolved).
     *
     * @return Match_Outcome|null
     */
    public function winner_outcome(): ?Match_Outcome {
        if ( null !== $this->winner ) {
            return $this->winner;
        }

        $outcome = self::outcome_from_points( $this->home_points, $this->away_points );
        if ( null !== $outcome ) {
            return $outcome;
        }

        $tally = ( ! $this->is_walkover && ! $this->is_retired && ! empty( $this->sets ) )
            ? self::tally_set_points( $this->sets )
            : null;

        return null !== $tally
            ? self::outcome_from_points( $tally['home_points'], $tally['away_points'] )
            : null;
    }

    /**
     * Format score as canonical string representation.
     *
     * @return string
     */
    public function formatted(): string {
        $suffix = match ( $this->winner ) {
            Match_Outcome::HOME => ' (home)',
            Match_Outcome::AWAY => ' (away)',
            default             => '',
        };
        $sets_str = ! empty( $this->sets )
            ? implode( ', ', array_map( static fn( Set_Score $s ): string => $s->format(), $this->sets ) )
            : '';

        return match ( true ) {
            $this->is_walkover => 'W/O' . $suffix,
            $this->is_retired  => ( '' === $sets_str ? 'ret' : $sets_str . ' ret' ) . $suffix,
            '' !== $sets_str   => $sets_str,
            null !== $this->home_points && null !== $this->away_points => sprintf( '%s - %s', self::format_point( $this->home_points ), self::format_point( $this->away_points ) ),
            default            => '',
        };
    }

    /**
     * Format a point value safely avoiding exponential notation.
     *
     * @param float $point Point value.
     * @return string
     */
    public static function format_point( float $point ): string {
        if ( (float) (int) $point === $point ) {
            return sprintf( '%d', (int) $point );
        }

        $str = sprintf( '%.10f', $point );
        $str = rtrim( rtrim( $str, '0' ), '.' );

        return '' === $str ? '0' : $str;
    }

    /**
     * Get string representation.
     *
     * @return string
     */
    public function to_string(): string {
        return $this->formatted();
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
     * Check equality with another Score value object.
     *
     * @param self $other Other score.
     * @return bool
     */
    public function equals( self $other ): bool {
        if (
            $this->is_walkover !== $other->is_walkover
            || $this->is_retired !== $other->is_retired
            || $this->winner !== $other->winner
            || $this->home_points !== $other->home_points
            || $this->away_points !== $other->away_points
            || count( $this->sets ) !== count( $other->sets )
        ) {
            return false;
        }

        return array_all( $this->sets, fn( $set, $i ) => $set->equals( $other->sets[ $i ] ) );
    }

    /**
     * JSON serialization.
     *
     * @return array{
     *     formatted: string,
     *     home_points: float|null,
     *     away_points: float|null,
     *     is_walkover: bool,
     *     is_retired: bool,
     *     winner: string|null,
     *     sets: array<int, array{home: int|null, away: int|null, home_tb: int|null, away_tb: int|null}>
     * }
     */
    public function jsonSerialize(): array {
        return [
            'formatted'   => $this->formatted(),
            'home_points' => $this->home_points,
            'away_points' => $this->away_points,
            'is_walkover' => $this->is_walkover,
            'is_retired'  => $this->is_retired,
            'winner'      => $this->winner?->value,
            'sets'        => array_map( static fn( Set_Score $s ): array => $s->jsonSerialize(), $this->sets ),
        ];
    }
}
