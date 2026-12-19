<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Tournament\Queries;

use Racketmanager\Application\Common\Query_Error;
use Racketmanager\Application\Tournament\DTOs\Tournament_Draws_Result;
use Racketmanager\Application\Tournament\Ports\Tournament_Draw_Query_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Event_Query_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Lookup_Interface;
use Racketmanager\Domain\Event\Exceptions\Event_Not_Found_Exception;
use Racketmanager\Domain\Tournament\Exceptions\Tournament_Not_Found_Exception;

/**
 * Get Tournament Draws Handler.
 */
class Get_Tournament_Draws_Handler {
    /**
     * Construct.
     *
     * @param Tournament_Draw_Query_Interface  $tournament_draw Tournament draw.
     * @param Tournament_Event_Query_Interface $tournament_event Tournament event.
     * @param Tournament_Lookup_Interface      $tournament_lookup Tournament lookup.
     */
    public function __construct(
        private readonly Tournament_Draw_Query_Interface $tournament_draw,
        private readonly Tournament_Event_Query_Interface $tournament_event,
        private readonly Tournament_Lookup_Interface $tournament_lookup
    ) {}

    /**
     * Handle.
     *
     * @param Get_Tournament_Draws_Query $query Query.
     *
     * @return Tournament_Draws_Result
     */
    public function handle( Get_Tournament_Draws_Query $query ): Tournament_Draws_Result {
        if ( ! $query->tournament_id ) {
            return Tournament_Draws_Result::error( Query_Error::TOURNAMENT_NOT_FOUND->value );
        }

        try {
            $tournament = $this->tournament_lookup->get_tournament( $query->tournament_id );
        } catch ( Tournament_Not_Found_Exception $e ) {
            return Tournament_Draws_Result::error( $e->getMessage() );
        }

        if ( $query->draw_id ) {
            try {
                $draw = $this->tournament_draw->get_draw_details_for_tournament( $tournament, $query->draw_id );
            } catch ( Event_Not_Found_Exception $e ) {
                return Tournament_Draws_Result::error( $e->getMessage() );
            }

            return new Tournament_Draws_Result(
                tournament: $tournament,
                draw: $draw,
                tab: 'draws'
            );
        }

        return new Tournament_Draws_Result(
            tournament: $tournament,
            draws: $this->tournament_event->get_events_with_details_for_tournament( $query->tournament_id ),
            tab: 'draws'
        );
    }
}
