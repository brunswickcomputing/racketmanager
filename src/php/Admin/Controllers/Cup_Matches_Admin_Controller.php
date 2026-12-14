<?php
declare( strict_types=1 );

namespace Racketmanager\Admin\Controllers;

use Racketmanager\Admin\Presenters\Admin_Message_Mapper;
use Racketmanager\Admin\View_Models\Tournament_Fixtures_Page_View_Model;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Application\Admin\DTO\Admin_Message_Type;
use Racketmanager\Application\Tournament\DTO\Draw_Action_Request_DTO;
use Racketmanager\Application\Admin\DTO\Championship\Draw_Action_Response_DTO;
use Racketmanager\Domain\Competition\Exceptions\Competition_Not_Found_Exception;
use Racketmanager\Domain\Shared\Exceptions\Invalid_Status_Exception;
use Racketmanager\Domain\League\Exceptions\League_Not_Found_Exception;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Infrastructure\Wordpress\Request\Http_Request_Interface;
use Racketmanager\Application\Admin\Ports\Draw_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Domain\Competition\Final_Round_Lookup;
use Racketmanager\Application\League\Ports\League_Query_Service_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Lookup_Interface;

/**
 * Handles the WordPress admin cup matches screen.
 *
 * Coordinates permission checks, draw action processing, redirect responses,
 * competition and league lookup, finals match loading, and construction of the
 * fixtures page view model for cup competitions.
 */
