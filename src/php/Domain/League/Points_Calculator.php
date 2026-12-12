<?php
/**
 * League points calculation rules.
 *
 * @package RacketManager
 * @subpackage Domain
 */

declare( strict_types=1 );

namespace Racketmanager\Domain\League;

/**
 * League points calculation rules.
 */
final class Points_Calculator {
    /**
     * Sum points for and against a team from match rows.
     *
     * @param string|int                                                                                    $team_id team id.
     * @param array<int, array{home_team: mixed, away_team: mixed, home_points: mixed, away_points: mixed}> $matches match rows.
     *
     * @return array{plus: int|float, minus: int|float}
     */
    public static function from_matches( string|int $team_id, array $matches ): array {
        $points_for     = 0;
        $points_against = 0;
        foreach ( $matches as $match ) {
            if ( strval( $match['home_team'] ) === strval( $team_id ) ) {
                $points_for     += $match['home_points'];
                $points_against += $match['away_points'];
            } elseif ( strval( $match['away_team'] ) === strval( $team_id ) ) {
                $points_for     += $match['away_points'];
                $points_against += $match['home_points'];
            }
        }
        return array(
            'plus'  => $points_for,
            'minus' => $points_against,
        );
    }

    /**
     * Calculate points from standings data and a point rule.
     *
     * @param array $point_rule point rule.
     * @param array $data       standings data.
     *
     * @return array{plus: int|float, minus: int|float}
     */
    public static function from_standings( array $point_rule, array $data ): array {
        $points             = array(
            'plus'  => 0,
            'minus' => 0,
        );
        $forwin             = empty( $point_rule['forwin'] ) ? 0 : $point_rule['forwin'];
        $forwin_split       = empty( $point_rule['forwin_split'] ) ? 0 : $point_rule['forwin_split'];
        $forloss_split      = empty( $point_rule['forloss_split'] ) ? 0 : $point_rule['forloss_split'];
        $forshare           = empty( $point_rule['forshare'] ) ? 0 : $point_rule['forshare'];
        $forwalkover_rubber = empty( $point_rule['forwalkover_rubber'] ) ? 0 : $point_rule['forwalkover_rubber'];
        $walkover_penalty   = empty( $point_rule['forwalkover_match'] ) ? 0 : $point_rule['forwalkover_match'];
        $rubber_win         = empty( $point_rule['rubber_win'] ) ? 0 : $point_rule['rubber_win'];
        $rubber_draw        = empty( $point_rule['rubber_draw'] ) ? 0 : $point_rule['rubber_draw'];
        $matches_win        = empty( $point_rule['matches_win'] ) ? 0 : $point_rule['matches_win'];
        $matches_draw       = empty( $point_rule['matches_draw'] ) ? 0 : $point_rule['matches_draw'];
        $shared_match       = empty( $point_rule['shared_match'] ) ? 0 : $point_rule['shared_match'];
        if ( ! empty( $point_rule['match_result'] ) ) {
            if ( 'rubber_count' === $point_rule['match_result'] ) {
                $points['plus'] = $data['rubbers_won'] * $rubber_win + $data['rubbers_shared'] * $rubber_draw - ( $data['no_player'] * $forwalkover_rubber ) - $data['no_team'] * $walkover_penalty + $data['matches_shared'] * $shared_match;
            } elseif ( 'games' === $point_rule['match_result'] ) {
                $points['plus'] = $data['games_won'];
            }
        } else {
            $points['plus']  = $data['sets_won'] + ( $data['straight_set']['win'] * $forwin ) + ( $data['split_set']['win'] * $forwin_split ) + ( $data['split_set']['lost'] * $forloss_split ) + ( $data['sets_shared'] * $forshare ) - ( $data['no_player'] * $forwalkover_rubber ) - ( $data['no_team'] * $walkover_penalty ) + ( $data['matches_won'] * $matches_win ) + ( $data['matches_shared'] * $matches_draw );
            $points['minus'] = $data['sets_allowed'] + ( $data['straight_set']['lost'] * $forwin ) + ( $data['split_set']['win'] * $forloss_split ) + ( $data['split_set']['lost'] * $forwin_split ) + ( $data['sets_shared'] * $forshare );
        }
        return $points;
    }
}
