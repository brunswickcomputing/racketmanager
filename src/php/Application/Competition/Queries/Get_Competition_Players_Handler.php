<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Competition\Queries;

use Racketmanager\Application\Common\Query_Error;
use Racketmanager\Application\Competition\DTOs\Competition_Players_Result;
use Racketmanager\Application\Competition\Ports\Competition_Season_Service_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Lookup_Interface;
use Racketmanager\Application\Player\Ports\Player_Query_Service_Interface;
use Racketmanager\Application\Player\Ports\Player_Competition_Roster_Interface;
use Racketmanager\Application\Player\Ports\Player_Stats_Service_Interface;
use Racketmanager\Domain\Shared\Seo_Slug;
use Racketmanager\Domain\Competition\Exceptions\Competition_Not_Found_Exception;
use Racketmanager\Domain\Player\Exceptions\Player_Not_Found_Exception;
use Racketmanager\Domain\Player\Player_Index_Util;
use function asort;
use function is_numeric;

/**
 * Handler for resolving [competition-players] shortcode data into a view model.
 */
readonly class Get_Competition_Players_Handler {
    /**
     * Initialises the service with required competition, player, statistics, and season dependencies.
     *
     * @param Competition_Lookup_Interface         $competition_lookup Competition lookup port.
     * @param Player_Competition_Roster_Interface  $player_service Player service dependency.
     * @param Player_Query_Service_Interface       $player_query_service Player query service dependency.
     * @param Player_Stats_Service_Interface       $player_stats_service Player statistics service dependency.
     * @param Competition_Season_Service_Interface $competition_season_service Competition season service dependency.
     *
     * @return void
     */
    public function __construct(
        private Competition_Lookup_Interface $competition_lookup,
        private Player_Competition_Roster_Interface $player_service,
        private Player_Query_Service_Interface $player_query_service,
        private Player_Stats_Service_Interface $player_stats_service,
        private Competition_Season_Service_Interface $competition_season_service
    ) {}

    /**
     * Handles a competition players query and returns the resolved competition players result.
     *
     * @param Get_Competition_Players_Query $query Query containing competition, season, player, and template criteria.
     *
     * @return Competition_Players_Result Result containing competition player data, selected player details, template name, or an error state.
     */
    public function handle( Get_Competition_Players_Query $query ): Competition_Players_Result {
        $comp_id = $query->competition_id ?? $query->competition_name;
        if ( null === $comp_id || '' === $comp_id ) {
            return Competition_Players_Result::error( Query_Error::COMPETITION_NOT_FOUND->value );
        }

        if ( is_string( $comp_id ) ) {
            $comp_id = Seo_Slug::decode( $comp_id );
        }

        try {
            $competition = $this->competition_lookup->get_by_id( $comp_id );
        } catch ( Competition_Not_Found_Exception $e ) {
            return Competition_Players_Result::error( $e->getMessage() );
        }

        $this->competition_season_service->resolve_current_season( $competition, (string) ( $query->season ?? '' ) );

        $season_str = isset( $competition->current_season['name'] ) ? (string) $competition->current_season['name'] : null;
        $competition->set_players( [] );
        $player = null;

        if ( ! empty( $query->player_identifier ) ) {
            $player_identifier = Seo_Slug::decode( $query->player_identifier );
            try {
                if ( is_numeric( $player_identifier ) ) {
                    $player = $this->player_service->get_player( (int) $player_identifier );
                } else {
                    $player = $this->player_service->get_player_by_name( $player_identifier );
                }
            } catch ( Player_Not_Found_Exception ) {
                $player = null;
            }

            if ( $player ) {
                $matches = $this->player_query_service->get_matches( $player, $competition, $season_str, 'competition' );
                asort( $matches );
                $player->set_matches( $matches );
                $player->set_stats( $this->player_stats_service->get_stats( $player ) );
                $competition->set_player( $player );
            } else {
                return Competition_Players_Result::error( Query_Error::PLAYER_NOT_FOUND->value );
            }
        } else {
            $players = $this->player_service->get_players_for_competition( (int) $competition->get_id(), $season_str );
            $competition->set_players( Player_Index_Util::group_by_initial( $players ) );
        }

        $template = '' !== $query->template ? 'players-' . $query->template : 'players';

        return new Competition_Players_Result(
            competition: $competition,
            player: $player,
            players: $competition->players ?? [],
            raw_matches: $player->matches ?? [],
            template: $template
        );
    }
}