final readonly class Cup_Matches_Admin_Controller {

    /**
     * Initialises the service with required competition, league, draw action, and guard dependencies.
     *
     * @param Competition_Lookup_Interface     $competition_lookup Competition lookup port.
     * @param League_Repository_Interface      $league_repository Repository for league persistence operations.
     * @param League_Query_Service_Interface   $league_query_service Service for querying league data.
     * @param Draw_Action_Dispatcher_Interface $draw_action_dispatcher Dispatcher for draw-related actions.
     * @param Action_Guard_Interface           $action_guard Guard for validating whether actions are allowed.
     * @param Http_Request_Interface           $request Request source used to detect HTTP method.
     *
     * @return void
     */
    public function __construct(
        private Competition_Lookup_Interface $competition_lookup,
        private League_Repository_Interface $league_repository,
        private League_Query_Service_Interface $league_query_service,
        private Draw_Action_Dispatcher_Interface $draw_action_dispatcher,
        private Action_Guard_Interface $action_guard,
        private Http_Request_Interface $request,
    ) {
    }

    /**
     * Handles the matches administration page request, including draw actions submitted by POST and preparation of the fixtures view model.
     *
     * @param array $query Query parameters used to identify the competition, league, season, final round, and navigation state.
     * @param array $post Posted form data used when processing draw or match-related actions.
     *
     * @return array Response data containing either redirect and message details after a handled action, or a view model for rendering the matches page.
     * @throws Competition_Not_Found_Exception When the competition cannot be found.
     * @throws League_Not_Found_Exception When the league cannot be found.
     */
    public function matches_page( array $query, array $post ): array {
        $this->action_guard->assert_capability( 'edit_matches' );

        $is_post = $this->request->is_post();

        if ( $is_post ) {
            $league_id = isset( $query['league_id'] ) ? intval( $query['league_id'] ) : ( isset( $query['league'] ) ? intval( $query['league'] ) : ( isset( $post['league_id'] ) ? intval( $post['league_id'] ) : null ) );
            $season    = isset( $post['season'] ) ? sanitize_text_field( wp_unslash( strval( $post['season'] ) ) ) : ( isset( $query['season'] ) ? sanitize_text_field( wp_unslash( strval( $query['season'] ) ) ) : null );

            $dto = new Draw_Action_Request_DTO(
                tournament_id: 0,
                league_id: $league_id ?? 0,
                season: $season,
                post: $post
            );

            try {
                $response = $this->draw_action_dispatcher->handle( $dto );
            } catch ( Invalid_Status_Exception $e ) {
                $response = new Draw_Action_Response_DTO(
                    message: $e->getMessage(),
                    message_type: Admin_Message_Type::ERROR
                );
            }

            if ( $response->is_handled() ) {
                $extra_args = array();
                if ( null !== $response->tab_override && '' !== $response->tab_override ) {
                    $extra_args['tab'] = $response->tab_override;
                }

                $redirect = Admin_Redirect_Url_Builder::cup_screen( $query, $extra_args );

                return array(
                    'redirect'     => $redirect,
                    'message'      => $response->message,
                    'message_type' => Admin_Message_Mapper::to_legacy( $response->message_type ),
                );
            }
        }

        $season         = isset( $query['season'] ) ? intval( $query['season'] ) : null;
        $competition_id = isset( $query['competition_id'] ) ? intval( $query['competition_id'] ) : null;
        $league_id      = isset( $query['league_id'] ) ? intval( $query['league_id'] ) : ( isset( $query['league'] ) ? intval( $query['league'] ) : null );
        $final_key      = isset( $query['final'] ) ? sanitize_text_field( wp_unslash( strval( $query['final'] ) ) ) : null;

        if ( ! $competition_id ) {
            throw new Competition_Not_Found_Exception( esc_html__( 'Competition not found', 'racketmanager' ) );
        }

        try {
            $competition = $this->competition_lookup->get_competition( $competition_id );
        } catch ( Competition_Not_Found_Exception $e ) {
            throw new Competition_Not_Found_Exception( esc_html( $e->getMessage() ) );
        }

        if ( ! $league_id ) {
            throw new League_Not_Found_Exception( esc_html__( 'League not found', 'racketmanager' ) );
        }

        $league = $this->league_repository->find_by_id( $league_id );
        if ( ! $league instanceof League ) {
            throw new League_Not_Found_Exception( esc_html__( 'League not found', 'racketmanager' ) );
        }

        $is_finals       = false;
        $single_cup_game = false;
        $bulk            = false;
        $mode            = 'add';
        $edit            = false;
        $matches         = array();
        $teams           = array();
        $form_title      = '';
        $submit_title    = '';
        $max_matches     = 0;

        if ( $final_key ) {
            $is_finals = true;
            $mode      = 'edit';
            $edit      = true;

            $final       = $league->championship?->get_finals( $final_key );
            $max_matches = is_array( $final ) && isset( $final['num_matches'] ) ? (int) $final['num_matches'] : 0;

            /* translators: %s: round name */
            $form_title = sprintf( __( 'Edit Matches - %s', 'racketmanager' ), Final_Round_Lookup::name( (string) $final_key, '__' ) );
            $match_args = array(
                'final'   => $final_key,
                'orderby' => array(
                    'id' => 'ASC',
                ),
            );
            if ( 'final' !== $final_key && ! empty( $league->current_season['home_away'] ) && 'true' === $league->current_season['home_away'] ) {
                $match_args['leg'] = 1;
            }
            $matches_result = $this->league_query_service->get_matches( $league, $match_args );
            $matches        = is_array( $matches_result ) ? $matches_result : array();
            $teams_result   = $league->championship?->get_final_teams( $final_key );
            $teams          = is_array( $teams_result ) ? $teams_result : array();
            $submit_title   = $form_title;
        }

        $vm = new Tournament_Fixtures_Page_View_Model(
            league: $league,
            tournament: $competition,
            competition: $competition,
            season: (string) $season,
            form_title: $form_title,
            submit_title: $submit_title,
            fixtures: $matches,
            edit: $edit,
            bulk: $bulk,
            is_finals: $is_finals,
            mode: $mode,
            teams: $teams,
            single_cup_game: $single_cup_game,
            max_fixtures: $max_matches,
            final_key: (string) ( $final_key ?? '' ),
            home_title: '',
            away_title: '',
            match_day: null,
        );

        return array(
            'view_model' => $vm,
        );
    }
}
