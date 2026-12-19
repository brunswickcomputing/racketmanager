<?php
declare(strict_types=1);

namespace Racketmanager\Tests\Unit\Controllers\Admin;

use Racketmanager\Infrastructure\Wordpress\Request\Wp_Http_Request;
use Racketmanager\Application\Competition\Ports\Competition_Event_Reader_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Event_Removal_Interface;
use Racketmanager\Application\League\Ports\League_Service_Interface;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use Racketmanager\Admin\Controllers\Tournament_Event_Config_Admin_Controller;
use Racketmanager\Admin\View_Models\Tournament_Event_Config_Page_View_Model;
use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Domain\Competition\Competition_Settings;
use Racketmanager\Domain\Competition\Competition_Type;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Tests\Helpers\League_Test_Factory;
use Racketmanager\Domain\Competition\Season_Collection;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Application\Competition\Ports\Event_Primary_League_Interface;
use Racketmanager\Services\Admin\Event\Event_Action_Dispatcher;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Services\Competition\Competition_Season_Service;
use Racketmanager\Services\Competition_Service;
use Racketmanager\Services\Container\Simple_Container;
use Racketmanager\Services\League_Service;
use Racketmanager\Services\Tournament_Service;
use Racketmanager\Domain\Competition\Exceptions\Competition_Not_Found_Exception;
use Racketmanager\Domain\Event\Exceptions\Event_Not_Found_Exception;
use Racketmanager\Tests\Helpers\Competition_Test_Factory;
use Racketmanager\Tests\Helpers\Creates_View_Renderer;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;
use stdClass;

require_once __DIR__ . '/../../../wp-stubs.php';

#[AllowMockObjectsWithoutExpectations]
final class Tournament_Event_Config_Admin_Controller_Test extends TestCase {
    use Manages_Wordpress_Globals;
    use Creates_View_Renderer;

    private $tournament_service;
    private $competition_service;
    private $guard;
    private $controller;
    private Simple_Container $container;
    private $event_repository;
    private $league_service;
    private $competition_season_service;
    private $event_query_service;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();

        $this->container                  = new Simple_Container();
        $this->tournament_service         = $this->createStub( Tournament_Service::class );
        $this->competition_service        = $this->createMock( Competition_Service::class );
        $this->guard                      = $this->createStub( Action_Guard_Interface::class );
        $this->event_repository           = $this->createMock( Event_Repository_Interface::class );
        $this->league_service             = $this->createMock( League_Service::class );
        $this->competition_season_service = $this->createMock( Competition_Season_Service::class );
        $this->event_query_service        = $this->createMock( Event_Primary_League_Interface::class );

        $this->container->set( Competition_Service::class, $this->competition_service );

        $this->container->set( Competition_Event_Reader_Interface::class, $this->competition_service );

        $this->container->set( Competition_Event_Removal_Interface::class, $this->competition_service );
        $this->container->set( Event_Repository_Interface::class, $this->event_repository );
        $this->container->set( League_Service_Interface::class, $this->league_service );

        $dispatcher = new Event_Action_Dispatcher(
            $this->competition_service,
            $this->competition_season_service,
            $this->guard,
            $this->event_repository,
            $this->league_service,
            $this->event_query_service
        );

