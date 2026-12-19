<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Tournament\Queries;

use Racketmanager\Application\Common\Query_Label;
use Racketmanager\Application\Common\Query_Error;
use Racketmanager\Application\Tournament\DTOs\Tournament_Withdrawal_Result;
use Racketmanager\Application\Tournament\Ports\Tournament_Player_Query_Interface;
use Racketmanager\Domain\Player\Exceptions\Player_Not_Found_Exception;
use Racketmanager\Domain\Tournament\Exceptions\Tournament_Not_Found_Exception;

/**
 * Get Tournament Withdrawal Handler.
 */
class Get_Tournament_Withdrawal_Handler {
    /**
     * Construct.
     *
     * @param Tournament_Player_Query_Interface $tournament_player Tournament player.
     */
    public function __construct(
        private readonly Tournament_Player_Query_Interface $tournament_player
    ) {}

    /**
     * Handle.
     *
     * @param Get_Tournament_Withdrawal_Query $query Query.
     *
     * @return Tournament_Withdrawal_Result
     */
    public function handle( Get_Tournament_Withdrawal_Query $query ): Tournament_Withdrawal_Result {
        $tournament_id = is_numeric( $query->tournament_id ) ? (int) $query->tournament_id : null;
        $player_id     = is_numeric( $query->player_id ) ? (int) $query->player_id : null;
        $modal         = $query->modal;
        $msg           = null;

        if ( ! $tournament_id ) {
            return Tournament_Withdrawal_Result::error( Query_Error::TOURNAMENT_ID_NOT_FOUND->value, 'modal' );
        }

        try {
            $tournament_entries = $this->tournament_player->get_tournament_event_entry_details_for_player( $player_id, $tournament_id );
        } catch ( Tournament_Not_Found_Exception | Player_Not_Found_Exception $e ) {
            return Tournament_Withdrawal_Result::error( $e->getMessage(), 'modal' );
        }

        if ( empty( $tournament_entries ) ) {
            $msg = Query_Label::NOT_ENTERED_INTO_ANY_EVENT->value;
        }

        return new Tournament_Withdrawal_Result(
            tournament_id: $query->tournament_id,
            player_id: $query->player_id,
            modal: $modal,
            msg: $msg,
            events_entered: $tournament_entries
        );
    }
}
