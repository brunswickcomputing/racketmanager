<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Scoring\Services;

use Racketmanager\Domain\Enums\Fixture_Status;
use Racketmanager\Domain\Fixture\Championship_Tie_Policy;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Fixture\Fixture_Status_Policy;
use Racketmanager\Domain\Fixture\Match_Outcome_Policy;
use Racketmanager\Domain\Scoring\Score;
use Racketmanager\Domain\Scoring\Set_Score;

/**
 * Result Calculator: Handles logic for calculating scores and stats from raw match data.
 */
class Result_Calculator {
    /**
     * Calculate home and away points from a list of set scores.
     *
     * @param Set_Score[] $sets Array of Set_Score objects.
     * @return array{home_points: float, away_points: float}
     */
    public static function calculate_points_from_sets( array $sets ): array {
        return Score::tally_set_points( $sets );
    }

    /**
     * Calculate aggregate statistics (rubbers, sets, games) from a list of rubber objects.
     *
     * @param array      $rubbers List of rubber objects.
     * @param int|string $home_id Home team/player ID.
     * @param int|string $away_id Away team/player ID.
     * @return array{
     *     stats: array{
     *         rubbers: array{home: float, away: float},
     *         sets: array{home: int, away: int},
     *         games: array{home: int, away: int}
     *     },
     *     home_win: int,
     *     away_win: int,
     *     draw: int,
     *     shared: int,
     *     home_walkover: int,
     *     away_walkover: int,
     *     home_points: float,
     *     away_points: float
     * }
     */
    public static function calculate_stats_from_rubbers( array $rubbers, int|string $home_id, int|string $away_id ): array {
        $result = self::initialize_stats_result();

        $home_id_str = (string) $home_id;
        $away_id_str = (string) $away_id;

        foreach ( $rubbers as $rubber ) {
            self::record_rubber_outcome( $result, $rubber, $home_id_str, $away_id_str );
            self::accumulate_rubber_points( $result, $rubber );
            self::accumulate_rubber_custom_stats( $result, $rubber );
        }

        return $result;
    }

    /**
     * Initialise empty statistics result structure.
     *
     * @return array
     */
    private static function initialize_stats_result(): array {
        return [
            'stats'         => [
                'rubbers' => [
                    'home' => 0.0,
                    'away' => 0.0,
                ],
                'sets'    => [
                    'home' => 0,
                    'away' => 0,
                ],
                'games'   => [
                    'home' => 0,
                    'away' => 0,
                ],
            ],
            'home_win'      => 0,
            'away_win'      => 0,
            'draw'          => 0,
            'shared'        => 0,
            'home_walkover' => 0,
            'away_walkover' => 0,
            'home_points'   => 0.0,
            'away_points'   => 0.0,
        ];
    }

    /**
     * Record outcome, rubber scores, and walkovers for an individual rubber.
     *
     * @param array  $result      Aggregate result accumulator.
     * @param object $rubber      Rubber data object.
     * @param string $home_id_str Home team identifier string.
     * @param string $away_id_str Away team identifier string.
     * @return void
     */
    private static function record_rubber_outcome( array &$result, object $rubber, string $home_id_str, string $away_id_str ): void {
        $status      = (int) ( $rubber->status ?? 0 );
        $winner_id   = (string) ( $rubber->winner_id ?? '0' );
        $is_walkover = ( Fixture_Status::WALKOVER->value === $status );

        if ( Fixture_Status::SHARED->value === $status ) {
            ++$result['shared'];
        }

        if ( $home_id_str === $winner_id ) {
            ++$result['home_win'];
            ++$result['stats']['rubbers']['home'];
            if ( $is_walkover ) {
                ++$result['away_walkover'];
            }
        } elseif ( $away_id_str === $winner_id ) {
            ++$result['away_win'];
            ++$result['stats']['rubbers']['away'];
            if ( $is_walkover ) {
                ++$result['home_walkover'];
            }
        } elseif ( '-1' === $winner_id ) {
            ++$result['draw'];
            $result['stats']['rubbers']['home'] += 0.5;
            $result['stats']['rubbers']['away'] += 0.5;
        }
    }

