<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Competition\Queries;

use Racketmanager\Application\Common\Query_Error;
use Racketmanager\Application\Competition\DTOs\Competition_Teams_Result;
use Racketmanager\Application\Competition\Ports\Competition_Season_Service_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Lookup_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Participant_Query_Interface;
use Racketmanager\Domain\Shared\Seo_Slug;
use Racketmanager\Domain\Competition\Exceptions\Competition_Not_Found_Exception;
use Racketmanager\Domain\Season\Exceptions\Season_Not_Found_Exception;
use function is_numeric;

/**
 * Handler for resolving [competition-teams] shortcode data into a view model.
 */
class Get_Competition_Teams_Handler {
    /**
     * Construct.
     *
     * @param Competition_Lookup_Interface            $competition_lookup Competition lookup.
     * @param Competition_Participant_Query_Interface $competition_participant Competition participant.
     * @param Competition_Season_Service_Interface    $competition_season_service Competition season service.
     */
    public function __construct(
        private readonly Competition_Lookup_Interface $competition_lookup,
        private readonly Competition_Participant_Query_Interface $competition_participant,
        private readonly Competition_Season_Service_Interface $competition_season_service
    ) {}

    /**
     * Handle.
     *
     * @param Get_Competition_Teams_Query $query Query.
     *
     * @return Competition_Teams_Result
     */
    public function handle( Get_Competition_Teams_Query $query ): Competition_Teams_Result {
        $comp_id = $query->competition_id ?? $query->competition_name;
        if ( null === $comp_id || '' === $comp_id ) {
            return Competition_Teams_Result::error( Query_Error::COMPETITION_NOT_FOUND->value );
        }

        if ( is_string( $comp_id ) ) {
            $comp_id = Seo_Slug::decode( $comp_id );
        }

        try {
            $competition = $this->competition_lookup->get_by_id( $comp_id );
        } catch ( Competition_Not_Found_Exception $e ) {
            return Competition_Teams_Result::error( $e->getMessage() );
        }

        if ( ! $competition ) {
            return Competition_Teams_Result::error( Query_Error::COMPETITION_NOT_FOUND->value );
        }

        $this->competition_season_service->resolve_current_season( $competition, (string) ( $query->season ?? '' ) );

        $season_name = $competition->current_season['name'] ?? null;
        $season_int  = $query->season ?? ( ( null !== $season_name && is_numeric( $season_name ) ) ? (int) $season_name : null );

        try {
            $teams = $this->competition_participant->get_teams_for_competition( (int) $competition->get_id(), $season_int );
        } catch ( Season_Not_Found_Exception $e ) {
            return Competition_Teams_Result::error( $e->getMessage() );
        }

        $competition->set_teams(
            $this->competition_participant->get_teams_by_query(
                $competition,
                [
                    'status'  => 1,
                    'season'  => $season_name,
                    'orderby' => [ 'name' => 'ASC' ],
                ]
            )
        );

        $template = '' !== $query->template ? 'teams-' . $query->template : 'teams';

        return new Competition_Teams_Result(
            competition: $competition,
            teams: $teams ?? [],
            template: $template
        );
    }
}
