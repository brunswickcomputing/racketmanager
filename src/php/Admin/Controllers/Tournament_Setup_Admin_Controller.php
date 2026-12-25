<?php
declare( strict_types=1 );
/**
 * Tournament Setup Admin Controller
 *
 * @package RacketManager
 * @subpackage Admin/Controllers
 */

namespace Racketmanager\Admin\Controllers;

use Racketmanager\Domain\Shared\Validation_Failed_Exception;
use Racketmanager\Infrastructure\Wordpress\Request\Tournament\Tournament_Request_Factory;
use Racketmanager\Admin\Presenters\Admin_Error_Bag_Mapper;
use Racketmanager\Admin\View_Models\Tournament_Setup_Page_View_Model;
use Racketmanager\Domain\Competition\Exceptions\Competition_Not_Found_Exception;
use Racketmanager\Domain\Shared\Exceptions\Invalid_Status_Exception;
use Racketmanager\Domain\Season\Exceptions\Season_Not_Found_Exception;
use Racketmanager\Domain\Tournament\Exceptions\Tournament_Not_Found_Exception;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Infrastructure\Wordpress\Request\Http_Request_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Setup_Interface;
use Racketmanager\Admin\View_Models\Error_Bag;

/**
 * Tournament Setup Admin Controller.
 */
