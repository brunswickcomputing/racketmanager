<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Controllers\Admin;

use Racketmanager\Domain\Competition\Ports\League_Team_Repository_Interface;
use Racketmanager\Application\League\Ports\League_Query_Service_Interface;
use Racketmanager\Services\Competition\Event_Query_Service;
use Racketmanager\Admin\Controllers\League_Standings_Admin_Controller;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Racketmanager\Admin\Admin_League;
use Racketmanager\Domain\Competition\Competition_Type;
use Racketmanager\Domain\Competition\League_Team;
use Racketmanager\Domain\Enums\Team_Profile;
use Racketmanager\RacketManager;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Services\Competition\League_Query_Service;
use Racketmanager\Services\Container\Simple_Container;
use Racketmanager\Tests\Helpers\Competition_Test_Factory;
use Racketmanager\Tests\Helpers\Creates_Admin_Delivery_Container;
use Racketmanager\Tests\Helpers\Creates_Event_Query_Service;
use Racketmanager\Tests\Helpers\League_Test_Factory;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;

/**
 * Regression tests for Admin_League display flows: missing entities, injected collaborators, standings template.
 */
#[AllowMockObjectsWithoutExpectations]
final class Admin_League_Regression_Test extends TestCase {
	use Creates_Admin_Delivery_Container;
	use Creates_Event_Query_Service;
	use Manages_Wordpress_Globals;

	private Simple_Container $container;
	private RacketManager $plugin;
	/** @var string[] */
	private array $warnings = array();

