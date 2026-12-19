<?php
declare( strict_types=1 );

namespace Racketmanager\Application\League\Queries;

use Racketmanager\Application\League\DTOs\League_Standings_Result;
use Racketmanager\Application\League\DTOs\League_View_State;
use Racketmanager\Application\League\Ports\League_Query_Service_Interface;
use Racketmanager\Application\League\Ports\League_Service_Interface;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;

/**
 * Query handler for resolving [standings] shortcode data.
 */
class Get_League_Standings_Handler {
    /**
     * Constructor.
     *
     * @param League_Service_Interface|null    $league_service League service.
     * @param League_Repository_Interface|null $league_repository League repository.
     * @param League_Query_Service_Interface   $league_query_service League query service.
     */
    public function __construct(
        private readonly ?League_Service_Interface $league_service,
        private readonly ?League_Repository_Interface $league_repository,
        private readonly League_Query_Service_Interface $league_query_service
    ) {}

    /**
     * Handles the query.
     *
     * @param Get_League_Standings_Query $query Query.
     *
     * @return League_Standings_Result|null
     */
    public function handle( Get_League_Standings_Query $query ): ?League_Standings_Result {
        $league = null;
        if ( ! empty( $query->league_id ) ) {
            if ( $this->league_service ) {
                $league = $this->league_service->get_league( $query->league_id );
            } elseif ( $this->league_repository ) {
                $league = $this->league_repository->find_by_id( $query->league_id );
            }
        }

        if ( ! $league ) {
            return null;
        }

        $this->league_query_service->set_season( $league, $query->season ?? false );

        $team_args = [
            'orderby' => [ 'rank' => 'ASC' ],
            'active'  => true,
        ];
        if ( ! empty( $query->group ) ) {
            $team_args['group'] = $query->group;
        }

        $teams       = $this->league_query_service->get_league_teams( $league, $team_args );
        $teams_array = is_array( $teams ) ? $teams : [];
        if ( $league instanceof League ) {
            $league->set_teams( $teams_array );
        }

        $view_state = new League_View_State(
            tab: 'standings',
            templates: [ 'standings' => $query->template ],
            is_archive: false,
            extra: [
                'widget' => $query->widget,
                'group'  => $query->group ?? '',
            ],
        );

        return new League_Standings_Result(
            league: $league,
            teams: $teams_array,
            template: $query->template,
            widget: $query->widget,
            season: $query->season,
            group: $query->group,
            view_state: $view_state
        );
    }
}
