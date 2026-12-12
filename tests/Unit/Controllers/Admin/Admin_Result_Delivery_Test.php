<?php
/**
 * Admin Result delivery test
 *
 * @package RacketManager
 * @subpackage Unit/Controllers/Admin
 */

declare( strict_types=1 );

namespace Tests\Unit\Controllers\Admin;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Racketmanager\Admin\Admin_Result;
use Racketmanager\Admin\Flash\Admin_Flash_Message_Store;
use Racketmanager\Application\Admin\DTO\Action_Result_DTO;
use Racketmanager\Application\Admin\DTO\Admin_Message_Type;
use Racketmanager\Infrastructure\Wordpress\Admin\Admin_Action_Adapter;
use Racketmanager\Application\Admin\Ports\Admin_Redirector_Interface;
use Racketmanager\RacketManager;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\DTO\Competition\League_Hydration_DTO;
use Racketmanager\Domain\DTO\Fixture\Fixture_Hydration_DTO;
use Racketmanager\Domain\DTO\Team\Team_Details_DTO;
use Racketmanager\Domain\DTO\Team\Team_Hydration_DTO;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Fixture\Fixture_Team_Resolver_Interface;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Domain\Team\Team;
use Racketmanager\Services\Admin\Admin_Message_Service;
use Racketmanager\Application\Admin\Ports\Results_Checker_Action_Dispatcher_Interface;
use Racketmanager\Services\Competition_Service;
use Racketmanager\Services\Fixture\Fixture_Relation_Loader;
use Racketmanager\Services\Season_Service;
use Racketmanager\Tests\Helpers\Creates_Admin_Delivery_Container;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;

#[AllowMockObjectsWithoutExpectations]
final class Admin_Result_Delivery_Test extends TestCase {
    use Creates_Admin_Delivery_Container;
    use Manages_Wordpress_Globals;

    private $redirector;
    private $flash_store;
    private $dispatcher;
    private $competition_service;
    private $season_service;
    private Admin_Result $admin_result;
    private array $pending_league_matches = array();
    private array $awaiting_matches = array();
    private array $challenged_matches = array();
    private array $approved_matches = array();
    private array $postponed_matches = array();
    private array $tournament_matches = array();
    private array $plugin_options = array();
    private array $recorded_queries = array();

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();

        $this->pending_league_matches = array();
        $this->awaiting_matches       = array();
        $this->challenged_matches     = array();
        $this->approved_matches       = array();
        $this->postponed_matches      = array();
        $this->tournament_matches     = array();
        $this->plugin_options         = array();
        $this->recorded_queries       = array();

        $GLOBALS['wp_stubs_current_user_can'] = true;

        $this->redirector          = $this->createMock( Admin_Redirector_Interface::class );
        $this->flash_store         = $this->createMock( Admin_Flash_Message_Store::class );
        $message_service           = new Admin_Message_Service( $this->flash_store );
        $action_adapter            = new Admin_Action_Adapter( $message_service, $this->redirector, new \Racketmanager\Infrastructure\Wordpress\Request\Wp_Http_Request() );
        $this->dispatcher          = $this->createMock( Results_Checker_Action_Dispatcher_Interface::class );
        $this->competition_service = $this->createStub( Competition_Service::class );
        $this->season_service      = $this->createStub( Season_Service::class );