    /**
     * Accumulate rubber points for home and away sides.
     *
     * @param array  $result Aggregate result accumulator.
     * @param object $rubber Rubber data object.
     * @return void
     */
    private static function accumulate_rubber_points( array &$result, object $rubber ): void {
        if ( is_numeric( $rubber->home_points ?? null ) ) {
            $result['home_points'] += (float) $rubber->home_points;
        }
        if ( is_numeric( $rubber->away_points ?? null ) ) {
            $result['away_points'] += (float) $rubber->away_points;
        }
    }

    /**
     * Accumulate custom rubber statistics (sets, games) when present.
     *
     * @param array  $result Aggregate result accumulator.
     * @param object $rubber Rubber data object.
     * @return void
     */
    private static function accumulate_rubber_custom_stats( array &$result, object $rubber ): void {
        $custom_stats                      = $rubber->custom['stats'] ?? [];
        $result['stats']['sets']['home']  += (int) ( $custom_stats['sets']['home'] ?? 0 );
        $result['stats']['sets']['away']  += (int) ( $custom_stats['sets']['away'] ?? 0 );
        $result['stats']['games']['home'] += (int) ( $custom_stats['games']['home'] ?? 0 );
        $result['stats']['games']['away'] += (int) ( $custom_stats['games']['away'] ?? 0 );
    }

    /**
     * Calculate match points from statistics and scoring rules.
     *
     * @param array    $stats_result Result from calculate_stats_from_rubbers.
     * @param array    $point_rule   Scoring rules from the league.
     * @param int|null $status       Match status.
     * @param int      $num_rubbers  Total number of rubbers in the match.
     * @return array{home_points: float, away_points: float}
     */
    public static function calculate_points_from_stats( array $stats_result, array $point_rule, ?int $status, int $num_rubbers ): array {
        $points = match ( $point_rule['match_result'] ?? '' ) {
            'rubber_count' => self::calculate_rubber_count_points( $stats_result, $point_rule, $status, $num_rubbers ),
            'games'        => self::calculate_games_points( $stats_result, $point_rule, $status ),
            default        => self::calculate_standard_match_points( $stats_result, $point_rule, $status ),
        };

        return [
            'home_points' => $points['home_points'],
            'away_points' => $points['away_points'],
        ];
    }

    /**
     * Calculate points when scoring rule is based on rubber counts.
     *
     * @param array    $stats_result Result from calculate_stats_from_rubbers.
     * @param array    $point_rule   Scoring rules from the league.
     * @param int|null $status       Match status.
     * @param int      $num_rubbers  Total number of rubbers in the match.
     * @return array{home_points: float, away_points: float}
     */
    private static function calculate_rubber_count_points( array $stats_result, array $point_rule, ?int $status, int $num_rubbers ): array {
        $home_win           = (float) ( $stats_result['home_win'] ?? 0 );
        $away_win           = (float) ( $stats_result['away_win'] ?? 0 );
        $draw               = (float) ( $stats_result['draw'] ?? 0 );
        $home_walkover      = (float) ( $stats_result['home_walkover'] ?? 0 );
        $away_walkover      = (float) ( $stats_result['away_walkover'] ?? 0 );
        $rubber_win         = (float) ( $point_rule['rubber_win'] ?? 0.0 );
        $rubber_draw        = (float) ( $point_rule['rubber_draw'] ?? 0.0 );
        $shared_match_rule  = (float) ( $point_rule['shared_match'] ?? 0.0 );
        $forwalkover_rubber = (float) ( $point_rule['forwalkover_rubber'] ?? 0.0 );

        if ( Fixture_Status_Policy::is_walkover( $status ) ) {
            $home_points = $home_win * $rubber_win - $forwalkover_rubber * $home_walkover;
            $away_points = $away_win * $rubber_win - $forwalkover_rubber * $away_walkover;

            return self::apply_walkover_penalty( $home_points, $away_points, $stats_result, $point_rule, $status );
        }

        if ( Fixture_Status_Policy::is_shared( $status ) ) {
            return [
                'home_points' => $shared_match_rule * $num_rubbers,
                'away_points' => $shared_match_rule * $num_rubbers,
            ];
        }

        return [
            'home_points' => $home_win * $rubber_win + $draw * $rubber_draw - $forwalkover_rubber * $home_walkover,
            'away_points' => $away_win * $rubber_win + $draw * $rubber_draw - $forwalkover_rubber * $away_walkover,
        ];
    }

