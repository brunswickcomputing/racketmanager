<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Scoring;

use ArrayAccess;
use BadMethodCallException;
use InvalidArgumentException;
use JsonSerializable;
use Racketmanager\Domain\Enums\Match_Outcome;
use Stringable;

/**
 * Value object representing a single set score.
 *
 * @implements ArrayAccess<string, int|null>
 */
final readonly class Set_Score implements ArrayAccess, Stringable, JsonSerializable {

    /**
     * Set_Score constructor.
     *
     * @param int|null $home_games     Games won by home player/team.
     * @param int|null $away_games     Games won by away player/team.
     * @param int|null $home_tiebreak  Home tiebreak points.
     * @param int|null $away_tiebreak  Away tiebreak points.
     */
    public function __construct(
        private ?int $home_games,
        private ?int $away_games,
        private ?int $home_tiebreak = null,
        private ?int $away_tiebreak = null
    ) {}

    /**
     * Parse a set score from string representation (e.g. '6-4', '7-6(5)', '6-7(4)', '10-8').
     *
     * @param string $set_string Set score string.
     * @return self
     * @throws InvalidArgumentException If string cannot be parsed as a valid set score.
     */
    public static function from_string( string $set_string ): self {
        $trimmed = trim( $set_string );
        if ( '' === $trimmed ) {
            throw new InvalidArgumentException( 'Set score string cannot be empty.' );
        }

        $home_tb = null;
        $away_tb = null;

        // Format with brackets: e.g. 7-6[10-8] or [10-8].
        if ( preg_match( '/^(?:(\d+)\s*[-:\/]\s*(\d+)\s*)?\[(\d+)\s*[-:]\s*(\d+)]$/', $trimmed, $matches ) ) {
            $home    = '' !== $matches[1] ? (int) $matches[1] : null;
            $away    = '' !== $matches[2] ? (int) $matches[2] : null;
            $home_tb = (int) $matches[3];
            $away_tb = (int) $matches[4];
        } elseif ( preg_match( '/^(\d+)\s*[-:\/]\s*(\d+)(?:\s*\((\d+)\))?$/', $trimmed, $matches ) ) {
            // Format with optional tiebreak in parens: e.g. 7-6(5) or 6-4.
            $home = (int) $matches[1];
            $away = (int) $matches[2];

            if ( isset( $matches[3] ) && '' !== $matches[3] ) {
                $tb = (int) $matches[3];
                // Align with Result_Factory / presenter: store single tiebreak on the set winner's side.
                if ( $home >= $away ) {
                    $home_tb = $tb;
                } else {
                    $away_tb = $tb;
                }
            }
        } else {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            throw new InvalidArgumentException( sprintf( 'Invalid set score string: "%s".', $set_string ) );
        }

        return new self( $home, $away, $home_tb, $away_tb );
    }

    /**
     * Create a Set_Score instance from diverse representations (Set_Score, string, array, or object).
     *
     * Safely handles objects including stdClass and __PHP_Incomplete_Class (mangled private property names).
     *
     * @param mixed $set Set score representation.
     * @return self|null Set_Score instance or null if data is missing/invalid.
     */
    public static function from( mixed $set ): ?self {
        if ( $set instanceof self ) {
            return $set;
        }

        if ( is_string( $set ) ) {
            try {
                return self::from_string( $set );
            } catch ( InvalidArgumentException ) {
                return null;
            }
        }

        if ( is_object( $set ) ) {
            $data = Set_Normalizer::clean_object_to_array( $set );
        } elseif ( is_array( $set ) ) {
            $data = $set;
        } else {
            return null;
        }

        $raw_home = $data['home_games'] ?? $data['home'] ?? $data['player1'] ?? null;
        $raw_away = $data['away_games'] ?? $data['away'] ?? $data['player2'] ?? null;

        $home_games = ( null !== $raw_home && '' !== $raw_home && is_numeric( $raw_home ) ) ? (int) $raw_home : null;
        $away_games = ( null !== $raw_away && '' !== $raw_away && is_numeric( $raw_away ) ) ? (int) $raw_away : null;

        $raw_home_tb = $data['home_tiebreak'] ?? $data['home_tb'] ?? null;
        $raw_away_tb = $data['away_tiebreak'] ?? $data['away_tb'] ?? null;

        $home_tb = ( null !== $raw_home_tb && '' !== $raw_home_tb && is_numeric( $raw_home_tb ) ) ? (int) $raw_home_tb : null;
        $away_tb = ( null !== $raw_away_tb && '' !== $raw_away_tb && is_numeric( $raw_away_tb ) ) ? (int) $raw_away_tb : null;

        if ( ( null === $home_tb && null === $away_tb ) && isset( $data['tiebreak'] ) && '' !== $data['tiebreak'] && is_numeric( $data['tiebreak'] ) ) {
            $legacy_tb = (int) $data['tiebreak'];
            if ( null !== $home_games && null !== $away_games ) {
                if ( $home_games >= $away_games ) {
                    $home_tb = $legacy_tb;
                } else {
                    $away_tb = $legacy_tb;
                }
            } else {
                $winner = $data['winner'] ?? null;
                if ( 'player2' === $winner || 'away' === $winner ) {
                    $away_tb = $legacy_tb;
                } else {
                    $home_tb = $legacy_tb;
                }
            }
        }

        if ( null === $home_games && null === $away_games && null === $home_tb && null === $away_tb ) {
            return null;
        }

        return new self( $home_games, $away_games, $home_tb, $away_tb );
    }

    /**
     * Check if offset exists in ArrayAccess.
     *
     * @param mixed $offset Offset key.
     * @return bool
     */
    public function offsetExists( mixed $offset ): bool {
        return null !== $this->offsetGet( $offset );
    }

    /**
     * Get value by ArrayAccess offset.
     *
     * @param mixed $offset Offset key.
     * @return int|null
     */
    public function offsetGet( mixed $offset ): ?int {
        return match ( $offset ) {
            'home', 'player1' => $this->home_games,
            'away', 'player2' => $this->away_games,
            'home_tb' => $this->home_tiebreak,
            'away_tb' => $this->away_tiebreak,
            'tiebreak' => $this->home_tiebreak ?? $this->away_tiebreak,
            default => null,
        };
    }

    /**
     * ArrayAccess offsetSet is disabled because Set_Score is immutable.
     *
     * @param mixed $offset Offset key.
     * @param mixed $value  Value to set.
     * @return void
     * @throws BadMethodCallException Always thrown.
     */
    public function offsetSet( mixed $offset, mixed $value ): void {
        throw new BadMethodCallException( 'Set_Score is immutable' );
    }

    /**
     * ArrayAccess offsetUnset is disabled because Set_Score is immutable.
     *
     * @param mixed $offset Offset key.
     * @return void
     * @throws BadMethodCallException Always thrown.
     */
    public function offsetUnset( mixed $offset ): void {
        throw new BadMethodCallException( 'Set_Score is immutable' );
    }

    /**
     * Get home games.
     *
     * @return int|null
     */
    public function get_home_games(): ?int {
        return $this->home_games;
    }

    /**
     * Get away games.
     *
     * @return int|null
     */
    public function get_away_games(): ?int {
        return $this->away_games;
    }

    /**
     * Get home tiebreak points.
     *
     * @return int|null
     */
    public function get_home_tiebreak(): ?int {
        return $this->home_tiebreak;
    }

    /**
     * Get away tiebreak points.
     *
     * @return int|null
     */
    public function get_away_tiebreak(): ?int {
        return $this->away_tiebreak;
    }

    /**
     * Determine winner outcome of this set.
     *
     * @return Match_Outcome|null
     */
    public function winner_outcome(): ?Match_Outcome {
        return $this->compare_scores( $this->home_tiebreak, $this->away_tiebreak )
               ?? $this->compare_scores( $this->home_games, $this->away_games )
                  ?? match ( true ) {
                      null !== $this->home_tiebreak && null === $this->away_tiebreak => Match_Outcome::HOME,
                      null !== $this->away_tiebreak && null === $this->home_tiebreak => Match_Outcome::AWAY,
                      default                                                        => null,
                  };
    }

    /**
     * Compare two scores and return the winning side when both scores differ.
     *
     * @param int|null $home_score Home score.
     * @param int|null $away_score Away score.
     * @return Match_Outcome|null
     */
    private function compare_scores( ?int $home_score, ?int $away_score ): ?Match_Outcome {
        if ( null === $home_score || null === $away_score || $home_score === $away_score ) {
            return null;
        }

        return $home_score > $away_score ? Match_Outcome::HOME : Match_Outcome::AWAY;
    }

    /**
     * Winner as string ('home', 'away', or null).
     *
     * @return string|null
     */
    public function winner(): ?string {
        return $this->winner_outcome()?->value;
    }

    /**
     * Check equality with another Set_Score value object.
     *
     * @param self $other Other set score.
     * @return bool
     */
    public function equals( self $other ): bool {
        return $this->home_games === $other->home_games
            && $this->away_games === $other->away_games
            && $this->home_tiebreak === $other->home_tiebreak
            && $this->away_tiebreak === $other->away_tiebreak;
    }

    /**
     * Format set score as canonical string (e.g. '6-4', '7-6(5)', '7-6[10-8]', '[10-8]').
     *
     * @return string
     */
    public function format(): string {
        $match_tb = ( null !== $this->home_tiebreak && null !== $this->away_tiebreak )
            ? sprintf( '[%d-%d]', $this->home_tiebreak, $this->away_tiebreak )
            : null;

        if ( null !== $this->home_games && null !== $this->away_games ) {
            $single_tb = $this->home_tiebreak ?? $this->away_tiebreak;
            $suffix    = $match_tb ?? ( null !== $single_tb ? sprintf( '(%d)', $single_tb ) : '' );

            return sprintf( '%d-%d%s', $this->home_games, $this->away_games, $suffix );
        }

        return $match_tb ?? '';
    }

    /**
     * Get string representation.
     *
     * @return string
     */
    public function to_string(): string {
        return $this->format();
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
     * @return array{home: int|null, away: int|null, home_tiebreak: int|null, away_tiebreak: int|null}
     */
    public function jsonSerialize(): array {
        return [
            'home'          => $this->home_games,
            'away'          => $this->away_games,
            'home_tiebreak' => $this->home_tiebreak,
            'away_tiebreak' => $this->away_tiebreak,
        ];
    }
}
