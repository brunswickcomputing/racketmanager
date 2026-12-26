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
use Racketmanager\Domain\Fixture\Exceptions\Fixture_Not_Found_Exception;
use Racketmanager\Domain\Shared\Exceptions\Invalid_Status_Exception;
use Racketmanager\Domain\League\Exceptions\League_Not_Found_Exception;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Domain\Team\Ports\Team_Repository_Interface;
use Racketmanager\Infrastructure\Wordpress\Request\Http_Request_Interface;
use Racketmanager\Application\Admin\Ports\Draw_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Lookup_Interface;
use Throwable;

/**
 * Cup Match Admin Controller.
 */
final readonly class Cup_Match_Admin_Controller {

    /**
     * Construct.
     *
     * @param Competition_Lookup_Interface     $competition_lookup Competition lookup.
     * @param League_Repository_Interface      $league_repository League repository.
     * @param Fixture_Repository_Interface     $fixture_repository Fixture repository.
     * @param Team_Repository_Interface        $team_repository Team repository.
     * @param Draw_Action_Dispatcher_Interface $draw_action_dispatcher Draw action dispatcher.
     * @param Action_Guard_Interface           $action_guard Action guard.
     * @param Http_Request_Interface           $request Request.
     */
    public function __construct(
        private Competition_Lookup_Interface $competition_lookup,
        private League_Repository_Interface $league_repository,
        private Fixture_Repository_Interface $fixture_repository,
        private Team_Repository_Interface $team_repository,
        private Draw_Action_Dispatcher_Interface $draw_action_dispatcher,
        private Action_Guard_Interface $action_guard,
        private Http_Request_Interface $request,
    ) {
    }

    /**
     * Builds the finals match edit page response.
     *
     * When handling a POST request, delegates to the post-action handler and returns its response when one is produced; otherwise loads the requested competition, league, and match to build the edit view model.
     *
     * @param array<string, mixed> $query Query parameters used to identify the season, final, competition, league, and match.
     * @param array<string, mixed> $post Submitted form data for POST actions.
     *
     * @return array<string, mixed> Page response data containing the fixtures edit view model, or a handled POST action response.
     *
     * @throws Throwable If capability checks, POST action handling, or entity loading fails.
     */
    public function match_page( array $query, array $post ): array {
        $this->action_guard->assert_capability( 'edit_matches' );

        if ( $this->request->is_post() ) {
            $result = $this->handle_post_action( $query, $post );
            if ( null !== $result ) {
                return $result;
            }
        }

        $season    = $this->query_int( $query, 'season' );
        $final_key = $this->request_string( array( $query ), 'final' );

        $competition = $this->load_competition( $this->query_int( $query, 'competition_id' ) );
        $league      = $this->load_league( $this->first_int( array( $query ), array( 'league', 'league_id' ) ) );
        $match       = $this->load_match( $this->query_int( $query, 'edit' ) );

        $final       = $league->championship?->get_finals( $final_key ?? false );
        $final_teams = $league->championship?->get_final_teams( $final['key'] ?? '' ) ?? array();
        $match_day   = $match->match_day ?? null;
        $form_title  = __( 'Edit Match', 'racketmanager' );

        return array(
            'view_model' => new Tournament_Fixtures_Page_View_Model(
                league: $league,
                tournament: $competition,
                competition: $competition,
                season: (string) $season,
                form_title: $form_title,
                submit_title: $form_title,
                fixtures: array( $match ),
                edit: true,
                bulk: false,
                is_finals: true,
                mode: 'edit',
                teams: $final_teams,
                single_cup_game: true,
                max_fixtures: 1,
                final_key: $final_key ?? '',
                home_title: $this->resolve_team_title( $match->home_team ?? null, $final_teams ),
                away_title: $this->resolve_team_title( $match->away_team ?? null, $final_teams ),
                match_day: $match_day ? (int) $match_day : null,
            ),
        );
    }

    /**
     * Handles a submitted draw action and builds the admin redirect payload.
     *
     * Converts invalid status failures into an error response and returns null when the dispatched action is not handled.
     *
     * @param array<array-key, mixed> $query Query parameters used to resolve context and build the redirect URL.
     * @param array<array-key, mixed> $post Posted form data for the draw action.
     *
     * @return array{redirect: string, message: string, message_type: string}|null Redirect payload for handled actions, or null when no action was handled.
     *
     * @throws Throwable If an uncaught error occurs while dispatching the action or building the redirect payload.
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

        $extra_args = ( null !== $response->tab_override && '' !== $response->tab_override )
            ? array( 'tab' => $response->tab_override )
            : array();

        return array(
            'redirect'     => Admin_Redirect_Url_Builder::cup_screen( $query, $extra_args ),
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
            throw new Competition_Not_Found_Exception( __( 'Competition not found', 'racketmanager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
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
            throw new League_Not_Found_Exception( __( 'League not found', 'racketmanager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }
        return $league;
    }

    /**
     * Loads a match fixture by its ID.
     *
     * @param int|null $match_id Match fixture ID to load.
     *
     * @return object Loaded match fixture.
     *
     * @throws Fixture_Not_Found_Exception When the match ID is null or no matching fixture exists.
     */
    private function load_match( ?int $match_id ): object {
        $match = $match_id ? $this->fixture_repository->find_by_id( $match_id ) : null;
        if ( ! $match ) {
            throw new Fixture_Not_Found_Exception( __( 'Match not found', 'racketmanager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }
        return $match;
    }

    /**
     * Resolves a team reference to its display title.
     *
     * @param mixed                                       $team_ref Numeric team ID or key into the final teams collection.
     * @param array<array-key, object{title: mixed}|null> $final_teams Teams keyed by non-numeric references.
     *
     * @return string The resolved team title, or an empty string when no matching team exists.
     */
    private function resolve_team_title( mixed $team_ref, array $final_teams ): string {
        $team = is_numeric( $team_ref )
            ? $this->team_repository->find_by_id( (int) $team_ref )
            : ( $final_teams[ $team_ref ] ?? null );
        return (string) ( $team?->title ?? '' );
    }
}
