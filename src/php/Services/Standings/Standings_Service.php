<?php
declare( strict_types=1 );

namespace Racketmanager\Services\Standings;

use Closure;
use LogicException;
use Racketmanager\Application\League\Ports\Standings_Service_Interface;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\Competition\League_Team;
use Racketmanager\Domain\Enums\Fixture_Status;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Repositories\Interfaces\Fixture_Repository_Interface;
use Racketmanager\Repositories\Interfaces\League_Repository_Interface;
use Racketmanager\Repositories\Interfaces\League_Team_Repository_Interface;
use Racketmanager\Repositories\Interfaces\Rubber_Repository_Interface;
use Racketmanager\Domain\Match\Set_Type_Rules;
use Racketmanager\Services\Competition\League_Query_Service;
use Racketmanager\Services\League_Service;

/**
 * Provides league standings calculation, ranking updates, and team ranking orchestration.
 *
 * Coordinates league, team, fixture, rubber, and query services to build standings for
 * a league stage or a supplied set of league teams. The service resolves league team
 * references, retrieves confirmed non-cancelled matches, attaches rubber data where
 * required, calculates match counts and points, applies standings metrics, and delegates
 * final ranking behaviour to the league service when available.
 *
 * Standings may be calculated for all matches, home matches, or away matches, and may be
 * limited to a specific match day. Group ranking updates use the league season context
 * and league group configuration.
 *
 * @implements Standings_Service_Interface
 */
class Standings_Service implements Standings_Service_Interface {
    private League_Repository_Interface $league_repository;
    private League_Team_Repository_Interface $league_team_repository;
    private ?League_Service $league_service;
    private Fixture_Repository_Interface $fixture_repository;
    private Rubber_Repository_Interface $rubber_repository;
    private League_Query_Service|Closure|null $league_query_service;

    /**
     * Initialises the service with repositories and optional league query dependencies.
     *
     * @param League_Repository_Interface       $league_repository Repository used to access league data.
     * @param League_Team_Repository_Interface  $league_team_repository Repository used to access league team data.
     * @param League_Service|null               $league_service League service instance, or null when unavailable.
     * @param Fixture_Repository_Interface      $fixture_repository Repository used to access fixture data.
     * @param Rubber_Repository_Interface       $rubber_repository Repository used to access rubber data.
     * @param League_Query_Service|Closure|null $league_query_service Optional league query service, callback, or null.
     *
     * @return void
     */
    public function __construct(
        League_Repository_Interface $league_repository,
        League_Team_Repository_Interface $league_team_repository,
        ?League_Service $league_service,
        Fixture_Repository_Interface $fixture_repository,
        Rubber_Repository_Interface $rubber_repository,
        League_Query_Service|Closure|null $league_query_service = null
    ) {
        $this->league_repository      = $league_repository;
        $this->league_team_repository = $league_team_repository;
        $this->league_service         = $league_service;
        $this->fixture_repository     = $fixture_repository;
        $this->rubber_repository      = $rubber_repository;
        $this->league_query_service   = $league_query_service;
    }

    /**
     * Resolve a league team from an instance, object data, or identifier.
     *
     * @param object|int|string|null $league_team League team instance, raw object data, identifier, or null.
     *
     * @return League_Team|null Resolved league team, or null when no valid team is provided or found.
     */
    private function resolve_league_team( object|int|string|null $league_team ): ?League_Team {
        if ( $league_team instanceof League_Team ) {
            return $league_team;
        }
        if ( is_object( $league_team ) ) {
            return $this->league_team_repository->hydrate( $league_team );
        }
        if ( empty( $league_team ) ) {
            return null;
        }
        return $this->league_team_repository->find_by_id( $league_team );
    }

    /**
     * Get the league service instance.
     *
     * @return League_Service|null League service instance, or null if unavailable.
     */
    private function get_league_service(): ?League_Service {
        return $this->league_service;
    }

