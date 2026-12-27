<?php
declare( strict_types=1 );

namespace Racketmanager\Admin\Controllers;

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
     * @throws Throwable When an error occurs.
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
     * Resolve the fixture ID to look up: numeric input, or an ID-only row lacking presentation fields.
     *
     * @param mixed $match Match row, entity, or ID.
     *
     * @return int Resolved ID, or 0 when no lookup should occur.
     */
    private function resolve_match_id( mixed $match ): int {
        if ( is_numeric( $match ) ) {
            return (int) $match;
        }

        if ( is_object( $match ) && ! $match instanceof Fixture && isset( $match->id ) && ! isset( $match->link ) && ! isset( $match->match_title ) && ! isset( $match->fixture_title ) ) {
            return (int) $match->id;
        }

        return 0;
    }

    /**
     * Resolve the source object: the repository record when an ID resolves, otherwise the original object.
     *
     * @param mixed $match Match row, entity, or ID.
     *
     * @return object|null
     */
    private function resolve_source( mixed $match ): ?object {
        $id = $this->resolve_match_id( $match );
        if ( $id > 0 ) {
            $hydrated = $this->fixture_repository->find_by_id( $id );
            if ( is_object( $hydrated ) ) {
                return $hydrated;
            }
        }

        return is_object( $match ) ? $match : null;
    }

    /**
     * Hydrate lightweight match objects or Fixture entities into Admin_Results_Match_DTO instances.
     *
     * Enriches Fixture relations (teams and league) and generates canonical links.
     *
     * @param mixed              $match Match row, entity, or ID.
     * @param mixed              $result_pending Optional overdue threshold offset in hours.
     * @param array<int, object> $league_cache Cache of loaded league objects keyed by ID.
     *
     * @return Admin_Results_Match_DTO|null
     * @throws Throwable When the source cannot be resolved.
     */
    private function hydrate_match( mixed $match, mixed $result_pending = null, array &$league_cache = array() ): ?Admin_Results_Match_DTO {
        if ( $match instanceof Admin_Results_Match_DTO ) {
            return $match;
        }
        $source = ( is_object( $match ) || is_numeric( $match ) ) ? $this->resolve_source( $match ) : null;
        if ( null === $source ) {
            return null;
        }
        return $this->build_from_source( $source, $result_pending, $league_cache );
    }

    /**
     * Build an admin results match DTO from a fixture or fixture-like source object.
     *
     * When the source is a Fixture, this method loads missing fixture relations and may populate
     * the provided league cache by reference.
     *
     * @param object               $source Fixture or fixture-like source used to create the DTO.
     * @param mixed                $result_pending Threshold value for pending or overdue result calculation.
     * @param array<string, mixed> $league_cache Cached league data populated while loading fixture relations.
     *
     * @return Admin_Results_Match_DTO DTO with resolved title, link, and confirmed-status display values.
     * @throws Throwable When relation loading, DTO creation, value resolution, or override application fails.
     */
    private function build_from_source( object $source, mixed $result_pending, array &$league_cache ): Admin_Results_Match_DTO {
        if ( $source instanceof Fixture ) {
            $this->load_fixture_relations( $source, $league_cache );
        }
        $base_dto = Admin_Results_Match_DTO::from_match( $source, $result_pending );
        if ( $source instanceof Fixture ) {
            $title             = $this->resolve_fixture_title( $source );
            $link              = $this->resolve_fixture_link( $source );
            $confirmed_display = Admin_Fixture_Confirmed_Status_Presenter::present( $source->get_confirmed() );
        } else {
            $title             = $base_dto->match_title;
            $link              = $base_dto->link;
            $confirmed_display = '' !== $base_dto->confirmed_display
                ? $base_dto->confirmed_display
                : Admin_Fixture_Confirmed_Status_Presenter::present( $source->confirmed ?? null );
        }
        return $this->with_overrides( $base_dto, $title, $link, $confirmed_display );
    }

    /**
     * Prime the fixture league from cache, load relations, and store the league back in the cache.
     *
     * @param Fixture            $fixture      Fixture entity.
     * @param array<int, object> $league_cache Cache of loaded league objects keyed by ID.
     *
     * @return void
     */
    private function load_fixture_relations( Fixture $fixture, array &$league_cache ): void {
        $league_id = $fixture->get_league_id();
        if ( null === $fixture->get_league() && $league_id && isset( $league_cache[ $league_id ] ) ) {
            $fixture->set_league( $league_cache[ $league_id ] );
        }

        $this->relation_loader->load( $fixture );

        if ( $league_id && null !== $fixture->get_league() ) {
            $league_cache[ $league_id ] = $fixture->get_league();
        }
    }

    /**
     * Resolve the fixture link via the link service, falling back to the fixture's own link.
     *
     * @param Fixture $fixture Fixture entity.
     *
     * @return string
     */
    private function resolve_fixture_link( Fixture $fixture ): string {
        $link   = '';
        $league = $fixture->get_league();
        if ( is_object( $league ) ) {
            $loaded_teams = $fixture->get_loaded_teams();
            $home_team    = $loaded_teams['home'] ?? null;
            $away_team    = $loaded_teams['away'] ?? null;
            $link         = $this->link_service->get_fixture_link( $fixture, $league, $home_team, $away_team );
        }
        if ( '' === $link ) {
            $link = $fixture->get_link() ?? '';
        }

        return $link;
    }

    /**
     * Resolve the fixture title from match/fixture title, the entity title, or team names.
     *
     * @param Fixture $fixture Fixture entity.
     *
     * @return string
     */
    private function resolve_fixture_title( Fixture $fixture ): string {
        $bye     = __( 'Bye', 'racketmanager' );
        $unknown = __( 'Unknown', 'racketmanager' );

        $title = $fixture->match_title ?? $fixture->fixture_title ?? '';
        if ( $this->is_blank_title( $title ) ) {
            $title = $fixture->get_title( $bye, $unknown );
        }
        if ( $this->is_blank_title( $title ) ) {
            $teams      = $fixture->get_teams( $bye, $unknown );
            $home_title = ! empty( $teams['home']->title ) ? (string) $teams['home']->title : $unknown;
            $away_title = ! empty( $teams['away']->title ) ? (string) $teams['away']->title : $unknown;
            $title      = sprintf( '%s - %s', $home_title, $away_title );
        }

        return $title;
    }

    /**
     * Determine whether a title is empty or only a separator.
     *
     * @param string $title Title to check.
     *
     * @return bool
     */
    private function is_blank_title( string $title ): bool {
        return '' === $title || '-' === trim( $title );
    }

    /**
     * Build a DTO from a base DTO with title, link, and confirmed display overrides.
     *
     * Blank titles and empty links fall back to the base DTO values.
     *
     * @param Admin_Results_Match_DTO $base              Base DTO.
     * @param string                  $title             Title override.
     * @param string                  $link              Link override.
     * @param string                  $confirmed_display Confirmed display value.
     *
     * @return Admin_Results_Match_DTO
     */
    private function with_overrides( Admin_Results_Match_DTO $base, string $title, string $link, string $confirmed_display ): Admin_Results_Match_DTO {
        return new Admin_Results_Match_DTO(
            id: $base->id,
            league_id: $base->league_id,
            league_name: $base->league_name,
            date: $base->date,
            match_title: $this->is_blank_title( $title ) ? $base->match_title : $title,
            link: '' !== $link ? $link : $base->link,
            score: $base->score,
            confirmed_display: $confirmed_display,
            result_overdue_date: $base->result_overdue_date,
            overdue_time: $base->overdue_time,
            league: $base->league,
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