    /**
     * Calculate points when scoring rule is based on games won.
     *
     * @param array    $stats_result Result from calculate_stats_from_rubbers.
     * @param array    $point_rule   Scoring rules from the league.
     * @param int|null $status       Match status.
     * @return array{home_points: float, away_points: float}
     */
    private static function calculate_games_points( array $stats_result, array $point_rule, ?int $status ): array {
        $home_points = (float) ( $stats_result['stats']['games']['home'] ?? 0.0 );
        $away_points = (float) ( $stats_result['stats']['games']['away'] ?? 0.0 );

        return self::apply_walkover_penalty( $home_points, $away_points, $stats_result, $point_rule, $status );
    }

    /**
     * Calculate standard match points with win/draw bonus and penalties.
     *
     * @param array    $stats_result Result from calculate_stats_from_rubbers.
     * @param array    $point_rule   Scoring rules from the league.
     * @param int|null $status       Match status.
     * @return array{home_points: float, away_points: float}
     */
    private static function calculate_standard_match_points( array $stats_result, array $point_rule, ?int $status ): array {
        $home_points = (float) ( $stats_result['home_points'] ?? 0.0 );
        $away_points = (float) ( $stats_result['away_points'] ?? 0.0 );

        $home_win     = (float) ( $stats_result['home_win'] ?? 0 );
        $away_win     = (float) ( $stats_result['away_win'] ?? 0 );
        $matches_win  = (float) ( $point_rule['matches_win'] ?? 0.0 );
        $matches_draw = (float) ( $point_rule['matches_draw'] ?? 0.0 );

        if ( $home_win > $away_win ) {
            $home_points += $matches_win;
        } elseif ( $home_win < $away_win ) {
            $away_points += $matches_win;
        } else {
            $home_points += $matches_draw;
            $away_points += $matches_draw;
        }

        return self::apply_walkover_penalty( $home_points, $away_points, $stats_result, $point_rule, $status );
    }

    /**
     * Apply walkover penalty deduction to match points when fixture is a walkover.
     *
     * @param float    $home_points  Calculated home team points.
     * @param float    $away_points  Calculated away team points.
     * @param array    $stats_result Result from calculate_stats_from_rubbers.
     * @param array    $point_rule   Scoring rules from the league.
     * @param int|null $status       Match status.
     * @return array{home_points: float, away_points: float}
     */
    private static function apply_walkover_penalty(
        float $home_points,
        float $away_points,
        array $stats_result,
        array $point_rule,
        ?int $status
    ): array {
        if ( Fixture_Status_Policy::is_walkover( $status ) ) {
            $walkover_penalty = (float) ( $point_rule['forwalkover_match'] ?? 0.0 );
            $home_walkover    = (float) ( $stats_result['home_walkover'] ?? 0 );
            $away_walkover    = (float) ( $stats_result['away_walkover'] ?? 0 );

            $home_points -= $walkover_penalty * $home_walkover;
            $away_points -= $walkover_penalty * $away_walkover;
        }

        return [
            'home_points' => $home_points,
            'away_points' => $away_points,
        ];
    }