    /**
     * Updates league rankings using the provided standings when a league service is available.
     *
     * @param array $standings Standings data used to update the rankings.
     *
     * @return void
     */
    public function update_rankings( array $standings ): void {
        $league_service = $this->get_league_service();
        $league_service?->update_ranking( $standings );
    }

    /**
     * Builds and ranks standings for the given league teams.
     *
     * Calculates match counts, points, point differences, and custom standings metrics for each resolved team
     * using confirmed, non-cancelled matches filtered by match day and mode.
     *
     * @param League $league League used to configure standings and retrieve matches.
     * @param array  $teams Teams to include in the standings.
     * @param int    $match_day Match day used to limit the standings calculation, or 0 to include all match days.
     * @param string $mode Match selection mode. Accepts 'all', 'home', or 'away'.
     *
     * @return array Ranked standings data when a league service is available, otherwise the processed teams.
     */
    public function get_standings( League $league, array $teams, int $match_day, string $mode = 'all' ): array {
        // hide status as it's meaningless.
        $standings           = $league->standings;
        $standings['status'] = 0;
        $league->set_standings( $standings );

        // set basic match query args.
        $league->set_match_query_arg( 'standingstable', true );
        $league->set_match_query_arg( 'match_day', $match_day );
        $league->set_match_query_arg( 'final', '' );
        $league->set_match_query_arg( 'limit', false );
        $league->set_match_query_arg( 'mode', $mode );

        $rubbers_by_fixture = [];
        foreach ( $teams as $i => $team ) {
            $team = $this->resolve_league_team( $team );
            if ( ! $team ) {
                continue;
            }
            $match_args = array();

            // get only home matches.
            if ( 'home' === $mode ) {
                $match_args['home_team'] = $team->id;
            }
            // get only away matches.
            if ( 'away' === $mode ) {
                $match_args['away_team'] = $team->id;
            }
            // get all matches for given team.
            if ( 'all' === $mode ) {
                $match_args['team_id'] = $team->id;
            }
            // get matches up to given match day.
            if ( $match_day ) {
                $match_args['match_day'] = $match_day;
            }
            $match_args['confirmed'] = true;
            $match_args['status']    = array(
                'status_code' => 'Cancelled',
                'compare'     => 'not',
            );

            // initialise team standing data.
            $team->set_match_counts( 0, 0, 0, 0 );
            $team->set_points_plus( 0 );
            $team->set_points_minus( 0 );
            $team->set_points_2_plus( 0 );
            $team->set_points_2_minus( 0 );
            $team->set_diff( 0 );

            $done_matches = 0;
            $won_matches  = 0;
            $draw_matches = 0;
            $lost_matches = 0;

            // get matches.
            $matches = $this->league_query()->get_matches( $league, $match_args );
            if ( $league->num_rubbers > 0 ) {
                foreach ( $matches as $match ) {
                    if ( $match instanceof Fixture && null === $match->rubbers ) {
                        $rubbers_by_fixture[ $match->get_id() ] ??= $this->rubber_repository->find_by_fixture_id( $match->get_id() );
                        $match->set_rubbers( $rubbers_by_fixture[ $match->get_id() ] );
                    }
                }
            }
            foreach ( $matches as $match ) {
                if ( '' !== $match->home_points && '' !== $match->away_points ) {
                    ++$done_matches;
                }
                if ( $match->winner_id === $team->id ) {
                    ++$won_matches;
                }
                if ( $match->loser_id === $team->id ) {
                    ++$lost_matches;
                }
                if ( -1 === $match->winner_id && -1 === $match->loser_id ) {
                    ++$draw_matches;
                }
            }
            $team->set_match_counts( $done_matches, $won_matches, $draw_matches, $lost_matches );
            $points = $this->calculate_points( $league, $team, $matches );
            $team->set_points( $points );
            $team->set_points_plus( $points['plus'] );
            $team->set_points_minus( $points['minus'] );
            $custom_data         = is_array( $team->custom ) ? $team->custom : array();
            $custom_data['diff'] = $team->diff;
            $team->set_custom( $custom_data );
            $custom = $this->get_standings_data( $league, (int) $team->id, $custom_data, $matches );
            $team->apply_standings_metrics( $custom );
            $teams[ $i ] = $team;
        }

        /*
        * rank teams.
        */
        $league_service = $this->get_league_service();
        if ( $league_service ) {
            $teams = $league_service->rank_teams_by_points( $teams );
            return $league_service->get_ranking( $league, $teams );
        }
        return $teams;
    }

