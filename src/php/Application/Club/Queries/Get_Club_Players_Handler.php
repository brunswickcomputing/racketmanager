<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Club\Queries;

use Racketmanager\Application\Club\DTOs\Club_Players_Result;
use Racketmanager\Application\Common\Query_Error;
use Racketmanager\Application\Club\Ports\Club_Query_Service_Interface;
use Racketmanager\Application\Club\Ports\Club_Authorization_Service_Interface;
use Racketmanager\Application\Player\Ports\Player_Reader_Interface;
use Racketmanager\Application\Player\Ports\Registration_Service_Interface;
use Racketmanager\Application\Ports\Option_Gateway_Interface;
use Racketmanager\Domain\Club\Exceptions\Club_Not_Found_Exception;
use Racketmanager\Domain\Player\Exceptions\Player_Not_Found_Exception;

/**
 * Handles the [club-players] query: the club's active roster, or a single club player.
 */
readonly class Get_Club_Players_Handler {
    /**
     * Initialises the service with required club, player, registration, and option gateway dependencies.
     *
     * @param Club_Query_Service_Interface         $club_service Club Query service.
     * @param Club_Authorization_Service_Interface $club_authorization_service Club Authorization service.
     * @param Player_Reader_Interface              $player_service Player service dependency.
     * @param Registration_Service_Interface       $registration_service Registration service dependency.
     * @param Option_Gateway_Interface             $option_gateway Option gateway dependency.
     *
     * @return void
     */
    public function __construct(
        private Club_Query_Service_Interface $club_service,
        private Club_Authorization_Service_Interface $club_authorization_service,
        private Player_Reader_Interface $player_service,
        private Registration_Service_Interface $registration_service,
        private Option_Gateway_Interface $option_gateway
    ) {}

    /**
     * Handles a club players query by retrieving the requested club, an optional player registration,
     * or the active registered players list, and returns the assembled result data.
     *
     * @param Get_Club_Players_Query $query Query containing the club name, optional player name, referrer, and template.
     *
     * @return Club_Players_Result Result containing club player data, display options, permissions, or an error message.
     * @throws Player_Not_Found_Exception If an error occurs during the query handling.
     */
    public function handle( Get_Club_Players_Query $query ): Club_Players_Result {
        $raw_players = [];
        $player      = null;
        $club_player = null;

        $display_options = (array) ( $this->option_gateway->get_option( 'racketmanager', [] )['display'] ?? [] );
        $use_wtn         = ! empty( $display_options['wtn'] );
        try {
            $club = $this->club_service->get_club_by_shortcode( $query->club_name );

            if ( ! empty( $query->player_name ) ) {
                $player = $this->player_service->get_player_by_name( $query->player_name );
                if ( ! $player ) {
                    throw new Player_Not_Found_Exception( Query_Error::PLAYER_NOT_FOUND->value );
                }
                $club_player = $this->registration_service->get_player_for_club( (int) $club->id, (int) $player->id );
                if ( ! $club_player ) {
                    throw new Player_Not_Found_Exception( Query_Error::PLAYER_NOT_FOUND->value );
                }
            } else {
                $raw_players = $this->registration_service->get_registered_players_list( 'active', null, (int) $club->id );
            }
        } catch ( Club_Not_Found_Exception | Player_Not_Found_Exception $e ) {
            return Club_Players_Result::error( $e->getMessage() );
        }

        return new Club_Players_Result(
            club: $club,
            player: $player,
            club_player: $club_player,
            raw_players: $raw_players,
            user_can_update: $this->club_authorization_service->can_user_update_players( (int) $club->get_id() ),
            display_opt: $display_options,
            use_wtn: $use_wtn,
            referrer: $query->referrer,
            template: $query->template
        );
    }
}
