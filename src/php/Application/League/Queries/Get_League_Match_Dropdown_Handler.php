<?php
declare( strict_types=1 );

namespace Racketmanager\Application\League\Queries;

use Racketmanager\Application\Common\Query_Error;
use Racketmanager\Application\League\DTOs\League_Match_Dropdown_Result;
use Racketmanager\Application\League\Ports\League_Query_Service_Interface;
use Racketmanager\Application\League\Ports\League_Service_Interface;

/**
 * Query handler for [match-dropdown] shortcode.
 */
class Get_League_Match_Dropdown_Handler {
    /**
     * Constructor.
     *
     * @param League_Service_Interface       $league_service League service.
     * @param League_Query_Service_Interface $league_query_service League query service.
     */
    public function __construct(
        private readonly League_Service_Interface $league_service,
        private readonly League_Query_Service_Interface $league_query_service
    ) {}

    /**
     * Handles the query.
     *
     * @param Get_League_Match_Dropdown_Query $query Query.
     *
     * @return League_Match_Dropdown_Result
     */
    public function handle( Get_League_Match_Dropdown_Query $query ): League_Match_Dropdown_Result {
        $league = null;
        if ( ! empty( $query->league_id ) ) {
            $league = $this->league_service->get_league( $query->league_id );
        }
        if ( ! $league ) {
            return League_Match_Dropdown_Result::error( Query_Error::LEAGUE_NOT_FOUND->value );
        }

        if ( ! $query->season ) {
            return League_Match_Dropdown_Result::error( Query_Error::SEASON_NOT_FOUND->value );
        }

        $matches = $this->league_query_service->get_matches(
            $league,
            [
                'limit'            => false,
                'match_day'        => -1,
                'season'           => $query->season,
                'reset_query_args' => true,
            ]
        );

        return new League_Match_Dropdown_Result(
            league: $league,
            matches: is_array( $matches ) ? $matches : [],
            match_id: $query->match_id,
            season: $query->season,
            template: $query->template
        );
    }
}
