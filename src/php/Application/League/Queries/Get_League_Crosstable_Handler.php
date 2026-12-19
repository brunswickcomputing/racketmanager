<?php
declare( strict_types=1 );

namespace Racketmanager\Application\League\Queries;

use Racketmanager\Application\Common\Query_Error;
use Racketmanager\Application\League\DTOs\League_Crosstable_Result;
use Racketmanager\Application\League\Ports\League_Match_Query_Interface;
use Racketmanager\Application\League\Ports\League_Team_Query_Interface;
use Racketmanager\Application\League\Ports\League_View_State_Interface;
use Racketmanager\Application\League\Ports\League_Service_Interface;
use Racketmanager\Domain\Competition\League;

/**
 * Query handler for [crosstable] shortcode.
 */
class Get_League_Crosstable_Handler {
    /**
     * Constructor.
     *
     * @param League_Service_Interface     $league_service League service.
     * @param League_Match_Query_Interface $league_match_queries League query service.
     * @param League_Team_Query_Interface  $league_team_queries League query service.
     * @param League_View_State_Interface  $league_view_state League query service.
     */
    public function __construct(
        private readonly League_Service_Interface $league_service,
        private readonly League_Match_Query_Interface $league_match_queries,
        private readonly League_Team_Query_Interface $league_team_queries,
        private readonly League_View_State_Interface $league_view_state
    ) {}

    /**
     * Handles the query.
     *
     * @param Get_League_Crosstable_Query $query Query.
     *
     * @return League_Crosstable_Result
     */
    public function handle( Get_League_Crosstable_Query $query ): League_Crosstable_Result {
        $league = null;
        if ( ! empty( $query->league_id ) ) {
            $league = $this->league_service->get_league( $query->league_id );
        }
        if ( ! $league ) {
            return League_Crosstable_Result::error( Query_Error::LEAGUE_NOT_FOUND->value );
        }

        $this->league_view_state->set_season( $league, $query->season ?? false );
        $team_args = [ 'orderby' => [ 'rank' => 'ASC' ] ];
        if ( ! empty( $query->group ) ) {
            $team_args['group'] = $query->group;
        }
        $teams = $this->league_team_queries->get_league_teams( $league, $team_args );
        $teams = is_array( $teams ) ? $teams : [];

        $columns = $this->crosstable_columns( $league, $teams );
        $cells   = $this->build_crosstable_cells( $league, $teams, $columns );

        return new League_Crosstable_Result(
            league: $league,
            teams: $teams,
            columns: $columns,
            cells: $cells,
            mode: $query->mode,
            season: $query->season,
            template: $query->template
        );
    }

    /**
     * Column teams of the crosstable, in the league's team order.
     *
     * The template renders one column per ranked row (`count( $teams )`), reading the
     * column team from `$league->teams` (populated by get_league_teams()), so the list is
     * capped to that length; a missing column renders as an empty cell.
     *
     * @param League $league League.
     * @param array  $teams  Ranked teams.
     *
     * @return object[] Column teams indexed 0..n-1.
     */
    private function crosstable_columns( League $league, array $teams ): array {
        $columns = is_array( $league->teams ) ? array_values( $league->teams ) : [];
        return array_slice( $columns, 0, count( $teams ) );
    }

    /**
     * Pre-compute the crosstable score matrix so the template only echoes values.
     *
     * Rows come from the ranked `$teams`; columns are exactly the `$columns` list the
     * template iterates, so no cell is computed that is not rendered.
     *
     * @param League   $league  League.
     * @param object[] $teams   Row teams (ranked).
     * @param object[] $columns Column teams (see crosstable_columns()).
     *
     * @return array<int, array<int, string>> Matrix keyed by [ row team id ][ column team id ].
     */
    private function build_crosstable_cells( League $league, array $teams, array $columns ): array {
        $cells = [];
        foreach ( $teams as $row_team ) {
            if ( ! isset( $row_team->id ) ) {
                continue;
            }
            foreach ( $columns as $column_team ) {
                if ( ! isset( $column_team->id ) ) {
                    continue;
                }
                $cells[ (int) $row_team->id ][ (int) $column_team->id ] = $this->league_match_queries->get_crosstable_field( $league, (int) $row_team->id, (int) $column_team->id );
            }
        }
        return $cells;
    }
}
