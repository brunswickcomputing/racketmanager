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
use Racketmanager\Application\League\Ports\League_Match_Query_Interface;
use Racketmanager\Application\League\Ports\League_View_State_Interface;
use Racketmanager\Application\League\Ports\League_Standings_Reader_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Lookup_Interface;
use Racketmanager\Application\Fixture\Ports\Fixture_Detail_Service_Interface;

/**
 * Cup Draw Admin Controller.
 */
final readonly class Cup_Draw_Admin_Controller {

    private const string CAPABILITY   = 'edit_matches';
    private const string DEFAULT_TAB  = 'draw';
    private const string DEFAULT_PAGE = 'racketmanager-cups';
    private const string DEFAULT_VIEW = 'draw';

    /**
     * Construct.
     *
     * @param Competition_Lookup_Interface        $competition_lookup Competition lookup.
     * @param League_Repository_Interface         $league_repository League repository.
     * @param League_Match_Query_Interface        $league_match_queries League query service.
     * @param Fixture_Detail_Service_Interface    $fixture_detail_service Fixture detail service.
     * @param Admin_Championship_Finals_Presenter $finals_presenter Finals presenter.
     * @param Draw_Action_Dispatcher_Interface    $draw_action_dispatcher Draw action dispatcher.
     * @param Action_Guard_Interface              $action_guard Action guard.
     * @param Http_Request_Interface              $request Request.
     * @param League_View_State_Interface         $league_view_state League view state (season application).
     * @param League_Standings_Reader_Interface   $league_standings League standings reader.
     */
    public function __construct(
        private Competition_Lookup_Interface $competition_lookup,
        private League_Repository_Interface $league_repository,
        private League_Match_Query_Interface $league_match_queries,
        private Fixture_Detail_Service_Interface $fixture_detail_service,
        private Admin_Championship_Finals_Presenter $finals_presenter,
        private Draw_Action_Dispatcher_Interface $draw_action_dispatcher,
        private Action_Guard_Interface $action_guard,
        private Http_Request_Interface $request,
        private League_View_State_Interface $league_view_state,
        private League_Standings_Reader_Interface $league_standings,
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
        $this->action_guard->assert_capability( self::CAPABILITY );

        if ( $this->request->is_post() ) {
            $redirect_response = $this->handle_draw_action( $query, $post );
            if ( null !== $redirect_response ) {
                return $redirect_response;
            }
        }

        $season      = $this->int_param( array( array( $query, 'season' ) ) );
        $competition = $this->resolve_competition( $this->int_param( array( array( $query, 'competition_id' ) ) ) );
        $league      = $this->resolve_league( $this->int_param( array( array( $query, 'league' ), array( $query, 'league_id' ) ) ) );
        if ( null !== $season ) {
            $this->league_view_state->set_season( $league, (string) $season, true );
        }
        $season = $league->get_season();
        $finals = $this->finals_presenter->present_league_finals(
            $league,
            $season,
            $this->league_match_queries,
            $this->fixture_detail_service
        );

        return array(
            'view_model' => new Cup_Draw_Page_View_Model(
                competition: $competition,
                league: $league,
                season: $season,
                tab: $this->text_param( array( array( $query, 'tab' ) ) ) ?? self::DEFAULT_TAB,
                finals: $finals,
                teams: $this->league_standings->get_league_standings( (int) $league->get_id(), '' === (string) $season ? null : (int) $season ),
                page: $this->text_param( array( array( $query, 'page' ) ) ) ?? self::DEFAULT_PAGE,
                view: $this->text_param( array( array( $query, 'view' ) ) ) ?? self::DEFAULT_VIEW,
            ),
        );
    }

    /**
     * Handles a draw action request and returns a redirect response when the action is processed.
     *
     * Dispatches the draw action using normalised request data and converts invalid status failures into an error response.
     *
     * @param array<string, mixed> $query Query parameters.
     * @param array<string, mixed> $post Posted form data.
     *
     * @return array<string, mixed>|null Redirect response data when handled, or null when no draw action was handled.
     */
    private function handle_draw_action( array $query, array $post ): ?array {
        $dto = new Draw_Action_Request_DTO(
            tournament_id: 0,
            league_id: $this->int_param( array( array( $query, 'league' ), array( $post, 'league_id' ), array( $query, 'league_id' ) ) ) ?? 0,
            season: $this->text_param( array( array( $post, 'season' ), array( $query, 'season' ) ) ),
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

        return $response->is_handled() ? $this->build_redirect_response( $query, $response ) : null;
    }

    /**
     * Builds a redirect response payload for a draw action.
     *
     * @param array<string, mixed>     $query Query arguments for the redirect URL.
     * @param Draw_Action_Response_DTO $response Draw action response data.
     *
     * @return array{redirect: string, message: string, message_type: string} Redirect response payload.
     */
    private function build_redirect_response( array $query, Draw_Action_Response_DTO $response ): array {
        $extra_args = array(
            'view' => 'draw'
        );
        if ( null !== $response->tab_override && '' !== $response->tab_override ) {
            $extra_args['tab'] = $response->tab_override;
        }

        return array(
            'redirect'     => Admin_Redirect_Url_Builder::cup_screen( $query, $extra_args ),
            'message'      => $response->message,
            'message_type' => Admin_Message_Mapper::to_legacy( $response->message_type ),
        );
    }

    /**
     * Resolves a competition by its identifier.
     *
     * @param int|null $competition_id Competition ID to resolve.
     *
     * @return object Resolved competition.
     * @throws Competition_Not_Found_Exception If the competition ID is null or no matching competition is found.
     */
    private function resolve_competition( ?int $competition_id ): object {
        $competition = $competition_id ? $this->competition_lookup->get_by_id( $competition_id ) : null;
        if ( ! $competition ) {
            throw new Competition_Not_Found_Exception( esc_html__( 'Competition not found', 'racketmanager' ) );
        }
        return $competition;
    }

    /**
     * Resolves a league by its identifier.
     *
     * @param int|null $league_id League ID to resolve.
     *
     * @return League Resolved league.
     * @throws League_Not_Found_Exception If the league ID is null or no matching league is found.
     */
    private function resolve_league( ?int $league_id ): League {
        $league = $league_id ? $this->league_repository->find_by_id( $league_id ) : null;
        if ( ! $league instanceof League ) {
            throw new League_Not_Found_Exception( esc_html__( 'League not found', 'racketmanager' ) );
        }
        return $league;
    }

    /**
     * Returns the first available integer parameter from the provided sources.
     *
     * @param array<int, array{0: array, 1: int|string}> $sources Ordered source and key pairs to inspect.
     *
     * @return int|null First matching value cast to an integer, or null when no value exists.
     */
    private function int_param( array $sources ): ?int {
        foreach ( $sources as [ $source, $key ] ) {
            if ( isset( $source[ $key ] ) ) {
                return intval( $source[ $key ] );
            }
        }
        return null;
    }

    /**
     * Returns the first sanitised text value found in the provided sources.
     *
     * @param array<int, array{0: array<string|int, mixed>, 1: string|int}> $sources Source/key pairs to inspect.
     *
     * @return string|null Sanitised text value, or null when no source contains its key.
     */
    private function text_param( array $sources ): ?string {
        foreach ( $sources as [ $source, $key ] ) {
            if ( isset( $source[ $key ] ) ) {
                return sanitize_text_field( wp_unslash( strval( $source[ $key ] ) ) );
            }
        }
        return null;
    }
}