    /**
     * Determines the winning and losing team identifiers for a fixture based on scores,
     * fixture status, team identifiers, and optional custom outcome flags.
     *
     * Handles special outcomes such as withdrawn fixtures, walkovers, retirements,
     * shared results, missing placeholder teams, standard score-based wins, and draws.
     * A value of -1 indicates no winner or loser, while 0 may indicate that no losing
     * team is available.
     *
     * @param float      $home_points Points scored by the home team.
     * @param float      $away_points Points scored by the away team.
     * @param int|string $home_team_id Identifier of the home team.
     * @param int|string $away_team_id Identifier of the away team.
     * @param int|null   $status Optional fixture status used to determine special outcomes.
     * @param array      $custom Optional custom outcome flags, such as withdrawn, walkover, retired, or share.
     *
     * @return array{winner_id:int|string,loser_id:int|string} Array containing the resolved winner and loser identifiers.
     */
    public static function determine_winner_and_loser(
        float $home_points,
        float $away_points,
        int|string $home_team_id,
        int|string $away_team_id,
        ?int $status = null,
        array $custom = []
    ): array {
        return Match_Outcome_Policy::determine_winner_and_loser(
            $home_points,
            $away_points,
            $home_team_id,
            $away_team_id,
            $status,
            $custom
        );
    }

    /**
     * Determines winner and loser for a fixture based on its points and status, and applies them to the fixture.
     *
     * @param Fixture  $fixture     Fixture instance to update.
     * @param float    $home_points Points scored by the home team.
     * @param float    $away_points Points scored by the away team.
     * @param int|null $status      Optional fixture status.
     * @param array    $custom      Custom outcome flags.
     * @return array{winner_id: int|string, loser_id: int|string}
     */
    public function determine_and_apply_winner_and_loser(
        Fixture $fixture,
        float $home_points,
        float $away_points,
        ?int $status = null,
        array $custom = []
    ): array {
        $home_team = $fixture->get_home_team();
        $away_team = $fixture->get_away_team();

        $home_team_id = is_numeric( $home_team )
            ? (int) $home_team
            : ( $home_team ?? 0 );

        $away_team_id = is_numeric( $away_team )
            ? (int) $away_team
            : ( $away_team ?? 0 );

        $outcome = self::determine_winner_and_loser(
            $home_points,
            $away_points,
            $home_team_id,
            $away_team_id,
            $status,
            $custom
        );

        $winner_id = is_numeric( $outcome['winner_id'] ) ? (int) $outcome['winner_id'] : null;
        $loser_id  = is_numeric( $outcome['loser_id'] ) ? (int) $outcome['loser_id'] : null;

        $fixture->set_winner_id( $winner_id );
        $fixture->set_loser_id( $loser_id );

        return $outcome;
    }

    /**
     * Calculates aggregate tie result between two championship fixture legs and applies them to the fixture.
     *
     * @param Fixture $fixture Current leg fixture.
     * @param Fixture $linked  Linked leg fixture.
     * @return array{
     *     home_points_tie: float,
     *     away_points_tie: float,
     *     winner_id_tie: int|string,
     *     loser_id_tie: int|string
     * }
     */
    public function calculate_and_apply_aggregate_result( Fixture $fixture, Fixture $linked ): array {
        return Championship_Tie_Policy::calculate_and_apply_aggregate_result( $fixture, $linked );
    }

    /**
     * Calculate aggregate result for multi-leg matches.
     *
     * @param float      $current_home_points Points from current leg home team.
     * @param float      $current_away_points Points from current leg away team.
     * @param float      $linked_home_points Points from linked leg home team.
     * @param float      $linked_away_points Points from linked leg away team.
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
        return Championship_Tie_Policy::calculate_aggregate_result(
            $current_home_points,
            $current_away_points,
            $linked_home_points,
            $linked_away_points,
            $home_team_id,
            $away_team_id
        );
    }
}