    /**
     * Updates team rankings for each group in the specified league and season when automatic team ranking is enabled.
     *
     * @param League       $league League whose teams should be ranked.
     * @param false|string $season Season identifier to use for ranking, or false to use the league's current season.
     *
     * @return void
     */
    public function set_teams_rank( League $league, false|string $season = false ): void {
        if ( ! isset( $season ) || false === $season ) {
            $season = $league->current_season;
        }
        $season = is_array( $season ) ? ( $season['name'] ?? '' ) : $season;

        // rank Teams in groups.
        $groups = ! empty( $league->groups ) ? explode( ';', $league->groups ) : array( '0' );
        foreach ( $groups as $group ) {
            $team_args = array( 'season' => $season );
            if ( ! empty( $group ) ) {
                $team_args['group'] = $group;
            }
            $teams = $this->league_query()->get_league_teams( $league, $team_args );

            if ( ! empty( $teams ) && isset( $league->event->competition->settings['team_ranking'] ) && 'auto' === $league->event->competition->settings['team_ranking'] ) {
                $league_service = $this->get_league_service();
                if ( $league_service ) {
                    $teams = $league_service->rank_teams_by_points( $teams );
                    $teams = $league_service->get_ranking( $league, $teams );
                    $league_service->update_ranking( $teams );
                }
            }
        }
    }

    /**
     * Saves manually entered standings data for each team in the league's current season.
     *
     * @param League $league League whose standings should be updated.
     * @param array  $teams Team identifiers used to determine which standings records to update.
     * @param array  $points Point values keyed by point type and team identifier.
     * @param array  $matches Match statistics keyed by statistic type and team identifier.
     * @param array  $custom Custom standings data provided with the manual update.
     *
     * @return void
     */
    public function save_standings_manually( League $league, array $teams, array $points, array $matches, array $custom ): void {
        $season      = $league->current_season['name'] ?? '';
        $league_repo = $this->league_repository;

        foreach ( array_keys( $teams ) as $id ) {
            $league_repo->update_standings_manually(
                $league->id,
                $season,
                (int) $id,
                array(
                    'points_plus'  => $points['points_plus'][ $id ] ?? 0,
                    'points_minus' => $points['points_minus'][ $id ] ?? 0,
                    'add_points'   => $points['add_points'][ $id ] ?? 0,
                ),
                array(
                    'num_done_matches' => $matches['num_done_matches'][ $id ] ?? 0,
                    'num_won_matches'  => $matches['num_won_matches'][ $id ] ?? 0,
                    'num_draw_matches' => $matches['num_draw_matches'][ $id ] ?? 0,
                    'num_lost_matches' => $matches['num_lost_matches'][ $id ] ?? 0,
                )
            );
            wp_cache_flush();
        }

        // Update Teams Rank and Status if not set to manual ranking.
        if ( isset( $league->event->competition->settings['team_ranking'] ) && 'manual' !== $league->event->competition->settings['team_ranking'] ) {
            $this->set_teams_rank( $league, $season );
        }
    }

    /**
     * Updates standings, ranks, and statuses for all teams in the given league and season.
     *
     * @param League $league League whose team standings should be updated.
     * @param string $season Season identifier used to retrieve league teams.
     *
     * @return void
     */
    public function update_standings( League $league, string $season ): void {
        // update Standings for each team.
        $league_teams = $this->league_query()->get_league_teams(
            $league,
            array(
                'season' => $season,
                'cache'  => false,
            )
        );
        foreach ( $league_teams as $league_team ) {
            $this->save_standings( $league, $league_team );
        }
        // Update Teams Rank and Status.
        $this->set_teams_rank( $league, $season );
    }