final readonly class Tournament_Setup_Admin_Controller {

    /**
     * Construct.
     *
     * @param Tournament_Setup_Interface $tournament_service Tournament service.
     * @param Action_Guard_Interface     $action_guard Action guard.
     * @param Http_Request_Interface     $request Request.
     */
    public function __construct(
        private Tournament_Setup_Interface $tournament_service,
        private Action_Guard_Interface $action_guard,
        private Http_Request_Interface $request,
    ) {
    }

    /**
     * @return bool True when the current request is a POST.
     */
    private function is_post_request(): bool {
        return $this->request->is_post();
    }

    /**
     * @param array $query Query.
     * @param array $post Post.
     * @return int|null
     */
    private function resolve_tournament_id( array $query, array $post ): ?int {
        if ( isset( $query['tournament'] ) ) {
            return intval( $query['tournament'] );
        }

        if ( isset( $post['tournament_id'] ) ) {
            return intval( $post['tournament_id'] );
        }

        return null;
    }

    /**
     * Controller for admin.php?page=racketmanager-tournaments&view=setup
     *
     * @param array<string, mixed> $query Query parameters.
     * @param array<string, mixed> $post  Posted form data.
     *
     * @return array{view_model?:Tournament_Setup_Page_View_Model, message?:string, message_type?:bool|string, redirect?:string}
     *
     * @throws Invalid_Status_Exception When the operation fails.
     * @throws Tournament_Not_Found_Exception When the operation fails.
     */
    public function setup_page( array $query, array $post ): array {
        $this->action_guard->assert_capability( 'edit_matches' );

        $tournament_id = $this->resolve_tournament_id( $query, $post );

        if ( $this->is_post_request() ) {
            $result = $this->handle_post_actions( $query, $post, $tournament_id );
            if ( isset( $result['redirect'] ) || isset( $result['view_model'] ) ) {
                return $result;
            }
        }

        return $this->handle_get( $query, $tournament_id );
    }

    /**
     * Handle GET rendering.
     *
     * @param array<string, mixed> $query Query.
     * @param int|null             $tournament_id Tournament id.
     *
     * @return array{view_model:Tournament_Setup_Page_View_Model, message?:string, message_type?:bool|string}
     *
     * @throws Tournament_Not_Found_Exception When the operation fails.
     */
    private function handle_get( array $query, ?int $tournament_id ): array {
        $message      = null;
        $message_type = false;

        if ( isset( $query['updated'] ) ) {
            $message = __( 'Tournament round dates updated', 'racketmanager' );
        } elseif ( isset( $query['ratings_set'] ) ) {
            $did_set      = ( '1' === strval( $query['ratings_set'] ) );
            $message      = $did_set ? __( 'Tournament ratings set', 'racketmanager' ) : __( 'No ratings to set', 'racketmanager' );
            $message_type = $did_set ? false : 'warning';
        }

        $vm = $this->build_view_model( $tournament_id );

        $result = array(
            'view_model' => $vm,
        );

        if ( null !== $message ) {
            $result['message']      = $message;
            $result['message_type'] = $message_type;
        }

        return $result;
    }

    /**
     * Handle POST actions for the setup page.
     *
     * @param array<string, mixed> $query Query.
     * @param array<string, mixed> $post Post.
     * @param int|null             $tournament_id Tournament id.
     *
     * @return array{message?:string, message_type?:bool|string, redirect?:string, view_model?:Tournament_Setup_Page_View_Model}
     *
     * @throws Tournament_Not_Found_Exception When the operation fails.
     */
    private function handle_post_actions( array $query, array $post, ?int $tournament_id ): array {
        if ( isset( $post['action'] ) ) {
            return $this->handle_round_dates_post( $query, $post, $tournament_id );
        }

        if ( isset( $post['rank'] ) ) {
            return $this->handle_generate_ratings_post( $query, $post, $tournament_id );
        }

        return array();
    }

    /**
     * POST: set round dates / add/replace fixtures.
     *
     * @param array<string, mixed> $query Query.
     * @param array<string, mixed> $post Post.
     * @param int|null             $tournament_id Tournament id.
     *
     * @return array{message?:string, message_type?:bool|string, redirect?:string, view_model?:Tournament_Setup_Page_View_Model}
     *
     * @throws Tournament_Not_Found_Exception When the operation fails.
     */
    private function handle_round_dates_post( array $query, array $post, ?int $tournament_id ): array {
        $this->action_guard->assert_allowed( 'racketmanager_nonce', 'racketmanager_add_championship-fixtures', 'edit_matches' );

        $rounds  = $this->sanitise_rounds_input( $post );
        $request = Tournament_Request_Factory::championship_rounds( $post );

        try {
            try {
                $response = $this->tournament_service->set_round_dates_for_tournament( $tournament_id, $request );
            } catch ( Validation_Failed_Exception $e ) {
                $errors = Admin_Error_Bag_Mapper::from_arrays( array_keys( $e->errors ), $e->messages );

                $vm = $this->build_view_model( $tournament_id, $errors, $rounds );

                return array(
                    'view_model'   => $vm,
                    'message'      => __( 'Error setting tournament round dates', 'racketmanager' ),
                    'message_type' => true,
                );
            }

            $redirect_url = Tournament_Redirect_Url_Builder::tournament_setup_view(
                $query,
                $post,
                $tournament_id
            );
            $redirect_url = add_query_arg( 'updated', $response ? 1 : 0, $redirect_url );

            return array( 'redirect' => $redirect_url );
        } catch ( Tournament_Not_Found_Exception | Competition_Not_Found_Exception | Season_Not_Found_Exception $e ) {
            throw new Tournament_Not_Found_Exception( $e->getMessage() ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }
    }

    /**
     * POST: generate ratings.
     *
     * @param array<string, mixed> $query Query.
     * @param array<string, mixed> $post Post.
     * @param int|null             $tournament_id Tournament id.
     *
     * @return array{redirect:string}
     *
     * @throws Tournament_Not_Found_Exception When the operation fails.
     */
    private function handle_generate_ratings_post( array $query, array $post, ?int $tournament_id ): array {
        $this->action_guard->assert_allowed( 'racketmanager_nonce', 'racketmanager_calculate_ratings', 'edit_matches' );

        try {
            $updates = $this->tournament_service->calculate_player_team_rating_for_tournament( $tournament_id );

            $redirect_url = Tournament_Redirect_Url_Builder::tournament_setup_view(
                $query,
                $post,
                $tournament_id
            );
            $redirect_url = add_query_arg( 'ratings_set', $updates ? 1 : 0, $redirect_url );

            return array(
                'redirect'     => $redirect_url,
                'message'      => $updates ? __( 'Tournament ratings set', 'racketmanager' ) : __( 'No ratings to set', 'racketmanager' ),
                'message_type' => $updates ? false : 'warning',
            );
        } catch ( Tournament_Not_Found_Exception $e ) {
            throw new Tournament_Not_Found_Exception( $e->getMessage() ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }
    }

    /**
     * Build view model for the setup page.
     *
     * @param int|null   $tournament_id Tournament id.
     * @param ?Error_Bag $errors Errors.
     * @param array      $rounds Rounds.
     * @return Tournament_Setup_Page_View_Model
     *
     * @throws Tournament_Not_Found_Exception When the operation fails.
     */
    private function build_view_model( ?int $tournament_id, ?Error_Bag $errors = null, array $rounds = array() ): Tournament_Setup_Page_View_Model {
        try {
            $tournament_details = $this->tournament_service->get_tournament_with_details( $tournament_id );
        } catch ( Tournament_Not_Found_Exception | Competition_Not_Found_Exception $e ) {
            throw new Tournament_Not_Found_Exception( $e->getMessage() ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }

        $tournament  = $tournament_details->tournament;
        $competition = $tournament_details->competition;

        $season            = (string) $tournament->get_season();
        $tournament_season = $competition->get_season_by_name( $season );
        $match_dates       = $tournament_season['match_dates'] ?? array();

        if ( empty( $match_dates ) ) {
            $match_dates = $this->tournament_service->calculate_default_match_dates( $tournament, $competition );
        }

        $errors = $errors ?? new Error_Bag();

        return new Tournament_Setup_Page_View_Model(
            tournament: $tournament,
            season: $season,
            match_dates: is_array( $match_dates ) ? $match_dates : array(),
            match_count: null,
            league: null,
            errors: $errors,
            rounds: $rounds,
        );
    }

    /**
     * Sanitises submitted tournament round data.
     *
     * @param array<string, mixed> $post POST data that may contain a rounds collection.
     *
     * @return array<array-key, array<string, mixed>> Sanitised round data keyed by the original round index.
     */
    private function sanitise_rounds_input( array $post ): array {
        if ( ! isset( $post['rounds'] ) || ! is_array( $post['rounds'] ) ) {
            return array();
        }
        $rounds = array();
        foreach ( $post['rounds'] as $index => $round_data ) {
            if ( is_array( $round_data ) ) {
                $rounds[ $index ] = $this->sanitise_round( $round_data );
            }
        }
        return $rounds;
    }

    /**
     * Sanitises a single round input row.
     *
     * @param array<string, mixed> $round_data Raw round data.
     *
     * @return array{key:string, num_matches:int, round:int, match_date:string}
     */
    private function sanitise_round( array $round_data ): array {
        return array(
            'key'         => $this->sanitise_text_value( $round_data, 'key' ),
            'num_matches' => isset( $round_data['num_matches'] ) ? intval( $round_data['num_matches'] ) : 0,
            'round'       => isset( $round_data['round'] ) ? intval( $round_data['round'] ) : 0,
            'match_date'  => $this->sanitise_text_value( $round_data, 'match_date' ),
        );
    }

    /**
     * Sanitises a keyed text value from input data.
     *
     * @param array<string, mixed> $data Input data.
     * @param string               $key Key to read.
     *
     * @return string Sanitised text value, or an empty string when the key is absent.
     */
    private function sanitise_text_value( array $data, string $key ): string {
        return isset( $data[ $key ] ) ? sanitize_text_field( wp_unslash( strval( $data[ $key ] ) ) ) : '';
    }
}
