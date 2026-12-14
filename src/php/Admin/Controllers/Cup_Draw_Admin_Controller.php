<?php
declare( strict_types=1 );
/**
 * Cup Draw Admin Controller
 *
 * @package RacketManager
 * @subpackage Admin/Controllers
 */

namespace Racketmanager\Admin\Controllers;

use Racketmanager\Admin\Presenters\Admin_Championship_Finals_Presenter;
use Racketmanager\Admin\Presenters\Admin_Message_Mapper;
use Racketmanager\Admin\View_Models\Cup_Draw_Page_View_Model;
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
use Racketmanager\Application\League\Ports\League_Query_Service_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Lookup_Interface;
use Racketmanager\Application\Fixture\Ports\Fixture_Detail_Service_Interface;

/**
 * Cup Draw Admin Controller.
 */
final readonly class Cup_Draw_Admin_Controller {

    /**
     * Construct.
     *
     * @param Competition_Lookup_Interface        $competition_lookup Competition lookup.
     * @param League_Repository_Interface         $league_repository League repository.
     * @param League_Query_Service_Interface      $league_query_service League query service.
     * @param Fixture_Detail_Service_Interface    $fixture_detail_service Fixture detail service.
     * @param Admin_Championship_Finals_Presenter $finals_presenter Finals presenter.
     * @param Draw_Action_Dispatcher_Interface    $draw_action_dispatcher Draw action dispatcher.
     * @param Action_Guard_Interface              $action_guard Action guard.
     * @param Http_Request_Interface              $request Request.
     */
    public function __construct(
        private Competition_Lookup_Interface $competition_lookup,
        private League_Repository_Interface $league_repository,
        private League_Query_Service_Interface $league_query_service,
        private Fixture_Detail_Service_Interface $fixture_detail_service,
        private Admin_Championship_Finals_Presenter $finals_presenter,
        private Draw_Action_Dispatcher_Interface $draw_action_dispatcher,
        private Action_Guard_Interface $action_guard,
        private Http_Request_Interface $request,
    ) {
    }

    /**
     * @param array<string, mixed> $query Query parameters.
     * @param array<string, mixed> $post  Posted form data.
     *
     * @return array{view_model?:Cup_Draw_Page_View_Model, redirect?:string, message?:string, message_type?:bool|string}
     *
     * @throws Competition_Not_Found_Exception When the operation fails.
     * @throws League_Not_Found_Exception When the operation fails.
     */
    public function draw_page( array $query, array $post ): array {
        $this->action_guard->assert_capability( 'edit_matches' );

        $is_post = $this->request->is_post();

        if ( $is_post ) {
            $league_id = isset( $query['league'] ) ? intval( $query['league'] ) : ( isset( $post['league_id'] ) ? intval( $post['league_id'] ) : ( isset( $query['league_id'] ) ? intval( $query['league_id'] ) : null ) );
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
        $league_id      = isset( $query['league'] ) ? intval( $query['league'] ) : ( isset( $query['league_id'] ) ? intval( $query['league_id'] ) : null );
        $tab            = isset( $query['tab'] ) ? sanitize_text_field( wp_unslash( strval( $query['tab'] ) ) ) : 'finalResults';

        if ( ! $competition_id ) {
            throw new Competition_Not_Found_Exception( __( 'Competition not found', 'racketmanager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }

        $competition = $this->competition_lookup->get_by_id( $competition_id );
        if ( ! $competition ) {
            throw new Competition_Not_Found_Exception( __( 'Competition not found', 'racketmanager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }

        if ( ! $league_id ) {
            throw new League_Not_Found_Exception( __( 'League not found', 'racketmanager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }

        $league = $this->league_repository->find_by_id( (int) $league_id );
        if ( ! $league instanceof League ) {
            throw new League_Not_Found_Exception( __( 'League not found', 'racketmanager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }

        $finals = $this->finals_presenter->present_league_finals(
            $league,
            (string) $season,
            $this->league_query_service,
            $this->fixture_detail_service
        );

        $page = isset( $query['page'] ) ? sanitize_text_field( wp_unslash( strval( $query['page'] ) ) ) : 'racketmanager-cups';
        $view = isset( $query['view'] ) ? sanitize_text_field( wp_unslash( strval( $query['view'] ) ) ) : 'draw';

        $vm = new Cup_Draw_Page_View_Model(
            competition: $competition,
            league: $league,
            season: (string) $season,
            tab: $tab,
            finals: $finals,
            page: $page,
            view: $view,
        );

        return array(
            'view_model' => $vm,
        );
    }
}
