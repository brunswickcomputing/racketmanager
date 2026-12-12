<?php
/**
 * League standing rating rule.
 *
 * @package RacketManager
 * @subpackage Domain
 */

declare( strict_types=1 );

namespace Racketmanager\Domain\Competition;

use InvalidArgumentException;

/**
 * League standing rating rule.
 */
final class League_Rating {
    private const array POSITION_POINTS = array( 300, 240, 192, 180, 160, 140, 128, 120, 116, 112, 108, 104, 100, 96, 88, 80, 76, 72, 68, 64, 60, 65, 52, 48, 44, 40, 36, 32, 28, 24, 20 );

    /**
     * Rating points earned from one league standing.
     *
     * @param bool            $is_league_competition whether the competition is a league.
     * @param int             $max_teams             teams per league.
     * @param string          $league_title          league title (last word must be the league number).
     * @param int|string|null $rank                  final rank (NULL is treated as 0).
     * @param string|null     $age_limit             event age limit ('open', a number or null).
     * @param int|null        $num_rubbers           rubbers per match.
     * @param int|string|null $won_matches           matches won.
     *
     * @return float
     * @throws InvalidArgumentException When the league title does not end in a number.
     */
    public static function points( bool $is_league_competition, int $max_teams, string $league_title, int|string|null $rank, ?string $age_limit, ?int $num_rubbers, int|string|null $won_matches ): float {
        $title_parts = explode( ' ', $league_title );
        $league_no   = end( $title_parts );
        if ( ! is_numeric( $league_no ) ) {
            throw new InvalidArgumentException( 'League title must end with a league number: ' . $league_title ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }
        $league_no    = (float) $league_no;
        $rank         = (int) $rank;
        $position     = $is_league_competition ? ( $league_no * $max_teams ) + $rank : 0;
        $event_points = self::event_weight( $age_limit );
        $points       = 0;
        $base_points  = self::POSITION_POINTS[ $position - 1 ] ?? 0;
        if ( ! empty( $base_points ) ) {
            $points = ceil( $base_points * $event_points );
        }
        $points_div = ( $league_no - 1 ) * ( (int) $num_rubbers * 2 );
        $points_won = ( 42 - round( $points_div * $event_points ) ) * (int) $won_matches;
        return $points + $points_won;
    }

    /**
     * Weighting by event age limit.
     *
     * Age limits are strings in production, so only values of 30 or more (and 'open') are
     * distinguished; '16', '14' and '12' weigh 1 (existing behaviour, kept unchanged).
     *
     * @param string|null $age_limit age limit.
     */
    private static function event_weight( ?string $age_limit ): float|int {
        if ( null === $age_limit || 'open' === $age_limit ) {
            return 1;
        }
        return $age_limit >= 30 ? 0.25 : 1;
    }
}
