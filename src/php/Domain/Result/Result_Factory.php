<?php
declare( strict_types=1 );
/**
 * Result Factory: Result_Factory class
 *
 * @package RacketManager
 * @subpackage Domain\Result
 */

namespace Racketmanager\Domain\Result;

use Racketmanager\Domain\Fixture\Fixture_Status_Policy;
use Racketmanager\Domain\Scoring\Services\Result_Calculator;
use Racketmanager\Domain\Scoring\Set_Score;

/**
 * Creates Result domain objects from array-based match result input.
 *
 * Normalises submitted point values, set scores, tiebreak data, status values, custom metadata,
 * bye-related scoring, and winner or loser information before constructing the result.
 *
 * Delegates derived score and winner calculations to the result calculation services when the
 * supplied input does not explicitly provide those values.
 */
class Result_Factory {
    /**
     * Creates a result instance from an array of result data.
     *
     * Converts point values, set scores, tie-break values, status, custom data,
     * walkover state, and optional winner/loser identifiers into a Result object.
     * If team identifiers are provided and winner or loser data is missing, the
     * winner and loser are determined from the points, status, and custom data.
     * If points are not provided but set scores are available, points are calculated
     * from the parsed set scores.
     *
     * @param array           $data Result data containing points, sets, status, custom values, winner/loser identifiers, walkover state, and optional winning points.
     * @param int|string|null $home_team_id Optional home team identifier used for bye handling and winner/loser determination.
     * @param int|string|null $away_team_id Optional away team identifier used for bye handling and winner/loser determination.
     *
     * @return Result Result instance created from the provided data.
     */
    public static function from_array( array $data, int|string|null $home_team_id = null, int|string|null $away_team_id = null ): Result {
        $status = isset( $data['status'] ) ? (int) $data['status'] : null;
        $custom = $data['custom'] ?? [];
        $sets   = self::parse_sets( $data['sets'] ?? [] );

        [ $home_points, $away_points ] = self::resolve_points( $data, $sets, $home_team_id, $away_team_id );
        [ $winner_id, $loser_id ]      = self::determine_outcome( $data, $home_points, $away_points, $home_team_id, $away_team_id, $status, $custom );

        return new Result(
            home_points: $home_points,
            away_points: $away_points,
            winner_id: $winner_id,
            loser_id: $loser_id,
            status: $status,
            is_walkover: (bool) ( $data['is_walkover'] ?? Fixture_Status_Policy::is_walkover( $status ) ),
            sets: $sets,
            custom: $custom
        );
    }

    /**
     * Parses raw set data into set score objects.
     *
     * Converts each raw set entry into a set score and returns the collection indexed
     * sequentially starting from 1.
     *
     * @param array $raw_sets Raw set data to parse.
     *
     * @return array Parsed set scores indexed by set number.
     */
    private static function parse_sets( array $raw_sets ): array {
        $sets = [];
        $i    = 1;

        foreach ( $raw_sets as $set_data ) {
            $sets[ $i ] = self::build_set_score( $set_data );
            ++$i;
        }

        return $sets;
    }

    /**
     * Builds a set score from normalised or legacy set data.
     *
     * @param array $set_data Set data containing home and away game counts, optional player-based legacy game counts, and optional tiebreak values.
     *
     * @return Set_Score Set score populated with game and tiebreak values.
     */
    private static function build_set_score( array $set_data ): Set_Score {
        $home_games = self::resolve_game_score( $set_data, 'home', 'player1' );
        $away_games = self::resolve_game_score( $set_data, 'away', 'player2' );

        $home_tiebreak = isset( $set_data['home_tb'] ) ? (int) $set_data['home_tb'] : null;
        $away_tiebreak = isset( $set_data['away_tb'] ) ? (int) $set_data['away_tb'] : null;

        if ( isset( $set_data['tiebreak'] ) && '' !== $set_data['tiebreak'] ) {
            $legacy_tb = (int) $set_data['tiebreak'];

            if ( null === $home_tiebreak && $home_games > $away_games ) {
                $home_tiebreak = $legacy_tb;
            } elseif ( null === $away_tiebreak && $away_games > $home_games ) {
                $away_tiebreak = $legacy_tb;
            }
        }

        return new Set_Score(
            home_games: $home_games,
            away_games: $away_games,
            home_tiebreak: $home_tiebreak,
            away_tiebreak: $away_tiebreak
        );
    }

