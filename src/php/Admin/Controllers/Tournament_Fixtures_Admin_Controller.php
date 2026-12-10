<?php
declare( strict_types=1 );
/**
 * Tournament Fixtures Admin Controller
 *
 * @package RacketManager
 * @subpackage Admin/Controllers
 */

namespace Racketmanager\Admin\Controllers;

use Racketmanager\Admin\Presenters\Admin_Message_Mapper;
use Racketmanager\Admin\View_Models\Tournament_Fixtures_Page_View_Model;
use Racketmanager\Admin\DTO\Championship\Draw_Action_Request_DTO;
use Racketmanager\Exceptions\Tournament_Not_Found_Exception;
use Racketmanager\Services\Admin\Championship\Draw_Action_Dispatcher;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Infrastructure\Wordpress\Request\Http_Request_Interface;
use Racketmanager\Services\Admin\Tournament\Tournament_Fixtures_Admin_Service;

readonly class Tournament_Fixtures_Admin_Controller {

    public function __construct(
        private Tournament_Fixtures_Admin_Service $fixtures_admin_service,
        private Draw_Action_Dispatcher $draw_action_dispatcher,
        private Action_Guard_Interface $action_guard,
        private Http_Request_Interface $request,
    ) {
    }

    /**
     * Controller for admin.php?page=racketmanager-tournaments&view=fixtures or &view=fixture
     *
     * @param array $query Query parameters
     * @param array $post  Posted form data
     *
     * @return array{view_model?:Tournament_Fixtures_Page_View_Model, redirect?:string, message?:string, message_type?:bool|string}
     *
     * @throws Tournament_Not_Found_Exception
     */
    public function fixtures_page( array $query, array $post ): array {
        $this->action_guard->assert_capability( 'edit_matches' );

        $is_post = $this->request->is_post();

        //phpcs:disable WordPress.Security.NonceVerification.Recommended
        $tournament_id = $this->extract_tournament_id( $query );
        $league_id     = $this->extract_league_id( $query, $post );
        $final_key     = $this->extract_final_key( $query, $post );
        $fixture_id    = $this->extract_fixture_id( $query, $post );
        $view          = $this->extract_view( $query );
        //phpcs:enable WordPress.Security.NonceVerification.Recommended

        // POST: manage fixtures (updateLeague=fixture) -> PRG redirect back to GET.
        if ( $is_post ) {
            // Nonce + capability must flow through Action_Guard_Interface.
            $this->action_guard->assert_allowed( 'racketmanager_nonce', 'racketmanager_manage-fixtures', 'edit_matches' );

            $dto = new Draw_Action_Request_DTO(
                tournament_id: $tournament_id ?? 0,
                league_id: $league_id ?? 0,
                season: isset( $post['season'] ) ? sanitize_text_field( wp_unslash( strval( $post['season'] ) ) ) : null,
                post: $post
            );

            $response = $this->draw_action_dispatcher->handle( $dto );

            if ( 'fixture' === $view ) {
                $redirect_url = Admin_Redirect_Url_Builder::tournament_fixture( $query, $post, $tournament_id, $league_id, $final_key, $fixture_id );
            } else {
                $redirect_url = Admin_Redirect_Url_Builder::tournament_fixtures( $query, $post, $tournament_id, $league_id, $final_key );
            }

            $result = array(
                'redirect' => $redirect_url,
            );

            if ( null !== $response->message ) {
                $result['message'] = $response->message;
                $result['message_type'] = Admin_Message_Mapper::to_legacy( $response->message_type );
            }

            return $result;
        }

        // GET: render page
        $data = $this->fixtures_admin_service->prepare_fixtures_data( $tournament_id, $league_id, $final_key, $fixture_id, $view );

        $vm = new Tournament_Fixtures_Page_View_Model(
            league: $data->league,
            tournament: $data->tournament,
            competition: $data->competition,
            season: $data->season,
            form_title: $data->form_title,
            submit_title: $data->submit_title,
            fixtures: $data->fixtures,
            edit: $data->edit,
            bulk: $data->bulk,
            is_finals: $data->is_finals,
            mode: $data->mode,
            teams: $data->teams,
            single_cup_game: $data->single_cup_game,
            max_fixtures: $data->max_fixtures,
            final_key: $data->final_key,
            home_title: $data->home_title,
            away_title: $data->away_title,
            match_day: $data->match_day,
        );

        return array(
            'view_model' => $vm,
        );
    }

    private function extract_tournament_id( array $query ): ?int {
        return isset( $query['tournament'] ) ? intval( $query['tournament'] ) : null;
    }

    private function extract_league_id( array $query, array $post ): ?int {
        $league_id = null;

        if ( isset( $query['league_id'] ) ) {
            $league_id = intval( $query['league_id'] );
        } elseif ( isset( $query['league'] ) ) {
            $league_id = intval( $query['league'] );
        } elseif ( isset( $post['league_id'] ) ) {
            $league_id = intval( $post['league_id'] );
        }

        return $league_id;
    }

    private function extract_final_key( array $query, array $post ): ?string {
        if ( isset( $query['final'] ) ) {
            return sanitize_text_field( wp_unslash( $query['final'] ) );
        }

        if ( isset( $post['final'] ) ) {
            return sanitize_text_field( wp_unslash( strval( $post['final'] ) ) );
        }

        return null;
    }

    private function extract_fixture_id( array $query, array $post ): ?int {
        if ( isset( $query['edit'] ) ) {
            return intval( $query['edit'] );
        }

        if ( isset( $post['fixture'][0] ) ) {
            return intval( $post['fixture'][0] );
        }

        return null;
    }

    private function extract_view( array $query ): string {
        return isset( $query['view'] ) ? sanitize_text_field( wp_unslash( $query['view'] ) ) : 'fixtures';
    }
}
