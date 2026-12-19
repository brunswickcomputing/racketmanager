<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Competition\Queries;

use Racketmanager\Application\Common\Query_Label;
use Racketmanager\Application\Common\Query_Error;
use Racketmanager\Application\Competition\DTOs\Competitions_List_Result;
use Racketmanager\Application\Competition\Ports\Competition_Finder_Interface;
use Racketmanager\Application\Player\Ports\Player_Query_Service_Interface;
use Racketmanager\Application\Player\Ports\Player_Reader_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Finder_Interface;
use Racketmanager\Domain\Shared\Seo_Slug;
use Racketmanager\Domain\Player\Exceptions\Player_Not_Found_Exception;

/**
 * Handles retrieval of competition lists for presentation.
 *
 * Coordinates competition, tournament, player, and player-query services to
 * resolve requested competition criteria, apply optional user-specific context,
 * and produce a list result suitable for rendering competition overview pages.
 */
readonly class Get_Competitions_Handler {
    /**
     * Initialises the service with required competition, tournament, player, and player query services.
     *
     * @param Competition_Finder_Interface   $competition_finder Competition finder port.
     * @param Tournament_Finder_Interface    $tournament_finder Tournament finder port.
     * @param Player_Reader_Interface        $player_service Player service dependency.
     * @param Player_Query_Service_Interface $player_query_service Player query service dependency.
     *
     * @return void
     */
    public function __construct(
        private Competition_Finder_Interface $competition_finder,
        private Tournament_Finder_Interface $tournament_finder,
        private Player_Reader_Interface $player_service,
        private Player_Query_Service_Interface $player_query_service
    ) {}

    /**
     * Handles a request to retrieve competitions for the specified query criteria.
     *
     * Decodes the requested competition type, applies optional age group filtering,
     * resolves the current player when a user ID is provided, and returns matching
     * competitions along with any competitions associated with that player.
     *
     * @param Get_Competitions_Query $query Query containing the competition type, optional age group, and optional user ID.
     *
     * @return Competitions_List_Result Result containing the competitions list, user-specific competitions, display type, competition type, and template, or an error result when the competition type is not set.
     */
    public function handle( Get_Competitions_Query $query ): Competitions_List_Result {
        if ( ! $query->type ) {
            return Competitions_List_Result::error( Query_Error::COMPETITION_TYPE_NOT_SET->value );
        }

        $type = Seo_Slug::decode( $query->type );
        $args = [ 'type' => $type ];
        if ( $query->age_group ) {
            $args['age_group'] = $query->age_group;
        }
        $player = null;
        if ( $query->user_id ) {
            try {
                $player = $this->player_service->get_player( $query->user_id );
            } catch ( Player_Not_Found_Exception ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
                // A WordPress user need not have a player record.
            }
        }

        $user_competitions = [];
        if ( 'tournament' === $type ) {
            $args['orderby'] = [ 'date_end' => 'DESC' ];
            $competitions    = $this->tournament_finder->get_tournaments( $args );
            foreach ( $competitions as $competition ) {
                $competition->set_type( $type );
            }
            if ( $player ) {
                $user_competitions = $this->tournament_finder->get_tournaments_for_player( $player->get_id() );
            }
        } else {
            $competitions      = $this->competition_finder->get_by_criteria( $args );
            $user_competitions = $player ? $this->player_query_service->get_competitions( $player, $args ) : [];
        }

        $competition_type = match ( $type ) {
            'league'     => Query_Label::LEAGUES->value,
            'cup'        => Query_Label::CUPS->value,
            'tournament' => Query_Label::TOURNAMENTS->value,
            default      => Query_Label::COMPETITIONS->value,
        };

        return new Competitions_List_Result(
            competitions: $competitions,
            user_competitions: $user_competitions,
            type: $competition_type,
            competition_type: $type,
            template: 'competitions'
        );
    }
}
