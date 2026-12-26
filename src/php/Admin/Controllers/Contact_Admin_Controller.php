<?php
declare( strict_types=1 );
/**
 * Contact Admin Controller
 *
 * Handles the contact screen (view=contact) across tournaments, leagues, and competitions.
 *
 * @package RacketManager
 * @subpackage Admin/Controllers
 */

namespace Racketmanager\Admin\Controllers;

use Racketmanager\Admin\Presenters\Admin_Message_Mapper;
use Racketmanager\Admin\View_Models\Contact_Page_View_Model;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Application\Admin\DTO\Tournament_Contact_Action_Result_DTO;
use Racketmanager\Domain\Shared\Exceptions\Invalid_Status_Exception;
use Racketmanager\Domain\Tournament\Exceptions\Tournament_Not_Found_Exception;
use Racketmanager\Infrastructure\Wordpress\Request\Tournament\Tournament_Contact_Request_DTO;
use Racketmanager\Application\Admin\Ports\League_Contact_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Infrastructure\Wordpress\Request\Http_Request_Interface;
use Racketmanager\Application\Admin\Ports\Tournament_Contact_Action_Dispatcher_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Lookup_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Overview_Query_Interface;
use Racketmanager\Application\League\Ports\League_Service_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Lookup_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Overview_Query_Interface;
use Throwable;

/**
 * Contact Admin Controller.
 */
