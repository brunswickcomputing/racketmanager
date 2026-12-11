<?php
declare( strict_types=1 );
/**
 * Results Fixtures Tab Handler
 *
 * Coordinates match data queries and presentation across the 6 fixture tabs.
 *
 * @package RacketManager
 * @subpackage Admin/Controllers
 */

namespace Racketmanager\Admin\Controllers;

use DateMalformedStringException;
use Racketmanager\Admin\Presenters\Admin_Fixture_Confirmed_Status_Presenter;
use Racketmanager\Admin\Presenters\Admin_Results_Match_Presenter;
use Racketmanager\Admin\View_Models\Admin_Results_Match_View_Model;
use Racketmanager\Application\Fixture\Ports\Fixture_Link_Service_Interface;
use Racketmanager\Admin\DTO\Results\Admin_Results_Match_DTO;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Infrastructure\Wordpress\Options\Option_Service;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Application\Fixture\Ports\Fixture_Relation_Loader_Interface;
use Throwable;

/**
 * Class Results_Fixtures_Tab_Handler
 *
 * Assembles match view models for the results fixture tabs.
 */
final readonly class Results_Fixtures_Tab_Handler {

    /**
     * @param Fixture_Repository_Interface      $fixture_repository      Fixture repository.
     * @param Admin_Results_Match_Presenter     $results_match_presenter Presenter for match rows.
     * @param Option_Service                    $option_service          Option service.
     * @param Fixture_Relation_Loader_Interface $relation_loader         Relation loader for fixtures.
     * @param Fixture_Link_Service_Interface    $link_service            Link service for fixtures.
     */
    public function __construct(
        private Fixture_Repository_Interface $fixture_repository,
        private Admin_Results_Match_Presenter $results_match_presenter,
        private Option_Service $option_service,
        private Fixture_Relation_Loader_Interface $relation_loader,
        private Fixture_Link_Service_Interface $link_service,
    ) {
    }

    /**
     * Assemble match view models for all 6 fixture tabs.
     *
     * @return array{
     *     pending_results_matches: Admin_Results_Match_View_Model[],
     *     awaiting_confirmation_matches: Admin_Results_Match_View_Model[],
     *     challenged_results_matches: Admin_Results_Match_View_Model[],
     *     approved_results_matches: Admin_Results_Match_View_Model[],
     *     postponed_matches: Admin_Results_Match_View_Model[],
     *     tournament_results_matches: Admin_Results_Match_View_Model[],
     * }
     */
    public function get_tab_data(): array {
        $league_result_pending     = $this->option_value( 'league', 'resultPending' );
        $tournament_result_pending = $this->option_value( 'tournament', 'resultPending' );

        return array(
            'pending_results_matches'       => $this->present_results_matches(
                array(
                    'time'             => 'outstanding',
                    'competition_type' => 'league',
                    'orderby'          => array(
                        'updated' => 'ASC',
                        'id'      => 'ASC',
                    ),
                    'resultPending'    => $league_result_pending,
                ),
                'pending-results',
                true,
                __( 'Result pending', 'racketmanager' ),
                $league_result_pending
            ),
            'awaiting_confirmation_matches' => $this->present_results_matches(
                array(
                    'status'  => 'P',
                    'orderby' => array(
                        'updated' => 'ASC',
                        'id'      => 'ASC',
                    ),
                ),
                'awaiting-confirmation'
            ),
            'challenged_results_matches'    => $this->present_results_matches(
                array(
                    'status'  => 'C',
                    'orderby' => array(
                        'updated' => 'ASC',
                        'id'      => 'ASC',
                    ),
                ),
                'challenge-results'
            ),
            'approved_results_matches'      => $this->present_results_matches(
                array(
                    'status'  => 'A',
                    'orderby' => array(
                        'updated' => 'ASC',
                        'id'      => 'ASC',
                    ),
                ),
                'results'
            ),
            'postponed_matches'             => $this->present_results_matches(
                array(
                    'status'        => 'D',
                    'orderby'       => array(
                        'updated' => 'ASC',
                        'id'      => 'ASC',
                    ),
                    'resultPending' => $league_result_pending,
                ),
                'postponed',
                true,
                '',
                $league_result_pending
            ),
            'tournament_results_matches'    => $this->present_results_matches(
                array(
                    'time'             => 'outstanding',
                    'competition_type' => 'tournament',
                    'orderby'          => array(
                        'updated' => 'ASC',
                        'id'      => 'ASC',
                    ),
                    'resultPending'    => $tournament_result_pending,
                ),
                'tournament',
                false,
                '',
                $tournament_result_pending
            ),
        );
    }

    /**
     * Query matches from repository, hydrate, and format with presenter.
     *
     * @param array<string, mixed> $match_args          Query filters for find_all.
     * @param string               $referrer            Origin tab identifier.
     * @param bool                 $include_result_path Whether to build a direct result submission link.
     * @param string               $default_tooltip     Default tooltip text.
     * @param mixed                $result_pending      Threshold value for overdue calculation.
     *
     * @return Admin_Results_Match_View_Model[]
     * @throws Throwable When an error occurs during the presentation process.
     */
    private function present_results_matches(
        array $match_args,
        string $referrer,
        bool $include_result_path = true,
        string $default_tooltip = '',
        mixed $result_pending = null
    ): array {
        if ( empty( $match_args['resultPending'] ) ) {
            unset( $match_args['resultPending'] );
        }

        $matches = $this->fixture_repository->find_all( $match_args );
        if ( ! is_array( $matches ) ) {
            $matches = array();
        }

        $hydrated     = array();
        $league_cache = array();
        foreach ( $matches as $match ) {
            $full = $this->hydrate_match( $match, $result_pending, $league_cache );
            if ( $full instanceof Admin_Results_Match_DTO ) {
                $hydrated[] = $full;
            }
        }

        return $this->results_match_presenter->present_collection(
            $hydrated,
            $referrer,
            $include_result_path,
            $default_tooltip,
            $result_pending
        );
    }

    /**
     * Hydrate lightweight match objects or Fixture entities into Admin_Results_Match_DTO instances.
     *
     * Enriches Fixture relations (teams and league) and generates canonical links.
     *
     * @param mixed              $match          Match row, entity, or ID.
     * @param mixed              $result_pending Optional overdue threshold offset in hours.
     * @param array<int, object> $league_cache   Cache of loaded league objects keyed by ID.
     *
     * @return Admin_Results_Match_DTO|null
     * @throws DateMalformedStringException When fixture date is malformed.
     */
    private function hydrate_match( mixed $match, mixed $result_pending = null, array &$league_cache = array() ): ?Admin_Results_Match_DTO {
        if ( $match instanceof Admin_Results_Match_DTO ) {
            return $match;
        }

        if ( ! is_object( $match ) && ! is_numeric( $match ) ) {
            return null;
        }

        $id = 0;
        if ( is_numeric( $match ) ) {
            $id = (int) $match;
        } elseif ( is_object( $match ) && ! $match instanceof Fixture && isset( $match->id ) && ! isset( $match->link ) && ! isset( $match->match_title ) && ! isset( $match->fixture_title ) ) {
            $id = (int) $match->id;
        }

        if ( $id > 0 ) {
            $hydrated = $this->fixture_repository->find_by_id( $id );
            if ( is_object( $hydrated ) ) {
                $source = $hydrated;
            } elseif ( is_object( $match ) ) {
                $source = $match;
            } else {
                return null;
            }
        } else {
            $source = $match;
        }

        if ( ! is_object( $source ) ) {
            return null;
        }

        if ( $source instanceof Fixture ) {
            $league_id = $source->get_league_id();
            if ( null === $source->get_league() && $league_id && isset( $league_cache[ $league_id ] ) ) {
                $source->set_league( $league_cache[ $league_id ] );
            }

            $this->relation_loader->load( $source );

            if ( $league_id && null !== $source->get_league() ) {
                $league_cache[ $league_id ] = $source->get_league();
            }

            $link   = '';
            $league = $source->get_league();
            if ( is_object( $league ) ) {
                $loaded_teams = $source->get_loaded_teams();
                $home_team    = $loaded_teams['home'] ?? null;
                $away_team    = $loaded_teams['away'] ?? null;
                $link         = $this->link_service->get_fixture_link( $source, $league, $home_team, $away_team );
            }
            if ( '' === $link ) {
                $link = (string) ( $source->get_link() ?? '' );
            }

            $title = (string) ( $source->match_title ?? $source->fixture_title ?? '' );
            if ( '' === $title || '-' === trim( $title ) ) {
                $title = (string) $source->get_title( __( 'Bye', 'racketmanager' ), __( 'Unknown', 'racketmanager' ) );
            }
            if ( '' === $title || '-' === trim( $title ) ) {
                $teams      = $source->get_teams( __( 'Bye', 'racketmanager' ), __( 'Unknown', 'racketmanager' ) );
                $home_title = ! empty( $teams['home']->title ) ? (string) $teams['home']->title : __( 'Unknown', 'racketmanager' );
                $away_title = ! empty( $teams['away']->title ) ? (string) $teams['away']->title : __( 'Unknown', 'racketmanager' );
                $title      = sprintf( '%s - %s', $home_title, $away_title );
            }

            $confirmed_display = Admin_Fixture_Confirmed_Status_Presenter::present( $source->get_confirmed() );

            $base_dto = Admin_Results_Match_DTO::from_match( $source, $result_pending );

            return new Admin_Results_Match_DTO(
                id: $base_dto->id,
                league_id: $base_dto->league_id,
                league_name: $base_dto->league_name,
                date: $base_dto->date,
                match_title: '' !== $title && '-' !== trim( $title ) ? $title : $base_dto->match_title,
                link: '' !== $link ? $link : $base_dto->link,
                score: $base_dto->score,
                confirmed_display: $confirmed_display,
                result_overdue_date: $base_dto->result_overdue_date,
                overdue_time: $base_dto->overdue_time,
                league: $base_dto->league,
            );
        }

        // For query rows / stdClass or other match-like objects, extract base DTO and supply localized confirmed display if needed.
        $base_dto = Admin_Results_Match_DTO::from_match( $source, $result_pending );

        $confirmed_display = $base_dto->confirmed_display;
        if ( '' === $confirmed_display ) {
            $raw_confirmed     = $source->confirmed ?? null;
            $confirmed_display = Admin_Fixture_Confirmed_Status_Presenter::present( $raw_confirmed );
        }

        return new Admin_Results_Match_DTO(
            id: $base_dto->id,
            league_id: $base_dto->league_id,
            league_name: $base_dto->league_name,
            date: $base_dto->date,
            match_title: $base_dto->match_title,
            link: $base_dto->link,
            score: $base_dto->score,
            confirmed_display: $confirmed_display,
            result_overdue_date: $base_dto->result_overdue_date,
            overdue_time: $base_dto->overdue_time,
            league: $base_dto->league,
        );
    }

    /**
     * Fetch an option value from the option service.
     *
     * @param string $group Option section/group name.
     * @param string $key   Option key within section.
     *
     * @return mixed
     */
    private function option_value( string $group, string $key ): mixed {
        $options = $this->option_service->get_options( $group );
        return is_array( $options ) ? ( $options[ $key ] ?? '' ) : '';
    }
}
