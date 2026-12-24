<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Event\Queries;

use Racketmanager\Application\Common\Query_Error;
use Racketmanager\Application\Club\Ports\Team_Service_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Event_Lookup_Interface;
use Racketmanager\Application\Competition\Ports\Event_Season_Team_Roster_Query_Interface;
use Racketmanager\Application\Event\DTOs\Event_Teams_Result;
use Racketmanager\Application\Ports\Current_User_Interface;
use Racketmanager\Application\Player\Ports\Player_Stats_Service_Interface;
use Racketmanager\Domain\Team\Team;
use Racketmanager\Domain\Competition\Exceptions\Competition_Not_Found_Exception;
use Throwable;

/**
 * Handles retrieval of team data for an event.
 *
 * Resolves an event from the query identifier, applies the requested season,
 * validates that the event is allowed for the competition context, and loads
 * the event teams ordered by name. When a team is requested and a team service
 * is available, the handler also loads that team's event information, matches,
 * players, and player statistics.
 *
 * Returns an error result when the event identifier is missing, the event cannot
 * be found, or the event is not allowed for the resolved competition context.
 * Otherwise, returns an event teams result containing the event, optional team,
 * team list, current season, and resolved template name.
 */
readonly class Get_Event_Teams_Handler {
    /**
     * Initialises the instance with the required service dependencies.
     *
     * @param Competition_Event_Lookup_Interface       $competition_service Competition service dependency.
     * @param Player_Stats_Service_Interface           $player_stats_service Player statistics service dependency.
     * @param Team_Service_Interface|null              $team_service Optional team service dependency.
     * @param Event_Season_Team_Roster_Query_Interface $event_query_service Event query service dependency.
     * @param Current_User_Interface                   $current_user Current user provider.
     *
     * @return void
     */
    public function __construct(
        private Competition_Event_Lookup_Interface $competition_service,
        private Player_Stats_Service_Interface $player_stats_service,
        private ?Team_Service_Interface $team_service,
        private Event_Season_Team_Roster_Query_Interface $event_query_service,
        private Current_User_Interface $current_user
    ) {}

    /**
     * Handles a query for event teams, optionally resolving a selected team and populating its related details.
     *
     * @param Get_Event_Teams_Query $query Query containing the event identifier, season, team identifier, and template selection.
     *
     * @return Event_Teams_Result Result containing the resolved event, teams, optional team details, selected season, and template name, or an error result when the event cannot be resolved.
     */
    public function handle( Get_Event_Teams_Query $query ): Event_Teams_Result {
        $identifier = $query->event_id ?? $query->event_name;
        if ( null === $identifier || '' === $identifier ) {
            return Event_Teams_Result::error( Query_Error::EVENT_NOT_FOUND->value );
        }

        try {
            $event = $this->competition_service->get_event_by_id( $identifier );
        } catch ( Competition_Not_Found_Exception ) {
            return Event_Teams_Result::error( Query_Error::EVENT_NOT_FOUND->value );
        }

        $this->event_query_service->set_season( $event, $query->season );
        $current_season = $event->current_season['name'] ?? '';

        if ( ! Event_Allowlist_Guard::is_event_allowed( $event, $current_season ?: $query->season, $this->competition_service ) ) {
            return Event_Teams_Result::error( Query_Error::EVENT_NOT_FOUND_FOR_COMPETITION->value );
        }

        $event->set_teams(
            $this->event_query_service->get_teams(
                $event,
                [
                    'season'  => $current_season,
                    'orderby' => [ 'name' => 'ASC' ],
                ]
            )
        );

        $team_identifier    = $query->team;
        $team               = null;
        $team_details       = null;
        $user_can_edit_team = false;

        if ( ! empty( $team_identifier ) && $this->team_service ) {
            try {
                $team = $this->team_service->get_team_by_id( $team_identifier );
            } catch ( Throwable ) {
                $team = null;
            }
            if ( $team ) {
                try {
                    $team_details = $this->team_service->get_team_details( $team->id );
                } catch ( Throwable ) {
                    $team_details = null;
                }
                $user_can_edit_team = $this->can_edit_team( $team_details );
                // Hydrate the details team so the view model reads event info, matches and players from it.
                if ( isset( $team_details->team ) ) {
                    $team = $team_details->team;
                }
                $info    = $this->event_query_service->get_team_info( $event, $team->id );
                $matches = $this->event_query_service->get_matches(
                    $event,
                    [
                        'team_id'          => $team->id,
                        'match_day'        => false,
                        'limit'            => 'false',
                        'reset_query_args' => true,
                        'season'           => $current_season,
                        'orderby'          => [ 'date' => 'ASC' ],
                    ]
                );
                $players = $this->event_query_service->get_players(
                    $event,
                    [
                        'team' => $team->id,
                    ]
                );
                if ( is_array( $players ) ) {
                    $players = $this->player_stats_service->populate_players_stats( $players, $event, $current_season, 'event' );
                }

                if ( $team instanceof Team ) {
                    $team->set_info( $info );
                    if ( is_array( $matches ) ) {
                        $team->set_matches( $matches );
                    }
                    if ( is_array( $players ) ) {
                        $team->set_players( $players );
                    }
                } else {
                    $team->info    = $info;
                    $team->matches = $matches;
                    $team->players = $players;
                }

                $event->set_team( $team );
            }
        }

        $template = $query->template;
        if ( null === $team && ! empty( $event->competition->is_championship ) && empty( $template ) ) {
            $template = 'list';
        }

        $filename = empty( $template ) ? 'teams' : 'teams-' . $template;

        return new Event_Teams_Result(
            event: $event,
            team: $team,
            teams: $event->teams,
            curr_season: (string) $current_season,
            template: $filename,
            team_details: $team_details,
            user_can_edit_team: $user_can_edit_team
        );
    }

    /**
     * Determines whether the current user may edit the selected event team.
     *
     * @param object|null $team_details Team details with match-secretary identity.
     *
     * @return bool
     */
    private function can_edit_team( ?object $team_details ): bool {
        $user_id = $this->current_user->id();
        return $user_id > 0 && (
            $this->current_user->can( 'manage_racketmanager' ) ||
            ( ! empty( $team_details->match_secretary->id ) && $user_id === (int) $team_details->match_secretary->id )
        );
    }
}
