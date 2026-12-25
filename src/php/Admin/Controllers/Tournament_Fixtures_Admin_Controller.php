<?php
declare( strict_types=1 );

namespace Racketmanager\Admin\Controllers;

use Racketmanager\Admin\Presenters\Admin_Message_Mapper;
use Racketmanager\Admin\View_Models\Tournament_Fixtures_Page_View_Model;
use Racketmanager\Application\Tournament\DTO\Draw_Action_Request_DTO;
use Racketmanager\Domain\Tournament\Exceptions\Tournament_Not_Found_Exception;
use Racketmanager\Application\Admin\Ports\Draw_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Infrastructure\Wordpress\Request\Http_Request_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Fixtures_Admin_Service_Interface;
use Throwable;

/**
 * Handles tournament fixture administration requests and builds the corresponding page response.
 *
 * The controller authorises access before processing requests, dispatches mutating fixture actions on POST using
 * a post/redirect/get flow, and prepares a view model for GET requests.
 */
readonly class Tournament_Fixtures_Admin_Controller {

    /**
     * Initialises the controller with its required services and request dependencies.
     *
     * @param Tournament_Fixtures_Admin_Service_Interface $fixtures_admin_service Service for managing tournament fixtures in the admin area.
     * @param Draw_Action_Dispatcher_Interface            $draw_action_dispatcher Dispatcher for draw-related actions.
     * @param Action_Guard_Interface                      $action_guard Guard used to authorize or validate actions.
     * @param Http_Request_Interface                      $request Current HTTP request abstraction.
     *
     * @return void
     */
    public function __construct(
        private Tournament_Fixtures_Admin_Service_Interface $fixtures_admin_service,
        private Draw_Action_Dispatcher_Interface $draw_action_dispatcher,
        private Action_Guard_Interface $action_guard,
        private Http_Request_Interface $request,
    ) {
    }

    /**
     * Controller for admin.php?page=racketmanager-tournaments&view=fixtures or &view=fixture
     *
     * @param array $query Query parameters.
     * @param array $post  Posted form data.
     *
     * @return array{view_model?:Tournament_Fixtures_Page_View_Model, redirect?:string, message?:string, message_type?:bool|string}
     *
     * @throws Tournament_Not_Found_Exception | Throwable When a tournament is not found.
     */
    public function fixtures_page( array $query, array $post ): array {
        $this->action_guard->assert_capability( 'edit_matches' );

        $is_post = $this->request->is_post();

        $tournament_id = $this->extract_tournament_id( $query );
        $league_id     = $this->extract_league_id( $query, $post );
        $final_key     = $this->extract_final_key( $query, $post );
        $fixture_id    = $this->extract_fixture_id( $query, $post );
        $view          = $this->extract_view( $query );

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
                $redirect_url = Tournament_Redirect_Url_Builder::tournament_fixture( $query, $post, $tournament_id, $league_id, $final_key, $fixture_id );
            } else {
                $redirect_url = Tournament_Redirect_Url_Builder::tournament_fixtures( $query, $post, $tournament_id, $league_id, $final_key );
            }

            $result = array(
                'redirect' => $redirect_url,
            );

            if ( null !== $response->message ) {
                $result['message']      = $response->message;
                $result['message_type'] = Admin_Message_Mapper::to_legacy( $response->message_type );
            }

            return $result;
        }

        // GET: render page.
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

    /**
     * Extracts the tournament ID from query parameters.
     *
     * @param array<string, mixed> $query Query parameters that may contain a tournament value.
     *
     * @return int|null Tournament ID as an integer, or null when no tournament value is present.
     */
    private function extract_tournament_id( array $query ): ?int {
        return isset( $query['tournament'] ) ? intval( $query['tournament'] ) : null;
    }

    /**
     * Extracts the league identifier from query or post data.
     *
     * @param array<string, mixed> $query Query parameters, checked first for league_id and then league.
     * @param array<string, mixed> $post Post data, checked when no league identifier exists in query parameters.
     *
     * @return int|null League identifier, or null when no supported league key is present.
     */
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

    /**
     * Extracts and sanitises the final key from query or post data.
     *
     * @param array<string, mixed> $query Query parameters, checked first for the final key.
     * @param array<string, mixed> $post Post data, checked when the final key is absent from query parameters.
     *
     * @return string|null Sanitized final key value, or null when no final key is present.
     */
    private function extract_final_key( array $query, array $post ): ?string {
        if ( isset( $query['final'] ) ) {
            return sanitize_text_field( wp_unslash( $query['final'] ) );
        }

        if ( isset( $post['final'] ) ) {
            return sanitize_text_field( wp_unslash( strval( $post['final'] ) ) );
        }

        return null;
    }

    /**
     * Extracts the fixture ID from query or post data.
     *
     * @param array<string, mixed> $query Query parameters that may contain an `edit` fixture ID.
     * @param array<string, mixed> $post Posted form data that may contain a `fixture` array.
     *
     * @return int|null The fixture ID when present, or null when no fixture ID is available.
     */
    private function extract_fixture_id( array $query, array $post ): ?int {
        if ( isset( $query['edit'] ) ) {
            return intval( $query['edit'] );
        }

        if ( isset( $post['fixture'][0] ) ) {
            return intval( $post['fixture'][0] );
        }

        return null;
    }

    /**
     * Extracts the requested fixtures view from query parameters.
     *
     * @param array<string, mixed> $query Query parameters.
     *
     * @return string Sanitized view name, or "fixtures" when no view is provided.
     */
    private function extract_view( array $query ): string {
        return isset( $query['view'] ) ? sanitize_text_field( wp_unslash( $query['view'] ) ) : 'fixtures';
    }
}