    /**
     * Recalculates and saves standings statistics for a league team when league standings are not managed manually.
     *
     * @param League $league League whose point rule and standings configuration are used.
     * @param object $league_team League team data to resolve, recalculate, and persist.
     *
     * @return void
     */
    public function save_standings( League $league, object $league_team ): void {
        if ( 'manual' !== $league->point_rule ) {
            $league_team = $this->resolve_league_team( $league_team );
            if ( ! $league_team ) {
                return;
            }
            $this->refresh_match_counts( $league, $league_team );

            $points   = $this->calculate_points( $league, $league_team );
            $diff     = 0;
            $points_2 = array(
                'plus'  => 0,
                'minus' => 0,
            );
            // get custom team standings data.
            $custom = $this->get_standings_data( $league, (int) $league_team->id, $league_team->custom );
            $league_team->update_standings_stats( $points, $diff, $points_2, $custom );

            $this->league_repository->update_team_standings(
                (int) $league_team->league_id,
                (string) $league_team->season,
                (int) $league_team->id,
                array(
                    'points_plus'    => $league_team->points['plus'],
                    'points_minus'   => $league_team->points['minus'],
                    'points_2_plus'  => $league_team->points_2['plus'],
                    'points_2_minus' => $league_team->points_2['minus'],
                    'done_matches'   => $league_team->done_matches,
                    'won_matches'    => $league_team->won_matches,
                    'draw_matches'   => $league_team->draw_matches,
                    'lost_matches'   => $league_team->lost_matches,
                    'diff'           => $league_team->diff,
                    'custom'         => $league_team->custom,
                )
            );
            wp_cache_delete( $league_team->id, '$league_team' );
            wp_cache_delete( $league_team->league_id, 'leaguetable' );
        }
    }

    /**
     * Calculates the points for a team in the specified league.
     *
     * @param League      $league League used to determine point rules and match data.
     * @param object      $team Team object containing the team ID and season.
     * @param false|array $matches Optional match data to calculate points from, or false to query matches.
     *
     * @return array Calculated plus and minus points for the team.
     */
    public function calculate_points( League $league, object $team, false|array $matches = false ): array {
        $team_id    = $team->id;
        $season     = $team->season;
        $point_rule = $league->get_point_rule( $league->point_rule );
        $points     = array(
            'plus'  => 0,
            'minus' => 0,
        );
        if ( ! $matches ) {
            $matches = $this->league_query()->get_matches(
                $league,
                array(
                    'team_id'          => $team->id,
                    'match_day'        => -1,
                    'limit'            => false,
                    'season'           => $season,
                    'cache'            => false,
                    'reset_query_args' => true,
                )
            );
        }

        if ( $matches ) {
            $points_for     = 0;
            $points_against = 0;
            foreach ( $matches as $match ) {
                if ( strval( $match->home_team ) === strval( $team_id ) ) {
                    $points_for     += $match->home_points;
                    $points_against += $match->away_points;
                } elseif ( strval( $match->away_team ) === strval( $team_id ) ) {
                    $points_for     += $match->away_points;
                    $points_against += $match->home_points;
                }
            }
            $points['plus']  = $points_for;
            $points['minus'] = $points_against;
        } else {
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
            $data               = $this->get_standings_data( $league, (int) $team_id, array(), $matches );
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
        }
        return $points;
    }

