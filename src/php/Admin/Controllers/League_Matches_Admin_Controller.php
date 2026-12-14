<?php
declare( strict_types=1 );
/**
 * League Matches Admin Controller
 *
 * Handles view=matches on league screens.
 *
 * @package RacketManager
 * @subpackage Admin/Controllers
 */

namespace Racketmanager\Admin\Controllers;

use Racketmanager\Admin\View_Models\League_Matches_Page_View_Model;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\Event\Exceptions\Event_Not_Found_Exception;
use Racketmanager\Domain\Shared\Exceptions\Invalid_Status_Exception;
use Racketmanager\Domain\Season\Exceptions\Season_Not_Found_Exception;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Application\Competition\Ports\Event_Match_Reader_Interface;

/**
 * League matches admin page controller.
 */
final readonly class League_Matches_Admin_Controller {
    /**
     * Constructor.
     *
     * @param Event_Repository_Interface   $event_repository Event repository.
     * @param Event_Match_Reader_Interface $event_query_service Event query service.
     * @param Action_Guard_Interface       $action_guard Action guard.
     */
    public function __construct(
        private Event_Repository_Interface $event_repository,
        private Event_Match_Reader_Interface $event_query_service,
        private Action_Guard_Interface $action_guard,
    ) {
    }

    /**
     * @param array<string, mixed> $query Query parameters.
     * @param array<string, mixed> $post  Posted form data.
     *
     * @return array{view_model:League_Matches_Page_View_Model}
     *
     * @throws Event_Not_Found_Exception When the event is missing.
     * @throws Season_Not_Found_Exception When the season is missing.
     */
    public function matches_page( array $query, array $post ): array {
        unset( $post );

        $this->action_guard->assert_capability( 'edit_leagues' );

        $event_id = isset( $query['event_id'] ) ? intval( $query['event_id'] ) : 0;
        if ( ! $event_id ) {
            throw new Event_Not_Found_Exception( esc_html( __( 'Event not found', 'racketmanager' ) ) );
        }

        $event = $this->event_repository->find_by_id( $event_id );
        if ( ! $event instanceof Event ) {
            throw new Event_Not_Found_Exception( esc_html( __( 'Event not found', 'racketmanager' ) ) );
        }

        $seasons = $event->get_seasons();
        if ( empty( $seasons ) ) {
            throw new Season_Not_Found_Exception( esc_html( __( 'You need to add at least one season for the competition', 'racketmanager' ) ) );
        }

        $season = isset( $query['season'] ) && '' !== $query['season'] ? intval( $query['season'] ) : null;
        if ( null === $season ) {
            $current_season = $event->current_season['name'] ?? null;
            $season         = null !== $current_season ? intval( $current_season ) : intval( array_key_first( $seasons ) );
        }

        $season_names = array_map(
            static fn( $key, $s ): string => (string) ( is_array( $s ) ? ( $s['name'] ?? $key ) : $key ),
            array_keys( $seasons ),
            $seasons
        );
        if ( ! in_array( (string) $season, $season_names, true ) ) {
            throw new Season_Not_Found_Exception( esc_html( __( 'Season not found', 'racketmanager' ) ) );
        }

        $matches = $this->event_query_service->get_matches(
            $event,
            array(
                'event_id' => $event->id,
                'season'   => $season,
                'orderby'  => array(
                    'match_day' => 'ASC',
                    'date'      => 'ASC',
                    'home_team' => 'ASC',
                    'league_id' => 'ASC',
                ),
            )
        );

        $vm = new League_Matches_Page_View_Model(
            event: $event,
            season: (string) $season,
            matches: is_array( $matches ) ? $matches : array(),
            tab: 'matches',
        );

        return array(
            'view_model' => $vm,
        );
    }
}
