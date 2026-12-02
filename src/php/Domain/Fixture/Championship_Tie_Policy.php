<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Fixture;

/**
 * Pure domain policy for championship two-leg ties, leg creation rules, and knockout progression.
 *
 * @package RacketManager
 * @subpackage Domain\Fixture
 */
final class Championship_Tie_Policy {

    /**
     * Calculates aggregate points across two legs of a tie.
     *
     * In a two-legged tie:
     * - Leg 2 Home aggregate = Leg 2 Home points + Leg 1 Away points
     * - Leg 2 Away aggregate = Leg 2 Away points + Leg 1 Home points
     *
     * @param float $current_home_points Points scored by home team in current leg (Leg 2).
     * @param float $current_away_points Points scored by away team in current leg (Leg 2).
     * @param float $linked_home_points  Points scored by home team in linked leg (Leg 1).
     * @param float $linked_away_points  Points scored by away team in linked leg (Leg 1).
     *
     * @return array{home_points_tie: float, away_points_tie: float}
     */
    public static function calculate_aggregate_points(
        float $current_home_points,
        float $current_away_points,
        float $linked_home_points,
        float $linked_away_points
    ): array {
        return [
            'home_points_tie' => $current_home_points + $linked_away_points,
            'away_points_tie' => $current_away_points + $linked_home_points,
        ];
    }

    /**
     * Determines winning and losing team identifiers for a tie based on aggregate points
     * and team identifiers.
     *
     * In a two-legged tie, the aggregate outcome is determined strictly by the aggregate
     * points (and byes/placeholders). Leg-specific match statuses (e.g. walkover, retirement,
     * shared) affect leg points and individual match winners, but do not override the aggregate.
     *
     * @param float      $home_points_tie Aggregate points for home team.
     * @param float      $away_points_tie Aggregate points for away team.
     * @param int|string $home_team_id    Home team identifier (can be int, numeric string, bye '-1', or placeholder).
     * @param int|string $away_team_id    Away team identifier (can be int, numeric string, bye '-1', or placeholder).
     *
     * @return array{winner_id_tie: int|string, loser_id_tie: int|string}
     */
    public static function determine_tie_winner_and_loser(
        float $home_points_tie,
        float $away_points_tie,
        int|string $home_team_id,
        int|string $away_team_id
    ): array {
        $outcome = Match_Outcome_Policy::determine_winner_and_loser(
            $home_points_tie,
            $away_points_tie,
            $home_team_id,
            $away_team_id
        );

        return [
            'winner_id_tie' => $outcome['winner_id'],
            'loser_id_tie'  => $outcome['loser_id'],
        ];
    }

    /**
     * Calculates the complete aggregate result for a two-legged tie.
     *
     * @param float      $current_home_points Current leg home points.
     * @param float      $current_away_points Current leg away points.
     * @param float      $linked_home_points  Linked leg home points.
     * @param float      $linked_away_points  Linked leg away points.
     * @param int|string $home_team_id        ID of home team in CURRENT leg.
     * @param int|string $away_team_id        ID of away team in CURRENT leg.
     *
     * @return array{
     *     home_points_tie: float,
     *     away_points_tie: float,
     *     winner_id_tie: int|string,
     *     loser_id_tie: int|string
     * }
     */
    public static function calculate_aggregate_result(
        float $current_home_points,
        float $current_away_points,
        float $linked_home_points,
        float $linked_away_points,
        int|string $home_team_id,
        int|string $away_team_id
    ): array {
        $points = self::calculate_aggregate_points(
            $current_home_points,
            $current_away_points,
            $linked_home_points,
            $linked_away_points
        );

        $outcome = self::determine_tie_winner_and_loser(
            $points['home_points_tie'],
            $points['away_points_tie'],
            $home_team_id,
            $away_team_id
        );

        return [
            'home_points_tie' => $points['home_points_tie'],
            'away_points_tie' => $points['away_points_tie'],
            'winner_id_tie'   => $outcome['winner_id_tie'],
            'loser_id_tie'    => $outcome['loser_id_tie'],
        ];
    }

