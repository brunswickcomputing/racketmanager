<?php
declare( strict_types=1 );

namespace Racketmanager\Application\League\Queries;

use Racketmanager\Application\Common\Query_Error;
use Racketmanager\Application\League\DTOs\League_Last_Five_Result;
use Racketmanager\Application\League\Ports\League_Match_Query_Interface;
use Racketmanager\Application\League\Ports\League_Team_Query_Interface;
use Racketmanager\Application\League\Ports\League_View_State_Interface;
use Racketmanager\Application\League\Ports\League_Service_Interface;

/**
 * Handles retrieval of the five most recent matches for a team in a league.
 *
 * Resolves the requested league, applies the league season context, validates the requested team,
 * loads previous matches, and prepares team title data for the result. Returns an error result
 * when the league cannot be found or when no team ID is provided.
 */
class Get_League_Last_Five_Handler {
    /**
     * Cache of team ID -> title maps keyed by league_id and season.
     *
     * @var array<string, array<string, string>>
     */
    private array $team_titles_cache = [];

    /**
     * Initialises the service with league command and query dependencies.
     *
     * @param League_Service_Interface     $league_service The league service dependency.
     * @param League_Match_Query_Interface $league_match_queries The league query service dependency.
     * @param League_Team_Query_Interface  $league_team_queries The league query service dependency.
     * @param League_View_State_Interface  $league_view_state The league query service dependency.
     *
     * @return void
     */
    public function __construct(
        private readonly League_Service_Interface $league_service,
        private readonly League_Match_Query_Interface $league_match_queries,
        private readonly League_Team_Query_Interface $league_team_queries,
        private readonly League_View_State_Interface $league_view_state
    ) {}

    /**
     * Handles a query for retrieving the last five matches for a team in a league.
     *
     * @param Get_League_Last_Five_Query $query The query containing the league, team, and template details.
     *
     * @return League_Last_Five_Result The result containing the league, recent matches, team titles, and template, or an error result when required data is missing.
     */
    public function handle( Get_League_Last_Five_Query $query ): League_Last_Five_Result {
        $league = null;
        if ( ! empty( $query->league_id ) ) {
            $league = $this->league_service->get_league( $query->league_id );
        }
        if ( ! $league ) {
            return League_Last_Five_Result::error( Query_Error::LEAGUE_NOT_FOUND->value );
        }

        $this->league_view_state->set_season( $league );

        if ( ! $query->team_id ) {
            return League_Last_Five_Result::error( Query_Error::NO_TEAM_ID_FOUND->value );
        }

        $matches = $this->league_match_queries->get_matches(
            $league,
            [
                'time'             => 'prev',
                'team_id'          => $query->team_id,
                'match_day'        => -1,
                'limit'            => 5,
                'reset_query_args' => true,
            ]
        );

        $matches_list = is_array( $matches ) ? $matches : [];
        $team_titles  = [];
        if ( $matches_list ) {
            $league_id = (string) ( $league->id ?? $query->league_id ?? '' );
            $season    = (string) ( $league->season ?? ( $league->current_season['name'] ?? '' ) );
            $cache_key = $league_id . ':' . $season;

            if ( ! isset( $this->team_titles_cache[ $cache_key ] ) ) {
                $teams  = $this->league_team_queries->get_league_teams( $league, [ 'reset_query_args' => true ] );
                $titles = [];
                foreach ( is_array( $teams ) ? $teams : [] as $team ) {
                    $id    = is_object( $team ) ? ( $team->id ?? null ) : ( $team['id'] ?? null );
                    $title = is_object( $team ) ? ( $team->title ?? null ) : ( $team['title'] ?? null );
                    if ( null !== $id && null !== $title ) {
                        $titles[ (string) $id ] = (string) $title;
                    }
                }
                $this->team_titles_cache[ $cache_key ] = $titles;
            }

            $team_titles = $this->team_titles_cache[ $cache_key ];
        }

        return new League_Last_Five_Result(
            league: $league,
            matches: $matches_list,
            team_id: $query->team_id,
            team_titles: $team_titles,
            template: $query->template
        );
    }
}
