<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Tournament\Queries;

use Racketmanager\Application\Common\Query_Error;
use Racketmanager\Application\Tournament\DTOs\Tournament_Overview_Result;
use Racketmanager\Application\Tournament\Ports\Tournament_Overview_Query_Interface;
use Racketmanager\Domain\Tournament\Exceptions\Tournament_Not_Found_Exception;

/**
 * Get Tournament Overview Handler.
 */
class Get_Tournament_Overview_Handler {
    /**
     * Construct.
     *
     * @param Tournament_Overview_Query_Interface $tournament_overview Tournament overview.
     */
    public function __construct(
        private readonly Tournament_Overview_Query_Interface $tournament_overview
    ) {}

    /**
     * Handle.
     *
     * @param Get_Tournament_Overview_Query $query Query.
     *
     * @return Tournament_Overview_Result
     */
    public function handle( Get_Tournament_Overview_Query $query ): Tournament_Overview_Result {
        if ( ! $query->tournament_id ) {
            return Tournament_Overview_Result::error( Query_Error::TOURNAMENT_NOT_FOUND->value );
        }

        try {
            $tournament = $this->tournament_overview->get_tournament_overview( $query->tournament_id );
        } catch ( Tournament_Not_Found_Exception $e ) {
            return Tournament_Overview_Result::error( $e->getMessage() );
        }

        return new Tournament_Overview_Result(
            tournament: $tournament,
            template: $query->template
        );
    }
}
