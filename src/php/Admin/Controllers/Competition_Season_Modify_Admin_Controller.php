<?php
declare( strict_types=1 );

namespace Racketmanager\Admin\Controllers;

use Racketmanager\Admin\Presenters\Admin_Competition_Page_Presenter;
use Racketmanager\Admin\Presenters\Admin_Message_Mapper;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Domain\Competition\Exceptions\Competition_Not_Found_Exception;
use Racketmanager\Domain\Season\Exceptions\Season_Not_Found_Exception;
use Racketmanager\Application\Admin\Ports\Admin_Message_Service_Interface;
use Racketmanager\Application\Admin\Ports\Competition_Season_Action_Dispatcher_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Lookup_Interface;
use Throwable;

/**
 * Handles admin requests for creating and editing competition seasons.
 *
 * The controller enforces season-editing permissions, delegates submitted changes to the season action dispatcher, and returns either a redirect payload or a view model for rendering the season form.
 */
final readonly class Competition_Season_Modify_Admin_Controller {

    /**
     * Initialises the competition administration controller with its required services.
     *
     * @param Competition_Lookup_Interface                   $competition_lookup Competition lookup port.
     * @param Competition_Season_Action_Dispatcher_Interface $competition_season_action_dispatcher Dispatcher for competition season actions.
     * @param Action_Guard_Interface                         $action_guard Guard for authorizing or validating actions.
     * @param Admin_Competition_Page_Presenter               $pages Presenter for competition administration pages.
     * @param Admin_Message_Service_Interface|null           $message_service Optional message service for inspecting flash messages.
     *
     * @return void
     */
    public function __construct(
        private Competition_Lookup_Interface $competition_lookup,
        private Competition_Season_Action_Dispatcher_Interface $competition_season_action_dispatcher,
        private Action_Guard_Interface $action_guard,
        private Admin_Competition_Page_Presenter $pages,
        private ?Admin_Message_Service_Interface $message_service = null,
    ) {
    }

    /**
     * Builds the season add/edit page response or processes a submitted season mutation.
     *
     * When a season form is submitted, this method delegates the mutation to the action dispatcher and returns a redirect payload with flash data; otherwise it validates the requested competition and season before creating the view model.
     *
     * @param array<string, mixed> $query Request query parameters used to identify the competition, season, and active tab.
     * @param array<string, mixed> $post Submitted form data, including add or edit season actions when present.
     * @param array<string, mixed> $flash_data Flash data to pass through to the season page presenter.
     *
     * @return array{redirect?: string, message?: string, message_type?: string, flash_data?: array<string, mixed>, view_model?: mixed} Page response data or redirect response data.
     *
     * @throws Competition_Not_Found_Exception When the competition identifier is missing or the competition cannot be found.
     * @throws Season_Not_Found_Exception | Throwable When edit mode is requested but the season cannot be found for the competition.
     */
    public function season_modify_page( array $query, array $post, array $flash_data = array() ): array {
        $this->action_guard->assert_capability( 'edit_seasons' );

        if ( isset( $post['addSeason'] ) || isset( $post['editSeason'] ) ) {
            $result = $this->competition_season_action_dispatcher->handle( $query, $post );

            $extra_args = array(
                'view' => 'modify',
            );
            if ( null !== $result->tab_override && '' !== $result->tab_override ) {
                $extra_args['tab'] = $result->tab_override;
            }
            $extra_args = array_merge( $extra_args, $result->query_params );

            $redirect = Admin_Redirect_Url_Builder::competition_screen( $query, $extra_args, fn (): string => $this->competition_type_hint( $query ) );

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

        $competition = $this->competition_lookup->get_by_id( $competition_id );
        if ( ! $competition ) {
            throw new Competition_Not_Found_Exception( esc_html__( 'Competition not found', 'racketmanager' ) );
        }

        $season    = isset( $query['season'] ) ? sanitize_text_field( wp_unslash( strval( $query['season'] ) ) ) : null;
        $edit_mode = ( null !== $season && '' !== $season );

        if ( $edit_mode ) {
            $seasons = $competition->get_seasons();
            if ( empty( $seasons ) ) {
                throw new Season_Not_Found_Exception( esc_html__( 'No seasons found', 'racketmanager' ) );
            }
            if ( empty( $seasons[ $season ] ) && ! $competition->get_season_by_name( $season ) ) {
                throw new Season_Not_Found_Exception( esc_html__( 'Season not found', 'racketmanager' ) );
            }
            if ( ! $competition->get_season_by_name( $season ) ) {
                throw new Season_Not_Found_Exception( esc_html__( 'Season not found for competition', 'racketmanager' ) );
            }
        }

        $vm = $this->pages->season( $competition, $season, $edit_mode, $flash_data );

        $result = array(
            'view_model' => $vm,
        );

        $has_flash_message = ( null !== $this->message_service && $this->message_service->has_message() );

        if ( ! $edit_mode && empty( $flash_data['errors'] ) && empty( $flash_data['message'] ) && ! $has_flash_message ) {
            $result['message']      = __( 'New season', 'racketmanager' );
            $result['message_type'] = 'info';
        }

        return $result;
    }

    /**
     * Competition type used to choose the redirect page when the request names none.
     *
     * @param array<string, mixed> $query Request query parameters.
     *
     * @return string Competition type value, or an empty string when not needed or unknown.
     */
    private function competition_type_hint( array $query ): string {
        if ( isset( $query['page'] ) && '' !== strval( $query['page'] ) ) {
            return '';
        }
        $competition_id = isset( $query['competition_id'] ) ? intval( $query['competition_id'] ) : 0;
        if ( ! $competition_id ) {
            return '';
        }

        try {
            $competition = $this->competition_lookup->get_by_id( $competition_id );
        } catch ( Competition_Not_Found_Exception ) {
            return '';
        }

        return $competition->type->value;
    }
}
