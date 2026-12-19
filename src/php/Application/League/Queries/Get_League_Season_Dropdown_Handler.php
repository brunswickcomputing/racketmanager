<?php
declare( strict_types=1 );

namespace Racketmanager\Application\League\Queries;

use Racketmanager\Application\Common\Query_Error;
use Racketmanager\Application\League\DTOs\League_Season_Dropdown_Result;
use Racketmanager\Application\League\Ports\League_Service_Interface;

/**
 * Query handler for [season-dropdown] shortcode.
 */
class Get_League_Season_Dropdown_Handler {
    /**
     * Constructor.
     *
     * @param League_Service_Interface $league_service League service.
     */
    public function __construct(
        private readonly League_Service_Interface $league_service
    ) {}

    /**
     * Handles the query.
     *
     * @param Get_League_Season_Dropdown_Query $query Query.
     *
     * @return League_Season_Dropdown_Result
     */
    public function handle( Get_League_Season_Dropdown_Query $query ): League_Season_Dropdown_Result {
        $league = null;
        if ( ! empty( $query->league_id ) ) {
            $league = $this->league_service->get_league( $query->league_id );
        }
        if ( ! $league ) {
            return League_Season_Dropdown_Result::error( Query_Error::LEAGUE_NOT_FOUND->value );
        }

        return new League_Season_Dropdown_Result(
            league: $league,
            season: $query->season,
            template: $query->template
        );
    }
}