    /**
     * Resolves an integer game score from primary or legacy set data keys.
     *
     * @param array  $set_data Set data array.
     * @param string $primary  Primary key name (e.g. 'home' or 'away').
     * @param string $legacy   Legacy fallback key name (e.g. 'player1' or 'player2').
     *
     * @return int|null Resolved game count, or null if neither key is set.
     */
    private static function resolve_game_score( array $set_data, string $primary, string $legacy ): ?int {
        if ( isset( $set_data[ $primary ] ) ) {
            return (int) $set_data[ $primary ];
        }

        if ( isset( $set_data[ $legacy ] ) && '' !== $set_data[ $legacy ] ) {
            return (int) $set_data[ $legacy ];
        }

        return null;
    }

    /**
     * Resolves home and away points from provided match data, fallback winning points, or calculated set results.
     *
     * @param array           $data Match data containing point values and optional winning points.
     * @param array           $sets Set results used to calculate points when explicit point values are unavailable.
     * @param int|string|null $home_team_id Home team identifier used to determine fallback winning points.
     * @param int|string|null $away_team_id Away team identifier used to determine fallback winning points.
     *
     * @return array Resolved home and away point values.
     */
    private static function resolve_points( array $data, array $sets, int|string|null $home_team_id, int|string|null $away_team_id ): array {
        $home_points = (float) ( $data['home_points'] ?? 0 );
        $away_points = (float) ( $data['away_points'] ?? 0 );

        if ( empty( $home_points ) && '-1' === (string) $home_team_id ) {
            $home_points = (float) ( $data['winning_points'] ?? 0 );
        }

        if ( empty( $away_points ) && '-1' === (string) $away_team_id ) {
            $away_points = (float) ( $data['winning_points'] ?? 0 );
        }

        if ( 0.0 === $home_points && 0.0 === $away_points && ! empty( $sets ) ) {
            $calculated  = Result_Calculator::calculate_points_from_sets( $sets );
            $home_points = $calculated['home_points'];
            $away_points = $calculated['away_points'];
        }

        return [ $home_points, $away_points ];
    }

    /**
     * Determines winner and loser identifiers from provided data or calculated match outcome.
     *
     * @param array           $data Match data that may contain winner_id and loser_id values.
     * @param float           $home_points Points scored by the home team.
     * @param float           $away_points Points scored by the away team.
     * @param int|string|null $home_team_id Home team identifier, or null when unavailable.
     * @param int|string|null $away_team_id Away team identifier, or null when unavailable.
     * @param int|null        $status Match status used when calculating the outcome.
     * @param array           $custom Custom outcome data passed to the result calculator.
     *
     * @return array Array containing the winner identifier and loser identifier.
     */
    private static function determine_outcome(
        array $data,
        float $home_points,
        float $away_points,
        int|string|null $home_team_id,
        int|string|null $away_team_id,
        ?int $status,
        array $custom
    ): array {
        $winner_id = isset( $data['winner_id'] ) ? (int) $data['winner_id'] : null;
        $loser_id  = isset( $data['loser_id'] ) ? (int) $data['loser_id'] : null;

        if ( ( null === $winner_id || null === $loser_id ) && null !== $home_team_id && null !== $away_team_id ) {
            $determined = Result_Calculator::determine_winner_and_loser(
                $home_points,
                $away_points,
                $home_team_id,
                $away_team_id,
                $status,
                $custom
            );
            $winner_id  = (int) $determined['winner_id'];
            $loser_id   = (int) $determined['loser_id'];
        }

        return [ $winner_id, $loser_id ];
    }
}