    /**
     * Determines whether two teams are tied across points, set differential, game differential, and sets won.
     *
     * @param object $team1 First team standings object to compare.
     * @param object $team2 Second team standings object to compare.
     *
     * @return bool True when all compared tie-break values are equal, false otherwise.
     */
    public function is_tie( object $team1, object $team2 ): bool {
        $res = array(
            'primary'    => false,
            'sets_diff'  => false,
            'games_diff' => false,
            'sets_won'   => false,
        );

        $team1_points = $team1->points['plus'] ?? 0;
        $team2_points = $team2->points['plus'] ?? 0;
        if ( $team1_points === $team2_points ) {
            $res['primary'] = true;
        }

        $team1_sets_won     = $team1->sets_won ?? 0;
        $team1_sets_allowed = $team1->sets_allowed ?? 0;
        $team2_sets_won     = $team2->sets_won ?? 0;
        $team2_sets_allowed = $team2->sets_allowed ?? 0;

        if ( ( $team1_sets_won - $team1_sets_allowed ) === ( $team2_sets_won - $team2_sets_allowed ) ) {
            $res['sets_diff'] = true;
        }

        $team1_games_won     = $team1->games_won ?? 0;
        $team1_games_allowed = $team1->games_allowed ?? 0;
        $team2_games_won     = $team2->games_won ?? 0;
        $team2_games_allowed = $team2->games_allowed ?? 0;

        if ( ( $team1_games_won - $team1_games_allowed ) === ( $team2_games_won - $team2_games_allowed ) ) {
            $res['games_diff'] = true;
        }
        if ( $team1_sets_won === $team2_sets_won ) {
            $res['sets_won'] = true;
        }

        $res = array_values( array_unique( $res ) );

        if ( count( $res ) > 1 ) {
            return false;
        }

        return (bool) ( $res[0] ?? false );
    }