final readonly class Contact_Admin_Controller {

    /**
     * Construct.
     *
     * @param Tournament_Lookup_Interface                    $tournament_lookup Tournament lookup.
     * @param Tournament_Overview_Query_Interface            $tournament_overview Tournament overview.
     * @param League_Service_Interface                       $league_service League service.
     * @param Competition_Lookup_Interface                   $competition_lookup Competition lookup.
     * @param Competition_Overview_Query_Interface           $competition_overview Competition overview.
     * @param Tournament_Contact_Action_Dispatcher_Interface $tournament_dispatcher Tournament dispatcher.
     * @param League_Contact_Action_Dispatcher_Interface     $league_dispatcher League dispatcher.
     * @param Action_Guard_Interface                         $action_guard Action guard.
     * @param Http_Request_Interface                         $request Request.
     */
    public function __construct(
        private Tournament_Lookup_Interface $tournament_lookup,
        private Tournament_Overview_Query_Interface $tournament_overview,
        private League_Service_Interface $league_service,
        private Competition_Lookup_Interface $competition_lookup,
        private Competition_Overview_Query_Interface $competition_overview,
        private Tournament_Contact_Action_Dispatcher_Interface $tournament_dispatcher,
        private League_Contact_Action_Dispatcher_Interface $league_dispatcher,
        private Action_Guard_Interface $action_guard,
        private Http_Request_Interface $request,
    ) {
    }

    /**
     * Builds the contact admin page response for the current tournament, league, or competition scope.
     *
     * The method asserts the required capability and delegates scoped POST handling and view-model creation to the appropriate contact-page handlers.
     *
     * @param array<string, mixed> $query Query parameters.
     * @param array<string, mixed> $post POST parameters.
     * @param Admin_Page_Context   $context Admin page context.
     *
     * @return array<string, mixed> Contact page response data.
     * @throws Tournament_Not_Found_Exception When the tournament scope is requested but no valid tournament can be resolved.
     * @throws Invalid_Status_Exception | Throwable When no valid league or competition scope can be resolved, or a delegated handler fails with an invalid status.
     */
    public function contact_page( array $query, array $post, Admin_Page_Context $context ): array {
        $this->action_guard->assert_capability( 'edit_teams' );

        if ( 'tournament' === $context->target_type || 'racketmanager-tournaments' === $context->page ) {
            $tournament_id = $this->extract_tournament_id( $query, $post );
            if ( ! $tournament_id ) {
                throw new Tournament_Not_Found_Exception( esc_html__( 'Tournament not found', 'racketmanager' ) );
            }
            return $this->dispatch_contact_page( $tournament_id, $query, $post, $context, array( $this, 'handle_tournament_post' ), array( $this, 'build_tournament_view_model' ) );
        }

        $league_id = $this->extract_scoped_id( 'league_id', $query, $post );
        if ( null !== $league_id ) {
            if ( ! $league_id ) {
                throw new Invalid_Status_Exception( esc_html__( 'League not found', 'racketmanager' ) );
            }
            return $this->dispatch_contact_page( $league_id, $query, $post, $context, array( $this, 'handle_league_post' ), array( $this, 'build_league_view_model' ) );
        }

        $competition_id = $this->extract_scoped_id( 'competition_id', $query, $post );
        if ( null !== $competition_id ) {
            if ( ! $competition_id ) {
                throw new Invalid_Status_Exception( esc_html__( 'Competition not found', 'racketmanager' ) );
            }
            return $this->dispatch_contact_page( $competition_id, $query, $post, $context, array( $this, 'handle_competition_post' ), array( $this, 'build_competition_view_model' ) );
        }

        throw new Invalid_Status_Exception( esc_html__( 'League not found', 'racketmanager' ) );
    }

    /**
     * Extracts an integer scoped identifier from query or post data.
     *
     * @param string $key Identifier key to read.
     * @param array  $query Query parameters.
     * @param array  $post Post parameters.
     *
     * @return int|null Scoped identifier, or null when the key is absent.
     */
    private function extract_scoped_id( string $key, array $query, array $post ): ?int {
        if ( ! isset( $query[ $key ] ) && ! isset( $post[ $key ] ) ) {
            return null;
        }
        return intval( $query[ $key ] ?? $post[ $key ] );
    }

    /**
     * Dispatches the contact page request to the post handler or compose view model builder.
     *
     * @param int                $id Object id.
     * @param array              $query Query parameters.
     * @param array              $post Posted form data.
     * @param Admin_Page_Context $context Admin page context.
     * @param array              $post_handler Handler used for POST requests.
     * @param mixed              $view_model_builder Builder used to create the view model for non-POST requests.
     *
     * @return array Response data.
     *
     * @throws Throwable When request inspection or an invoked callback fails.
     */
    private function dispatch_contact_page( int $id, array $query, array $post, Admin_Page_Context $context, array $post_handler, mixed $view_model_builder ): array {
        if ( $this->request->is_post() ) {
            return $post_handler( $id, $query, $post, $context );
        }
        return array(
            'view_model' => $view_model_builder( $id, $query, 'compose' ),
        );
    }

    /**
     * Extract tournament id.
     *
     * @param array $query Query.
     * @param array $post Post.
     *
     * @return ?int
     */
    private function extract_tournament_id( array $query, array $post ): ?int {
        if ( isset( $query['tournament'] ) ) {
            $tournament_id = intval( $query['tournament'] );
        }
        if ( isset( $query['tournament_id'] ) ) {
            $tournament_id = intval( $query['tournament_id'] );
        }
        if ( isset( $post['tournament_id'] ) ) {
            $tournament_id = intval( $post['tournament_id'] );
        }
        if ( isset( $post['tournament'] ) ) {
            $tournament_id = intval( $post['tournament'] );
        }
        return $tournament_id ?? null;
    }

    /**
     * Handle tournament post.
     *
     * @param int                $tournament_id Tournament id.
     * @param array              $query Query.
     * @param array              $post Post.
     * @param Admin_Page_Context $context Context.
     *
     * @return array
     */
    private function handle_tournament_post( int $tournament_id, array $query, array $post, Admin_Page_Context $context ): array {
        $action_result = $this->tournament_dispatcher->handle( $tournament_id, $post );

        if ( Tournament_Contact_Action_Result_DTO::INTENT_PREVIEW === $action_result->intent ) {
            return array(
                'view_model' => $this->build_tournament_view_model( $tournament_id, $post, 'preview' ),
            );
        }

        if ( $this->is_send_intent( $action_result->intent ) ) {
            $season   = isset( $post['season'] ) ? sanitize_text_field( wp_unslash( strval( $post['season'] ) ) ) : null;
            $redirect = Admin_Redirect_Url_Builder::contact_view( $query, $post, $context, $tournament_id, 'tournament_id', $season );

            $result = array( 'redirect' => $redirect );
            if ( null !== $action_result->message ) {
                $result['message']      = $action_result->message;
                $result['message_type'] = null !== $action_result->message_type
                    ? Admin_Message_Mapper::to_legacy( $action_result->message_type )
                    : false;
            }
            return $result;
        }

        return array(
            'view_model' => $this->build_tournament_view_model( $tournament_id, $post, 'compose' ),
        );
    }

    /**
     * Is send intent.
     *
     * @param string $intent Intent.
     *
     * @return bool
     */
    private function is_send_intent( string $intent ): bool {
        return Tournament_Contact_Action_Result_DTO::INTENT_SEND === $intent
            || Tournament_Contact_Action_Result_DTO::INTENT_SEND_ACTIVE === $intent
            || Tournament_Contact_Action_Result_DTO::INTENT_SEND_PENDING === $intent;
    }

    /**
     * Handle league post.
     *
     * @param int                $league_id League id.
     * @param array              $query Query.
     * @param array              $post Post.
     * @param Admin_Page_Context $context Context.
     *
     * @return array
     */
    private function handle_league_post( int $league_id, array $query, array $post, Admin_Page_Context $context ): array {
        if ( isset( $post['contactTeamPreview'] ) ) {
            $this->action_guard->assert_allowed( 'racketmanager_nonce', 'racketmanager_contact-teams', 'edit_teams' );

            return array(
                'view_model' => $this->build_league_view_model( $league_id, $post, 'preview' ),
            );
        }

        if ( isset( $post['contactTeam'] ) ) {
            $action_result = $this->league_dispatcher->handle( $post );
            $season        = isset( $post['season'] ) ? sanitize_text_field( wp_unslash( strval( $post['season'] ) ) ) : null;
            $redirect      = Admin_Redirect_Url_Builder::contact_view( $query, $post, $context, $league_id, 'league_id', $season );

            $result = array( 'redirect' => $redirect );
            if ( null !== $action_result->message ) {
                $result['message']      = $action_result->message;
                $result['message_type'] = null !== $action_result->message_type
                    ? Admin_Message_Mapper::to_legacy( $action_result->message_type )
                    : false;
            }
            return $result;
        }

        return array(
            'view_model' => $this->build_league_view_model( $league_id, $post, 'compose' ),
        );
    }

    /**
     * Handle competition post.
     *
     * @param int                $competition_id Competition id.
     * @param array              $query Query.
     * @param array              $post Post.
     * @param Admin_Page_Context $context Context.
     *
     * @return array
     */
    private function handle_competition_post( int $competition_id, array $query, array $post, Admin_Page_Context $context ): array {
        if ( isset( $post['contactTeamPreview'] ) ) {
            $this->action_guard->assert_allowed( 'racketmanager_nonce', 'racketmanager_contact-teams', 'edit_teams' );

            return array(
                'view_model' => $this->build_competition_view_model( $competition_id, $post, 'preview' ),
            );
        }

        if ( isset( $post['contactTeam'] ) ) {
            $action_result = $this->league_dispatcher->handle( $post );
            $season        = isset( $post['season'] ) ? sanitize_text_field( wp_unslash( strval( $post['season'] ) ) ) : null;
            $redirect      = Admin_Redirect_Url_Builder::contact_view( $query, $post, $context, $competition_id, 'competition_id', $season );

            $result = array( 'redirect' => $redirect );
            if ( null !== $action_result->message ) {
                $result['message']      = $action_result->message;
                $result['message_type'] = null !== $action_result->message_type
                    ? Admin_Message_Mapper::to_legacy( $action_result->message_type )
                    : false;
            }
            return $result;
        }

        return array(
            'view_model' => $this->build_competition_view_model( $competition_id, $post, 'compose' ),
        );
    }

    /**
     * @param ?int   $tournament_id Tournament id.
     * @param array  $source Source.
     * @param string $tab Tab.
     * @throws Tournament_Not_Found_Exception When the operation fails.
     */
    private function build_tournament_view_model( ?int $tournament_id, array $source, string $tab ): Contact_Page_View_Model {
        $tournament = $this->tournament_lookup->get_tournament( $tournament_id );
        if ( ! $tournament ) {
            throw new Tournament_Not_Found_Exception( __( 'Tournament not found', 'racketmanager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }
        $request = new Tournament_Contact_Request_DTO( $source );

        $tournament_season = method_exists( $tournament, 'get_season' ) ? $tournament->get_season() : null;
        $season            = $request->season ?? ( null !== $tournament_season ? strval( $tournament_season ) : null );

        $email_message = '';
        if ( 'preview' === $tab ) {
            $email_message = $this->tournament_overview->get_contact_preview(
                $tournament_id,
                strval( $season ?? '' ),
                $request->email_title,
                $request->email_intro,
                $request->email_body,
                $request->email_close
            );
        }

        return new Contact_Page_View_Model(
            tournament: $tournament,
            object_name: 'tournament_id',
            object_id: (int) $tournament->id,
            season: $season,
            tab: $tab,
            email_title: $request->email_title,
            email_intro: $request->email_intro,
            email_body: $request->email_body,
            email_close: $request->email_close,
            email_message: $email_message,
        );
    }

    /**
     * @param int    $league_id League id.
     * @param array  $source Source.
     * @param string $tab Tab.
     * @throws Invalid_Status_Exception When the operation fails.
     */
    private function build_league_view_model( int $league_id, array $source, string $tab ): Contact_Page_View_Model {
        $league = $this->league_service->get_league( $league_id );
        if ( ! $league instanceof League ) {
            throw new Invalid_Status_Exception( __( 'League not found', 'racketmanager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }
        $request = new Tournament_Contact_Request_DTO( $source );

        $league_season = method_exists( $league, 'get_season' ) ? $league->get_season() : ( $league->current_season['name'] ?? null );
        $season        = $request->season ?? ( null !== $league_season ? strval( $league_season ) : null );

        $email_message = '';
        if ( 'preview' === $tab ) {
            $email_message = $this->league_service->get_contact_preview(
                $league,
                strval( $season ?? '' ),
                $request->email_title,
                $request->email_intro,
                $request->email_body,
                $request->email_close
            );
        }

        return new Contact_Page_View_Model(
            league: $league,
            object_name: 'league_id',
            object_id: (int) $league->id,
            season: $season,
            tab: $tab,
            email_title: $request->email_title,
            email_intro: $request->email_intro,
            email_body: $request->email_body,
            email_close: $request->email_close,
            email_message: $email_message,
        );
    }

    /**
     * @param int    $competition_id Competition id.
     * @param array  $source Source.
     * @param string $tab Tab.
     * @throws Invalid_Status_Exception When the operation fails.
     */
    private function build_competition_view_model( int $competition_id, array $source, string $tab ): Contact_Page_View_Model {
        $competition = $this->competition_lookup->get_competition( $competition_id );
        $request     = new Tournament_Contact_Request_DTO( $source );

        $competition_season = method_exists( $competition, 'get_season' ) ? $competition->get_season() : ( $competition->current_season['name'] ?? null );
        $season             = $request->season ?? ( null !== $competition_season ? strval( $competition_season ) : null );

        $email_message = '';
        if ( 'preview' === $tab ) {
            $email_message = $this->competition_overview->get_contact_preview(
                $competition,
                strval( $season ?? '' ),
                $request->email_title,
                $request->email_intro,
                $request->email_body,
                $request->email_close
            );
        }

        return new Contact_Page_View_Model(
            competition: $competition,
            object_name: 'competition_id',
            object_id: (int) $competition->id,
            season: $season,
            tab: $tab,
            email_title: $request->email_title,
            email_intro: $request->email_intro,
            email_body: $request->email_body,
            email_close: $request->email_close,
            email_message: $email_message,
        );
    }
}