        $this->controller = new Tournament_Event_Config_Admin_Controller(
            $this->tournament_service,
            $this->competition_service,
            $this->guard,
            $this->event_repository,
            $dispatcher,
            new Wp_Http_Request()
        );
    }

    protected function tearDown(): void {
        $this->restore_globals();
        parent::tearDown();
    }

    public function test_handle_returns_error_if_no_capability(): void {
        $this->guard->method( 'assert_capability' )->willThrowException( new \Exception( 'No cap' ) );

        $result = $this->controller->handle();

        self::assertEquals( 'No cap', $result['message'] );
    }

    public function test_handle_returns_view_model_for_display_new_event(): void {
        $_GET['competition_id'] = '123';
        $_GET['event_id'] = '999';

        $competition = $this->createStub( Competition::class );
        $this->competition_service->method( 'get_by_id' )->willReturn( $competition );
        $this->competition_service->method( 'get_event_by_id' )->willThrowException( new Event_Not_Found_Exception() );

        $result = $this->controller->handle();

        self::assertArrayHasKey( 'view_model', $result );
        self::assertTrue( $result['view_model']->new_event );
    }

    public function test_handle_returns_view_model_for_display_existing_event(): void {
        $_GET['competition_id'] = '123';
        $_GET['event_id'] = '456';

        $competition = $this->createStub( Competition::class );
        $event       = Event::from_array(
            array(
                'id'             => 456,
                'name'           => 'Event',
                'type'           => 'singles',
                'competition_id' => 123,
                'num_sets'       => 3,
                'num_rubbers'    => 6,
                'settings'       => array(),
            )
        );

        $this->competition_service->method( 'get_by_id' )->willReturn( $competition );
        $this->competition_service->expects( self::once() )->method( 'get_event_by_id' )->with( 456 )->willReturn( $event );

        $result = $this->controller->handle();

        self::assertArrayHasKey( 'view_model', $result );
        self::assertFalse( $result['view_model']->new_event );
    }

    public function test_handle_add_creates_event_and_sets_primary_league_for_non_championship_tournament(): void {
        $_POST['addEventConfig'] = '1';
        $_POST['event_title']    = 'Men\'s Singles';
        $_POST['type']           = 'singles';
        $_POST['age_limit']      = 'none';
        $_POST['age_offset']     = '0';
        $_POST['scoring']        = 'standard';
        $_POST['num_sets']       = '3';
        $_POST['num_rubbers']    = '1';
        $_GET['competition_id']  = '10';

        $competition = Competition_Test_Factory::create(
            id: 10,
            name: 'Tournament',
            type: Competition_Type::TOURNAMENT,
            seasons: [ '2026' => [ 'name' => '2026', 'home_away' => 0, 'num_match_days' => 1, 'match_dates' => [] ] ],
            settings: [ 'mode' => 'tournament' ],
            current_season: [ 'name' => '2026' ]
        );
        $competition->set_is_tournament( true );
        $competition->set_is_championship( false );
        $competition->set_is_player_entry( true );
        $competition->set_is_team_entry( false );
        $competition->set_is_league( false );

        $this->competition_service->method( 'get_by_id' )->willReturn( $competition );
        $this->competition_service->method( 'get_event_by_id' )->willThrowException( new Event_Not_Found_Exception() );

        $this->event_repository->expects( $this->once() )
            ->method( 'insert_event' )
            ->willReturn( 42 );

        // League service should only be called once to create primary league (no Plate)
        $league_obj = $this->createMock( League::class );
        League_Test_Factory::set_property( $league_obj, 'id', 789 );
        $this->league_service->expects( $this->once() )
            ->method( 'add_league_to_event' )
            ->with( 42, 'Men\'s Singles' )
            ->willReturn( $league_obj );

        // update_settings_and_rules should be called with primary_league = 789
        $this->event_repository->expects( $this->once() )
            ->method( 'update_settings_and_rules' )
            ->with(
                42,
                $this->callback(
                    function ( array $settings ): bool {
                        return isset( $settings['primary_league'] ) && 789 === $settings['primary_league'];
                    }
                ),
                $this->anything(),
                $this->anything(),
                $this->anything()
            );

        $result = $this->controller->handle();

        $this->assertSame( 'Event added', $result['message'] );
        $this->assertFalse( $result['message_type'] );
        $this->assertArrayHasKey( 'redirect', $result );
    }

    public function test_handle_add_forwards_injected_season_service_to_add_season_to_event(): void {
        $_POST['addEventConfig'] = '1';
        $_POST['event_title']    = 'Men\'s Singles';
        $_POST['type']           = 'singles';
        $_POST['age_limit']      = 'none';
        $_POST['age_offset']     = '0';
        $_POST['scoring']        = 'standard';
        $_POST['num_sets']       = '3';
        $_POST['num_rubbers']    = '1';
        $_GET['competition_id']  = '10';

        $season_2025 = [ 'name' => '2025', 'home_away' => 0, 'num_match_days' => 1, 'match_dates' => [] ];
        $season_2026 = [ 'name' => '2026', 'home_away' => 0, 'num_match_days' => 1, 'match_dates' => [] ];

        $competition = Competition_Test_Factory::create(
            id: 10,
            name: 'Tournament',
            type: Competition_Type::TOURNAMENT,
            seasons: [ '2025' => $season_2025, '2026' => $season_2026 ],
            settings: [ 'mode' => 'tournament' ],
            current_season: [ 'name' => '2025' ]
        );
        $competition->set_is_tournament( true );
        $competition->set_is_championship( false );
        $competition->set_is_player_entry( true );
        $competition->set_is_team_entry( false );
        $competition->set_is_league( true );

        $this->competition_service->method( 'get_by_id' )->willReturn( $competition );
        $this->competition_service->method( 'get_event_by_id' )->willThrowException( new Event_Not_Found_Exception() );

        $this->event_repository->method( 'insert_event' )->willReturn( 42 );
        $this->event_repository->method( 'update_settings_and_rules' )->willReturn( true );
        $this->event_repository->method( 'update_name' )->willReturn( true );

        $season_names = [];
        $this->competition_season_service->expects( $this->exactly( 2 ) )
            ->method( 'add_season_to_event' )
            ->willReturnCallback(
                static function ( Event $event, array $season ) use ( &$season_names ): void {
                    $season_names[] = $season['name'] ?? null;
                }
            );

        $league_obj     = $this->createMock( League::class );
        League_Test_Factory::set_property( $league_obj, 'id', 789 );
        $this->league_service->method( 'add_league_to_event' )->willReturn( $league_obj );

        $result = $this->controller->handle();

        $this->assertSame( [ '2025', '2026' ], $season_names );
        $this->assertSame( 'Event added', $result['message'] );
        $this->assertFalse( $result['message_type'] );
        $this->assertArrayHasKey( 'redirect', $result );
    }

    public function test_handle_add_creates_plate_league_for_championship_tournament(): void {
        $_POST['addEventConfig'] = '1';
        $_POST['event_title']    = 'Men\'s Doubles';
        $_POST['type']           = 'doubles';
        $_POST['age_limit']      = 'none';
        $_POST['age_offset']     = '0';
        $_POST['scoring']        = 'standard';
        $_POST['num_sets']       = '3';
        $_POST['num_rubbers']    = '1';
        $_GET['competition_id']  = '10';

        $competition = Competition_Test_Factory::create(
            id: 10,
            name: 'Tournament',
            type: Competition_Type::TOURNAMENT,
            seasons: [ '2026' => [ 'name' => '2026', 'home_away' => 0, 'num_match_days' => 1, 'match_dates' => [] ] ],
            settings: [ 'mode' => 'championship' ],
            current_season: [ 'name' => '2026' ]
        );
        $competition->set_is_tournament( true );
        $competition->set_is_championship( true );
        $competition->set_is_player_entry( true );
        $competition->set_is_team_entry( false );
        $competition->set_is_league( false );

        $this->competition_service->method( 'get_by_id' )->willReturn( $competition );
        $this->competition_service->method( 'get_event_by_id' )->willThrowException( new Event_Not_Found_Exception() );

        $this->event_repository->expects( $this->once() )
            ->method( 'insert_event' )
            ->willReturn( 42 );

        // League service should be called twice: main league + Plate league
        $league_obj = $this->createMock( League::class );
        League_Test_Factory::set_property( $league_obj, 'id', 789 );
        $plate_obj = $this->createMock( League::class );
        League_Test_Factory::set_property( $plate_obj, 'id', 790 );
        $this->league_service->expects( $this->exactly( 2 ) )
            ->method( 'add_league_to_event' )
            ->willReturnMap(
                [
                    [ 42, 'Men\'s Doubles', $league_obj ],
                    [ 42, 'Men\'s Doubles Plate', $plate_obj ],
                ]
            );

        $this->event_repository->expects( $this->once() )
            ->method( 'update_settings_and_rules' )
            ->with(
                42,
                $this->callback(
                    function ( array $settings ): bool {
                        return isset( $settings['primary_league'] ) && 789 === $settings['primary_league'];
                    }
                ),
                $this->anything(),
                $this->anything(),
                $this->anything()
            );

        $result = $this->controller->handle();

        $this->assertSame( 'Event added', $result['message'] );
        $this->assertFalse( $result['message_type'] );
        $this->assertArrayHasKey( 'redirect', $result );
    }

    public function test_handle_update_preserves_primary_league_when_omitted_or_zero_in_post(): void {
        $_POST['updateEventConfig'] = '1';
        $_POST['event_id']          = '456';
        $_POST['event_title']       = 'Men\'s Singles';
        $_POST['type']              = 'singles';
        $_POST['age_limit']         = 'none';
        $_POST['age_offset']        = '0';
        $_POST['scoring']           = 'standard';
        $_POST['num_sets']          = '5'; // changed from 3
        $_POST['primary_league']    = '0'; // 0 sent from empty select
        $_GET['competition_id']     = '10';
        $_GET['event_id']           = '456';

        $competition = Competition_Test_Factory::create(
            id: 10,
            name: 'Tournament',
            type: Competition_Type::TOURNAMENT,
            seasons: [ '2026' => [ 'name' => '2026', 'home_away' => 0, 'num_match_days' => 1, 'match_dates' => [] ] ],
            settings: [ 'mode' => 'tournament' ],
            current_season: [ 'name' => '2026' ]
        );
        $competition->set_is_tournament( true );
        $competition->set_is_championship( false );
        $competition->set_is_player_entry( true );
        $competition->set_is_team_entry( false );
        $competition->set_is_league( false );

        $this->competition_service->method( 'get_by_id' )->willReturn( $competition );

        $event_raw                 = new stdClass();
        $event_raw->id             = 456;
        $event_raw->competition_id = 10;
        $event_raw->name           = 'Men\'s Singles';
        $event_raw->type           = 'singles';
        $event_raw->num_sets       = 3;
        $event_raw->num_rubbers    = 1;
        $event_raw->seasons        = '["2026"]';
        $event_raw->settings       = [ 'primary_league' => 555 ];

        $event = Event::from_object( $event_raw );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );

        $this->event_query_service->expects( $this->once() )->method( 'get_primary_league_id' )
            ->with( $event )
            ->willReturn( 555 );

        $this->event_repository->expects( $this->once() )
            ->method( 'update_settings_and_rules' )
            ->with(
                456,
                $this->callback(
                    function ( array $settings ): bool {
                        return isset( $settings['primary_league'] ) && 555 === $settings['primary_league'];
                    }
                ),
                $this->anything(),
                $this->anything(),
                $this->anything()
            );

        $result = $this->controller->handle();

        $this->assertSame( 'Event config updated', $result['message'] );
        $this->assertFalse( $result['message_type'] );
        $this->assertArrayHasKey( 'redirect', $result );
        $this->assertSame( 555, $event->primary_league );
    }

    public function test_handle_update_heals_primary_league_when_legacy_is_zero_and_league_query_resolves_id(): void {
        $_POST['updateEventConfig'] = '1';
        $_POST['event_id']          = '456';
        $_POST['event_title']       = 'Men\'s Singles';
        $_POST['type']              = 'singles';
        $_POST['age_limit']         = 'none';
        $_POST['age_offset']        = '0';
        $_POST['scoring']           = 'standard';
        $_POST['num_sets']          = '5';
        $_POST['primary_league']    = '0';
        $_GET['competition_id']     = '10';
        $_GET['event_id']           = '456';

        $competition = Competition_Test_Factory::create(
            id: 10,
            name: 'Tournament',
            type: Competition_Type::TOURNAMENT,
            seasons: [ '2026' => [ 'name' => '2026', 'home_away' => 0, 'num_match_days' => 1, 'match_dates' => [] ] ],
            settings: [ 'mode' => 'tournament' ],
            current_season: [ 'name' => '2026' ]
        );
        $competition->set_is_tournament( true );
        $competition->set_is_championship( false );
        $competition->set_is_player_entry( true );
        $competition->set_is_team_entry( false );
        $competition->set_is_league( false );

        $this->competition_service->method( 'get_by_id' )->willReturn( $competition );

        $event_raw                 = new stdClass();
        $event_raw->id             = 456;
        $event_raw->competition_id = 10;
        $event_raw->name           = 'Men\'s Singles';
        $event_raw->type           = 'singles';
        $event_raw->num_sets       = 3;
        $event_raw->num_rubbers    = 1;
        $event_raw->seasons        = '["2026"]';
        $event_raw->settings       = [];

        $event = Event::from_object( $event_raw );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );

        $this->event_query_service->expects( $this->once() )->method( 'get_primary_league_id' )
            ->with( $event )
            ->willReturn( 321 );
        $this->event_repository->expects( $this->never() )->method( 'query_leagues' );

        $this->event_repository->expects( $this->once() )
            ->method( 'update_settings_and_rules' )
            ->with(
                456,
                $this->callback(
                    function ( array $settings ): bool {
                        return isset( $settings['primary_league'] ) && 321 === $settings['primary_league'];
                    }
                ),
                $this->anything(),
                $this->anything(),
                $this->anything()
            );

        $result = $this->controller->handle();

        $this->assertSame( 'Event config updated', $result['message'] );
        $this->assertFalse( $result['message_type'] );
        $this->assertArrayHasKey( 'redirect', $result );
        $this->assertSame( 321, $event->primary_league );
    }

    public function test_handle_update_sets_primary_league_when_positive_value_in_post(): void {
        $_POST['updateEventConfig'] = '1';
        $_POST['event_id']          = '456';
        $_POST['event_title']       = 'Men\'s Singles';
        $_POST['type']              = 'singles';
        $_POST['age_limit']         = 'none';
        $_POST['age_offset']        = '0';
        $_POST['scoring']           = 'standard';
        $_POST['num_sets']          = '5';
        $_POST['primary_league']    = '777';
        $_GET['competition_id']     = '10';
        $_GET['event_id']           = '456';

        $competition = Competition_Test_Factory::create(
            id: 10,
            name: 'Tournament',
            type: Competition_Type::TOURNAMENT,
            seasons: [ '2026' => [ 'name' => '2026', 'home_away' => 0, 'num_match_days' => 1, 'match_dates' => [] ] ],
            settings: [ 'mode' => 'tournament' ],
            current_season: [ 'name' => '2026' ]
        );
        $competition->set_is_tournament( true );
        $competition->set_is_championship( false );
        $competition->set_is_player_entry( true );
        $competition->set_is_team_entry( false );
        $competition->set_is_league( false );

        $this->competition_service->method( 'get_by_id' )->willReturn( $competition );

        $event_raw                 = new stdClass();
        $event_raw->id             = 456;
        $event_raw->competition_id = 10;
        $event_raw->name           = 'Men\'s Singles';
        $event_raw->type           = 'singles';
        $event_raw->num_sets       = 3;
        $event_raw->num_rubbers    = 1;
        $event_raw->seasons        = '["2026"]';
        $event_raw->settings       = [ 'primary_league' => 555 ];

        $event = Event::from_object( $event_raw );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );

        $this->event_query_service->expects( $this->never() )->method( 'get_primary_league_id' );

        $this->event_repository->expects( $this->once() )
            ->method( 'update_settings_and_rules' )
            ->with(
                456,
                $this->callback(
                    function ( array $settings ): bool {
                        return isset( $settings['primary_league'] ) && 777 === $settings['primary_league'];
                    }
                ),
                $this->anything(),
                $this->anything(),
                $this->anything()
            );

        $result = $this->controller->handle();

        $this->assertSame( 'Event config updated', $result['message'] );
        $this->assertFalse( $result['message_type'] );
        $this->assertArrayHasKey( 'redirect', $result );
        $this->assertSame( 777, $event->primary_league );
    }

    public function test_handle_add_returns_error_when_event_name_already_exists(): void {
        $_POST['addEventConfig'] = '1';
        $_POST['event_id']       = '';
        $_POST['event_title']    = 'Men\'s Singles';
        $_POST['type']           = 'singles';
        $_POST['age_limit']      = 'none';
        $_POST['age_offset']     = '0';
        $_POST['scoring']        = 'standard';
        $_POST['num_sets']       = '3';
        $_GET['competition_id']  = '10';

        $existing_event       = new stdClass();
        $existing_event->name = 'Men\'s Singles';

        $competition = Competition_Test_Factory::create(
            id: 10,
            name: 'Tournament',
            type: Competition_Type::TOURNAMENT,
            seasons: [ '2026' => [ 'name' => '2026', 'home_away' => 0, 'num_match_days' => 1, 'match_dates' => [] ] ],
            settings: [ 'mode' => 'tournament' ],
            current_season: [ 'name' => '2026' ]
        );
        $competition->set_is_tournament( true );
        $competition->set_is_championship( false );
        $this->competition_service->expects( $this->once() )->method( 'get_events_for_competition' )->willReturn( [ $existing_event ] );

        $this->competition_service->method( 'get_by_id' )->willReturn( $competition );
        $this->competition_service->method( 'get_event_by_id' )->willThrowException( new Event_Not_Found_Exception() );

        $result = $this->controller->handle();

        $this->assertSame( 'event_already_exists', $result['message'] );
        $this->assertTrue( $result['message_type'] );
        $this->assertArrayHasKey( 'redirect', $result );
        $store = $this->createMock( \Racketmanager\Admin\Flash\Admin_Flash_Message_Store::class );
        $store->expects( $this->once() )->method( 'set' )->with(
            'Event already exists',
            true,
            $this->callback( static fn( array $flash ): bool => 'Event already exists' === ( $flash['errors']['name'] ?? null ) )
        );
        $redirector = $this->createStub( \Racketmanager\Application\Admin\Ports\Admin_Redirector_Interface::class );
        $actions    = new \Racketmanager\Infrastructure\Wordpress\Admin\Admin_Action_Adapter(
            new \Racketmanager\Services\Admin\Admin_Message_Service( $store ),
            $redirector,
            new \Racketmanager\Infrastructure\Wordpress\Request\Wp_Http_Request(),
            new \Racketmanager\Infrastructure\Wordpress\Admin\Admin_Flash_Error_Mapper()
        );
        $this->assertTrue( $actions->deliver_redirect( $result ) );
    }

    public function test_handle_populates_leagues_and_renders_championship_options_in_template(): void {
        $_GET['competition_id'] = '13';
        $_GET['event_id']       = '13';

        $competition = Competition_Test_Factory::create(
            id: 13,
            name: 'Ladies Championship',
            type: Competition_Type::TOURNAMENT,
            seasons: Competition_Test_Factory::season_map( '2026' ),
            settings: [ 'mode' => 'championship' ],
            current_season: [ 'name' => '2026' ]
        );
        $competition->set_is_championship( true );
        $competition->set_is_tournament( true );
        $this->competition_service->method( 'get_by_id' )->willReturn( $competition );

        $league1        = new stdClass();
        $league1->id    = 101;
        $league1->title = 'Ladies Singles';

        $league2        = new stdClass();
        $league2->id    = 102;
        $league2->title = 'Ladies Singles Plate';

        $event_raw                 = new stdClass();
        $event_raw->id             = 13;
        $event_raw->competition_id = 13;
        $event_raw->name           = 'Ladies Singles';
        $event_raw->type           = 'singles';
        $event_raw->num_sets       = 3;
        $event_raw->num_rubbers    = 1;
        $event_raw->seasons        = '["2026"]';
        $event_raw->settings       = [ 'primary_league' => 101 ];

        $event = Event::from_object( $event_raw );
        $this->event_repository->method( 'query_leagues' )->willReturn( [ $league1, $league2 ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );

        $result = $this->controller->handle();

        $this->assertArrayHasKey( 'view_model', $result );
        $vm = $result['view_model'];
        $this->assertCount( 2, $vm->leagues );

        $renderer = $this->create_view_renderer();
        $html     = $renderer->render_to_string( 'admin/includes/event-config', $vm );

        $this->assertStringContainsString( 'name="primary_league" id="primary_league"', $html );
        $this->assertStringContainsString( '<option value="">Select</option>', $html );
        $this->assertMatchesRegularExpression( '/<option value="101"\s+selected=[\'"]selected[\'"]\s*>Ladies Singles<\/option>/', $html );
        $this->assertMatchesRegularExpression( '/<option value="102"\s*>Ladies Singles Plate<\/option>/', $html );
    }

    public function test_handle_update_validation_error_returns_view_model_with_leagues_for_championship_event(): void {
        $_POST['updateEventConfig'] = '1';
        $_POST['event_id']          = '13';
        $_POST['event_title']       = ''; // Invalid empty title
        $_GET['competition_id']     = '13';
        $_GET['event_id']           = '13';

        $competition = Competition_Test_Factory::create(
            id: 13,
            name: 'Ladies Championship',
            type: Competition_Type::TOURNAMENT,
            seasons: Competition_Test_Factory::season_map( '2026' ),
            settings: [ 'mode' => 'championship' ],
            current_season: [ 'name' => '2026' ]
        );
        $competition->set_is_championship( true );
        $competition->set_is_tournament( true );
        $this->competition_service->method( 'get_by_id' )->willReturn( $competition );

        $league1        = new stdClass();
        $league1->id    = 101;
        $league1->title = 'Ladies Singles';

        $event_raw                 = new stdClass();
        $event_raw->id             = 13;
        $event_raw->competition_id = 13;
        $event_raw->name           = 'Ladies Singles';
        $event_raw->type           = 'singles';
        $event_raw->num_sets       = 3;
        $event_raw->num_rubbers    = 1;
        $event_raw->seasons        = '["2026"]';
        $event_raw->settings       = [ 'primary_league' => 101 ];

        $event = Event::from_object( $event_raw );
        $this->event_repository->method( 'query_leagues' )->willReturn( [ $league1 ] );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );

        $result = $this->controller->handle();

        $this->assertTrue( $result['message_type'] );
        $this->assertArrayHasKey( 'redirect', $result );
        $this->assertArrayHasKey( 'flash_data', $result );

        unset( $_POST['updateEventConfig'] );
        $get_result = $this->controller->handle( flash_data: $result['flash_data'] );

        $this->assertArrayHasKey( 'view_model', $get_result );
        $this->assertCount( 1, $get_result['view_model']->leagues );
    }

    public function test_handle_non_championship_does_not_query_event_leagues(): void {
        $_GET['competition_id'] = '10';
        $_GET['event_id']       = '456';

        $competition = Competition_Test_Factory::create(
            id: 10,
            name: 'Men\'s Tournament',
            type: Competition_Type::TOURNAMENT,
            seasons: Competition_Test_Factory::season_map( '2026' ),
            settings: [ 'mode' => 'tournament' ],
            current_season: [ 'name' => '2026' ]
        );
        $competition->set_is_championship( false );
        $competition->set_is_tournament( true );
        $this->competition_service->method( 'get_by_id' )->willReturn( $competition );

        $event_raw                 = new stdClass();
        $event_raw->id             = 456;
        $event_raw->competition_id = 10;
        $event_raw->name           = 'Men\'s Singles';
        $event_raw->type           = 'singles';
        $event_raw->num_sets       = 3;
        $event_raw->num_rubbers    = 1;
        $event_raw->seasons        = '["2026"]';
        $event_raw->settings       = [];

        $event = Event::from_object( $event_raw );
        $this->event_repository->expects( $this->never() )->method( 'query_leagues' );
        $this->competition_service->method( 'get_event_by_id' )->willReturn( $event );

        $result = $this->controller->handle();

        $this->assertArrayHasKey( 'view_model', $result );
        $this->assertEmpty( $result['view_model']->leagues );
    }

    public function test_handle_add_event_with_current_season_persists_season(): void {
        $_GET['competition_id']  = '10';
        $_POST['addEventConfig'] = '1';
        $_POST['event_title']    = 'Men\'s Singles';
        $_POST['type']           = 'singles';
        $_POST['age_limit']      = 'none';
        $_POST['age_offset']     = '0';
        $_POST['scoring']        = 'standard';
        $_POST['num_sets']       = '3';
        $_POST['num_rubbers']    = '1';

        $competition = Competition_Test_Factory::create(
            id: 10,
            name: 'Men\'s Tournament',
            type: Competition_Type::TOURNAMENT,
            seasons: Competition_Test_Factory::season_map( '2026', [ 'home_away' => 0, 'num_match_days' => 1, 'match_dates' => [] ] ),
            settings: [ 'mode' => 'tournament' ],
            current_season: [
                'name'           => '2026',
                'home_away'      => 0,
                'num_match_days' => 1,
                'match_dates'    => [],
            ]
        );
        $competition->set_is_championship( false );
        $competition->set_is_tournament( true );
        $this->competition_service->method( 'get_by_id' )->willReturn( $competition );

        $this->event_repository->expects( $this->once() )
            ->method( 'insert_event' )
            ->willReturn( 42 );
        $this->competition_season_service->expects( $this->once() )
            ->method( 'add_season_to_event' )
            ->with(
                $this->callback( static fn( Event $event ): bool => 42 === (int) $event->id ),
                [ 'name' => '2026', 'home_away' => 0, 'num_match_days' => 1, 'match_dates' => [] ]
            );

        $league = $this->createMock( League::class );
        League_Test_Factory::set_property( $league, 'id', 789 );
        $this->league_service->expects( $this->once() )
            ->method( 'add_league_to_event' )
            ->with( 42, 'Men\'s Singles' )
            ->willReturn( $league );
        $this->event_repository->expects( $this->once() )
            ->method( 'update_settings_and_rules' )
            ->with(
                42,
                $this->callback( static fn( array $settings ): bool => 789 === ( $settings['primary_league'] ?? null ) ),
                $this->anything(),
                $this->anything(),
                $this->anything()
            );

        $result = $this->controller->handle();

        $this->assertSame( 'Event added', $result['message'] );
        $this->assertFalse( $result['message_type'] );
        $this->assertArrayHasKey( 'redirect', $result );
    }

    public function test_handle_returns_error_when_insert_event_fails(): void {
        $_POST['addEventConfig'] = '1';
        $_POST['event_title']    = 'Men\'s Singles';
        $_POST['type']           = 'singles';
        $_POST['age_limit']      = 'none';
        $_POST['age_offset']     = '0';
        $_POST['scoring']        = 'standard';
        $_POST['num_sets']       = '3';
        $_POST['num_rubbers']    = '1';
        $_GET['competition_id']  = '123';
        $_GET['event_id']        = '0';

        $competition = Competition_Test_Factory::create(
            id: 123,
            name: 'Summer Tournament',
            type: Competition_Type::TOURNAMENT,
            seasons: Competition_Test_Factory::season_map( '2026', [ 'home_away' => 0, 'num_match_days' => 1, 'match_dates' => [] ] ),
            settings: [ 'mode' => 'tournament' ],
            current_season: [
                'name'           => '2026',
                'home_away'      => 0,
                'num_match_days' => 1,
                'match_dates'    => [],
            ]
        );
        $competition->set_is_championship( false );
        $competition->set_is_tournament( true );
        $this->competition_service->method( 'get_by_id' )->willReturn( $competition );

        $this->event_repository->expects( $this->once() )
            ->method( 'insert_event' )
            ->willReturn( 0 );

        $result = $this->controller->handle();

        $this->assertSame( 'Could not create event', $result['message'] );
        $this->assertTrue( $result['message_type'] );
        $this->assertArrayHasKey( 'redirect', $result );
    }
}