        $this->build_admin_result();
    }

    /**
     * Build the admin result controller with optional service overrides.
     *
     * @param array<string, mixed> $extra_services Service overrides for the delivery container.
     */
    private function build_admin_result( array $extra_services = array() ): void {
        $fixture_repo = $this->createStub( Fixture_Repository_Interface::class );
        $fixture_repo->method( 'find_all' )->willReturnCallback(
            function ( array $args ): array {
                return $this->matches_for_args( $args );
            }
        );

        $option_service = $this->createStub( \Racketmanager\Infrastructure\Wordpress\Options\Option_Service::class );
        $option_service->method( 'get_options' )->willReturnCallback(
            fn( string|false $group = false ) => is_string( $group ) && isset( $this->plugin_options[ $group ] )
                ? $this->plugin_options[ $group ]
                : $this->plugin_options
        );

        $container = $this->create_admin_delivery_container(
            services: array_merge(
                array(
                    'competition_service'               => $this->competition_service,
                    'season_service'                    => $this->season_service,
                    'league_repository'                 => $this->createStub( \Racketmanager\Domain\Competition\Ports\League_Repository_Interface::class ),
                    'fixture_repository'                => $fixture_repo,
                    'results_checker_action_dispatcher' => $this->dispatcher,
                    'option_service'                    => $option_service,
                ),
                $extra_services
            ),
            guard: new \Racketmanager\Services\Admin\Security\Wp_Action_Guard(),
            redirector: $this->redirector,
            renderer: new \Racketmanager\Services\View\Php_View_Renderer( RACKETMANAGER_PATH . 'templates/' ),
            flash_store: $this->flash_store,
        );

        $plugin = $this->createStub( RacketManager::class );
        $plugin->container = $container;
        $plugin->method( 'get_options' )->willReturnCallback( fn() => $this->plugin_options );

        global $racketmanager;
        $racketmanager = $plugin;

        $this->admin_result = $container->get( Admin_Result::class );
    }

    protected function tearDown(): void {
        $this->restore_globals();
        parent::tearDown();
    }

    public function test_post_moderation_redirects_with_success_flash_and_preserves_context_and_forces_resultschecker_tab(): void {
        $_SERVER['REQUEST_METHOD']    = 'POST';
        $_POST['doResultsChecker']    = '1';
        $_GET['season']               = '2024';
        $_GET['competition']          = '5';
        $_GET['event']                = '12';
        $_GET['filterResultsChecker'] = 'outstanding';
        $_GET['tab']                  = 'different_tab';

        $result = new Action_Result_DTO(
            message: 'Result check(s) approved',
            message_type: Admin_Message_Type::SUCCESS,
            tab_override: 'resultschecker'
        );
        $this->dispatcher->expects( $this->once() )
            ->method( 'handle' )
            // phpcs:ignore WordPress.Security.NonceVerification.Missing
            ->with( $_POST )
            ->willReturn( $result );

        $this->flash_store->expects( $this->once() )
            ->method( 'set' )
            ->with( 'Result check(s) approved', false );

        $this->redirector->expects( $this->once() )
            ->method( 'redirect' )
            ->with(
                $this->callback(
                    function ( string $url ): bool {
                        return str_contains( $url, 'tab=resultschecker' )
                            && str_contains( $url, 'season=2024' )
                            && str_contains( $url, 'competition=5' )
                            && str_contains( $url, 'event=12' )
                            && str_contains( $url, 'filterResultsChecker=outstanding' );
                    }
                )
            );

        ob_start();
        try {
            $this->admin_result->display_results_page();
            $output = ob_get_contents();
        } finally {
            ob_end_clean();
        }

        $this->assertSame( '', $output );
    }

    public function test_post_moderation_guard_failure_redirects_with_error_flash_and_no_output(): void {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST['doResultsChecker'] = '1';

        $result = new Action_Result_DTO(
            message: 'Security token invalid',
            message_type: Admin_Message_Type::ERROR,
            tab_override: 'resultschecker'
        );
        $this->dispatcher->expects( $this->once() )
            ->method( 'handle' )
            ->willReturn( $result );

        $this->flash_store->expects( $this->once() )
            ->method( 'set' )
            ->with( 'Security token invalid', true );

        $this->redirector->expects( $this->once() )
            ->method( 'redirect' )
            ->with(
                $this->callback(
                    fn( string $url ) => str_contains( $url, 'tab=resultschecker' )
                )
            );

        ob_start();
        try {
            $this->admin_result->display_results_page();
            $output = ob_get_contents();
        } finally {
            ob_end_clean();
        }

        $this->assertSame( '', $output );
    }

    public function test_get_displays_flashed_message_and_renders_page(): void {
        $_SERVER['REQUEST_METHOD'] = 'GET';

        $this->dispatcher->expects( $this->never() )->method( 'handle' );
        $this->redirector->expects( $this->never() )->method( 'redirect' );
        $this->flash_store->expects( $this->never() )->method( 'set' );

        $this->flash_store->expects( $this->once() )
            ->method( 'pop' )
            ->willReturn(
                array(
                    'message'      => 'Result check(s) approved',
                    'message_type' => false,
                )
            );

        $this->competition_service->method( 'get_league_competitions' )->willReturn( array() );
        $this->season_service->method( 'get_all_seasons' )->willReturn( array() );

        ob_start();
        try {
            $this->admin_result->display_results_page();
            $output = ob_get_contents();
        } finally {
            ob_end_clean();
        }

        $this->assertStringContainsString( 'Result check(s) approved', $output );
        $this->assertStringContainsString( 'Results Checker', $output );
        $this->assertStringNotContainsString( '; ?>', $output );
    }

    public function test_get_renders_pending_match_result_link_with_referrer(): void {
        $_SERVER['REQUEST_METHOD'] = 'GET';

        $this->dispatcher->expects( $this->never() )->method( 'handle' );
        $this->redirector->expects( $this->never() )->method( 'redirect' );
        $this->flash_store->expects( $this->once() )->method( 'pop' )->willReturn( array() );
        $this->flash_store->expects( $this->never() )->method( 'set' );
        $this->competition_service->method( 'get_league_competitions' )->willReturn( array() );
        $this->season_service->method( 'get_all_seasons' )->willReturn( array() );

        $match                    = new \stdClass();
        $match->league_id         = 12;
        $match->date              = '2026-04-04 18:30:00';
        $match->match_title       = 'Home vs Away';
        $match->link              = 'https://example.test/match/home-vs-away/';
        $match->confirmed_display = 'Pending';
        $match->score             = '';
        $match->league            = (object) array( 'id' => 12, 'title' => 'Division 1' );
        $this->pending_league_matches = array( $match );

        ob_start();
        try {
            $this->admin_result->display_results_page();
            $output = ob_get_contents();
        } finally {
            ob_end_clean();
        }

        $this->assertStringContainsString( 'Home vs Away', $output );
        $this->assertStringContainsString( 'https://example.test/match/home-vs-away/?referrer=pending-results', $output );
        $this->assertStringContainsString( 'https://example.test/match/home-vs-away/result/?referrer=pending-results', $output );
        $this->assertStringNotContainsString( '; ?>', $output );
    }

    public function test_get_renders_real_fixture_entity_through_relation_loader_and_canonical_link_to_template(): void {
        $_SERVER['REQUEST_METHOD'] = 'GET';

        $this->dispatcher->expects( $this->never() )->method( 'handle' );
        $this->redirector->expects( $this->never() )->method( 'redirect' );
        $this->flash_store->expects( $this->once() )->method( 'pop' )->willReturn( array() );
        $this->competition_service->method( 'get_league_competitions' )->willReturn( array() );
        $this->season_service->method( 'get_all_seasons' )->willReturn( array() );

        $league = new League( new League_Hydration_DTO( id: 12, name: 'Championship Division' ) );

        $league_repository = $this->createStub( League_Repository_Interface::class );
        $league_repository->method( 'find_by_id' )->willReturn( $league );

        $team_names    = array(
            10 => 'Alpha Tennis Club',
            20 => 'Beta Tennis Club',
        );
        $team_resolver = $this->createStub( Fixture_Team_Resolver_Interface::class );
        $team_resolver->method( 'get_team_details' )->willReturnCallback(
            fn( int|string|null $team_id ): Team_Details_DTO => new Team_Details_DTO(
                new Team( new Team_Hydration_DTO( id: (int) $team_id, title: $team_names[ (int) $team_id ] ) )
            )
        );

        $this->build_admin_result(
            array(
                'fixture_relation_loader' => new Fixture_Relation_Loader( $league_repository, $team_resolver ),
            )
        );

        $fixture = new Fixture(
            new Fixture_Hydration_DTO(
                id: 789,
                league_id: 12,
                season: '2026',
                match_day: 1,
                date: '2026-05-15 14:00:00',
                home_team: '10',
                away_team: '20',
                home_points: '6.00',
                away_points: '3.00',
                confirmed: 'P',
            )
        );

        $this->awaiting_matches = array( $fixture );

        ob_start();
        try {
            $this->admin_result->display_results_page();
            $output = ob_get_contents();
        } finally {
            ob_end_clean();
        }

        $match_path = '/match/championship-division/2026/day1/alpha-tennis-club-vs-beta-tennis-club/';

        $this->assertStringContainsString( 'Championship Division', $output );
        $this->assertStringContainsString( 'Alpha Tennis Club - Beta Tennis Club', $output );
        $this->assertStringContainsString( 'href="https://', $output );
        $this->assertStringContainsString( $match_path . '?referrer=awaiting-confirmation"', $output );
        $this->assertStringContainsString( $match_path . 'result/?referrer=awaiting-confirmation"', $output );
        $this->assertStringContainsString( '6 - 3', $output );
        $this->assertStringContainsString( 'Awaiting confirmation', $output );
        $this->assertStringNotContainsString( '//day/', $output );
        $this->assertStringNotContainsString( '; ?>', $output );
    }

    public function test_get_executes_all_six_match_queries_with_expected_args_and_renders_all_tabs(): void {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $this->plugin_options      = array( 'resultPending' => '1' );

        $this->dispatcher->expects( $this->never() )->method( 'handle' );
        $this->redirector->expects( $this->never() )->method( 'redirect' );
        $this->flash_store->expects( $this->once() )->method( 'pop' )->willReturn( array() );
        $this->competition_service->method( 'get_league_competitions' )->willReturn( array() );
        $this->season_service->method( 'get_all_seasons' )->willReturn( array() );

        $create_match = function ( string $name, int $id ): \stdClass {
            $match                      = new \stdClass();
            $match->id                  = $id;
            $match->league_id           = 12;
            $match->date                = '2026-04-04 18:30:00';
            $match->match_title         = $name;
            $slug                       = strtolower( str_replace( ' ', '-', $name ) );
            $match->link                = "https://example.test/match/{$slug}/";
            $match->confirmed_display   = 'Pending';
            $match->score               = '6-4 6-2';
            $match->league              = (object) array( 'id' => 12, 'title' => 'Division 1' );
            $match->result_overdue_date = '2026-04-01';
            $match->overdue_time        = '10:00';
            return $match;
        };

        $this->pending_league_matches = array( $create_match( 'Pending League Match', 101 ) );
        $this->awaiting_matches       = array( $create_match( 'Awaiting Confirmation Match', 102 ) );
        $this->challenged_matches     = array( $create_match( 'Challenged Result Match', 103 ) );
        $this->approved_matches       = array( $create_match( 'Approved Result Match', 104 ) );
        $this->postponed_matches      = array( $create_match( 'Postponed Match', 105 ) );
        $this->tournament_matches     = array( $create_match( 'Tournament Match', 106 ) );

        ob_start();
        try {
            $this->admin_result->display_results_page();
            $output = ob_get_contents();
        } finally {
            ob_end_clean();
        }

        // Verify that 6 queries were executed.
        $this->assertCount( 6, $this->recorded_queries );

        $expected_orderby = array( 'updated' => 'ASC', 'id' => 'ASC' );

        // 1. Pending league query
        $this->assertSame( 'outstanding', $this->recorded_queries[0]['time'] ?? null );
        $this->assertSame( 'league', $this->recorded_queries[0]['competition_type'] ?? null );
        $this->assertSame( $expected_orderby, $this->recorded_queries[0]['orderby'] ?? null );
        $this->assertSame( '1', $this->recorded_queries[0]['resultPending'] ?? null );

        // 2. Awaiting confirmation query
        $this->assertSame( 'P', $this->recorded_queries[1]['status'] ?? null );
        $this->assertSame( $expected_orderby, $this->recorded_queries[1]['orderby'] ?? null );
        $this->assertArrayNotHasKey( 'resultPending', $this->recorded_queries[1] );

        // 3. Challenged results query
        $this->assertSame( 'C', $this->recorded_queries[2]['status'] ?? null );
        $this->assertSame( $expected_orderby, $this->recorded_queries[2]['orderby'] ?? null );
        $this->assertArrayNotHasKey( 'resultPending', $this->recorded_queries[2] );

        // 4. Approved results query
        $this->assertSame( 'A', $this->recorded_queries[3]['status'] ?? null );
        $this->assertSame( $expected_orderby, $this->recorded_queries[3]['orderby'] ?? null );
        $this->assertArrayNotHasKey( 'resultPending', $this->recorded_queries[3] );

        // 5. Postponed matches query
        $this->assertSame( 'D', $this->recorded_queries[4]['status'] ?? null );
        $this->assertSame( $expected_orderby, $this->recorded_queries[4]['orderby'] ?? null );
        $this->assertSame( '1', $this->recorded_queries[4]['resultPending'] ?? null );

        // 6. Tournament matches query
        $this->assertSame( 'outstanding', $this->recorded_queries[5]['time'] ?? null );
        $this->assertSame( 'tournament', $this->recorded_queries[5]['competition_type'] ?? null );
        $this->assertSame( $expected_orderby, $this->recorded_queries[5]['orderby'] ?? null );
        $this->assertSame( '1', $this->recorded_queries[5]['resultPending'] ?? null );

        // Verify rendering of all match rows with their respective referrers.
        $this->assertStringContainsString( 'Pending League Match', $output );
        $this->assertStringContainsString( 'https://example.test/match/pending-league-match/?referrer=pending-results', $output );
        $this->assertStringContainsString( 'https://example.test/match/pending-league-match/result/?referrer=pending-results', $output );

        $this->assertStringContainsString( 'Awaiting Confirmation Match', $output );
        $this->assertStringContainsString( 'https://example.test/match/awaiting-confirmation-match/?referrer=awaiting-confirmation', $output );
        $this->assertStringContainsString( 'https://example.test/match/awaiting-confirmation-match/result/?referrer=awaiting-confirmation', $output );

        $this->assertStringContainsString( 'Challenged Result Match', $output );
        $this->assertStringContainsString( 'https://example.test/match/challenged-result-match/?referrer=challenge-results', $output );
        $this->assertStringContainsString( 'https://example.test/match/challenged-result-match/result/?referrer=challenge-results', $output );

        $this->assertStringContainsString( 'Approved Result Match', $output );
        $this->assertStringContainsString( 'https://example.test/match/approved-result-match/?referrer=results', $output );
        $this->assertStringContainsString( 'https://example.test/match/approved-result-match/result/?referrer=results', $output );

        $this->assertStringContainsString( 'Postponed Match', $output );
        $this->assertStringContainsString( 'https://example.test/match/postponed-match/?referrer=postponed', $output );
        $this->assertStringContainsString( 'https://example.test/match/postponed-match/result/?referrer=postponed', $output );

        $this->assertStringContainsString( 'Tournament Match', $output );
        $this->assertStringContainsString( 'https://example.test/match/tournament-match/?referrer=tournament', $output );
        $this->assertStringNotContainsString( 'https://example.test/match/tournament-match/result/?referrer=tournament', $output );

        $this->assertStringNotContainsString( '; ?>', $output );
    }

    public function test_view_leagues_permission_denial_displays_no_permission_and_does_not_dispatch(): void {
        $GLOBALS['wp_stubs_current_user_can'] = false;
        $_POST['doResultsChecker']             = '1';

        $this->dispatcher->expects( $this->never() )->method( 'handle' );
        $this->redirector->expects( $this->never() )->method( 'redirect' );
        $this->flash_store->expects( $this->never() )->method( 'set' );

        ob_start();
        try {
            $this->admin_result->display_results_page();
            $output = ob_get_contents();
        } finally {
            ob_end_clean();
        }

        $this->assertStringContainsString( 'You do not have permission', $output );
    }

    public function test_get_renders_decimal_normalized_scores_in_results_templates(): void {
        $_SERVER['REQUEST_METHOD'] = 'GET';

        $this->dispatcher->expects( $this->never() )->method( 'handle' );
        $this->redirector->expects( $this->never() )->method( 'redirect' );
        $this->flash_store->expects( $this->once() )->method( 'pop' )->willReturn( array() );
        $this->competition_service->method( 'get_league_competitions' )->willReturn( array() );
        $this->season_service->method( 'get_all_seasons' )->willReturn( array() );

        // Awaiting tab match with raw decimal string score '6.00 - 3.00'
        $awaiting_match                    = new \stdClass();
        $awaiting_match->id                = 201;
        $awaiting_match->league_id         = 10;
        $awaiting_match->date              = '2026-06-01 18:00:00';
        $awaiting_match->match_title       = 'Alpha vs Beta';
        $awaiting_match->link              = 'https://example.test/match/alpha-vs-beta/';
        $awaiting_match->confirmed_display = 'Awaiting confirmation';
        $awaiting_match->score             = '6.00 - 3.00';
        $awaiting_match->league            = (object) array( 'id' => 10, 'title' => 'Division 1' );

        // Challenged tab match with fractional decimal points '3.50' and '1.50'
        $challenged_match                    = new \stdClass();
        $challenged_match->id                = 202;
        $challenged_match->league_id         = 10;
        $challenged_match->date              = '2026-06-02 18:00:00';
        $challenged_match->match_title       = 'Gamma vs Delta';
        $challenged_match->link              = 'https://example.test/match/gamma-vs-delta/';
        $challenged_match->confirmed_display = 'Challenged';
        $challenged_match->home_points       = '3.50';
        $challenged_match->away_points       = '1.50';
        $challenged_match->league            = (object) array( 'id' => 10, 'title' => 'Division 1' );

        // Approved tab match with zero points '0.00' and '0.00'
        $approved_match                    = new \stdClass();
        $approved_match->id                = 203;
        $approved_match->league_id         = 10;
        $approved_match->date              = '2026-06-03 18:00:00';
        $approved_match->match_title       = 'Epsilon vs Zeta';
        $approved_match->link              = 'https://example.test/match/epsilon-vs-zeta/';
        $approved_match->confirmed_display = 'Approved';
        $approved_match->home_points       = '0.00';
        $approved_match->away_points       = '0.00';
        $approved_match->league            = (object) array( 'id' => 10, 'title' => 'Division 1' );

        $this->awaiting_matches   = array( $awaiting_match );
        $this->challenged_matches = array( $challenged_match );
        $this->approved_matches   = array( $approved_match );

        ob_start();
        try {
            $this->admin_result->display_results_page();
            $output = ob_get_contents();
        } finally {
            ob_end_clean();
        }

        // Check that '6.00 - 3.00' is rendered as '6 - 3'
        $this->assertStringContainsString( '6 - 3', $output );
        $this->assertStringNotContainsString( '6.00 - 3.00', $output );

        // Check that fractional '3.50' and '1.50' are rendered as '3.5 - 1.5'
        $this->assertStringContainsString( '3.5 - 1.5', $output );
        $this->assertStringNotContainsString( '3.50 - 1.50', $output );

        // Check that zero points '0.00 - 0.00' are rendered as '0 - 0'
        $this->assertStringContainsString( '0 - 0', $output );
        $this->assertStringNotContainsString( '0.00 - 0.00', $output );
    }

    /**
     * @param array<string, mixed> $args
     *
     * @return object[]
     */
    private function matches_for_args( array $args ): array {
        $this->recorded_queries[] = $args;

        if ( ( $args['time'] ?? '' ) === 'outstanding' && ( $args['competition_type'] ?? '' ) === 'league' ) {
            return $this->pending_league_matches;
        }

        if ( ( $args['status'] ?? '' ) === 'P' ) {
            return $this->awaiting_matches;
        }

        if ( ( $args['status'] ?? '' ) === 'C' ) {
            return $this->challenged_matches;
        }

        if ( ( $args['status'] ?? '' ) === 'A' ) {
            return $this->approved_matches;
        }

        if ( ( $args['status'] ?? '' ) === 'D' ) {
            return $this->postponed_matches;
        }

        if ( ( $args['time'] ?? '' ) === 'outstanding' && ( $args['competition_type'] ?? '' ) === 'tournament' ) {
            return $this->tournament_matches;
        }

        return array();
    }
}