	protected function setUp(): void {
		parent::setUp();
		$this->backup_globals();
		$GLOBALS['wp_stubs_current_user_can'] = true;
		$GLOBALS['wp_stubs_leagues']          = array();
		$GLOBALS['wp_stubs_events']           = array();
		$_GET                                 = array();
		$_POST                                = array();
		$_SERVER['REQUEST_METHOD']            = 'GET';

		$this->container          = $this->create_admin_delivery_container(
			renderer: new \Racketmanager\Services\View\Php_View_Renderer( RACKETMANAGER_PATH . 'templates/' )
		);
		$this->plugin             = $this->createStub( RacketManager::class );
		$this->plugin->container  = $this->container;
		$GLOBALS['racketmanager'] = $this->plugin;
		$this->warnings           = array();
		set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler
			function ( int $severity, string $message ): bool {
				$this->warnings[] = $message;
				return true;
			}
		);
	}

	private function screen(): Admin_League {
		return $this->container->get( Admin_League::class );
	}

	protected function tearDown(): void {
		restore_error_handler();
		$this->restore_globals();
		parent::tearDown();
	}

	public function test_every_league_view_resolves_its_controller_from_the_container(): void {
		$this->assertInstanceOf( Admin_League::class, $this->container->get( Admin_League::class ) );
		foreach (
			array(
				\Racketmanager\Admin\Controllers\League_Competitions_Admin_Controller::class,
				\Racketmanager\Admin\Controllers\League_Overview_Admin_Controller::class,
				\Racketmanager\Admin\Controllers\League_Setup_Admin_Controller::class,
				\Racketmanager\Admin\Controllers\League_Setup_Event_Admin_Controller::class,
				\Racketmanager\Admin\Controllers\League_Event_Admin_Controller::class,
				\Racketmanager\Admin\Controllers\League_Constitution_Admin_Controller::class,
				\Racketmanager\Admin\Controllers\League_Standings_Admin_Controller::class,
				\Racketmanager\Admin\Controllers\League_Matches_Admin_Controller::class,
				\Racketmanager\Admin\Controllers\League_Match_Admin_Controller::class,
				\Racketmanager\Admin\Controllers\League_Schedule_Admin_Controller::class,
				\Racketmanager\Admin\Controllers\Teams_Admin_Controller::class,
				\Racketmanager\Admin\Controllers\Contact_Admin_Controller::class,
				\Racketmanager\Admin\Controllers\Competition_Seasons_Admin_Controller::class,
			) as $class
		) {
			$this->assertInstanceOf( $class, $this->container->get( $class ), $class );
		}
	}

	public function test_crosstable_teams_are_hydrated_and_cells_precomputed_for_the_template(): void {
		$hydrated        = League_Team::from_object( (object) array( 'id' => 22, 'title' => 'Leigh 2' ) );
		$already_entity  = League_Team::from_object( (object) array( 'id' => 11, 'title' => 'Westcliff 1' ) );
		$raw_row         = (object) array( 'id' => 22, 'table_id' => 22, 'title' => 'Leigh 2' );
		$league          = $this->createStub( \Racketmanager\Domain\Competition\League::class );
		League_Test_Factory::set_property( $league, 'id', 7 );

		$league_team_repository = $this->createMock( \Racketmanager\Domain\Competition\Ports\League_Team_Repository_Interface::class );
		$league_team_repository->expects( self::once() )->method( 'hydrate' )->with( $raw_row )->willReturn( $hydrated );

		$league_query_service = $this->createMock( League_Query_Service::class );
		$league_query_service->expects( self::exactly( 4 ) )
			->method( 'get_crosstable_field' )
			->willReturnCallback( static fn( $l, int $team_id, int $opponent_id ): string => $team_id === $opponent_id ? '&nbsp;' : "{$team_id}v{$opponent_id}" );

		$this->container->set( League_Team_Repository_Interface::class, fn() => $league_team_repository );
		$this->container->set( League_Query_Service_Interface::class, fn() => $league_query_service );
		$screen = $this->container->get( League_Standings_Admin_Controller::class );

		$hydrate = new \ReflectionMethod( $screen, 'hydrate_crosstable_teams' );
		$teams   = $hydrate->invoke( $screen, array( $already_entity, $raw_row, 'not-a-team' ) );
		$this->assertSame( array( $already_entity, $hydrated ), $teams );

		$build = new \ReflectionMethod( $screen, 'build_crosstable_cells' );
		$this->assertSame(
			array(
				11 => array( 11 => '&nbsp;', 22 => '11v22' ),
				22 => array( 11 => '22v11', 22 => '&nbsp;' ),
			),
			$build->invoke( $screen, $league, $teams )
		);
		$this->assertSame( array(), $this->warnings );
	}

	/**
	 * Controller-to-template contract: display_league_page() hands the hydrated teams and the
	 * pre-computed score matrix to templates/admin/league/crosstable.php (which no longer calls
	 * get_league_team()/get_league_query_service()).
	 *
	 * Runs in its own process because show-league.php includes its tab partials with require_once.
	 */
	#[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
	#[\PHPUnit\Framework\Attributes\PreserveGlobalState( false )]
	public function test_display_league_page_renders_precomputed_crosstable_for_non_championship_league(): void {
		$_GET        = array( 'league_id' => '42', 'season' => '2026', 'tab' => 'crosstable' );
		$competition = Competition_Test_Factory::create( id: 1, name: 'Premier League', type: Competition_Type::LEAGUE );
		$event       = \Racketmanager\Domain\Competition\Event::from_object(
			(object) array(
				'id'      => 93,
				'name'    => 'Mixed Doubles',
				'type'    => 'doubles',
				'seasons' => array( '2026' => array( 'name' => '2026' ) ),
			),
			$competition
		);
		$league      = \Racketmanager\Domain\Competition\League::from_object( (object) array( 'id' => 42, 'title' => 'Division 1' ), $event );
		$league->set_season( '2026' );
		$league->set_num_teams_count( 2 );
		$GLOBALS['wp_stubs_leagues'][42] = $league;

		$westcliff = League_Team::from_object( $this->league_table_row( 11, 'Westcliff 1', 1 ) );
		$raw_leigh = $this->league_table_row( 22, 'Leigh 2', 2 );
		$leigh     = League_Team::from_object( $this->league_table_row( 22, 'Leigh 2', 2 ) );

		$league_team_repository = $this->createMock( \Racketmanager\Domain\Competition\Ports\League_Team_Repository_Interface::class );
		$league_team_repository->expects( self::once() )->method( 'hydrate' )->with( $raw_leigh )->willReturn( $leigh );
		$this->container->set( League_Team_Repository_Interface::class, fn() => $league_team_repository );

		$league_query_service = $this->createMock( League_Query_Service::class );
        $league_query_service->method( 'get_league_teams' )->willReturnCallback(
			static function ( object $l ) use ( $westcliff, $raw_leigh ): array {
				League_Test_Factory::set_property( $l, 'teams', array( $westcliff, $raw_leigh ) );
				return $l->teams;
			}
        );
        $league_query_service->method( 'get_matches' )->willReturn( array() );
        $league_query_service->method( 'set_num_matches' )->willReturn( new \Racketmanager\Application\League\DTOs\League_View_State() );
		$league_query_service->expects( self::exactly( 4 ) )
			->method( 'get_crosstable_field' )
			->with( $league, self::anything(), self::anything() )
			->willReturnCallback( static fn( $l, int $team_id, int $opponent_id ): string => $team_id === $opponent_id ? '&nbsp;' : "{$team_id}v{$opponent_id}" );

		$this->container->set( League_Query_Service_Interface::class, fn() => $league_query_service );

		ob_start();
		try {
			$this->screen()->handle_display( 'league' );
			$output = (string) ob_get_contents();
		} finally {
			ob_end_clean();
		}

		$this->assertSame( array(), $this->warnings );
		$this->assertStringContainsString( 'data-tabid="crosstable"', $output );
		$this->assertStringNotContainsString( '<script', $output );
		$this->assertStringContainsString( 'aria-describedby="Crosstable Division 1"', $output );
		$this->assertMatchesRegularExpression( '/<th scope="row">1<\/th>\s*<td>Westcliff 1<\/td>\s*<td class="fixture">&nbsp;<\/td>\s*<td class="fixture">11v22<\/td>/', $output );
		$this->assertMatchesRegularExpression( '/<th scope="row">2<\/th>\s*<td>Leigh 2<\/td>\s*<td class="fixture">22v11<\/td>\s*<td class="fixture">&nbsp;<\/td>/', $output );
	}

	/**
	 * Controller-to-template contract: the pagination links computed by League_Query_Service::set_num_matches()
	 * reach templates/admin/league/matches.php through show-league.php.
	 *
	 * Runs in its own process because show-league.php includes its tab partials with require_once.
	 */
	#[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
	#[\PHPUnit\Framework\Attributes\PreserveGlobalState( false )]
	public function test_display_league_page_renders_match_pagination_links_from_view_state(): void {
		$_GET        = array( 'league_id' => '43', 'season' => '2026', 'tab' => 'matches' );
		$competition = Competition_Test_Factory::create( id: 1, name: 'Premier League', type: Competition_Type::LEAGUE );
		$event       = \Racketmanager\Domain\Competition\Event::from_object(
			(object) array(
				'id'      => 94,
				'name'    => 'Mixed Doubles',
				'type'    => 'doubles',
				'seasons' => array( '2026' => array( 'name' => '2026' ) ),
			),
			$competition
		);
		$league      = \Racketmanager\Domain\Competition\League::from_object( (object) array( 'id' => 43, 'title' => 'Division 2' ), $event );
		$league->set_season( '2026' );
		$league->set_num_teams_count( 2 );
		$GLOBALS['wp_stubs_leagues'][43] = $league;

		$league_team_repository = $this->createMock( \Racketmanager\Domain\Competition\Ports\League_Team_Repository_Interface::class );
		$this->container->set( League_Team_Repository_Interface::class, fn() => $league_team_repository );

		$pagination = '<nav class="pagination-links"><a class="page-numbers" href="?match_paged=2">2</a></nav>';
		$view_state = new \Racketmanager\Application\League\DTOs\League_View_State(
			tab: 'matches',
			num_pages_matches: 2,
			pagination_matches: $pagination,
		);

		$league_query_service = $this->createMock( League_Query_Service::class );
		$league_query_service->method( 'get_league_teams' )->willReturn( array() );
		$league_query_service->method( 'get_matches' )->willReturn( array() );
		$league_query_service->method( 'set_num_matches' )->willReturn( $view_state );
		$this->container->set( League_Query_Service_Interface::class, fn() => $league_query_service );

		ob_start();
		try {
			$this->screen()->handle_display( 'league' );
			$output = (string) ob_get_contents();
		} finally {
			ob_end_clean();
		}

		$this->assertSame( array(), $this->warnings );
		$this->assertStringContainsString( 'href="?match_paged=2"', $output );
	}

	public function test_display_match_page_with_missing_league_shows_not_found_message(): void {
		$_GET = array( 'league_id' => '999', 'season' => '2026' );

		ob_start();
		try {
			$this->screen()->handle_display( 'match' );
			$output = (string) ob_get_contents();
		} finally {
			ob_end_clean();
		}

		$this->assertSame( array(), $this->warnings );
		$this->assertStringContainsString( 'League not found', $output );
	}

	public function test_display_league_page_with_missing_league_renders_without_warnings(): void {
		$_GET = array( 'league_id' => '999', 'season' => '2026' );

		ob_start();
		try {
			$this->screen()->handle_display( 'league' );
			$output = (string) ob_get_contents();
		} finally {
			ob_end_clean();
		}

		$this->assertSame( array(), $this->warnings );
		$this->assertStringContainsString( 'League not found', $output );
	}

	public function test_display_event_page_renders_with_injected_event_repository(): void {
		$competition           = Competition_Test_Factory::create( 5, 'Premier League', Competition_Type::LEAGUE );
		$event                 = $this->getMockBuilder( \Racketmanager\Domain\Competition\Event::class )->disableOriginalConstructor()->onlyMethods( [ 'get_seasons' ] )->getMock();
		$event->set_id( 10 );
		$event->set_name( 'Mixed Doubles' );
		$event->set_competition( $competition );
		$event->set_current_season( array( 'name' => '2026' ) );
		$event->method( 'get_seasons' )->willReturn( array( '2026' => array( 'name' => '2026' ) ) );

		$event_repository = $this->createMock( Event_Repository_Interface::class );
		$event_repository->expects( self::atLeastOnce() )->method( 'find_by_id' )->with( 10 )->willReturn( $event );

		$this->container->set( Event_Repository_Interface::class, fn() => $event_repository );
		$_GET         = array( 'event_id' => '10', 'season' => '2026' );

		ob_start();
		try {
			$this->screen()->handle_display( 'event' );
			$output = (string) ob_get_contents();
		} finally {
			ob_end_clean();
		}

		$this->assertSame( array(), $this->warnings );
		$this->assertStringContainsString( 'Leagues', $output );
		$this->assertStringContainsString( 'Mixed Doubles', $output );
	}

	public function test_display_event_page_with_invalid_event_id_renders_error_without_fatal(): void {
		$_GET = array( 'event_id' => '0', 'season' => '2026' );

		ob_start();
		try {
			$this->screen()->handle_display( 'event' );
			$output = (string) ob_get_contents();
		} finally {
			ob_end_clean();
		}

		$this->assertSame( array(), $this->warnings );
		$this->assertStringContainsString( 'Event', $output );
	}

	public function test_display_setup_event_page_renders_using_injected_repository(): void {
		$competition           = Competition_Test_Factory::create( 5, 'Premier League', Competition_Type::LEAGUE );
		$event                 = $this->getMockBuilder( \Racketmanager\Domain\Competition\Event::class )->disableOriginalConstructor()->onlyMethods( [ 'get_season_by_name' ] )->getMock();
		$event->set_id( 10 );
		$event->set_name( 'Mixed Doubles' );
		$event->set_competition( $competition );
		$event->set_current_season( array( 'name' => '2026' ) );
		$event->method( 'get_season_by_name' )->willReturn(
			array(
				'name'           => '2026',
				'match_dates'    => array( '2026-05-01' ),
				'home_away'      => 0,
				'num_match_days' => 1,
			)
		);
		$GLOBALS['wp_stubs_events'][10] = $event;

		$event_repository = $this->createMock( Event_Repository_Interface::class );
		$event_repository->expects( self::once() )->method( 'find_by_id' )->with( 10 )->willReturn( $event );

		$this->container->set( Event_Repository_Interface::class, fn() => $event_repository );
		$_GET         = array( 'event_id' => '10', 'season' => '2026' );

		ob_start();
		try {
			$this->screen()->handle_display( 'setup-event' );
			$output = (string) ob_get_contents();
		} finally {
			ob_end_clean();
		}

		$this->assertSame( array(), $this->warnings );
		$this->assertStringContainsString( 'Match dates', $output );
		$this->assertStringContainsString( 'name="event_id" value="10"', $output );
	}

	public function test_display_matches_page_orders_matches_by_home_team_asc(): void {
		$competition           = Competition_Test_Factory::create( 5, 'Premier League', Competition_Type::LEAGUE );
		$event                 = $this->getMockBuilder( \Racketmanager\Domain\Competition\Event::class )->disableOriginalConstructor()->onlyMethods( [ 'get_seasons' ] )->getMock();
		$event->set_id( 10 );
		$event->set_name( 'Mixed Doubles' );
		$event->set_competition( $competition );
		$event->set_current_season( array( 'name' => '2026' ) );
		$event->method( 'get_seasons' )->willReturn( array( '2026' => array( 'name' => '2026' ) ) );
		$GLOBALS['wp_stubs_events'][10] = $event;

		$event_repository = $this->createStub( Event_Repository_Interface::class );
		$event_repository->method( 'find_by_id' )->willReturn( $event );

		$captured_args       = null;
		$event_query_service = $this->createMock( Event_Query_Service::class );
		$event_query_service->expects( self::once() )
			->method( 'get_matches' )
			->with(
				$event,
				self::callback(
                    static function ( array $args ) use ( &$captured_args ): bool {
                        $captured_args = $args;
                        return true;
                    }
                )
			)
			->willReturn( array() );

		$this->container->set( Event_Repository_Interface::class, fn() => $event_repository );
		$this->container->set( Event_Query_Service::class, fn() => $event_query_service );
		$_GET         = array( 'event_id' => '10', 'season' => '2026' );

		ob_start();
		try {
			$this->screen()->handle_display( 'matches' );
			$output = (string) ob_get_contents();
		} finally {
			ob_end_clean();
		}

		$this->assertSame( array(), $this->warnings );
		$this->assertIsArray( $captured_args );
		$this->assertSame(
			array(
				'match_day' => 'ASC',
				'date'      => 'ASC',
				'home_team' => 'ASC',
				'league_id' => 'ASC',
			),
			$captured_args['orderby'] ?? null
		);
	}

	public function test_standings_template_marks_withdrawn_team_using_profile_getter(): void {
		$withdrawn = League_Team::from_object(
			(object) array(
				'table_id'      => 1,
				'id'            => 1,
				'title'         => 'Withdrawn Team',
				'profile'       => 3,
				'rank'          => 1,
				'old_rank'      => 1,
				'points_plus'   => 0,
				'points_minus'  => 0,
				'add_points'    => 0,
				'done_matches'  => 0,
				'won_matches'   => 0,
				'draw_matches'  => 0,
				'lost_matches'  => 0,
				'status'        => '',
				'group'         => '',
				'rating'        => null,
				'games_won'     => 0,
				'games_allowed' => 0,
				'sets_won'      => 0,
				'sets_allowed'  => 0,
			)
		);
		$active    = League_Team::from_object(
			(object) array(
				'table_id'      => 2,
				'id'            => 2,
				'title'         => 'Active Team',
				'profile'       => 0,
				'rank'          => 2,
				'old_rank'      => 2,
				'points_plus'   => 0,
				'points_minus'  => 0,
				'add_points'    => 0,
				'done_matches'  => 0,
				'won_matches'   => 0,
				'draw_matches'  => 0,
				'lost_matches'  => 0,
				'status'        => '',
				'group'         => '',
				'rating'        => null,
				'games_won'     => 0,
				'games_allowed' => 0,
				'sets_won'      => 0,
				'sets_allowed'  => 0,
			)
		);

		$output = $this->render_standings( array( $withdrawn, $active ) );

		$this->assertSame( array(), $this->warnings );
		$this->assertStringContainsString( 'Withdrawn Team has withdrawn', $output );
		$this->assertStringNotContainsString( 'Active Team has withdrawn', $output );
		$this->assertStringContainsString( 'Active Team', $output );
	}

	public function test_standings_template_supports_legacy_profile_property(): void {
		$legacy = (object) array(
			'table_id'      => 3,
			'id'            => 3,
			'title'         => 'Legacy Team',
			'profile'       => '3',
			'rank'          => 1,
			'old_rank'      => 1,
			'points_plus'   => 0,
			'points_minus'  => 0,
			'add_points'    => 0,
			'played'        => 0,
			'won'           => 0,
			'draw'          => 0,
			'lost'          => 0,
			'done_matches'  => 0,
			'won_matches'   => 0,
			'draw_matches'  => 0,
			'lost_matches'  => 0,
			'status'        => '',
			'group'         => '',
			'rating'        => '',
			'games_won'     => 0,
			'games_allowed' => 0,
			'sets_won'      => 0,
			'sets_allowed'  => 0,
		);

		$output = $this->render_standings( array( $legacy ) );

		$this->assertSame( array(), $this->warnings );
		$this->assertStringContainsString( 'Legacy Team has withdrawn', $output );
	}

	public function test_standings_form_action_uses_league_id_for_regular_league(): void {
		$output = $this->render_standings( array() );

		$this->assertMatchesRegularExpression( '/action="[^"]*league_id=42[^"]*"/', $output );
		$this->assertDoesNotMatchRegularExpression( '/action="[^"]*([?&])league=42[^"]*"/', $output );
	}

	public function test_standings_form_action_uses_league_for_tournament_draw_context(): void {
		$competition                 = new \stdClass();
		$competition->is_championship = true;
		$competition->is_player_entry = false;
		$competition->type           = 'tournament';
		$competition->settings       = array( 'team_ranking' => 'auto' );
		$event                       = new \stdClass();
		$event->competition         = $competition;
		$league                      = new \stdClass();
		$league->id                  = 71;
		$league->event               = $event;
		$league->is_championship     = true;
		$league->groups              = array();
		$league->standings           = array();
		$league->point_rule          = 'two';
		$league->point_format        = '%d:%d';
		$league->sport               = 'tennis';
		$tournament = (object) array( 'id' => 21 );
		$vm         = new \Racketmanager\Application\Admin\DTO\Tournament_Draw_Page_View_Model(
			tournament: $tournament,
			league: $league,
			tab: 'preliminary',
			season: '2026',
			teams: array(),
			view: 'draw'
		);

		ob_start();
		try {
			( static function () use ( $vm ): void {
				require dirname( __DIR__, 4 ) . '/templates/admin/league/standings.php';
			} )();
			$output = (string) ob_get_contents();
		} finally {
			ob_end_clean();
		}

		$this->assertMatchesRegularExpression( '/action="[^"]*(manage\/tournaments\/draw|page=racketmanager-tournaments&view=draw)[^"]*"/', $output );
		$this->assertMatchesRegularExpression( '/action="[^"]*([?&])league=71(&|"|$)/', $output );
		$this->assertDoesNotMatchRegularExpression( '/action="[^"]*league_id=/', $output );
	}

	public function test_standings_form_action_uses_league_for_cup_draw_context(): void {
		$competition                 = new \stdClass();
		$competition->id             = 15;
		$competition->is_championship = true;
		$competition->is_player_entry = false;
		$competition->type           = 'cup';
		$competition->settings       = array( 'team_ranking' => 'auto' );
		$event                       = new \stdClass();
		$event->competition         = $competition;
		$league                      = new \stdClass();
		$league->id                  = 88;
		$league->event               = $event;
		$league->is_championship     = true;
		$league->groups              = array();
		$league->standings           = array();
		$league->point_rule          = 'two';
		$league->point_format        = '%d:%d';
		$league->sport               = 'tennis';
		$vm = new \Racketmanager\Admin\View_Models\Cup_Draw_Page_View_Model(
			competition: $competition,
			league: $league,
			season: '2026',
			tab: 'preliminary',
			finals: array(),
			view: 'draw'
		);
		$teams = array();

		ob_start();
		try {
			( static function () use ( $vm, $teams ): void {
				require dirname( __DIR__, 4 ) . '/templates/admin/league/standings.php';
			} )();
			$output = (string) ob_get_contents();
		} finally {
			ob_end_clean();
		}

		$this->assertMatchesRegularExpression( '/action="[^"]*(manage\/cups\/draw|page=racketmanager-cups&view=draw)[^"]*"/', $output );
		$this->assertMatchesRegularExpression( '/action="[^"]*([?&])competition_id=15(&|"|$)/', $output );
		$this->assertMatchesRegularExpression( '/action="[^"]*([?&])league=88(&|"|$)/', $output );
		$this->assertDoesNotMatchRegularExpression( '/action="[^"]*league_id=/', $output );
	}

	public function test_standings_form_action_uses_league_id_for_non_draw_cup_league(): void {
		$competition                 = new \stdClass();
		$competition->id             = 15;
		$competition->is_championship = true;
		$competition->is_player_entry = false;
		$competition->type           = 'cup';
		$competition->settings       = array( 'team_ranking' => 'auto' );
		$event                       = new \stdClass();
		$event->competition         = $competition;
		$league                      = new \stdClass();
		$league->id                  = 88;
		$league->event               = $event;
		$league->is_championship     = true;
		$league->groups              = array();
		$league->standings           = array();
		$league->point_rule          = 'two';
		$league->point_format        = '%d:%d';
		$league->sport               = 'tennis';
		$vm                          = new \Racketmanager\Admin\View_Models\League_Standings_Page_View_Model(
			league: $league,
			season: '2026',
			teams: array(),
			view: 'league'
		);

		ob_start();
		try {
			( static function () use ( $vm ): void {
				require dirname( __DIR__, 4 ) . '/templates/admin/league/standings.php';
			} )();
			$output = (string) ob_get_contents();
		} finally {
			ob_end_clean();
		}

		$this->assertMatchesRegularExpression( '/action="[^"]*(manage\/cups\/league|page=racketmanager-cups&view=league)[^"]*"/', $output );
		$this->assertMatchesRegularExpression( '/action="[^"]*([?&])league_id=88(&|"|$)/', $output );
		$this->assertDoesNotMatchRegularExpression( '/action="[^"]*([?&])league=88(&|"|$)/', $output );
		$this->assertDoesNotMatchRegularExpression( '/action="[^"]*competition_id=/', $output );
	}

	/**
	 * Minimal league-table row (the standings partial reads every column).
	 */
	private function league_table_row( int $id, string $title, int $rank ): \stdClass {
		return (object) array(
			'table_id'      => $id,
			'id'            => $id,
			'title'         => $title,
			'profile'       => 0,
			'rank'          => $rank,
			'old_rank'      => $rank,
			'points_plus'   => 0,
			'points_minus'  => 0,
			'add_points'    => 0,
			'done_matches'  => 0,
			'won_matches'   => 0,
			'draw_matches'  => 0,
			'lost_matches'  => 0,
			'status'        => '',
			'group'         => '',
			'rating'        => null,
			'games_won'     => 0,
			'games_allowed' => 0,
			'sets_won'      => 0,
			'sets_allowed'  => 0,
		);
	}

	/**
	 * @param object[] $teams
	 */
	private function render_standings( array $teams ): string {
		$competition                 = new \stdClass();
		$competition->is_championship = false;
		$competition->is_player_entry = false;
		$competition->type           = 'league';
		$competition->settings       = array( 'team_ranking' => 'auto' );
		$event                       = new \stdClass();
		$event->competition = $competition;
		$league                      = new \stdClass();
		$league->id                  = 42;
		$league->event               = $event;
		$league->is_championship     = false;
		$league->groups              = array();
		$league->standings           = array();
		$league->point_rule          = 'two';
		$league->point_format        = '%d:%d';
		$league->sport               = 'tennis';
		$season                      = '2026';

		ob_start();
		try {
			( static function () use ( $league, $teams, $season ): void {
				require dirname( __DIR__, 4 ) . '/templates/admin/league/standings.php';
			} )();
			return (string) ob_get_contents();
		} finally {
			ob_end_clean();
		}
	}
}