    /**
     * Builds standings statistics for a team in the given league.
     *
     * @param League      $league League whose scoring rules, season, and match settings are used.
     * @param int         $team_id Team identifier to calculate standings data for.
     * @param array       $data Existing standings data to initialize and update.
     * @param array|false $matches Optional matches to process, or false to query matches for the team.
     *
     * @return array Updated standings data including match, rubber, set, game, walkover, and availability totals.
     */
    public function get_standings_data( League $league, int $team_id, array $data = array(), array|false $matches = array() ): array {
        $data['straight_set']   = array(
            'win'  => 0,
            'lost' => 0,
        );
        $data['split_set']      = $data['straight_set'];
        $data['games_allowed']  = 0;
        $data['games_won']      = 0;
        $data['sets_won']       = 0;
        $data['sets_allowed']   = 0;
        $data['sets_shared']    = 0;
        $data['no_player']      = 0;
        $data['no_team']        = 0;
        $data['rubbers_won']    = 0;
        $data['rubbers_shared'] = 0;
        $data['matches_won']    = 0;
        $data['matches_shared'] = 0;

        $walkover_sets  = $league->num_sets_to_win ?? 2;
        $set_type       = Set_Type_Rules::type( $league->scoring ?? '' );
        $set_info       = Set_Type_Rules::info( $set_type );
        $games_to_win   = $set_info->min_win ?? 6;
        $walkover_games = $walkover_sets * $games_to_win;

        $season = $league->get_season();

        if ( ! $matches ) {
            $matches = $this->league_query()->get_matches(
                $league,
                array(
                    'season'           => $season,
                    'team_id'          => $team_id,
                    'final'            => '',
                    'limit'            => false,
                    'cache'            => false,
                    'reset_query_args' => true,
                )
            );
        }
        foreach ( $matches as $match ) {
            $team_ref       = strval( $team_id ) === strval( $match->home_team ) ? 'home' : 'away';
            $team_ref_alt   = 'home' === $team_ref ? 'away' : 'home';
            $player_ref     = strval( $team_id ) === strval( $match->home_team ) ? 'player1' : 'player2';
            $player_ref_alt = 'player1' === $player_ref ? 'player2' : 'player1';
            $match          = is_object( $match ) && method_exists( $match, 'get_rubbers' ) ? $match : $this->fixture_repository->find_by_id( is_numeric( $match ) ? (int) $match : (int) $match->id );
            if ( $match && ! empty( $match->winner_id ) && ! empty( $match->loser_id ) && ( $match->teams['home']->status ?? '' ) !== 'W' && ( $match->teams['away']->status ?? '' ) !== 'W' && empty( $match->is_cancelled ) ) {
                if ( Fixture_Status::SHARED === Fixture_Status::try_from_value( $match->status ?? null ) ) {
                    ++$data['matches_shared'];
                }
                if ( ! empty( $league->num_rubbers ) ) {
                    $rubbers_won    = 0;
                    $rubbers_lost   = 0;
                    $rubbers_shared = 0;
                    $rubbers        = method_exists( $match, 'get_rubbers' ) ? $match->get_rubbers() : [];
                    $walkovers      = 0;
                    foreach ( $rubbers as $rubber ) {
                        if ( empty( $rubber->is_walkover ) && empty( $rubber->is_shared ) ) {
                            $num_sets    = count( $rubber->sets ?? [] );
                            $set_retired = null;
                            if ( ! empty( $rubber->is_retired ) || ! empty( $rubber->is_abandoned ) ) {
                                for ( $s1 = $num_sets; $s1 > 0; $s1-- ) {
                                    if ( ( isset( $rubber->sets[ $s1 ]['player1'] ) && '' !== $rubber->sets[ $s1 ]['player1'] ) || ( isset( $rubber->sets[ $s1 ]['player2'] ) && '' !== $rubber->sets[ $s1 ]['player2'] ) ) {
                                        $set_retired = $s1;
                                        break;
                                    }
                                }
                            }
                            for ( $j = 1; $j <= $league->num_sets; $j++ ) {
                                $set_type = Set_Type_Rules::type( $league->scoring ?? '', null, $league->num_sets ?? 3, $j );
                                if ( isset( $rubber->sets[ $j ]['player1'] ) && null !== $rubber->sets[ $j ]['player1'] ) {
                                    $set        = $rubber->sets[ $j ];
                                    $set_winner = null;
                                    if ( ! empty( $rubber->is_retired ) && $set_retired === $j ) {
                                        if ( ! empty( $rubber->custom['retired'] ) && $team_ref === $rubber->custom['retired'] ) {
                                            $set_winner = $team_ref_alt;
                                        } else {
                                            $set_winner = $team_ref;
                                        }
                                    }
                                    if ( ! empty( $rubber->is_abandoned ) && $set_retired === $j ) {
                                        $set_winner = 'abandoned';
                                    }
                                    if ( is_numeric( trim( (string) ( $set[ $player_ref_alt ] ?? '' ) ) ) ) {
                                        if ( 'MTB' === $set_type ) {
                                            if ( strval( $rubber->loser_id ?? '' ) === strval( $team_id ) ) {
                                                ++$data['games_allowed'];
                                            }
                                        } else {
                                            $data['games_allowed'] += intval( $set[ $player_ref_alt ] );
                                        }
                                    }
                                    if ( is_numeric( trim( (string) ( $set[ $player_ref ] ?? '' ) ) ) ) {
                                        if ( 'MTB' === $set_type ) {
                                            if ( strval( $rubber->winner_id ?? '' ) === strval( $team_id ) ) {
                                                ++$data['games_won'];
                                            }
                                        } else {
                                            $data['games_won'] += intval( $set[ $player_ref ] );
                                        }
                                    }
                                    if ( ( ( $set[ $player_ref ] ?? 0 ) > ( $set[ $player_ref_alt ] ?? 0 ) && empty( $set_winner ) ) || $team_ref === $set_winner ) {
                                        $data['sets_won'] += 1;
                                    } elseif ( ( ( $set[ $player_ref ] ?? 0 ) < ( $set[ $player_ref_alt ] ?? 0 ) && empty( $set_winner ) ) || $team_ref_alt === $set_winner ) {
                                        $data['sets_allowed'] += 1;
                                    } elseif ( 'S' === strtoupper( (string) ( $set[ $player_ref ] ?? '' ) ) || ! empty( $rubber->is_abandoned ) || ! empty( $rubber->is_retired ) ) {
                                        $data['sets_shared'] += 1;
                                    }
                                } elseif ( ! empty( $rubber->is_abandoned ) || ! empty( $rubber->is_retired ) ) {
                                        $data['sets_shared'] += 1;
                                }
                            }
                        } elseif ( ! empty( $rubber->is_shared ) ) {
                            $data['sets_shared'] += $league->num_sets;
                            ++$data['rubbers_shared'];
                            ++$rubbers_shared;
                        }
                        if ( strval( $rubber->winner_id ?? '' ) === strval( $team_id ) || '-1' === strval( $rubber->winner_id ?? '' ) ) { // winning team.
                            if ( strval( $rubber->winner_id ?? '' ) === strval( $team_id ) ) {
                                ++$data['rubbers_won'];
                                ++$rubbers_won;
                            }
                            if ( ! empty( $rubber->is_walkover ) ) {
                                $data['sets_won']            += $walkover_sets;
                                $data['games_won']           += $walkover_games;
                                $data['straight_set']['win'] += 1;
                            } elseif ( strval( $match->home_team ) === strval( $team_id ) ) {   // home team.
                                if ( strval( $rubber->home_points ?? '' ) > '0' ) {
                                    if ( strval( $rubber->away_points ?? '' ) > '0' ) {
                                        $data['split_set']['win'] += 1;
                                    } else {
                                        $data['straight_set']['win'] += 1;
                                    }
                                }
                            } elseif ( strval( $rubber->away_points ?? '' ) > '0' ) { // away team.
                                if ( strval( $rubber->home_points ?? '' ) > '0' ) {
                                    $data['split_set']['win'] += 1;
                                } else {
                                    $data['straight_set']['win'] += 1;
                                }
                            }
                        } elseif ( strval( $rubber->loser_id ?? '' ) === strval( $team_id ) ) { // losing team.
                            ++$rubbers_lost;
                            if ( ! empty( $rubber->is_walkover ) ) {
                                $data['sets_allowed']         += $walkover_sets;
                                $data['games_allowed']        += $walkover_games;
                                $data['no_player']            += 1;
                                $data['straight_set']['lost'] += 1;
                                ++$walkovers;
                            } elseif ( strval( $match->home_team ) === strval( $team_id ) ) {   // team loss.
                                if ( strval( $rubber->home_points ?? '' ) > '0' ) {
                                    $data['split_set']['lost'] += 1;
                                } else {
                                    $data['straight_set']['lost'] += 1;
                                }
                            } elseif ( strval( $rubber->away_points ?? '' ) > '0' ) { // team split set loss.
                                $data['split_set']['lost'] += 1;
                            } else {                                 // team straight set loss.
                                $data['straight_set']['lost'] += 1;
                            }
                        }
                    }
                    if ( intval( $match->league->num_rubbers ?? $league->num_rubbers ) === $walkovers ) {
                        $data['no_team'] += $walkovers;
                    }
                    if ( $rubbers_shared ) {
                        if ( $rubbers_won === $rubbers_lost ) {
                            ++$data['matches_shared'];
                        } elseif ( $rubbers_won > $rubbers_lost ) {
                            ++$data['matches_won'];
                        }
                    } elseif ( $rubbers_won > $rubbers_lost ) {
                        ++$data['matches_won'];
                    }
                } else {
                    $set_winner = null;
                    for ( $j = 1; $j <= $league->num_sets; $j++ ) {
                        $set = $match->sets[ $j ] ?? [];
                        if ( ( ( $set[ $player_ref ] ?? 0 ) > ( $set[ $player_ref_alt ] ?? 0 ) && empty( $set_winner ) ) || $team_ref === $set_winner ) {
                            $data['sets_won'] += 1;
                        } elseif ( ( ( $set[ $player_ref ] ?? 0 ) < ( $set[ $player_ref_alt ] ?? 0 ) && empty( $set_winner ) ) || $team_ref_alt === $set_winner ) {
                            $data['sets_allowed'] += 1;
                        } elseif ( 'S' === strtoupper( (string) ( $set[ $player_ref ] ?? '' ) ) ) {
                            $data['sets_shared'] += 1;
                        }
                        $data['games_allowed'] += (int) ( $match->sets[ $j ][ $player_ref_alt ] ?? 0 );
                        $data['games_won']     += (int) ( $match->sets[ $j ][ $player_ref ] ?? 0 );
                    }
                    if ( $league->num_sets > 1 && '' !== ( $match->sets[ $league->num_sets ]['player1'] ?? '' ) && '' !== ( $match->sets[ $league->num_sets ]['player2'] ?? '' ) ) {
                        if ( strval( $match->winner_id ) === strval( $team_id ) ) {
                            $data['split_set']['win'] += 1;
                        } elseif ( strval( $match->loser_id ) === strval( $team_id ) ) {
                            $data['split_set']['lost'] += 1;
                        }
                    } elseif ( strval( $match->winner_id ) === strval( $team_id ) ) {
                        $data['straight_set']['win'] += 1;
                    } elseif ( strval( $match->loser_id ) === strval( $team_id ) ) {
                        $data['straight_set']['lost'] += 1;
                    }
                }
            }
        }
        return $data;
    }

