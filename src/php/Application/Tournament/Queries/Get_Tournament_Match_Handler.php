<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Tournament\Queries;

use Racketmanager\Application\Common\Query_Error;
use Racketmanager\Application\Fixture\Ports\Fixture_Service_Interface;
use Racketmanager\Application\Tournament\DTOs\Tournament_Match_Result;
use Racketmanager\Application\Tournament\Ports\Tournament_Lookup_Interface;
use Racketmanager\Domain\Fixture\Exceptions\Fixture_Not_Found_Exception;
use Racketmanager\Domain\Tournament\Exceptions\Tournament_Not_Found_Exception;

/**
 * Get Tournament Match Handler.
 */
class Get_Tournament_Match_Handler {
    /**
     * Construct.
     *
     * @param Tournament_Lookup_Interface $tournament_lookup Tournament lookup.
     * @param Fixture_Service_Interface   $fixture_service Fixture service.
     */
    public function __construct(
        private readonly Tournament_Lookup_Interface $tournament_lookup,
        private readonly Fixture_Service_Interface $fixture_service
    ) {}

    /**
     * Handle.
     *
     * @param Get_Tournament_Match_Query $query Query.
     *
     * @return Tournament_Match_Result
     */
    public function handle( Get_Tournament_Match_Query $query ): Tournament_Match_Result {
        if ( ! $query->tournament || ! $query->fixture_id ) {
            return Tournament_Match_Result::error( Query_Error::FIXTURE_NOT_FOUND->value );
        }

        try {
            $tournament_details = $this->tournament_lookup->get_tournament_with_details_by_name( $query->tournament );
            $tournament         = $tournament_details->tournament;
            $fixture            = $this->fixture_service->get_tournament_fixture_with_details( $query->fixture_id );
        } catch ( Tournament_Not_Found_Exception | Fixture_Not_Found_Exception $e ) {
            return Tournament_Match_Result::error( $e->getMessage() );
        }

        $is_update_allowed = $this->fixture_service->is_update_allowed( $query->fixture_id );

        return new Tournament_Match_Result(
            tournament: $tournament,
            fixture: $fixture,
            is_update_allowed: $is_update_allowed,
            referrer: $query->referrer
        );
    }
}