    /**
     * Calculates aggregate tie result between two championship fixture legs and applies them to the fixture.
     *
     * @param Fixture $fixture Current leg fixture (Leg 2).
     * @param Fixture $linked  Linked leg fixture (Leg 1).
     *
     * @return array{
     *     home_points_tie: float,
     *     away_points_tie: float,
     *     winner_id_tie: int|string,
     *     loser_id_tie: int|string
     * }
     */
    public static function calculate_and_apply_aggregate_result( Fixture $fixture, Fixture $linked ): array {
        $home_team = $fixture->get_home_team();
        $away_team = $fixture->get_away_team();

        $home_team_id = is_numeric( $home_team )
            ? (int) $home_team
            : ( $home_team ?? 0 );

        $away_team_id = is_numeric( $away_team )
            ? (int) $away_team
            : ( $away_team ?? 0 );

        $aggregate = self::calculate_aggregate_result(
            (float) $fixture->get_home_points(),
            (float) $fixture->get_away_points(),
            (float) $linked->get_home_points(),
            (float) $linked->get_away_points(),
            $home_team_id,
            $away_team_id
        );

        $fixture->set_home_points_tie( $aggregate['home_points_tie'] );
        $fixture->set_away_points_tie( $aggregate['away_points_tie'] );

        $winner_id_tie = is_numeric( $aggregate['winner_id_tie'] ) ? (int) $aggregate['winner_id_tie'] : null;
        $loser_id_tie  = is_numeric( $aggregate['loser_id_tie'] ) ? (int) $aggregate['loser_id_tie'] : null;

        $fixture->set_winner_id_tie( $winner_id_tie );
        $fixture->set_loser_id_tie( $loser_id_tie );

        return $aggregate;
    }

    /**
     * Validates whether a tie update can be performed between current fixture and linked fixture.
     *
     * @param Fixture      $fixture Current fixture.
     * @param Fixture|null $linked  Linked fixture.
     *
     * @return bool True if valid for tie calculation.
     */
    public static function can_calculate_tie( Fixture $fixture, ?Fixture $linked ): bool {
        if ( 2 !== $fixture->get_leg() || ! $fixture->get_linked_fixture() ) {
            return false;
        }

        if ( null === $linked || empty( $linked->get_winner_id() ) ) {
            return false;
        }

        return true;
    }

    /**
     * Resets the aggregate tie result fields for a second-leg fixture.
     *
     * @param Fixture $fixture Fixture instance to update.
     *
     * @return void
     */
    public static function reset_tie_result( Fixture $fixture ): void {
        if ( 2 === $fixture->get_leg() ) {
            $fixture->set_home_points_tie( null );
            $fixture->set_away_points_tie( null );
            $fixture->set_winner_id_tie( null );
            $fixture->set_loser_id_tie( null );
        }
    }

    /**
     * Checks if a fixture requires a second leg to be created.
     *
     * @param bool        $is_championship Whether the league/competition is a championship knockout.
     * @param bool        $has_home_away   Whether home-and-away legs are enabled for the season.
     * @param string|null $final_round     The round key (e.g. 'final', 'semi', 'quarter').
     * @param int|null    $current_leg     Current leg number if already assigned.
     *
     * @return bool True if a second leg is required.
     */
    public static function requires_second_leg(
        bool $is_championship,
        bool $has_home_away,
        ?string $final_round,
        ?int $current_leg = null
    ): bool {
        if ( ! empty( $current_leg ) ) {
            return false;
        }

        return $is_championship && $has_home_away && 'final' !== strtolower( (string) $final_round );
    }

    /**
     * Inverts the host value between 'home' and 'away'.
     *
     * Preserves HEAD behaviour: 'home' becomes 'away', and any other non-empty string becomes 'home'.
     *
     * @param string|null $host Current host string.
     *
     * @return string|null Inverted host, or original null/empty value if empty.
     */
    public static function invert_host( ?string $host ): ?string {
        if ( null === $host || '' === $host ) {
            return $host;
        }

        return 'home' === $host ? 'away' : 'home';
    }

