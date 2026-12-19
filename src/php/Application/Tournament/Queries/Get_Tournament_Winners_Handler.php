<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Tournament\Queries;

use Racketmanager\Application\Common\Query_Error;
use Racketmanager\Application\Tournament\DTOs\Tournament_Winners_Result;
use Racketmanager\Application\Tournament\Ports\Tournament_Fixture_Query_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Lookup_Interface;
use Racketmanager\Domain\Tournament\Exceptions\Tournament_Not_Found_Exception;

/**
 * Get Tournament Winners Handler.
 */
class Get_Tournament_Winners_Handler {
    /**
     * Construct.
     *
     * @param Tournament_Fixture_Query_Interface $tournament_fixture Tournament fixture.
     * @param Tournament_Lookup_Interface        $tournament_lookup Tournament lookup.
     */
    public function __construct(
        private readonly Tournament_Fixture_Query_Interface $tournament_fixture,
        private readonly Tournament_Lookup_Interface $tournament_lookup
    ) {}

    /**
     * Handle.
     *
     * @param Get_Tournament_Winners_Query $query Query.
     *
     * @return Tournament_Winners_Result
     */
    public function handle( Get_Tournament_Winners_Query $query ): Tournament_Winners_Result {
        if ( ! $query->tournament_id ) {
            return Tournament_Winners_Result::error( Query_Error::TOURNAMENT_NOT_FOUND->value );
        }

        try {
            $tournament = $this->tournament_lookup->get_tournament( $query->tournament_id );
            $winners    = $this->tournament_fixture->get_winners_for_tournament( $tournament );
        } catch ( Tournament_Not_Found_Exception $e ) {
            return Tournament_Winners_Result::error( $e->getMessage() );
        }

        return new Tournament_Winners_Result(
            tournament: $tournament,
            winners: $winners,
            tab: 'winners',
            template: $query->template
        );
    }
}
