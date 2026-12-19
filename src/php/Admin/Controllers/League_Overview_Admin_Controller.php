<?php
declare( strict_types=1 );

namespace Racketmanager\Admin\Controllers;

use Racketmanager\Admin\Presenters\Admin_Entry_Link_Presenter;
use Racketmanager\Admin\Presenters\Admin_Message_Mapper;
use Racketmanager\Admin\View_Models\League_Overview_Page_View_Model;
use Racketmanager\Infrastructure\Wordpress\Messages\Competition_Message_Lookup;
use Racketmanager\Domain\Competition\Exceptions\Competition_Not_Found_Exception;
use Racketmanager\Domain\Season\Exceptions\Season_Not_Found_Exception;
use Racketmanager\Application\Admin\Ports\League_Contact_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Event_Query_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Lookup_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Overview_Query_Interface;

/**
 * Coordinates the league overview administration workflow.
 *
 * Handles permission checks, optional contact-team actions, competition and season
 * resolution, and preparation of the league overview page view model for the admin
 * interface. Returns either data required to render the overview screen or redirect
 * and message details after processing an administrative action.
 */
final readonly class League_Overview_Admin_Controller {

    /**
     * Initialises the service with required competition, guard, presentation, and dispatch dependencies.
     *
     * @param Competition_Event_Query_Interface          $competition_event Competition event port.
     * @param Competition_Lookup_Interface               $competition_lookup Competition lookup port.
     * @param Competition_Overview_Query_Interface       $competition_overview Competition overview port.
     * @param Action_Guard_Interface                     $action_guard Action guard dependency.
     * @param Admin_Entry_Link_Presenter                 $entry_link_presenter Admin entry link presenter dependency.
     * @param League_Contact_Action_Dispatcher_Interface $league_contact_dispatcher League contact action dispatcher dependency.
     *
     * @return void
     */
    public function __construct(
        private Competition_Event_Query_Interface $competition_event,
        private Competition_Lookup_Interface $competition_lookup,
        private Competition_Overview_Query_Interface $competition_overview,
        private Action_Guard_Interface $action_guard,
        private Admin_Entry_Link_Presenter $entry_link_presenter,
        private League_Contact_Action_Dispatcher_Interface $league_contact_dispatcher,
    ) {
    }

    /**
     * Builds the competition overview page response, handling league contact submissions when posted.
     *
     * @param array $query Request query data used to resolve the competition and season.
     * @param array $post Submitted form data used for league contact actions.
     *
     * @return array Response data containing either redirect and message details or the overview page view model.
     *
     * @throws Competition_Not_Found_Exception When the requested competition cannot be resolved.
     * @throws Season_Not_Found_Exception When the requested season is missing or invalid.
     */
    public function overview_page( array $query, array $post ): array {
        $this->action_guard->assert_capability( 'edit_leagues' );

        if ( isset( $post['contactTeam'] ) ) {
            $result = $this->league_contact_dispatcher->handle( $post );

            $redirect = Admin_Redirect_Url_Builder::league_screen( $query );

            return array(
                'redirect'     => $redirect,
                'message'      => $result->message,
                'message_type' => Admin_Message_Mapper::to_legacy( $result->message_type ),
            );
        }

        $competition_id = isset( $query['competition_id'] ) ? intval( $query['competition_id'] ) : null;
        if ( ! $competition_id ) {
            throw new Competition_Not_Found_Exception( esc_html( Competition_Message_Lookup::competition_not_found() ) );
        }

        try {
            $competition = $this->competition_lookup->get_competition( $competition_id );
        } catch ( Competition_Not_Found_Exception $e ) {
            throw new Competition_Not_Found_Exception( esc_html( $e->getMessage() ) );
        }

        $season  = isset( $query['season'] ) ? sanitize_text_field( wp_unslash( strval( $query['season'] ) ) ) : null;
        $seasons = $competition->get_seasons();

        if ( empty( $season ) || ( ! empty( $seasons ) && empty( $seasons[ $season ] ) && ! in_array( $season, $seasons, true ) ) ) {
            throw new Season_Not_Found_Exception( esc_html( Competition_Message_Lookup::season_not_found() ) );
        }

        $competition_overview = $this->competition_overview->get_competition_overview( $competition_id, (int) $season );
        $competition_events   = $this->competition_event->get_events_with_details_for_competition( $competition_id, (string) $season );
        $tab                  = 'overview';

        try {
            $current_season_data = $competition->get_season_by_name( (string) $season );
        } catch ( Season_Not_Found_Exception $e ) {
            throw new Season_Not_Found_Exception( esc_html( $e->getMessage() ) );
        }
        $current_season = (object) ( $current_season_data ?? array() );

        if ( isset( $current_season->date_closing ) && $current_season->date_closing <= gmdate( 'Y-m-d' ) ) {
            $current_season->is_active = true;
        } else {
            $current_season->is_active = false;
        }
        $current_season->is_open = false;
        $current_season->entries = $this->competition_overview->get_clubs_for_competition( $competition_id, (int) $season );

        $entry_urls = $this->entry_link_presenter->club_entry_urls(
            $competition,
            (string) $season,
            $current_season->entries
        );

        $vm = new League_Overview_Page_View_Model(
            competition: $competition,
            season: (string) $season,
            competition_overview: $competition_overview,
            competition_events: $competition_events,
            current_season: $current_season,
            entry_urls: $entry_urls,
            tab: $tab,
        );

        return array(
            'view_model' => $vm,
        );
    }
}