    /**
     * Checks whether an extra tiebreaker rubber is required for a two-legged championship match.
     *
     * @param bool        $is_championship Whether it's a championship league.
     * @param bool        $has_home_away   Whether home and away matches are enabled.
     * @param int|null    $leg             The fixture leg number.
     * @param string|null $scoring         The league scoring method (e.g. 'MPL').
     *
     * @return bool True if an extra rubber should be added.
     */
    public static function requires_tiebreaker_rubber(
        bool $is_championship,
        bool $has_home_away,
        ?int $leg,
        ?string $scoring
    ): bool {
        return $is_championship && $has_home_away && 2 === $leg && 'MPL' === $scoring;
    }

    /**
     * Checks whether an extra decider rubber is required for a championship final with an even number of rubbers.
     *
     * @param bool        $is_championship Whether it's a championship league.
     * @param string|null $final_round     The final round key.
     * @param int         $num_rubbers     Base number of rubbers.
     *
     * @return bool True if an extra rubber is needed to prevent draws.
     */
    public static function requires_final_decider_rubber(
        bool $is_championship,
        ?string $final_round,
        int $num_rubbers
    ): bool {
        return $is_championship && 'final' === strtolower( (string) $final_round ) && 0 === ( $num_rubbers % 2 );
    }

    /**
     * Gets the property/column name representing the progressing winner or loser.
     *
     * @param bool $is_two_legged Whether the fixture has two legs.
     * @param bool $is_winner     Whether resolving for the winner (true) or loser (false).
     *
     * @return string 'winner_id_tie', 'loser_id_tie', 'winner_id', or 'loser_id'.
     */
    public static function get_progression_column( bool $is_two_legged, bool $is_winner = true ): string {
        if ( $is_two_legged ) {
            return $is_winner ? 'winner_id_tie' : 'loser_id_tie';
        }

        return $is_winner ? 'winner_id' : 'loser_id';
    }

    /**
     * Gets the advancing winner ID from a fixture based on single or two-leg format.
     *
     * @param Fixture $fixture       Fixture instance.
     * @param bool    $is_two_legged Whether the round is two-legged.
     *
     * @return int|null Winning team ID, or null if unresolved.
     */
    public static function get_progression_winner_id( Fixture $fixture, bool $is_two_legged ): ?int {
        return $is_two_legged ? $fixture->get_winner_id_tie() : $fixture->get_winner_id();
    }

    /**
     * Gets the advancing loser ID from a fixture based on single or two-leg format.
     *
     * @param Fixture $fixture       Fixture instance.
     * @param bool    $is_two_legged Whether the round is two-legged.
     *
     * @return int|null Losing team ID, or null if unresolved.
     */
    public static function get_progression_loser_id( Fixture $fixture, bool $is_two_legged ): ?int {
        return $is_two_legged ? $fixture->get_loser_id_tie() : $fixture->get_loser_id();
    }

    /**
     * Gets the advancing team ID (winner or loser) from a fixture.
     *
     * @param Fixture $fixture       Fixture instance.
     * @param bool    $is_two_legged Whether the round is two-legged.
     * @param bool    $is_winner     Whether advancing the winner (true) or loser (false).
     *
     * @return int|null Advancing team ID.
     */
    public static function get_progression_team_id( Fixture $fixture, bool $is_two_legged, bool $is_winner = true ): ?int {
        return $is_winner
            ? self::get_progression_winner_id( $fixture, $is_two_legged )
            : self::get_progression_loser_id( $fixture, $is_two_legged );
    }

    /**
     * Checks if a fixture has resolved a team ready to progress into the next round.
     *
     * @param Fixture $fixture       Fixture instance.
     * @param bool    $is_two_legged Whether the round is two-legged.
     * @param bool    $is_winner     Whether advancing the winner (true) or loser (false).
     *
     * @return bool
     */
    public static function is_progression_ready( Fixture $fixture, bool $is_two_legged, bool $is_winner = true ): bool {
        $team_id = self::get_progression_team_id( $fixture, $is_two_legged, $is_winner );
        return ! empty( $team_id );
    }
}
