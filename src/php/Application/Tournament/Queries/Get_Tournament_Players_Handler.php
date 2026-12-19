<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Tournament\Queries;

use Racketmanager\Application\Common\Query_Error;
use Racketmanager\Application\Tournament\DTOs\Tournament_Players_Result;
use Racketmanager\Application\Tournament\Ports\Tournament_Lookup_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Player_Query_Interface;
use Racketmanager\Domain\Player\Exceptions\Player_Not_Found_Exception;
use Racketmanager\Domain\Tournament\Exceptions\Tournament_Entry_Not_Found_Exception;
use Racketmanager\Domain\Tournament\Exceptions\Tournament_Not_Found_Exception;

/**
 * Get Tournament Players Handler.
 */
class Get_Tournament_Players_Handler {
    /**
     * Construct.
     *
     * @param Tournament_Lookup_Interface       $tournament_lookup Tournament lookup.
     * @param Tournament_Player_Query_Interface $tournament_player Tournament player.
     */
    public function __construct(
        private readonly Tournament_Lookup_Interface $tournament_lookup,
        private readonly Tournament_Player_Query_Interface $tournament_player
    ) {}

    /**
     * Handle.
     *
     * @param Get_Tournament_Players_Query $query Query.
     *
     * @return Tournament_Players_Result
     */
    public function handle( Get_Tournament_Players_Query $query ): Tournament_Players_Result {
        if ( ! $query->tournament_id ) {
            return Tournament_Players_Result::error( Query_Error::TOURNAMENT_NOT_FOUND->value );
        }

        try {
            $tournament = $this->tournament_lookup->get_tournament( $query->tournament_id );
        } catch ( Tournament_Not_Found_Exception $e ) {
            return Tournament_Players_Result::error( $e->getMessage() );
        }

        if ( $query->player_id ) {
            try {
                $tournament_player = $this->tournament_player->get_player_details_for_tournament( $tournament, $query->player_id );
            } catch ( Player_Not_Found_Exception | Tournament_Entry_Not_Found_Exception $e ) {
                return Tournament_Players_Result::error( $e->getMessage() );
            }

            return new Tournament_Players_Result(
                tournament: $tournament,
                player: $tournament_player,
                tab: 'players'
            );
        }

        $tournament_players = $this->tournament_player->get_players_for_tournament( $tournament->get_id() ) ?? [];

        return new Tournament_Players_Result(
            tournament: $tournament,
            players: $tournament_players,
            tab: 'players'
        );
    }
}
