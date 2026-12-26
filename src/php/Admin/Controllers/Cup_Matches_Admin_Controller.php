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
use Racketmanager\Application\League\Ports\League_Match_Query_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Lookup_Interface;
use Throwable;

/**
 * Handles the WordPress admin cup matches screen.
 *
 * Coordinates permission checks, draw action processing, redirect responses,
 * competition and league lookup, finals match loading, and construction of the
 * fixtures page view model for cup competitions.
 */
final readonly class Cup_Matches_Admin_Controller {

    private const string CAPABILITY = 'edit_matches';

    /**
     * Initialises the service with required competition, league, draw action, and guard dependencies.
     *
     * @param Competition_Lookup_Interface     $competition_lookup Competition lookup port.
     * @param League_Repository_Interface      $league_repository Repository for league persistence operations.
     * @param League_Match_Query_Interface     $league_match_queries Service for querying league data.
     * @param Draw_Action_Dispatcher_Interface $draw_action_dispatcher Dispatcher for draw-related actions.
     * @param Action_Guard_Interface           $action_guard Guard for validating whether actions are allowed.
     * @param Http_Request_Interface           $request Request source used to detect HTTP method.
     *
     * @return void
     */
    public function __construct(
        private Competition_Lookup_Interface $competition_lookup,
        private League_Repository_Interface $league_repository,
        private League_Match_Query_Interface $league_match_queries,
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
     * @throws Throwable When an unexpected error occurs.
     */
    public function matches_page( array $query, array $post ): array {
        $this->action_guard->assert_capability( self::CAPABILITY );

        if ( $this->request->is_post() ) {
            return $this->handle_post_action( $query, $post );
        }

        $season    = $this->query_int( $query, 'season' );
        $final_key = $this->request_string( array( $query ), 'final' );

        $competition = $this->load_competition( $this->query_int( $query, 'competition_id' ) );
        $league      = $this->load_league( $this->first_int( array( $query ), array( 'league', 'league_id' ) ) );

        $is_finals    = false;
        $mode         = 'add';
        $edit         = false;
        $matches      = array();
        $teams        = array();
        $form_title   = '';
        $submit_title = '';
        $max_matches  = 0;

        if ( $final_key ) {
            $is_finals = true;
            $mode      = 'edit';
            $edit      = true;

            $final       = $league->championship?->get_finals( $final_key );
            $max_matches = is_array( $final ) && isset( $final['num_matches'] ) ? (int) $final['num_matches'] : 0;

            /* translators: %s: round name */
            $form_title = sprintf( __( 'Edit Matches - %s', 'racketmanager' ), Final_Round_Lookup::name( $final_key, '__' ) );
            $match_args = array(
                'final'   => $final_key,
                'orderby' => array(
                    'id' => 'ASC',
                ),
            );
            if ( 'final' !== $final_key && ! empty( $league->current_season['home_away'] ) && 'true' === $league->current_season['home_away'] ) {
                $match_args['leg'] = 1;
            }
            $matches_result = $this->league_match_queries->get_matches( $league, $match_args );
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
            bulk: false,
            is_finals: $is_finals,
            mode: $mode,
            teams: $teams,
            single_cup_game: false,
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

    /**
     * Handles a submitted draw action and returns redirect metadata when the action is processed.
     *
     * Dispatches the action request, converts invalid status failures into an admin error response, and
     * returns null when the dispatcher does not handle the submitted action.
     *
     * @param array<string, mixed> $query Query parameters used to resolve league, season, and redirect context.
     * @param array<string, mixed> $post Submitted post data passed to the draw action dispatcher.
     *
     * @return array{redirect: string, message: string|null, message_type: string}|null Redirect payload for handled actions, or null when no action was handled.
     *
     * @throws Throwable If the dispatcher, redirect builder, or message mapper throws an uncaught exception.
     */
    private function handle_post_action( array $query, array $post ): ?array {
        $dto = new Draw_Action_Request_DTO(
            tournament_id: 0,
            league_id: $this->first_int( array( $query, $query, $post ), array( 'league', 'league_id', 'league_id' ) ) ?? 0,
            season: $this->request_string( array( $post, $query ), 'season' ),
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

        if ( ! $response->is_handled() ) {
            return null;
        }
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

    /**
     * Reads an integer value from a keyed source array.
     *
     * @param array<string, mixed> $source Source values keyed by name.
     * @param string               $key Key to read from the source array.
     *
     * @return int|null The integer value when the key is set, or null when it is absent.
     */
    private function query_int( array $source, string $key ): ?int {
        return isset( $source[ $key ] ) ? intval( $source[ $key ] ) : null;
    }

    /**
     * Returns the first integer value found for the given keys across indexed sources.
     *
     * @param array<int, array<array-key, mixed>> $sources Source arrays checked by matching key index, falling back to the first source.
     * @param array<int, array-key>               $keys Keys to search for in order.
     *
     * @return int|null The first matching value cast to an integer, or null when no key exists.
     */
    private function first_int( array $sources, array $keys ): ?int {
        foreach ( $keys as $i => $key ) {
            $source = $sources[ $i ] ?? $sources[0];
            if ( isset( $source[ $key ] ) ) {
                return intval( $source[ $key ] );
            }
        }
        return null;
    }

    /**
     * Retrieves the first matching request value from the provided sources.
     *
     * @param array<int, array<string, mixed>> $sources Ordered request data sources to search.
     * @param string                           $key Request key to retrieve.
     *
     * @return string|null The sanitized string value, or null when the key is not present.
     */
    private function request_string( array $sources, string $key ): ?string {
        foreach ( $sources as $source ) {
            if ( isset( $source[ $key ] ) ) {
                return sanitize_text_field( wp_unslash( strval( $source[ $key ] ) ) );
            }
        }
        return null;
    }

    /**
     * Loads a competition by ID.
     *
     * @param int|null $competition_id Competition ID to load.
     *
     * @return object The loaded competition.
     *
     * @throws Competition_Not_Found_Exception When the competition ID is null or no matching competition exists.
     */
    private function load_competition( ?int $competition_id ): object {
        $competition = $competition_id ? $this->competition_lookup->get_competition( $competition_id ) : null;
        if ( ! $competition ) {
            throw new Competition_Not_Found_Exception( esc_html__( 'Competition not found', 'racketmanager' ) );
        }
        return $competition;
    }

    /**
     * Loads a league by its identifier.
     *
     * @param int|null $league_id League identifier to load.
     *
     * @return League The loaded league instance.
     *
     * @throws League_Not_Found_Exception When the league ID is null or no matching league exists.
     */
    private function load_league( ?int $league_id ): League {
        $league = $league_id ? $this->league_repository->find_by_id( $league_id ) : null;
        if ( ! $league instanceof League ) {
            throw new League_Not_Found_Exception( esc_html__( 'League not found', 'racketmanager' ) );
        }
        return $league;
    }
}