    /**
     * Recompute and store the done/won/drawn/lost match counts for a league team.
     *
     * @param League      $league League the team belongs to.
     * @param League_Team $league_team League team to update.
     * @return void
     */
    public function refresh_match_counts( League $league, League_Team $league_team ): void {
        $base = array(
            'count'            => true,
            'limit'            => false,
            'cache'            => false,
            'match_day'        => -1,
            'reset_query_args' => true,
            'withdrawn'        => false,
            'status'           => array(
                'status_code' => 'Cancelled',
                'compare'     => 'not',
            ),
        );

        $done = $this->league_query()->get_matches(
            $league,
            array_merge(
                $base,
                array(
                    'team_id'     => $league_team->id,
                    'home_points' => 'not_empty',
                    'away_points' => 'not_empty',
                )
            )
        );
        $done = (int) apply_filters( 'racketmanager_done_matches_' . $league->sport, $done, $league_team->id, $league->id );

        $won = $this->league_query()->get_matches( $league, array_merge( $base, array( 'winner_id' => $league_team->id ) ) );
        $won = (int) apply_filters( 'racketmanager_won_matches_' . $league->sport, $won, $league_team->id, $league->id );

        $draw = $this->league_query()->get_matches(
            $league,
            array_merge(
                $base,
                array(
                    'team_id'   => $league_team->id,
                    'winner_id' => -1,
                    'loser_id'  => -1,
                )
            )
        );
        $draw = (int) apply_filters( 'racketmanager_tie_matches_' . $league->sport, $draw, $league_team->id, $league->id );

        $lost = $this->league_query()->get_matches( $league, array_merge( $base, array( 'loser_id' => $league_team->id ) ) );
        $lost = (int) apply_filters( 'racketmanager_lost_matches_' . $league->sport, $lost, $league_team->id, $league->id );

        $league_team->set_match_counts( $done, $won, $draw, $lost );
    }

    /**
     * Retrieves the configured league query service, resolving it lazily when provided as a closure.
     *
     * @return League_Query_Service League query service instance.
     *
     * @throws LogicException When the league query service is not configured correctly.
     */
    private function league_query(): League_Query_Service {
        if ( $this->league_query_service instanceof Closure ) {
            $this->league_query_service = ( $this->league_query_service )();
        }
        if ( ! $this->league_query_service instanceof League_Query_Service ) {
            throw new LogicException( 'League_Query_Service is required by Standings_Service but was not configured.' );
        }
        return $this->league_query_service;
    }
}
