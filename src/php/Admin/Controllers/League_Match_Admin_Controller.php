<?php
declare( strict_types=1 );

namespace Racketmanager\Admin\Controllers;

use Exception;
use Racketmanager\Admin\View_Models\Tournament_Fixtures_Page_View_Model;
use Racketmanager\Domain\Competition\Final_Round_Lookup;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Shared\Exceptions\Invalid_Status_Exception;
use Racketmanager\Domain\League\Exceptions\League_Not_Found_Exception;
use Racketmanager\Domain\Fixture\Exceptions\Fixture_Not_Found_Exception;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Application\League\Ports\League_Match_Query_Interface;
use Racketmanager\Application\League\Ports\League_Team_Query_Interface;
use Racketmanager\Application\League\Ports\League_View_State_Interface;
use Racketmanager\Application\League\Ports\League_Service_Interface;
use Racketmanager\Application\Club\Ports\Team_Service_Interface;
use stdClass;
use Throwable;

/**
 * Handles administrator match-management requests for league fixtures.
 *
 * The controller resolves the target league and match context, enforces match-editing permissions,
 * and may update the league query service season before returning page view data or redirect metadata.
 */
final readonly class League_Match_Admin_Controller {

    /**
     * Default fixture start hour when the competition does not define one.
     */
    private const int DEFAULT_START_HOUR = 18;

    /**
     * Default fixture start minutes when the competition does not define one.
     */
    private const int DEFAULT_START_MINUTES = 0;

    /**
     * First round home seed order keyed by number of matches in the round.
     *
     * @var array<int, array<int, int>>
     */
    private const array FIRST_ROUND_SEEDING = array(
        1  => array( 1 ),
        2  => array( 1, 3 ),
        4  => array( 1, 5, 3, 7 ),
        8  => array( 1, 9, 4, 12, 11, 14, 7, 15 ),
        16 => array( 1, 17, 9, 25, 4, 21, 13, 28, 6, 22, 14, 30, 7, 23, 15, 31 ),
        32 => array( 1, 33, 17, 49, 9, 41, 25, 57, 4, 36, 20, 52, 12, 44, 28, 60, 6, 38, 22, 54, 14, 46, 30, 62, 7, 39, 23, 55, 15, 47, 31, 63 ),
    );

    /**
     * Initialises the controller with its required collaborators.
     *
     * @param League_Service_Interface     $league_service League domain service.
     * @param League_Match_Query_Interface $league_match_queries League match query service.
     * @param League_Team_Query_Interface  $league_team_queries League team query service.
     * @param League_View_State_Interface  $league_view_state League view state (current season) service.
     * @param Team_Service_Interface       $team_service Team domain service.
     * @param Fixture_Repository_Interface $fixture_repository Fixture repository.
     * @param Action_Guard_Interface       $action_guard Action authorization guard.
     *
     * @return void
     */
    public function __construct(
        private League_Service_Interface $league_service,
        private League_Match_Query_Interface $league_match_queries,
        private League_Team_Query_Interface $league_team_queries,
        private League_View_State_Interface $league_view_state,
        private Team_Service_Interface $team_service,
        private Fixture_Repository_Interface $fixture_repository,
        private Action_Guard_Interface $action_guard,
    ) {
    }

    // phpcs:disable Squiz.Commenting.FunctionCommentThrowTag.WrongNumber
    /**
     * Builds the match management page data from request query and post input.
     *
     * The method enforces the edit matches capability and may update the league query service season while resolving the current league context.
     *
     * @param array<string, mixed> $query Query-string request data.
     * @param array<string, mixed> $post Posted form data.
     *
     * @return array<string, mixed> Match page view data.
     *
     * @throws Fixture_Not_Found_Exception If the requested match cannot be found.
     * @throws League_Not_Found_Exception If a league cannot be resolved from the request or match.
     * @throws Invalid_Status_Exception | Throwable If the user lacks permissions or championship is missing.
     */
    public function match_page( array $query, array $post ): array {
        // phpcs:enable Squiz.Commenting.FunctionCommentThrowTag.WrongNumber
        $this->action_guard->assert_capability( 'edit_matches' );

        $league = $this->resolve_league( $query, $post );
        $cup    = $league instanceof League && ( $league->event->competition->is_championship ?? false );

        $match           = $this->resolve_edit_match( $query );
        $single_cup_game = $this->is_single_cup_game( $match );
        if ( $single_cup_game ) {
            $cup = true;
        }

        if ( null !== $match && ! $league && ! empty( $match->league_id ) ) {
            $league = $this->load_league_with_season( (int) $match->league_id );
        }

        if ( ! $league instanceof League ) {
            throw new League_Not_Found_Exception( esc_html__( 'League not found', 'racketmanager' ) );
        }

        $season = $this->resolve_season( $league );
        $group  = $this->resolve_group( $query, $league, $cup );

        $context = $this->resolve_fixtures_and_mode( $query, $league, $match, $cup, $group, $season );
        $teams   = $this->resolve_teams( $league, $match, $single_cup_game, $context, $season );

        return array(
            'view_model' => $this->build_view_model( $league, $context, $teams, $single_cup_game, $season ),
        );
    }

    /**
     * Resolves the teams (or single cup match team titles) for the page.
     *
     * Populates finals add-mode fixtures with seeded or previous-round teams as a side effect.
     *
     * @param League               $league Target league.
     * @param Fixture|null         $match Fixture being edited, if any.
     * @param bool                 $single_cup_game Whether a single cup game is being edited.
     * @param array<string, mixed> $context Fixture context (matches may be populated by reference).
     * @param string               $season Current season name.
     *
     * @return array{teams: mixed, home_title: string, away_title: string}
     */
    private function resolve_teams( League $league, ?Fixture $match, bool $single_cup_game, array $context, string $season ): array {
        $result = array(
            'teams'      => array(),
            'home_title' => '',
            'away_title' => '',
        );

        if ( $single_cup_game && null !== $match ) {
            $team_titles          = $this->resolve_single_cup_match_team_titles( $league, $context['final_key'], $match );
            $result['home_title'] = $team_titles['home_title'];
            $result['away_title'] = $team_titles['away_title'];
        } elseif ( $context['is_finals'] ) {
            $teams = $league->championship->get_final_teams( $context['final_key'] ) ?? array();
            if ( 'add' === $context['mode'] && isset( $context['final'] ) ) {
                $this->populate_finals_round_teams(
                    $context['matches'],
                    $teams,
                    $context['final'],
                    $league->championship->num_teams_first_round,
                    $context['max_matches'],
                    $league
                );
            }
            $result['teams'] = $teams;
        } else {
            $result['teams'] = $this->league_team_queries->get_league_teams(
                $league,
                array(
                    'season'  => $context['season'] ?? $season,
                    'orderby' => array( 'title' => 'ASC' ),
                )
            );
        }

        return $result;
    }

    /**
     * Builds the tournament fixtures page view model.
     *
     * @param League                                                      $league Target league.
     * @param array<string, mixed>                                        $context Fixture context.
     * @param array{teams: mixed, home_title: string, away_title: string} $teams Resolved teams and titles.
     * @param bool                                                        $single_cup_game Whether a single cup game is being edited.
     * @param string                                                      $season Current season name.
     *
     * @return Tournament_Fixtures_Page_View_Model
     */
    private function build_view_model( League $league, array $context, array $teams, bool $single_cup_game, string $season ): Tournament_Fixtures_Page_View_Model {
        $competition = $league->event->competition;

        return new Tournament_Fixtures_Page_View_Model(
            league: $league,
            tournament: $competition,
            competition: $competition,
            season: (string) ( $context['season'] ?? $season ),
            form_title: $context['form_title'],
            submit_title: $context['submit_title'],
            fixtures: is_array( $context['matches'] ) ? $context['matches'] : array(),
            edit: $context['edit'],
            bulk: $context['bulk'],
            is_finals: $context['is_finals'],
            mode: $context['mode'],
            teams: is_array( $teams['teams'] ) ? $teams['teams'] : array(),
            single_cup_game: $single_cup_game,
            max_fixtures: $context['max_matches'],
            final_key: (string) $context['final_key'],
            home_title: $teams['home_title'],
            away_title: $teams['away_title'],
            match_day: $context['match_day'],
        );
    }

    /**
     * Resolves the league from request query/post parameters and sets season on the query service if found.
     *
     * @param array<string, mixed> $query Request query array.
     * @param array<string, mixed> $post Request post array.
     *
     * @return League|null
     */
    private function resolve_league( array $query, array $post ): ?League {
        $league_id = isset( $query['league_id'] ) ? intval( $query['league_id'] ) : intval( $post['league_id'] ?? 0 );
        if ( ! $league_id ) {
            return null;
        }

        return $this->load_league_with_season( $league_id );
    }

    /**
     * Loads a league by ID and sets its season on the view state if found.
     *
     * @param int $id League ID.
     *
     * @return League|null
     */
    private function load_league_with_season( int $id ): ?League {
        $league = $this->league_service->get_league( $id );
        if ( ! $league instanceof League ) {
            return null;
        }
        $this->league_view_state->set_season( $league );

        return $league;
    }

    /**
     * Resolves the match being edited from the request, if any.
     *
     * @param array<string, mixed> $query Request query array.
     *
     * @return Fixture|null Null when not in single edit mode.
     *
     * @throws Fixture_Not_Found_Exception If the requested match cannot be found.
     */
    private function resolve_edit_match( array $query ): ?Fixture {
        if ( ! isset( $query['edit'] ) ) {
            return null;
        }
        $match = $this->fixture_repository->find_by_id( intval( $query['edit'] ) );
        if ( ! $match ) {
            throw new Fixture_Not_Found_Exception( esc_html__( 'Match not found', 'racketmanager' ) );
        }

        return $match;
    }

    /**
     * Determines whether the match is a single cup (finals round) game.
     *
     * @param Fixture|null $match Fixture.
     *
     * @return bool
     */
    private function is_single_cup_game( ?Fixture $match ): bool {
        return null !== $match && isset( $match->final_round ) && '' !== $match->final_round;
    }

    /**
     * Resolves the current season name for the league.
     *
     * @param League $league Target league.
     *
     * @return string
     */
    private function resolve_season( League $league ): string {
        return (string) ( $league->current_season['name'] ?? ( method_exists( $league, 'get_season' ) ? $league->get_season() : '' ) );
    }

    /**
     * Resolves the active group from the request, defaulting for cups.
     *
     * @param array<string, mixed> $query Request query array.
     * @param League               $league Target league.
     * @param bool                 $cup Whether the competition is a cup/championship.
     *
     * @return string
     */
    private function resolve_group( array $query, League $league, bool $cup ): string {
        $group = isset( $query['group'] ) ? sanitize_text_field( wp_unslash( strval( $query['group'] ) ) ) : '';
        if ( $cup && empty( $group ) ) {
            $group = $this->resolve_default_cup_group( $league );
        }

        return $group;
    }

    /**
     * Resolves fixture and page metadata across single edit, match day, finals, and add modes.
     *
     * @param array<string, mixed> $query Request query parameters.
     * @param League               $league Target league.
     * @param Fixture|null         $match Target fixture if editing a single match.
     * @param bool                 $cup Whether the competition is a cup/championship.
     * @param string               $group Active group name.
     * @param string               $season Current season name.
     *
     * @return array<string, mixed>
     *
     * @throws Invalid_Status_Exception | Throwable If championship is missing in finals mode.
     */
    private function resolve_fixtures_and_mode(
        array $query,
        League $league,
        ?Fixture $match,
        bool $cup,
        string $group,
        string $season
    ): array {
        if ( isset( $query['edit'] ) && null !== $match ) {
            $response = $this->prepare_single_match_edit( $match );
        } elseif ( isset( $query['match_day'] ) ) {
            $response = $this->prepare_match_day_matches( $query, $league, $cup, $group, $season );
        } elseif ( isset( $query['final'] ) ) {
            $response = $this->prepare_finals_matches( $query, $league );
        } else {
            $response = $this->prepare_add_matches( $query, $league, $cup, $group );
        }
        return $response;
    }

    /**
     * Creates blank fixtures pre-filled with the competition default start time.
     *
     * @param League $league Target league.
     * @param int    $count Number of fixtures to create.
     *
     * @return array<int, stdClass>
     */
    private function create_blank_fixtures( League $league, int $count ): array {
        $start_time = $league->event->competition->settings['default_match_start_time'] ?? array();
        $fixtures   = array();
        for ( $i = 0; $i < $count; $i++ ) {
            $fixtures[ $i ]          = new stdClass();
            $fixtures[ $i ]->hour    = $start_time['hour'] ?? self::DEFAULT_START_HOUR;
            $fixtures[ $i ]->minutes = $start_time['minutes'] ?? self::DEFAULT_START_MINUTES;
        }

        return $fixtures;
    }

    /**
     * Resolves the default group for a cup league.
     *
     * @param League $league Target league.
     *
     * @return string
     */
    private function resolve_default_cup_group( League $league ): string {
        $groups = ( $league->groups ?? '' );
        if ( ! is_array( $groups ) ) {
            $groups = explode( ';', $groups );
        }

        return $groups[0] ?? '';
    }

    /**
     * Prepares view and fixture data for single match edit mode.
     *
     * @param Fixture $match Target fixture.
     *
     * @return array<string, mixed>
     */
    private function prepare_single_match_edit( Fixture $match ): array {
        $form_title = __( 'Edit Match', 'racketmanager' );

        return array(
            'mode'         => 'edit',
            'edit'         => true,
            'bulk'         => false,
            'is_finals'    => false,
            'form_title'   => $form_title,
            'submit_title' => $form_title,
            'matches'      => array( 0 => $match ),
            'match_day'    => $match->match_day ?? null,
            'final_key'    => $match->final_round ?? '',
            'max_matches'  => 1,
            'season'       => null,
            'final'        => null,
        );
    }

    /**
     * Prepares view and fixture data for match day edit mode.
     *
     * @param array<string, mixed> $query Request query parameters.
     * @param League               $league Target league.
     * @param bool                 $cup Whether the competition is a cup/championship.
     * @param string               $group Active group.
     * @param string               $season Current season name.
     *
     * @return array<string, mixed>
     */
    private function prepare_match_day_matches( array $query, League $league, bool $cup, string $group, string $season ): array {
        $match_day = intval( $query['match_day'] );
        $season    = isset( $query['season'] ) ? sanitize_text_field( wp_unslash( strval( $query['season'] ) ) ) : $season;

        $match_args = array(
            'match_day' => $match_day,
            'season'    => $season,
        );
        if ( $cup ) {
            $match_args['group'] = $group;
        }

        /* translators: %d: Match day */
        $form_title   = sprintf( __( 'Edit Matches - Match Day %d', 'racketmanager' ), $match_day );
        $submit_title = __( 'Edit Matches', 'racketmanager' );

        $matches     = $this->league_match_queries->get_matches( $league, $match_args );
        $max_matches = count( $matches );

        return array(
            'mode'         => 'edit',
            'edit'         => true,
            'bulk'         => true,
            'is_finals'    => false,
            'final_key'    => '',
            'match_day'    => $match_day,
            'season'       => $season,
            'form_title'   => $form_title,
            'submit_title' => $submit_title,
            'matches'      => $matches,
            'max_matches'  => $max_matches,
            'final'        => null,
        );
    }

    /**
     * Prepares view and fixture data for championship finals (add or edit).
     *
     * @param array<string, mixed> $query Request query parameters.
     * @param League               $league Target league.
     *
     * @return array<string, mixed>
     *
     * @throws Invalid_Status_Exception | Throwable If championship is missing.
     */
    private function prepare_finals_matches( array $query, League $league ): array {
        if ( ! $league->championship ) {
            throw new Invalid_Status_Exception( esc_html__( 'Championship not found', 'racketmanager' ) );
        }
        $final_key = $this->get_query_string( $query, 'final' );
        if ( '' === $final_key ) {
            $final_key = $league->championship->get_current_final_key();
        }
        $mode        = $this->get_query_string( $query, 'mode' );
        $is_add      = 'add' === $mode;
        $final       = $league->championship->get_finals( $final_key );
        $max_matches = (int) ( $final['num_matches'] ?? 0 );
        $matches     = $is_add
            ? $this->prepare_new_final_fixtures( $league, $final_key, $final ?? array(), $max_matches )
            : $this->get_existing_final_fixtures( $league, $final_key );
        $title_label = $is_add ? __( 'Add Matches', 'racketmanager' ) : __( 'Edit Matches', 'racketmanager' );
        $form_title  = sprintf( '%s - %s', $title_label, Final_Round_Lookup::name( $final_key, '__' ) );

        return array(
            'is_finals'    => true,
            'final_key'    => $final_key,
            'mode'         => $mode,
            'edit'         => 'edit' === $mode,
            'bulk'         => false,
            'match_day'    => null,
            'season'       => null,
            'form_title'   => $form_title,
            'submit_title' => $form_title,
            'matches'      => $matches,
            'max_matches'  => $max_matches,
            'final'        => $final,
        );
    }

    /**
     * Retrieves and sanitises a query value by key.
     *
     * @param array<string, mixed> $query Query parameters.
     * @param string               $key Query parameter key.
     *
     * @return string
     */
    private function get_query_string( array $query, string $key ): string {
        return isset( $query[ $key ] ) ? sanitize_text_field( wp_unslash( strval( $query[ $key ] ) ) ) : '';
    }

    /**
     * Prepares blank final fixtures and assigns host sides for non-final rounds.
     *
     * For non-final keys, odd rounds host at home and even rounds host away.
     *
     * @param League             $league League used to create the fixtures.
     * @param string             $final_key Final stage key.
     * @param array{round?: int} $final_rounds Final stage metadata.
     * @param int                $max_matches Maximum number of fixtures to create.
     *
     * @return array<int, Fixture>
     *
     * @throws Throwable If blank fixture creation fails.
     */
    private function prepare_new_final_fixtures( League $league, string $final_key, array $final_rounds, int $max_matches ): array {
        $fixtures = $this->create_blank_fixtures( $league, $max_matches );
        if ( 'final' !== $final_key ) {
            $host = ( ( $final_rounds['round'] ?? 1 ) & 1 ) ? 'home' : 'away';
            foreach ( $fixtures as $fixture ) {
                $fixture->host = $host;
            }
        }
        return $fixtures;
    }

    /**
     * Retrieves existing fixtures for the requested final stage.
     *
     * @param League $league League whose fixtures should be queried.
     * @param string $final_key Final stage key to match.
     *
     * @return array Existing final fixture matches ordered by ascending ID.
     *
     * @throws Throwable If the match query fails.
     */
    private function get_existing_final_fixtures( League $league, string $final_key ): array {
        $match_args = array(
            'final'   => $final_key,
            'orderby' => array( 'id' => 'ASC' ),
        );
        if ( 'final' !== $final_key && $this->is_home_away( $league ) ) {
            $match_args['leg'] = 1;
        }
        return $this->league_match_queries->get_matches( $league, $match_args );
    }

    /**
     * Determines whether the league's current season uses a home-and-away format.
     *
     * @param League $league League to inspect.
     *
     * @return bool
     */
    private function is_home_away( League $league ): bool {
        return 'true' === ( $league->current_season['home_away'] ?? null );
    }

    /**
     * Prepares view and fixture data for adding standard league or cup group matches.
     *
     * @param array<string, mixed> $query Request query parameters.
     * @param League               $league Target league.
     * @param bool                 $cup Whether the competition is a cup/championship.
     * @param string               $group Active group.
     *
     * @return array<string, mixed>
     */
    private function prepare_add_matches( array $query, League $league, bool $cup, string $group ): array {
        $submit_title = __( 'Add Matches', 'racketmanager' );
        if ( $cup ) {
            /* translators: %s: group name */
            $form_title  = sprintf( __( 'Add Matches - Group %s', 'racketmanager' ), $group );
            $num_days    = (int) ( $league->current_season['num_match_days'] ?? 1 );
            $max_matches = (int) ceil( ( $league->num_teams / 2 ) * $num_days );
        } else {
            $form_title  = $submit_title;
            $max_matches = (int) ceil( (float) ( $league->num_teams_total ?? 0 ) );
        }

        $matches = $this->create_blank_fixtures( $league, $max_matches );
        if ( empty( $matches ) ) {
            // Preserve legacy placeholder fixture when no matches are expected.
            $matches[0]       = new stdClass();
            $matches[0]->year = ( isset( $query['season'] ) && is_numeric( $query['season'] ) ) ? intval( $query['season'] ) : gmdate( 'Y' );
        }

        return array(
            'mode'         => 'add',
            'edit'         => false,
            'bulk'         => $cup,
            'is_finals'    => false,
            'final_key'    => '',
            'season'       => null,
            'final'        => null,
            'submit_title' => $submit_title,
            'form_title'   => $form_title,
            'max_matches'  => $max_matches,
            'match_day'    => 1,
            'matches'      => $matches,
        );
    }

    /**
     * Resolves home and away team titles for a single cup match.
     *
     * @param League  $league Target league.
     * @param string  $final_key Final round key.
     * @param Fixture $match Fixture.
     *
     * @return array{home_title: string, away_title: string}
     */
    private function resolve_single_cup_match_team_titles( League $league, string $final_key, Fixture $match ): array {
        $final       = $league->championship->get_finals( $final_key );
        $final_teams = $league->championship->get_final_teams( $final['key'] ?? '' ) ?? array();

        return array(
            'home_title' => $this->resolve_single_cup_team_title( $match->home_team ?? null, $final_teams ),
            'away_title' => $this->resolve_single_cup_team_title( $match->away_team ?? null, $final_teams ),
        );
    }

    /**
     * Resolves the title for a single cup team reference.
     *
     * @param mixed                     $team_ref Team ID or placeholder key.
     * @param array<string, mixed>|null $final_teams Final teams lookup.
     *
     * @return string
     */
    private function resolve_single_cup_team_title( mixed $team_ref, ?array $final_teams ): string {
        if ( is_numeric( $team_ref ) ) {
            try {
                $team = $this->team_service->get_team_by_id( (int) $team_ref );
            } catch ( Exception ) {
                $team = null;
            }

            return $team?->title ?? '';
        }

        $team = $final_teams[ $team_ref ] ?? null;

        return $team->title ?? '';
    }

    /**
     * Populates seeded or previous-round teams for finals add mode fixtures.
     *
     * @param array<int, stdClass>      $matches Match fixtures to populate.
     * @param array<string, mixed>|null $teams Finals teams lookup.
     * @param array<string, mixed>      $final_data Final round metadata.
     * @param int                       $num_first_round Number of teams in the first round.
     * @param int                       $max_matches Maximum number of matches in this round.
     * @param League                    $league Target league.
     *
     * @return void
     */
    private function populate_finals_round_teams(
        array $matches,
        ?array $teams,
        array $final_data,
        int $num_first_round,
        int $max_matches,
        League $league
    ): void {
        $round = $final_data['round'] ?? 1;
        if ( 1 !== intval( $round ) ) {
            $prev_round      = ( (int) $final_data['round'] ) - 1;
            $prev_round_name = $league->championship->get_final_keys( $prev_round );
            $first_round     = false;
            $home_team       = 1;
            $away_team       = 2;
        } else {
            $prev_round_name = null;
            $first_round     = true;
            $team_array      = self::FIRST_ROUND_SEEDING[ $max_matches ] ?? array();
            $home_team       = null;
            $away_team       = null;
        }
        for ( $i = 0; $i < $max_matches; $i++ ) {
            if ( $first_round ) {
                $home_team      = $team_array[ $i ] ?? 1;
                $home_team_name = $home_team . '_';
                $away_team      = ( $num_first_round + 1 ) - $home_team;
                $away_team_name = $away_team . '_';
            } else {
                $home_team_name = '1_' . $prev_round_name . '_' . $home_team;
                $away_team_name = '1_' . $prev_round_name . '_' . $away_team;
            }
            $matches[ $i ]->home_team = $teams[ $home_team_name ]->id ?? null;
            $matches[ $i ]->away_team = $teams[ $away_team_name ]->id ?? null;
            if ( $first_round ) {
                ++$home_team;
            } else {
                $home_team += 2;
                $away_team += 2;
            }
        }
    }
}
