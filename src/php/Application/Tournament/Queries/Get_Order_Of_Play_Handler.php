<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Tournament\Queries;

use Racketmanager\Application\Common\Query_Error;
use Racketmanager\Application\Fixture\Queries\Get_Fixture_Presentation_Row_Handler;
use Racketmanager\Application\Tournament\DTOs\Order_Of_Play_Result;
use Racketmanager\Application\Tournament\Ports\Tournament_Lookup_Interface;
use Racketmanager\Domain\Tournament\Exceptions\Tournament_Not_Found_Exception;
use Racketmanager\Domain\Competition\Ports\Competition_Repository_Interface;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;

/**
 * Get Order Of Play Handler.
 */
class Get_Order_Of_Play_Handler {

    /**
     * Construct.
     *
     * @param Tournament_Lookup_Interface          $tournament_lookup Tournament lookup.
     * @param Competition_Repository_Interface     $competition_repository Competition repository.
     * @param Fixture_Repository_Interface         $fixture_repository Fixture repository.
     * @param Get_Fixture_Presentation_Row_Handler $fixture_row_handler Fixture row assembler.
     */
    public function __construct(
        private readonly Tournament_Lookup_Interface $tournament_lookup,
        private readonly Competition_Repository_Interface $competition_repository,
        private readonly Fixture_Repository_Interface $fixture_repository,
        private readonly Get_Fixture_Presentation_Row_Handler $fixture_row_handler
    ) {
    }

    /**
     * Handle.
     *
     * @param Get_Order_Of_Play_Query $query Query.
     *
     * @return Order_Of_Play_Result
     */
    public function handle( Get_Order_Of_Play_Query $query ): Order_Of_Play_Result {
        $tournament_id  = $query->tournament_id;
        $competition_id = $query->competition_id;
        $season         = $query->season;
        $finals_order   = [];

        if ( $tournament_id ) {
            try {
                $tournament   = $this->tournament_lookup->get_tournament( $tournament_id );
                $finals_order = $tournament->get_order_of_play();
            } catch ( Tournament_Not_Found_Exception $e ) {
                return Order_Of_Play_Result::error( $e->getMessage() );
            }
        } elseif ( $competition_id ) {
            $competition = $this->competition_repository->find_by_id( (int) $competition_id );
            if ( $competition ) {
                if ( $season ) {
                    $competition_season = $competition->get_season_by_name( $season );
                    if ( $competition_season ) {
                        $finals_order = $competition_season['orderofplay'] ?? [];
                    } else {
                        return Order_Of_Play_Result::error( Query_Error::SEASON_NOT_FOUND_FOR_COMPETITION->value );
                    }
                } else {
                    return Order_Of_Play_Result::error( Query_Error::SEASON_NOT_FOUND->value );
                }
            } else {
                return Order_Of_Play_Result::error( Query_Error::COMPETITION_NOT_FOUND->value );
            }
        } else {
            return Order_Of_Play_Result::error( Query_Error::COMPETITION_NOT_FOUND->value );
        }

        $fixtures = [];
        foreach ( $finals_order as $final_courts ) {
            $match_ids = $final_courts['matches'] ?? $final_courts['fixtures'] ?? [];
            foreach ( $match_ids as $match_id ) {
                if ( ! $match_id || isset( $fixtures[ (int) $match_id ] ) ) {
                    continue;
                }
                $fixture = $this->fixture_repository->find_by_id( (int) $match_id );
                if ( $fixture ) {
                    $fixtures[ (int) $match_id ] = $this->fixture_row_handler->handle( $fixture, false, false, false, null, false );
                }
            }
        }

        return new Order_Of_Play_Result(
            finals_order: $finals_order,
            template: $query->template,
            fixtures: $fixtures
        );
    }
}
