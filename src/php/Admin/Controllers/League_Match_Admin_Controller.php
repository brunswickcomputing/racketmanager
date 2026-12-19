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

/**
 * Handles administrator match-management requests for league fixtures.
 *
 * The controller resolves the target league and match context, enforces match-editing permissions,
 * and may update the league query service season before returning page view data or redirect metadata.
 */
final readonly class League_Match_Admin_Controller {

    /**
     * Initialises the service with its required collaborators.
     *
     * @param League_Service_Interface     $league_service League domain service.
     * @param League_Match_Query_Interface $league_match_queries League query service.
     * @param League_Team_Query_Interface  $league_team_queries League query service.
     * @param League_View_State_Interface  $league_view_state League query service.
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
     * @throws Invalid_Status_Exception If the user lacks permissions or championship is missing.
     */
    public function match_page( array $query, array $post ): array {
        // phpcs:enable Squiz.Commenting.FunctionCommentThrowTag.WrongNumber
        $this->action_guard->assert_capability( 'edit_matches' );

        $league = $this->resolve_league( $query, $post );
        $match  = null;
        $cup    = $league instanceof League ? ( $league->event->competition->is_championship ?? false ) : false;

        $single_cup_game = false;

        if ( isset( $query['edit'] ) ) {
            $match_id = intval( $query['edit'] );
            $match    = $this->fixture_repository->find_by_id( $match_id );
            if ( ! $match ) {
                throw new Fixture_Not_Found_Exception( esc_html__( 'Match not found', 'racketmanager' ) );
            }

            if ( isset( $match->final_round ) && '' !== $match->final_round ) {
                $cup             = true;
                $single_cup_game = true;
            }

            if ( ! $league && ! empty( $match->league_id ) ) {
                $league = $this->league_service->get_league( (int) $match->league_id );
                if ( $league instanceof League ) {
                    $this->league_view_state->set_season( $league );
                }
            }
        }

        if ( ! $league instanceof League ) {
            throw new League_Not_Found_Exception( esc_html__( 'League not found', 'racketmanager' ) );
        }

        $season = $league->current_season['name'] ?? ( method_exists( $league, 'get_season' ) ? $league->get_season() : '' );
        $group  = isset( $query['group'] ) ? sanitize_text_field( wp_unslash( strval( $query['group'] ) ) ) : '';
        if ( $cup && empty( $group ) ) {
            $group = $this->resolve_default_cup_group( $league );
        }

        $context = $this->resolve_fixtures_and_mode( $query, $league, $match, $cup, $group, (string) $season );

        $home_title = '';
        $away_title = '';
        $teams      = array();

        if ( $single_cup_game && null !== $match ) {
            $team_titles = $this->resolve_single_cup_match_team_titles( $league, $context['final_key'], $match );
            $home_title  = $team_titles['home_title'];
            $away_title  = $team_titles['away_title'];
        } elseif ( $context['is_finals'] ) {
            $teams = $league->championship->get_final_teams( $context['final_key'] ) ?? array();
            if ( 'add' === $context['mode'] && isset( $context['final'] ) ) {
                $this->populate_finals_round_teams(
                    $context['matches'],
                    $teams,
                    $context['final'],
                    (int) $league->championship->num_teams_first_round,
                    $context['max_matches'],
                    $league
                );
            }
        } else {
            $teams = $this->league_team_queries->get_league_teams(
                $league,
                array(
                    'season'  => $context['season'] ?? (string) $season,
                    'orderby' => array( 'title' => 'ASC' ),
                )
            );
        }

        $competition = $league->event->competition;
        $vm          = new Tournament_Fixtures_Page_View_Model(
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
            teams: is_array( $teams ) ? $teams : array(),
            single_cup_game: $single_cup_game,
            max_fixtures: $context['max_matches'],
            final_key: (string) $context['final_key'],
            home_title: $home_title,
            away_title: $away_title,
            match_day: $context['match_day'],
        );

        return array(
            'view_model' => $vm,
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

        $league = $this->league_service->get_league( $league_id );
        if ( $league instanceof League ) {
            $this->league_view_state->set_season( $league );
        }

        return $league instanceof League ? $league : null;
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
     * @throws Invalid_Status_Exception If championship is missing in finals mode.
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
            return array_merge(
                $this->prepare_single_match_edit( $match ),
                array(
                    'bulk'      => false,
                    'is_finals' => false,
                )
            );
        }

        if ( isset( $query['match_day'] ) ) {
            return array_merge(
                $this->prepare_match_day_matches( $query, $league, $cup, $group, $season ),
                array(
                    'is_finals' => false,
                    'final_key' => '',
                )
            );
        }

        if ( isset( $query['final'] ) ) {
            return array_merge(
                $this->prepare_finals_matches( $query, $league ),
                array(
                    'bulk'      => false,
                    'match_day' => null,
                )
            );
        }

        return array_merge(
            $this->prepare_add_matches( $query, $league, $cup, $group ),
            array(
                'is_finals' => false,
                'final_key' => '',
            )
        );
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
            'form_title'   => $form_title,
            'submit_title' => $form_title,
            'matches'      => array( 0 => $match ),
            'match_day'    => $match->match_day ?? null,
            'final_key'    => $match->final_round ?? '',
            'max_matches'  => 1,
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
            'match_day'    => $match_day,
            'season'       => $season,
            'form_title'   => $form_title,
            'submit_title' => $submit_title,
            'matches'      => $matches,
            'max_matches'  => $max_matches,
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
     * @throws Invalid_Status_Exception If championship is missing.
     */
    private function prepare_finals_matches( array $query, League $league ): array {
        if ( ! $league->championship ) {
            throw new Invalid_Status_Exception( esc_html__( 'Championship not found', 'racketmanager' ) );
        }

        $final_key = '' !== $query['final'] ? sanitize_text_field( wp_unslash( strval( $query['final'] ) ) ) : $league->championship->get_current_final_key();
        $mode      = isset( $query['mode'] ) ? sanitize_text_field( wp_unslash( strval( $query['mode'] ) ) ) : '';
        $edit      = 'edit' === $mode;

        $final       = $league->championship->get_finals( $final_key );
        $max_matches = (int) ( $final['num_matches'] ?? 0 );
        $matches     = array();

        if ( 'add' === $mode ) {
            /* translators: %s: round name */
            $form_title = sprintf( __( 'Add Matches - %s', 'racketmanager' ), Final_Round_Lookup::name( $final_key, '__' ) );
            for ( $h = 0; $h < $max_matches; $h++ ) {
                $matches[ $h ] = new stdClass();
                if ( 'final' !== $final_key ) {
                    $round = $final['round'] ?? 1;
                    if ( $round & 1 ) {
                        $matches[ $h ]->host = 'home';
                    } else {
                        $matches[ $h ]->host = 'away';
                    }
                }
                $matches[ $h ]->hour    = $league->event->competition->settings['default_match_start_time']['hour'] ?? 18;
                $matches[ $h ]->minutes = $league->event->competition->settings['default_match_start_time']['minutes'] ?? 0;
            }
        } else {
            /* translators: %s: round name */
            $form_title = sprintf( __( 'Edit Matches - %s', 'racketmanager' ), Final_Round_Lookup::name( $final_key, '__' ) );
            $match_args = array(
                'final'   => $final_key,
                'orderby' => array( 'id' => 'ASC' ),
            );
            if ( 'final' !== $final_key && ! empty( $league->current_season['home_away'] ) && 'true' === $league->current_season['home_away'] ) {
                $match_args['leg'] = 1;
            }
            $matches = $this->league_match_queries->get_matches( $league, $match_args );
        }

        return array(
            'is_finals'    => true,
            'final_key'    => $final_key,
            'mode'         => $mode,
            'edit'         => $edit,
            'form_title'   => $form_title,
            'submit_title' => $form_title,
            'matches'      => $matches,
            'max_matches'  => $max_matches,
            'final'        => $final,
        );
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

        $match_day        = 1;
        $matches          = array();
        $matches[0]       = new stdClass();
        $matches[0]->year = ( isset( $query['season'] ) && is_numeric( $query['season'] ) ) ? intval( $query['season'] ) : gmdate( 'Y' );
        for ( $i = 0; $i < $max_matches; $i++ ) {
            $matches[ $i ]          = new stdClass();
            $matches[ $i ]->hour    = $league->event->competition->settings['default_match_start_time']['hour'] ?? 18;
            $matches[ $i ]->minutes = $league->event->competition->settings['default_match_start_time']['minutes'] ?? 0;
        }

        return array(
            'mode'         => 'add',
            'edit'         => false,
            'bulk'         => $cup,
            'submit_title' => $submit_title,
            'form_title'   => $form_title,
            'max_matches'  => $max_matches,
            'match_day'    => $match_day,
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

        return (string) ( $team->title ?? '' );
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
        array &$matches,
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
            $first_round = true;
            $team_array  = match ( $max_matches ) {
                1       => array( 1 ),
                2       => array( 1, 3 ),
                4       => array( 1, 5, 3, 7 ),
                8       => array( 1, 9, 4, 12, 11, 14, 7, 15 ),
                16      => array( 1, 17, 9, 25, 4, 21, 13, 28, 6, 22, 14, 30, 7, 23, 15, 31 ),
                32      => array( 1, 33, 17, 49, 9, 41, 25, 57, 4, 36, 20, 52, 12, 44, 28, 60, 6, 38, 22, 54, 14, 46, 30, 62, 7, 39, 23, 55, 15, 47, 31, 63 ),
                default => array(),
            };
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
