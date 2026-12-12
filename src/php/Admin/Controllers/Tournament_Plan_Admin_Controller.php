<?php
declare( strict_types=1 );
/**
 * Tournament Plan Admin Controller
 *
 * @package RacketManager
 * @subpackage Admin/Controllers
 */

namespace Racketmanager\Admin\Controllers;

use Racketmanager\Infrastructure\Wordpress\Request\Tournament\Tournament_Request_Factory;
use Racketmanager\Admin\Presenters\Admin_Error_Bag_Mapper;
use Racketmanager\Admin\Presenters\Admin_Plan_Presenter;
use Racketmanager\Admin\View_Models\Tournament_Plan_Page_View_Model;
use Racketmanager\Exceptions\Invalid_Status_Exception;
use Racketmanager\Exceptions\Tournament_Not_Found_Exception;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Plan_Interface;
use Racketmanager\Admin\View_Models\Error_Bag;

/**
 * Tournament Plan Admin Controller.
 */
final readonly class Tournament_Plan_Admin_Controller {

    /**
     * Construct.
     *
     * @param Tournament_Plan_Interface $tournament_service Tournament service.
     * @param Action_Guard_Interface    $action_guard Action guard.
     * @param Admin_Plan_Presenter      $plan_presenter Plan presenter.
     */
    public function __construct(
        private Tournament_Plan_Interface $tournament_service,
        private Action_Guard_Interface $action_guard,
        private Admin_Plan_Presenter $plan_presenter,
    ) {
    }

    /**
     * Controller for admin.php?page=racketmanager-tournaments&view=plan
     *
     * @param array<string, mixed> $query Query parameters.
     * @param array<string, mixed> $post  Posted form data.
     *
     * @return array{redirect?:string, view_model?:Tournament_Plan_Page_View_Model, message?:string, message_type?:bool|string}
     *
     * @throws Invalid_Status_Exception When the operation fails.
     * @throws Tournament_Not_Found_Exception When the operation fails.
     */
    public function plan_page( array $query, array $post ): array {
        $this->action_guard->assert_capability( 'edit_teams' );

        $tournament_id = isset( $query['tournament'] ) ? intval( $query['tournament'] ) : null;
        $tab           = ( isset( $query['tab'] ) ) ? sanitize_text_field( wp_unslash( $query['tab'] ) ) : 'finals';

        if ( isset( $post['saveTournamentPlan'] ) ) {
            $result = $this->handle_save_tournament_plan( $query, $post, $tournament_id );
        } elseif ( isset( $post['resetTournamentPlan'] ) ) {
            $result = $this->handle_reset_tournament_plan( $query, $post, $tournament_id );
        } elseif ( isset( $post['saveTournamentFinalsConfig'] ) ) {
            $result = $this->handle_save_tournament_finals_config( $query, $post, $tournament_id );
        } else {
            $result = $this->handle_get( $query, $tournament_id, $tab );
        }

        return $result;
    }

    /**
     * Handle GET rendering and post-redirect messages.
     *
     * @param array<string, mixed> $query Query parameters.
     * @param int|null             $tournament_id Tournament id.
     * @param string               $tab Tab.
     *
     * @return array{view_model:Tournament_Plan_Page_View_Model, message?:string, message_type?:bool|string}
     *
     * @throws Tournament_Not_Found_Exception When the operation fails.
     */
    private function handle_get( array $query, ?int $tournament_id, string $tab ): array {
        $message      = null;
        $message_type = false;

        if ( isset( $query['plan_saved'] ) && '1' === strval( $query['plan_saved'] ) ) {
            $message = __( 'Tournament finals updated', 'racketmanager' );
        } elseif ( isset( $query['plan_reset'] ) ) {
            $did_reset    = ( '1' === strval( $query['plan_reset'] ) );
            $message      = $did_reset ? __( 'Plan reset', 'racketmanager' ) : __( 'No plan to reset', 'racketmanager' );
            $message_type = $did_reset ? false : 'warning';
        } elseif ( isset( $query['config_saved'] ) ) {
            $did_save     = ( '1' === strval( $query['config_saved'] ) );
            $message      = $did_save ? __( 'Tournament finals config updated', 'racketmanager' ) : __( 'No changes made', 'racketmanager' );
            $message_type = $did_save ? false : 'warning';
            $tab          = 'config';
        }

        return $this->render(
            tournament_id: $tournament_id,
            tab: $tab,
            message: $message,
            message_type: $message_type
        );
    }

    /**
     * POST handler: Save plan
     *
     * @param array<string, mixed> $query Query.
     * @param array<string, mixed> $post Post.
     * @param int|null             $tournament_id Tournament id.
     *
     * @return array{redirect?:string, view_model?:Tournament_Plan_Page_View_Model, message?:string, message_type?:bool|string}
     *
     * @throws Tournament_Not_Found_Exception When the operation fails.
     */
    private function handle_save_tournament_plan( array $query, array $post, ?int $tournament_id ): array {
        $this->action_guard->assert_allowed( 'racketmanager_nonce', 'racketmanager_tournament-planner', 'edit_teams' );

        $request              = Tournament_Request_Factory::finals( $post );
        $tournament_id_posted = isset( $post['tournamentId'] ) ? intval( $post['tournamentId'] ) : $tournament_id;

        try {
            $response = $this->tournament_service->save_finals_plan_for_tournament( $tournament_id_posted, $request );
            if ( is_wp_error( $response ) ) {
                $errors = Admin_Error_Bag_Mapper::from_arrays( $response->get_error_codes(), $response->get_error_messages() );

                return $this->render(
                    tournament_id: $tournament_id_posted,
                    tab: 'finals',
                    errors: $errors,
                    message: __( 'Error updating tournament finals', 'racketmanager' ),
                    message_type: true,
                    submitted: $post
                );
            }

            $redirect_url = Admin_Redirect_Url_Builder::tournament_plan_view(
                $query,
                $post,
                $tournament_id_posted,
                array(
                    'plan_saved' => 1,
                    'tab'        => 'finals',
                )
            );

            return array( 'redirect' => $redirect_url );
        } catch ( Tournament_Not_Found_Exception $e ) {
            throw new Tournament_Not_Found_Exception( $e->getMessage() ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }
    }

    /**
     * POST handler: Reset plan
     *
     * @param array<string, mixed> $query Query.
     * @param array<string, mixed> $post Post.
     * @param int|null             $tournament_id Tournament id.
     *
     * @return array{redirect:string}
     *
     * @throws Tournament_Not_Found_Exception When the operation fails.
     */
    private function handle_reset_tournament_plan( array $query, array $post, ?int $tournament_id ): array {
        $this->action_guard->assert_allowed( 'racketmanager_nonce', 'racketmanager_tournament-planner', 'edit_teams' );

        $tournament_id_posted = isset( $post['tournamentId'] ) ? intval( $post['tournamentId'] ) : $tournament_id;

        try {
            $response = $this->tournament_service->reset_plan_for_tournament( $tournament_id_posted );

            $redirect_url = Admin_Redirect_Url_Builder::tournament_plan_view(
                $query,
                $post,
                $tournament_id_posted,
                array(
                    'plan_reset' => $response ? 1 : 0,
                    'tab'        => 'finals',
                )
            );

            return array( 'redirect' => $redirect_url );
        } catch ( Tournament_Not_Found_Exception $e ) {
            throw new Tournament_Not_Found_Exception( $e->getMessage() ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }
    }

    /**
     * POST handler: Save finals config
     *
     * @param array<string, mixed> $query Query.
     * @param array<string, mixed> $post Post.
     * @param int|null             $tournament_id Tournament id.
     *
     * @return array{redirect?:string, view_model?:Tournament_Plan_Page_View_Model, message?:string, message_type?:bool|string}
     *
     * @throws Tournament_Not_Found_Exception When the operation fails.
     */
    private function handle_save_tournament_finals_config( array $query, array $post, ?int $tournament_id ): array {
        $this->action_guard->assert_allowed( 'racketmanager_nonce', 'racketmanager_tournament-finals-config', 'edit_teams' );

        $tournament_id_posted = $tournament_id;
        if ( isset( $post['tournamentId'] ) ) {
            $tournament_id_posted = intval( $post['tournamentId'] );
        } elseif ( isset( $post['tournament_id'] ) ) {
            $tournament_id_posted = intval( $post['tournament_id'] );
        }

        if ( empty( $tournament_id_posted ) ) {
            return $this->render(
                tournament_id: $tournament_id,
                tab: 'config',
                message: __( 'Invalid request', 'racketmanager' ),
                message_type: true,
                submitted: $post
            );
        }

        $config = Tournament_Request_Factory::finals_config( $post );

        try {
            $response = $this->tournament_service->set_finals_config_for_tournament( $tournament_id_posted, $config );
            if ( is_wp_error( $response ) ) {
                $errors = Admin_Error_Bag_Mapper::from_arrays( $response->get_error_codes(), $response->get_error_messages() );

                return $this->render(
                    tournament_id: $tournament_id_posted,
                    tab: 'config',
                    errors: $errors,
                    message: __( 'Error updating tournament finals config', 'racketmanager' ),
                    message_type: true,
                    submitted: $post
                );
            }

            $redirect_url = Admin_Redirect_Url_Builder::tournament_plan_view(
                $query,
                $post,
                $tournament_id_posted,
                array(
                    'config_saved' => $response ? 1 : 0,
                    'tab'          => 'config',
                )
            );

            return array( 'redirect' => $redirect_url );
        } catch ( Tournament_Not_Found_Exception $e ) {
            throw new Tournament_Not_Found_Exception( $e->getMessage() ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }
    }

    /**
     * @param int|null             $tournament_id Tournament id.
     * @param string               $tab Tab.
     * @param Error_Bag|null       $errors Errors.
     * @param string|null          $message Message.
     * @param bool|string          $message_type Message type.
     * @param array<string, mixed> $submitted Submitted config values to redisplay after a failed save.
     *
     * @return array{view_model:Tournament_Plan_Page_View_Model, message?:string, message_type?:bool|string}
     *
     * @throws Tournament_Not_Found_Exception When the operation fails.
     */
    private function render(
        ?int $tournament_id,
        string $tab,
        ?Error_Bag $errors = null,
        ?string $message = null,
        bool|string $message_type = false,
        array $submitted = array()
    ): array {
        try {
            $tournament_details = $this->tournament_service->get_tournament_with_details( $tournament_id );
            $tournament         = $tournament_details->tournament;
            $final_matches      = $this->tournament_service->get_finals_matches_for_tournament( $tournament_id );
        } catch ( Tournament_Not_Found_Exception $e ) {
            throw new Tournament_Not_Found_Exception( $e->getMessage() ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }

        $errors = $errors ?? new Error_Bag();

        $vm = $this->plan_presenter->present_tournament_plan(
            tournament: $tournament,
            final_matches: $final_matches,
            tab: $tab,
            errors: $errors,
            submitted: $submitted,
        );

        $result = array(
            'view_model' => $vm,
        );

        if ( null !== $message ) {
            $result['message']      = $message;
            $result['message_type'] = $message_type;
        }

        return $result;
    }
}
