<?php
declare( strict_types=1 );

namespace Racketmanager\Admin\Controllers;

use Racketmanager\Admin\Presenters\Admin_Message_Mapper;
use Racketmanager\Admin\View_Models\Setup_Page_View_Model;
use Racketmanager\Domain\Competition\Exceptions\Competition_Not_Found_Exception;
use Racketmanager\Domain\Season\Exceptions\Season_Not_Found_Exception;
use Racketmanager\Application\Admin\Ports\League_Setup_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Lookup_Interface;

/**
 * Handles requests for the league setup administration screen.
 *
 * Validates the current user's administrative capability, dispatches submitted setup actions, and prepares either a redirect response with status data or a setup page view model for rendering. The controller resolves the requested competition and season from request data and raises domain exceptions when required context cannot be found.
 */
final readonly class League_Setup_Admin_Controller {

    /**
     * Initialises the service with dependencies required to guard actions and dispatch league setup actions.
     *
     * @param Competition_Lookup_Interface             $competition_lookup Competition lookup port.
     * @param Action_Guard_Interface                   $action_guard Guard used to validate whether actions are allowed.
     * @param League_Setup_Action_Dispatcher_Interface $league_setup_dispatcher Dispatcher used to handle league setup actions.
     *
     * @return void
     */
    public function __construct(
        private Competition_Lookup_Interface $competition_lookup,
        private Action_Guard_Interface $action_guard,
        private League_Setup_Action_Dispatcher_Interface $league_setup_dispatcher,
    ) {
    }

    /**
     * Sets up the league setup page by handling submitted actions or preparing the view model for display.
     *
     * @param array $query Query parameters used to identify the competition, season, and redirect context.
     * @param array $post Posted form data used to dispatch setup actions when an action or rank is submitted.
     *
     * @return array Response data containing either redirect and message details after handling an action, or a setup page view model.
     *
     * @throws Competition_Not_Found_Exception If the competition is not found.
     * @throws Season_Not_Found_Exception If the season is not found.
     */
    public function setup_page( array $query, array $post ): array {
        $this->action_guard->assert_capability( 'edit_matches' );

        if ( isset( $post['action'] ) || isset( $post['rank'] ) ) {
            $result = $this->league_setup_dispatcher->handle( $query, $post );

            $extra_args = array(
                'view' => 'setup',
            );
            if ( null !== $result->tab_override && '' !== $result->tab_override ) {
                $extra_args['tab'] = $result->tab_override;
            }
            $extra_args = array_merge( $extra_args, $result->query_params );

            $redirect = Admin_Redirect_Url_Builder::league_screen( $query, $extra_args );

            return array(
                'redirect'     => $redirect,
                'message'      => $result->message,
                'message_type' => Admin_Message_Mapper::to_legacy( $result->message_type ),
                'flash_data'   => $result->flash_data,
            );
        }

        $competition_id = isset( $query['competition_id'] ) ? intval( $query['competition_id'] ) : null;
        if ( ! $competition_id ) {
            throw new Competition_Not_Found_Exception( esc_html__( 'Competition not found', 'racketmanager' ) );
        }

        $competition = $this->competition_lookup->get_competition( $competition_id );

        $season = isset( $query['season'] ) ? intval( $query['season'] ) : null;
        if ( ! $season ) {
            throw new Season_Not_Found_Exception( esc_html__( 'Season is required', 'racketmanager' ) );
        }

        $current_season = $competition->get_season_by_name( (string) $season );
        if ( ! $current_season ) {
            throw new Season_Not_Found_Exception( esc_html__( 'Season not found', 'racketmanager' ) );
        }

        $vm = new Setup_Page_View_Model(
            competition: $competition,
            season: (string) $season,
            current_season: $current_season,
            event: null,
            league: null,
            match_count: 0,
        );

        return array(
            'view_model' => $vm,
        );
    }
}
