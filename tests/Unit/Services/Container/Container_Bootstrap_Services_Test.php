<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Services\Container;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Account\Ports\User_Favourites_Gateway_Interface;
use Racketmanager\Application\Fixture\Ports\Fixture_Detail_Service_Interface;
use Racketmanager\Application\Fixture\Ports\Fixture_Link_Service_Interface;
use Racketmanager\Application\Fixture\Ports\Fixture_Maintenance_Service_Interface;
use Racketmanager\Application\Fixture\Ports\Fixture_Permission_Service_Interface;
use Racketmanager\Application\Fixture\Ports\Fixture_Result_Manager_Interface;
use Racketmanager\Application\Fixture\Ports\Fixture_Service_Interface;
use Racketmanager\Application\Fixture\Ports\Result_Reporting_Service_Interface;
use Racketmanager\Application\Fixture\Ports\Results_Checker_Manager_Interface;
use Racketmanager\Application\Mail\Mailer_Interface;
use Racketmanager\Application\Payment\Ports\Payment_Gateway_Interface;
use Racketmanager\Application\Ports\Option_Gateway_Interface;
use Racketmanager\RacketManager;
use Racketmanager\Repositories\Fixture_Repository;
use Racketmanager\Repositories\Interfaces\Result_Repository_Interface;
use Racketmanager\Repositories\League_Repository;
use Racketmanager\Services\Competition_Entry_Service;
use Racketmanager\Services\Container\Container_Bootstrap;
use Racketmanager\Services\Container\Simple_Container;
use Racketmanager\Services\Finance_Service;
use Racketmanager\Services\Fixture\Fixture_Lifecycle_Service;
use Racketmanager\Services\Fixture\Fixture_Permission_Service;
use Racketmanager\Services\Notification\Notification_Service;
use Racketmanager\Services\Player_Query_Service;
use Racketmanager\Services\Player_Stats_Service;
use Racketmanager\Services\Tournament_Service;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;
use wpdb;

class Container_Bootstrap_Services_Test extends TestCase {
    use Manages_Wordpress_Globals;
    private Simple_Container $container;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();

        $wpdb_mock = $this->createStub( wpdb::class );
        $wpdb_mock->prefix = 'wp_';
        $GLOBALS['wpdb'] = $wpdb_mock;

        $app_mock = $this->createStub( RacketManager::class );
        $app_mock->method( 'get_options' )->willReturn( [] );
        $app_mock->site_url = 'https://example.com';
        $app_mock->site_name = 'Test Site';

        $this->container = Container_Bootstrap::boot( $app_mock );
    }

    protected function tearDown(): void {
        $this->restore_globals();
        parent::tearDown();
    }

    public function test_container_resolves_result_repository(): void {
        $this->assertTrue( $this->container->has( 'result_repository' ) );
        $repo = $this->container->get( 'result_repository' );
        $this->assertInstanceOf( Result_Repository_Interface::class, $repo );
    }

    public function test_container_resolves_fixture_lifecycle_service(): void {
        $this->assertTrue( $this->container->has( 'fixture_lifecycle_service' ) );
        $service = $this->container->get( 'fixture_lifecycle_service' );
        $this->assertInstanceOf( Fixture_Lifecycle_Service::class, $service );
    }

    public function test_container_resolves_fixture_result_manager_first_and_wires_maintenance(): void {
        $app_mock = $this->createStub( RacketManager::class );
        $app_mock->method( 'get_options' )->willReturn( [] );
        $c = Container_Bootstrap::boot( $app_mock );

        $manager = $c->get( 'fixture_result_manager' );
        $this->assertInstanceOf( \Racketmanager\Services\Fixture\Fixture_Result_Manager::class, $manager );
        $this->assertInstanceOf( \Racketmanager\Services\Fixture\Fixture_Maintenance_Service::class, $manager->get_fixture_maintenance_service() );

        $maintenance = $c->get( 'fixture_maintenance_service' );
        $this->assertSame( $manager->get_fixture_maintenance_service(), $maintenance );
    }

    public function test_container_resolves_fixture_maintenance_service_first_and_shares_instances(): void {
        $app_mock = $this->createStub( RacketManager::class );
        $app_mock->method( 'get_options' )->willReturn( [] );
        $c = Container_Bootstrap::boot( $app_mock );

        $maintenance = $c->get( 'fixture_maintenance_service' );
        $this->assertInstanceOf( \Racketmanager\Services\Fixture\Fixture_Maintenance_Service::class, $maintenance );

        $manager = $c->get( 'fixture_result_manager' );
        $this->assertInstanceOf( \Racketmanager\Services\Fixture\Fixture_Result_Manager::class, $manager );
        $this->assertSame( $maintenance, $manager->get_fixture_maintenance_service() );
    }

    public function test_fixture_repository_and_permission_service_resolve_without_cycle(): void {
        $repository = $this->container->get( 'fixture_repository' );
        $this->assertInstanceOf( Fixture_Repository::class, $repository );

        $service = $this->container->get( 'fixture_permission_service' );
        $this->assertInstanceOf( Fixture_Permission_Service::class, $service );
    }

    public function test_league_repository_and_fixture_repository_resolve_without_cycle(): void {
        $league_repository = $this->container->get( 'league_repository' );
        $this->assertInstanceOf( \Racketmanager\Services\Competition\Championship_League_Repository::class, $league_repository );

        $fixture_repository = $this->container->get( 'fixture_repository' );
        $this->assertInstanceOf( Fixture_Repository::class, $fixture_repository );

        $this->assertSame( $league_repository, $this->container->get( 'league_repository' ) );
        $this->assertSame( $fixture_repository, $this->container->get( 'fixture_repository' ) );

        $plain_repository = $this->container->get( League_Repository::class );
        $this->assertSame( $plain_repository, ( new \ReflectionProperty( $league_repository, 'repository' ) )->getValue( $league_repository ) );
        $prop = new \ReflectionProperty( League_Repository::class, 'wpdb' );
        $this->assertSame( $GLOBALS['wpdb'], $prop->getValue( $plain_repository ) );
        $this->assertInstanceOf( \Racketmanager\Domain\Ports\Fixture_Lookup_Interface::class, $this->container->get( \Racketmanager\Services\Fixture\Fixture_Relation_Lookup::class ) );

        $user_repository = $this->container->get( 'user_repository' );
        $this->assertInstanceOf( \Racketmanager\Repositories\User_Repository::class, $user_repository );
        $league_resolver = ( new \ReflectionProperty( \Racketmanager\Repositories\User_Repository::class, 'league_repository_resolver' ) )->getValue( $user_repository );
        $this->assertSame( $plain_repository, $league_resolver() );
    }

    public function test_league_repository_uses_explicitly_registered_wpdb_when_defined(): void {
        $custom_wpdb = new \wpdb( 'custom_user', 'custom_pass', 'custom_db', 'localhost' );
        $app_mock    = $this->createStub( RacketManager::class );
        $app_mock->method( 'get_options' )->willReturn( [] );
        $c = Container_Bootstrap::boot( $app_mock );
        $c->set( 'wpdb', fn() => $custom_wpdb );

        $league_repo = $c->get( 'league_repository' );
        $this->assertInstanceOf( \Racketmanager\Services\Competition\Championship_League_Repository::class, $league_repo );

        $prop = new \ReflectionProperty( League_Repository::class, 'wpdb' );
        $this->assertSame( $custom_wpdb, $prop->getValue( ( new \ReflectionProperty( $league_repo, 'repository' ) )->getValue( $league_repo ) ) );
    }

    public function test_team_service_and_fixture_repository_resolve_without_cycle(): void {
        $team_service = $this->container->get( 'team_service' );
        $this->assertInstanceOf( \Racketmanager\Services\Team_Service::class, $team_service );

        $fixture_repository = $this->container->get( 'fixture_repository' );
        $this->assertInstanceOf( Fixture_Repository::class, $fixture_repository );
    }

    public function test_fixture_repository_and_team_service_resolve_without_cycle_reverse_order(): void {
        $fixture_repository = $this->container->get( 'fixture_repository' );
        $this->assertInstanceOf( Fixture_Repository::class, $fixture_repository );

        $team_service = $this->container->get( 'team_service' );
        $this->assertInstanceOf( \Racketmanager\Services\Team_Service::class, $team_service );
    }

    public function test_container_resolves_player_query_and_stats_services(): void {
        $this->assertTrue( $this->container->has( 'player_query_service' ) );
        $query_service = $this->container->get( 'player_query_service' );
        $this->assertInstanceOf( Player_Query_Service::class, $query_service );

        $this->assertTrue( $this->container->has( 'player_stats_service' ) );
        $stats_service = $this->container->get( 'player_stats_service' );
        $this->assertInstanceOf( Player_Stats_Service::class, $stats_service );
    }

    public function test_container_resolves_gateways_and_services_without_cycle(): void {
        $this->assertTrue( $this->container->has( 'mailer' ) );
        $this->assertInstanceOf( Mailer_Interface::class, $this->container->get( 'mailer' ) );
        $this->assertTrue( $this->container->has( Mailer_Interface::class ) );
        $this->assertSame( $this->container->get( 'mailer' ), $this->container->get( Mailer_Interface::class ) );

        $this->assertTrue( $this->container->has( 'payment_gateway' ) );
        $this->assertInstanceOf( Payment_Gateway_Interface::class, $this->container->get( 'payment_gateway' ) );
        $this->assertTrue( $this->container->has( Payment_Gateway_Interface::class ) );
        $this->assertSame( $this->container->get( 'payment_gateway' ), $this->container->get( Payment_Gateway_Interface::class ) );

        $this->assertTrue( $this->container->has( 'option_gateway' ) );
        $this->assertInstanceOf( Option_Gateway_Interface::class, $this->container->get( 'option_gateway' ) );
        $this->assertTrue( $this->container->has( Option_Gateway_Interface::class ) );
        $this->assertSame( $this->container->get( 'option_gateway' ), $this->container->get( Option_Gateway_Interface::class ) );

        $this->assertTrue( $this->container->has( 'user_favourites_gateway' ) );
        $this->assertInstanceOf( User_Favourites_Gateway_Interface::class, $this->container->get( 'user_favourites_gateway' ) );
        $this->assertTrue( $this->container->has( User_Favourites_Gateway_Interface::class ) );
        $this->assertSame( $this->container->get( 'user_favourites_gateway' ), $this->container->get( User_Favourites_Gateway_Interface::class ) );

        $this->assertTrue( $this->container->has( 'finance_service' ) );
        $this->assertInstanceOf( Finance_Service::class, $this->container->get( 'finance_service' ) );

        $this->assertTrue( $this->container->has( 'tournament_service' ) );
        $this->assertInstanceOf( Tournament_Service::class, $this->container->get( 'tournament_service' ) );

        $this->assertTrue( $this->container->has( 'competition_entry_service' ) );
        $this->assertInstanceOf( Competition_Entry_Service::class, $this->container->get( 'competition_entry_service' ) );

        $this->assertTrue( $this->container->has( 'notification_service' ) );
        $this->assertInstanceOf( Notification_Service::class, $this->container->get( 'notification_service' ) );
    }

    public function test_container_resolves_admin_delivery_adapters_and_league_contact_dispatcher(): void {
        $this->assertInstanceOf( \Racketmanager\Application\Admin\Ports\Admin_Redirector_Interface::class, $this->container->get( 'admin_redirector' ) );
        $this->assertInstanceOf( \Racketmanager\Infrastructure\Wordpress\Admin\Admin_Action_Adapter::class, $this->container->get( 'admin_action_adapter' ) );
        $this->assertInstanceOf( \Racketmanager\Infrastructure\Wordpress\Admin\Admin_Screen_Presenter::class, $this->container->get( 'admin_screen_presenter' ) );
        $this->assertInstanceOf( \Racketmanager\Services\Admin\League\League_Contact_Action_Dispatcher::class, $this->container->get( 'league_contact_action_dispatcher' ) );
        $this->assertInstanceOf( \Racketmanager\Services\Admin\League\League_Setup_Action_Dispatcher::class, $this->container->get( 'league_setup_action_dispatcher' ) );
        $this->assertInstanceOf( \Racketmanager\Services\Admin\League\Event_Setup_Action_Dispatcher::class, $this->container->get( 'event_setup_action_dispatcher' ) );
        $this->assertInstanceOf( \Racketmanager\Services\Admin\League\Season_Delete_Action_Dispatcher::class, $this->container->get( 'season_delete_action_dispatcher' ) );
        $this->assertInstanceOf( \Racketmanager\Services\Admin\League\League_Team_Action_Dispatcher::class, $this->container->get( 'league_team_action_dispatcher' ) );
        $this->assertInstanceOf( \Racketmanager\Services\Admin\League\League_Match_Action_Dispatcher::class, $this->container->get( 'league_match_action_dispatcher' ) );
        $this->assertInstanceOf( \Racketmanager\Services\Admin\Result\Results_Checker_Action_Dispatcher::class, $this->container->get( 'results_checker_action_dispatcher' ) );
    }

    public function test_container_resolves_index_action_dispatcher(): void {
        $this->assertInstanceOf( \Racketmanager\Application\Admin\Ports\Index_Action_Dispatcher_Interface::class, $this->container->get( 'index_action_dispatcher' ) );
    }

    public function test_container_resolves_options_action_dispatcher(): void {
        $this->assertInstanceOf( \Racketmanager\Application\Admin\Ports\Options_Action_Dispatcher_Interface::class, $this->container->get( 'options_action_dispatcher' ) );
    }

    public function test_container_resolves_rating_and_export_secondary_gateways(): void {
        $this->assertFalse( $this->container->has( 'rating_gateway' ) );
        $this->assertInstanceOf( \Racketmanager\Domain\Ports\Rating_Gateway_Interface::class, $this->container->get( \Racketmanager\Domain\Ports\Rating_Gateway_Interface::class ) );
        $this->assertInstanceOf( \Racketmanager\Infrastructure\Gateways\Rating\Lta_Wtn_Gateway_Adapter::class, $this->container->get( \Racketmanager\Domain\Ports\Rating_Gateway_Interface::class ) );
        $this->assertTrue( $this->container->has( \Racketmanager\Domain\Ports\Rating_Gateway_Interface::class ) );
        $this->assertFalse( $this->container->has( 'wtn_api_client' ) );

        $this->assertTrue( $this->container->has( 'exporter' ) );
        $this->assertInstanceOf( \Racketmanager\Application\Export\Ports\Data_Exporter_Interface::class, $this->container->get( 'exporter' ) );
        $this->assertTrue( $this->container->has( \Racketmanager\Application\Export\Ports\Data_Exporter_Interface::class ) );
        $this->assertSame( $this->container->get( 'exporter' ), $this->container->get( \Racketmanager\Application\Export\Ports\Data_Exporter_Interface::class ) );

        $this->assertTrue( $this->container->has( 'export_delivery_adapter' ) );
        $this->assertInstanceOf( \Racketmanager\Infrastructure\Wordpress\Export\Export_Delivery_Adapter::class, $this->container->get( 'export_delivery_adapter' ) );

        $this->assertTrue( $this->container->has( 'rest_controller_adapter' ) );
        $this->assertInstanceOf( \Racketmanager\Infrastructure\Wordpress\Rest\Rest_Controller_Adapter::class, $this->container->get( 'rest_controller_adapter' ) );
    }

    public function test_match_presenters_carry_the_shared_team_match_row_presenter(): void {
        $row_presenter = $this->container->get( 'team_match_row_presenter' );
        $this->assertInstanceOf( \Racketmanager\Presentation\Presenters\Team_Match_Row_Presenter::class, $row_presenter );

        foreach ( [ 'tournament_presenter', 'fixture_presenter' ] as $id ) {
            $presenter = $this->container->get( $id );
            $property  = new \ReflectionProperty( $presenter, 'team_match_row_presenter' );
            $this->assertSame( $row_presenter, $property->getValue( $presenter ), $id . ' must be wired with the row presenter.' );
        }
    }

    public function test_container_resolves_matches_shortcode_query_chain(): void {
        $this->assertInstanceOf( \Racketmanager\Application\Matches\Ports\Fixture_Listing_Finder_Interface::class, $this->container->get( 'fixture_listing_finder' ) );
        $this->assertInstanceOf( \Racketmanager\Application\Matches\Queries\Get_Daily_Matches_Handler::class, $this->container->get( 'get_daily_matches_handler' ) );
        $this->assertInstanceOf( \Racketmanager\Application\Matches\Queries\Get_Latest_Results_Handler::class, $this->container->get( 'get_latest_results_handler' ) );
        $this->assertInstanceOf( \Racketmanager\Presentation\Presenters\Matches_List_Presenter::class, $this->container->get( 'matches_list_presenter' ) );
        $this->assertInstanceOf( \Racketmanager\Infrastructure\Wordpress\Shortcodes\Matches_Shortcode_Adapter::class, $this->container->get( 'matches_shortcode_adapter' ) );
    }

    public function test_container_wires_match_and_club_shortcode_adapters_with_required_dependencies(): void {
        $this->assertInstanceOf( \Racketmanager\Presentation\View\Shortcode_Template_Renderer::class, $this->container->get( 'shortcode_template_renderer' ) );
        $this->assertInstanceOf( \Racketmanager\Presentation\Presenters\Shortcode_View_Presenter::class, $this->container->get( 'shortcode_view_presenter' ) );
        $this->assertInstanceOf( \Racketmanager\Application\Matches\Queries\Get_Match_Score_Handler::class, $this->container->get( 'get_match_score_handler' ) );
        $this->assertInstanceOf( \Racketmanager\Application\Matches\Queries\Get_Match_Header_Handler::class, $this->container->get( 'get_match_header_handler' ) );
        $this->assertInstanceOf( \Racketmanager\Application\Matches\Queries\Get_Match_Detail_Handler::class, $this->container->get( 'get_match_detail_handler' ) );
        $this->assertInstanceOf( \Racketmanager\Presentation\Presenters\Match_Shortcode_Presenter::class, $this->container->get( 'match_shortcode_presenter' ) );
        foreach ( [ 'get_club_players_handler', 'get_club_roles_handler', 'get_club_role_modal_handler', 'get_club_competitions_handler', 'get_club_invoices_handler' ] as $id ) {
            $this->assertTrue( $this->container->has( $id ), $id );
            $this->assertIsObject( $this->container->get( $id ), $id );
        }
        $this->assertInstanceOf( \Racketmanager\Infrastructure\Wordpress\Shortcodes\Club_Shortcode_Adapter::class, $this->container->get( 'club_shortcode_adapter' ) );
    }

    public function test_container_resolves_club_and_tournament_ajax_controllers(): void {
        $this->assertTrue( $this->container->has( 'security_service' ) );
        $this->assertInstanceOf( \Racketmanager\Application\Ports\Security_Service_Interface::class, $this->container->get( 'security_service' ) );

        $this->assertTrue( $this->container->has( 'json_response_factory' ) );
        $this->assertInstanceOf( \Racketmanager\Application\Ports\Json_Response_Factory_Interface::class, $this->container->get( 'json_response_factory' ) );

        $this->assertTrue( $this->container->has( 'fixture_ajax_adapter' ) );
        $this->assertInstanceOf( \Racketmanager\Infrastructure\Wordpress\Ajax\Fixture_Ajax_Adapter::class, $this->container->get( 'fixture_ajax_adapter' ) );
        $this->assertTrue( $this->container->has( 'fixture_ajax_controller' ) );
        $this->assertInstanceOf( \Racketmanager\Infrastructure\Wordpress\Ajax\Fixture_Ajax_Controller::class, $this->container->get( 'fixture_ajax_controller' ) );

        $this->assertTrue( $this->container->has( 'club_ajax_adapter' ) );
        $this->assertInstanceOf( \Racketmanager\Infrastructure\Wordpress\Ajax\Club_Ajax_Adapter::class, $this->container->get( 'club_ajax_adapter' ) );
        $this->assertTrue( $this->container->has( 'club_ajax_controller' ) );
        $this->assertInstanceOf( \Racketmanager\Infrastructure\Wordpress\Ajax\Club_Ajax_Controller::class, $this->container->get( 'club_ajax_controller' ) );

        $this->assertTrue( $this->container->has( 'tournament_ajax_adapter' ) );
        $this->assertInstanceOf( \Racketmanager\Infrastructure\Wordpress\Ajax\Tournament_Ajax_Adapter::class, $this->container->get( 'tournament_ajax_adapter' ) );
        $this->assertTrue( $this->container->has( 'tournament_ajax_controller' ) );
        $this->assertInstanceOf( \Racketmanager\Infrastructure\Wordpress\Ajax\Tournament_Ajax_Controller::class, $this->container->get( 'tournament_ajax_controller' ) );

        $this->assertTrue( $this->container->has( 'account_ajax_adapter' ) );
        $this->assertInstanceOf( \Racketmanager\Infrastructure\Wordpress\Ajax\Account_Ajax_Adapter::class, $this->container->get( 'account_ajax_adapter' ) );
        $this->assertTrue( $this->container->has( 'account_ajax_controller' ) );
        $this->assertInstanceOf( \Racketmanager\Infrastructure\Wordpress\Ajax\Account_Ajax_Controller::class, $this->container->get( 'account_ajax_controller' ) );

        $this->assertTrue( $this->container->has( 'finance_ajax_adapter' ) );
        $this->assertInstanceOf( \Racketmanager\Infrastructure\Wordpress\Ajax\Finance_Ajax_Adapter::class, $this->container->get( 'finance_ajax_adapter' ) );
        $this->assertTrue( $this->container->has( 'finance_ajax_controller' ) );
        $this->assertInstanceOf( \Racketmanager\Infrastructure\Wordpress\Ajax\Finance_Ajax_Controller::class, $this->container->get( 'finance_ajax_controller' ) );

        $this->assertTrue( $this->container->has( 'frontend_ajax_adapter' ) );
        $this->assertInstanceOf( \Racketmanager\Infrastructure\Wordpress\Ajax\Frontend_Ajax_Adapter::class, $this->container->get( 'frontend_ajax_adapter' ) );
        $this->assertTrue( $this->container->has( 'frontend_ajax_controller' ) );
        $this->assertInstanceOf( \Racketmanager\Infrastructure\Wordpress\Ajax\Frontend_Ajax_Controller::class, $this->container->get( 'frontend_ajax_controller' ) );

        $this->assertTrue( $this->container->has( 'admin_ajax_adapter' ) );
        $this->assertInstanceOf( \Racketmanager\Infrastructure\Wordpress\Ajax\Admin_Ajax_Adapter::class, $this->container->get( 'admin_ajax_adapter' ) );
        $this->assertTrue( $this->container->has( 'admin_ajax_controller' ) );
        $this->assertInstanceOf( \Racketmanager\Infrastructure\Wordpress\Ajax\Admin_Ajax_Controller::class, $this->container->get( 'admin_ajax_controller' ) );
    }
    public function test_container_resolves_tournament_shortcode_components(): void {
        $handlers = [
            'get_tournament_handler',
            'get_tournament_overview_handler',
            'get_tournament_events_handler',
            'get_tournament_draws_handler',
            'get_tournament_players_handler',
            'get_tournament_winners_handler',
            'get_tournament_matches_handler',
            'get_tournament_match_handler',
            'get_order_of_play_handler',
            'get_latest_tournament_handler',
            'get_tournament_withdrawal_handler'
        ];

        foreach ($handlers as $handler_id) {
            $this->assertTrue($this->container->has($handler_id), "Handler $handler_id not found in container");
            $this->assertIsObject($this->container->get($handler_id), "Handler $handler_id is not an object");
        }

        $this->assertInstanceOf(\Racketmanager\Infrastructure\Wordpress\Shortcodes\Tournament_Shortcode_Adapter::class, $this->container->get('tournament_shortcode_adapter'));
    }

    public function test_container_resolves_login_shortcode_components(): void {
        $handlers = [
            'get_login_form_handler',
            'get_password_lost_form_handler',
            'get_password_reset_form_handler',
            'get_member_account_form_handler',
        ];

        foreach ( $handlers as $handler_id ) {
            $this->assertTrue( $this->container->has( $handler_id ), "Handler $handler_id not found in container" );
            $this->assertIsObject( $this->container->get( $handler_id ), "Handler $handler_id is not an object" );
        }

        $this->assertInstanceOf( \Racketmanager\Infrastructure\Wordpress\Shortcodes\Login_Shortcode_Adapter::class, $this->container->get( 'login_shortcode_adapter' ) );
    }

    public function test_container_resolves_message_shortcode_components(): void {
        $this->assertTrue( $this->container->has( 'message_repository' ) );
        $this->assertInstanceOf( \Racketmanager\Repositories\Interfaces\Message_Repository_Interface::class, $this->container->get( 'message_repository' ) );
        $this->assertTrue( $this->container->has( 'user_repository' ) );
        $this->assertInstanceOf( \Racketmanager\Repositories\Interfaces\User_Repository_Interface::class, $this->container->get( 'user_repository' ) );

        $handlers = [
            'get_messages_handler',
            'get_message_handler',
        ];

        foreach ( $handlers as $handler_id ) {
            $this->assertTrue( $this->container->has( $handler_id ), "Handler $handler_id not found in container" );
            $this->assertIsObject( $this->container->get( $handler_id ), "Handler $handler_id is not an object" );
        }

        $this->assertInstanceOf( \Racketmanager\Infrastructure\Wordpress\Shortcodes\Message_Shortcode_Adapter::class, $this->container->get( 'message_shortcode_adapter' ) );
    }

    public function test_frontend_ajax_provider_wires_presenter_for_player_search(): void {
        $search_handler = $this->createMock( \Racketmanager\Application\Player\Queries\Search_Players_Handler::class );
        $search_handler->expects( $this->once() )
            ->method( 'handle' )
            ->with( $this->callback( fn( $query ) => 'Nadal' === $query->search_string ) )
            ->willReturn( new \Racketmanager\Application\General\DTOs\Player_Search_Result(
                players: [ 'Nadal' ],
                template: 'custom'
            ) );

        $security_service = $this->createStub( \Racketmanager\Application\Ports\Security_Service_Interface::class );
        $security_service->method( 'verify_nonce' )->willReturn( true );
        $view_presenter = $this->createMock( \Racketmanager\Presentation\Presenters\Shortcode_View_Presenter::class );
        $view_presenter->expects( $this->once() )
            ->method( 'render' )
            ->with( $this->callback( function( \Racketmanager\Presentation\View_Models\Shortcode_View_Model $vm ) {
                return $vm->template === 'players-list-custom'
                    && $vm->vars === [ 'players' => [ 'Nadal' ] ]
                    && false === $vm->template_type;
            } ) )
            ->willReturn( '<ul class="players"><li>Nadal</li></ul>' );

        $this->container->set( 'search_players_handler', $search_handler );
        $this->container->set( 'security_service', $security_service );
        $this->container->set( 'shortcode_view_presenter', $view_presenter );

        $adapter  = $this->container->get( 'frontend_ajax_adapter' );
        $response = $adapter->search_players( [
            'security'      => 'valid',
            'search_string' => 'Nadal',
        ] );

        $this->assertSame( 200, $response->get_status_code() );
        $this->assertSame( '<ul class="players"><li>Nadal</li></ul>', $response->get_content() );
    }

    public function test_container_resolves_general_shortcode_components(): void {
        $handlers = [
            'get_players_handler',
            'get_player_handler',
            'get_favourites_handler',
            'get_invoice_handler',
            'get_purchase_order_handler',
            'get_memberships_handler',
            'get_player_search_handler',
            'get_team_order_handler',
            'get_alert_handler',
        ];

        foreach ( $handlers as $handler_id ) {
            $this->assertTrue( $this->container->has( $handler_id ), "Handler $handler_id not found in container" );
            $this->assertIsObject( $this->container->get( $handler_id ), "Handler $handler_id is not an object" );
        }

        $this->assertInstanceOf( \Racketmanager\Infrastructure\Wordpress\Shortcodes\General_Shortcode_Adapter::class, $this->container->get( 'general_shortcode_adapter' ) );
        $this->assertTrue( $this->container->has( 'championship_manager' ) );
        $this->assertInstanceOf( \Racketmanager\Services\Championship_Manager::class, $this->container->get( 'championship_manager' ) );
    }

    public function test_container_resolves_all_domain_repository_interfaces_and_classes_to_canonical_instances(): void {
        $repository_mappings = [
            'club_repository'              => [
                \Racketmanager\Repositories\Interfaces\Club_Repository_Interface::class,
                \Racketmanager\Repositories\Club_Repository::class,
            ],
            'registration_repository'      => [
                \Racketmanager\Repositories\Interfaces\Registration_Repository_Interface::class,
                \Racketmanager\Repositories\Registration_Repository::class,
            ],
            'club_role_repository'         => [
                \Racketmanager\Repositories\Interfaces\Club_Role_Repository_Interface::class,
                \Racketmanager\Repositories\Club_Role_Repository::class,
            ],
            'team_repository'              => [
                \Racketmanager\Repositories\Interfaces\Team_Repository_Interface::class,
                \Racketmanager\Repositories\Team_Repository::class,
            ],
            'competition_repository'       => [
                \Racketmanager\Repositories\Interfaces\Competition_Repository_Interface::class,
                \Racketmanager\Repositories\Competition_Repository::class,
            ],
            'event_repository'             => [
                \Racketmanager\Repositories\Interfaces\Event_Repository_Interface::class,
                \Racketmanager\Repositories\Event_Repository::class,
            ],
            'league_team_repository'       => [
                \Racketmanager\Repositories\Interfaces\League_Team_Repository_Interface::class,
                \Racketmanager\Repositories\League_Team_Repository::class,
            ],
            'tournament_repository'        => [
                \Racketmanager\Repositories\Interfaces\Tournament_Repository_Interface::class,
                \Racketmanager\Repositories\Tournament_Repository::class,
            ],
            'tournament_entry_repository'  => [
                \Racketmanager\Repositories\Interfaces\Tournament_Entry_Repository_Interface::class,
                \Racketmanager\Repositories\Tournament_Entry_Repository::class,
            ],
            'fixture_repository'           => [
                \Racketmanager\Repositories\Interfaces\Fixture_Repository_Interface::class,
                \Racketmanager\Repositories\Fixture_Repository::class,
            ],
            'rubber_repository'            => [
                \Racketmanager\Repositories\Interfaces\Rubber_Repository_Interface::class,
                \Racketmanager\Repositories\Rubber_Repository::class,
            ],
            'results_checker_repository'   => [
                \Racketmanager\Repositories\Interfaces\Results_Checker_Repository_Interface::class,
                \Racketmanager\Repositories\Results_Checker_Repository::class,
            ],
            'results_report_repository'    => [
                \Racketmanager\Repositories\Interfaces\Results_Report_Repository_Interface::class,
                \Racketmanager\Repositories\Results_Report_Repository::class,
            ],
            'result_repository'            => [
                \Racketmanager\Repositories\Interfaces\Result_Repository_Interface::class,
                \Racketmanager\Repositories\Result_Repository::class,
            ],
            'player_repository'            => [
                \Racketmanager\Repositories\Interfaces\Player_Repository_Interface::class,
                \Racketmanager\Repositories\Player_Repository::class,
            ],
            'player_error_repository'      => [
                \Racketmanager\Repositories\Interfaces\Player_Error_Repository_Interface::class,
                \Racketmanager\Repositories\Player_Error_Repository::class,
            ],
            'player_statistics_repository' => [
                \Racketmanager\Repositories\Interfaces\Player_Statistics_Repository_Interface::class,
                \Racketmanager\Repositories\Player_Statistics_Repository::class,
            ],
            'season_repository'            => [
                \Racketmanager\Repositories\Interfaces\Season_Repository_Interface::class,
                \Racketmanager\Repositories\Season_Repository::class,
            ],
            'charge_repository'            => [
                \Racketmanager\Repositories\Interfaces\Charge_Repository_Interface::class,
                \Racketmanager\Repositories\Charge_Repository::class,
            ],
            'invoice_repository'           => [
                \Racketmanager\Repositories\Interfaces\Invoice_Repository_Interface::class,
                \Racketmanager\Repositories\Invoice_Repository::class,
            ],
            'user_repository'              => [
                \Racketmanager\Repositories\Interfaces\User_Repository_Interface::class,
                \Racketmanager\Repositories\User_Repository::class,
            ],
            'message_repository'           => [
                \Racketmanager\Repositories\Interfaces\Message_Repository_Interface::class,
                \Racketmanager\Repositories\Message_Repository::class,
            ],
        ];

        foreach ( $repository_mappings as $string_id => [ $interface_class, $concrete_class ] ) {
            $this->assertTrue( $this->container->has( $string_id ), "Missing string ID: $string_id" );
            $this->assertTrue( $this->container->has_definition( $string_id ), "Missing definition for: $string_id" );
            $this->assertTrue( $this->container->has( $interface_class ), "Missing interface: $interface_class" );
            $this->assertTrue( $this->container->has_definition( $interface_class ), "Missing interface definition: $interface_class" );
            $this->assertTrue( $this->container->has( $concrete_class ), "Missing concrete: $concrete_class" );
            $this->assertTrue( $this->container->has_definition( $concrete_class ), "Missing concrete definition: $concrete_class" );

            $from_string    = $this->container->get( $string_id );
            $from_interface = $this->container->get( $interface_class );
            $from_concrete  = $this->container->get( $concrete_class );

            $this->assertInstanceOf( $interface_class, $from_string );
            $this->assertInstanceOf( $concrete_class, $from_string );
            $this->assertSame( $from_string, $from_interface, "Instance mismatch for $string_id vs $interface_class" );
            $this->assertSame( $from_string, $from_concrete, "Instance mismatch for $string_id vs $concrete_class" );
        }
        $league = $this->container->get( 'league_repository' );
        $this->assertSame( $league, $this->container->get( \Racketmanager\Repositories\Interfaces\League_Repository_Interface::class ) );
        $this->assertSame( $this->container->get( League_Repository::class ), ( new \ReflectionProperty( $league, 'repository' ) )->getValue( $league ) );
    }

    public function test_container_resolves_domain_services_and_ports_to_canonical_instances(): void {
        $service_mappings = [
            'club_service'            => \Racketmanager\Services\Club_Service::class,
            'team_service'            => \Racketmanager\Services\Team_Service::class,
            'registration_service'    => \Racketmanager\Services\Registration_Service::class,
            'competition_service'     => \Racketmanager\Services\Competition_Service::class,
            'league_service'          => \Racketmanager\Services\League_Service::class,
            'tournament_service'      => \Racketmanager\Services\Tournament_Service::class,
            'fixture_service'         => \Racketmanager\Services\Fixture_Service::class,
            'result_service'          => \Racketmanager\Services\Result_Service::class,
            'player_service'          => \Racketmanager\Services\Player_Service::class,
            'finance_service'         => \Racketmanager\Services\Finance_Service::class,
            'season_service'          => \Racketmanager\Services\Season_Service::class,
            'notification_service'    => \Racketmanager\Services\Notification\Notification_Service::class,
            'league_query_service'    => \Racketmanager\Services\Competition\League_Query_Service::class,
            'event_query_service'     => \Racketmanager\Services\Competition\Event_Query_Service::class,
            'player_query_service'    => \Racketmanager\Services\Player_Query_Service::class,
            'player_stats_service'    => \Racketmanager\Services\Player_Stats_Service::class,
            'security_service'        => \Racketmanager\Application\Ports\Security_Service_Interface::class,
            'view_renderer'           => \Racketmanager\Application\Ports\View_Renderer_Interface::class,
            'mailer'                  => \Racketmanager\Application\Mail\Mailer_Interface::class,
            'clock'                   => \Racketmanager\Domain\Ports\Clock_Interface::class,
            'payment_gateway'         => \Racketmanager\Application\Payment\Ports\Payment_Gateway_Interface::class,
            'option_gateway'          => \Racketmanager\Application\Ports\Option_Gateway_Interface::class,
            'user_favourites_gateway' => \Racketmanager\Application\Account\Ports\User_Favourites_Gateway_Interface::class,
            'exporter'                => \Racketmanager\Application\Export\Ports\Data_Exporter_Interface::class,
            'admin_redirector'        => \Racketmanager\Application\Admin\Ports\Admin_Redirector_Interface::class,
            'action_guard'            => \Racketmanager\Application\Admin\Ports\Action_Guard_Interface::class,
            'notification_presenter'  => \Racketmanager\Application\Notification\Ports\Notification_Presenter_Interface::class,
            'club_presenter'          => \Racketmanager\Presentation\Presenters\Club_Presenter::class,
            'player_presenter'        => \Racketmanager\Presentation\Presenters\Player_Presenter::class,
            'fixture_presenter'       => \Racketmanager\Presentation\Presenters\Fixture_Presenter::class,
        ];

        foreach ( $service_mappings as $string_id => $class_or_interface ) {
            $this->assertTrue( $this->container->has( $string_id ), "Missing string ID: $string_id" );
            $this->assertTrue( $this->container->has_definition( $string_id ), "Missing definition for: $string_id" );
            $this->assertTrue( $this->container->has( $class_or_interface ), "Missing class/interface: $class_or_interface" );
            $this->assertTrue( $this->container->has_definition( $class_or_interface ), "Missing class/interface definition: $class_or_interface" );

            $from_string = $this->container->get( $string_id );
            $from_class  = $this->container->get( $class_or_interface );

            $this->assertInstanceOf( $class_or_interface, $from_string );
            $this->assertSame( $from_string, $from_class, "Instance mismatch for $string_id vs $class_or_interface" );
        }
    }

    public function test_container_resolves_fixture_port_interfaces_to_canonical_instances(): void {
        $fixture_port_mappings = [
            'fixture_service'             => Fixture_Service_Interface::class,
            'fixture_detail_service'      => Fixture_Detail_Service_Interface::class,
            'result_reporting_service'    => Result_Reporting_Service_Interface::class,
            'fixture_link_service'        => Fixture_Link_Service_Interface::class,
            'fixture_permission_service'  => Fixture_Permission_Service_Interface::class,
            'fixture_maintenance_service' => Fixture_Maintenance_Service_Interface::class,
            'fixture_result_manager'      => Fixture_Result_Manager_Interface::class,
            'results_checker_manager'     => Results_Checker_Manager_Interface::class,
        ];

        foreach ( $fixture_port_mappings as $string_id => $interface_class ) {
            $this->assertTrue( $this->container->has( $string_id ), "Missing string ID: $string_id" );
            $this->assertTrue( $this->container->has_definition( $string_id ), "Missing definition for: $string_id" );
            $this->assertTrue( $this->container->has( $interface_class ), "Missing interface: $interface_class" );
            $this->assertTrue( $this->container->has_definition( $interface_class ), "Missing interface definition: $interface_class" );

            $from_string    = $this->container->get( $string_id );
            $from_interface = $this->container->get( $interface_class );

            $this->assertInstanceOf( $interface_class, $from_string );
            $this->assertSame( $from_string, $from_interface, "Instance mismatch for $string_id vs $interface_class" );
        }
    }

    public function test_container_resolves_admin_services_and_dispatchers_to_canonical_instances(): void {
        $admin_service_mappings = [
            'admin_message_service'                => \Racketmanager\Services\Admin\Admin_Message_Service::class,
            'admin_redirector'                     => \Racketmanager\Application\Admin\Ports\Admin_Redirector_Interface::class,
            'admin_action_adapter'                 => \Racketmanager\Infrastructure\Wordpress\Admin\Admin_Action_Adapter::class,
            'admin_screen_presenter'               => \Racketmanager\Infrastructure\Wordpress\Admin\Admin_Screen_Presenter::class,
            'wp_action_guard'                      => \Racketmanager\Services\Admin\Security\Wp_Action_Guard::class,
            'action_guard'                         => \Racketmanager\Application\Admin\Ports\Action_Guard_Interface::class,
            'championship_admin_service'           => \Racketmanager\Services\Admin\Championship_Admin_Service::class,
            'draw_action_dispatcher'               => \Racketmanager\Services\Admin\Championship\Draw_Action_Dispatcher::class,
            'tournament_matches_admin_service'     => \Racketmanager\Services\Admin\Tournament\Tournament_Fixtures_Admin_Service::class,
            'league_schedule_service'              => \Racketmanager\Services\Admin\League\League_Schedule_Service::class,
            'league_team_handler'                  => \Racketmanager\Application\Admin\Commands\League_Team_Handler::class,
            'league_team_action_dispatcher'        => \Racketmanager\Services\Admin\League\League_Team_Action_Dispatcher::class,
            'club_handler'                         => \Racketmanager\Application\Admin\Commands\Club_Handler::class,
            'club_action_dispatcher'               => \Racketmanager\Services\Admin\Club\Club_Action_Dispatcher::class,
            'club_player_handler'                  => \Racketmanager\Application\Admin\Commands\Club_Player_Handler::class,
            'club_player_action_dispatcher'        => \Racketmanager\Services\Admin\Club\Club_Player_Action_Dispatcher::class,
            'competition_handler'                  => \Racketmanager\Application\Admin\Commands\Competition_Handler::class,
            'competition_action_dispatcher'        => \Racketmanager\Services\Admin\Competition\Competition_Action_Dispatcher::class,
            'competition_season_handler'           => \Racketmanager\Application\Admin\Commands\Competition_Season_Handler::class,
            'competition_season_action_dispatcher' => \Racketmanager\Services\Admin\Competition\Competition_Season_Action_Dispatcher::class,
            'finance_charge_action_dispatcher'     => \Racketmanager\Services\Admin\Finance\Finance_Charge_Action_Dispatcher::class,
            'finance_invoice_action_dispatcher'    => \Racketmanager\Services\Admin\Finance\Finance_Invoice_Action_Dispatcher::class,
            'player_action_dispatcher'             => \Racketmanager\Services\Admin\Player\Player_Action_Dispatcher::class,
            'results_checker_handler'              => \Racketmanager\Application\Admin\Commands\Results_Checker_Handler::class,
            'results_checker_action_dispatcher'    => \Racketmanager\Services\Admin\Result\Results_Checker_Action_Dispatcher::class,
            'index_action_dispatcher'              => \Racketmanager\Services\Admin\Index\Index_Action_Dispatcher::class,
            'import_action_dispatcher'             => \Racketmanager\Services\Admin\Import\Import_Action_Dispatcher::class,
            'options_action_dispatcher'            => \Racketmanager\Services\Admin\Options\Options_Action_Dispatcher::class,
            'admin_ajax_adapter'                   => \Racketmanager\Infrastructure\Wordpress\Ajax\Admin_Ajax_Adapter::class,
            'admin_ajax_controller'                => \Racketmanager\Infrastructure\Wordpress\Ajax\Admin_Ajax_Controller::class,
            'frontend_ajax_adapter'                => \Racketmanager\Infrastructure\Wordpress\Ajax\Frontend_Ajax_Adapter::class,
            'frontend_ajax_controller'             => \Racketmanager\Infrastructure\Wordpress\Ajax\Frontend_Ajax_Controller::class,
        ];

        foreach ( $admin_service_mappings as $string_id => $class_or_interface ) {
            $this->assertTrue( $this->container->has( $string_id ), "Missing string ID: $string_id" );
            $this->assertTrue( $this->container->has_definition( $string_id ), "Missing definition for: $string_id" );
            $this->assertTrue( $this->container->has( $class_or_interface ), "Missing class/interface: $class_or_interface" );
            $this->assertTrue( $this->container->has_definition( $class_or_interface ), "Missing class/interface definition: $class_or_interface" );

            $from_string = $this->container->get( $string_id );
            $from_class  = $this->container->get( $class_or_interface );

            $this->assertInstanceOf( $class_or_interface, $from_string );
            $this->assertSame( $from_string, $from_class, "Instance mismatch for $string_id vs $class_or_interface" );
        }
    }

    public function test_container_resolves_admin_screens_provider_definitions_to_canonical_instances(): void {
        $screens_provider_mappings = [
            'admin_flash_message_store'                      => \Racketmanager\Admin\Flash\Admin_Flash_Message_Store::class,
            'admin_date_presenter'                           => \Racketmanager\Admin\Presenters\Admin_Date_Presenter::class,
            'admin_entry_link_presenter'                     => \Racketmanager\Admin\Presenters\Admin_Entry_Link_Presenter::class,
            'admin_league_matches_presenter'                 => \Racketmanager\Admin\Presenters\Admin_League_Matches_Presenter::class,
            'admin_championship_finals_presenter'            => \Racketmanager\Admin\Presenters\Admin_Championship_Finals_Presenter::class,
            'admin_results_match_presenter'                  => \Racketmanager\Admin\Presenters\Admin_Results_Match_Presenter::class,
            'admin_competition_page_presenter'               => \Racketmanager\Admin\Presenters\Admin_Competition_Page_Presenter::class,
            'admin_plan_presenter'                           => \Racketmanager\Admin\Presenters\Admin_Plan_Presenter::class,
            'admin_league_schedule_presenter'                => \Racketmanager\Admin\Presenters\Admin_League_Schedule_Presenter::class,
            'competition_config_admin_controller'            => \Racketmanager\Admin\Controllers\Competition_Config_Admin_Controller::class,
            'competition_season_modify_admin_controller'     => \Racketmanager\Admin\Controllers\Competition_Season_Modify_Admin_Controller::class,
            'clubs_admin_controller'                         => \Racketmanager\Admin\Controllers\Clubs_Admin_Controller::class,
            'club_admin_controller'                          => \Racketmanager\Admin\Controllers\Club_Admin_Controller::class,
            'club_players_admin_controller'                  => \Racketmanager\Admin\Controllers\Club_Players_Admin_Controller::class,
            'club_teams_admin_controller'                    => \Racketmanager\Admin\Controllers\Club_Teams_Admin_Controller::class,
            'club_team_admin_controller'                     => \Racketmanager\Admin\Controllers\Club_Team_Admin_Controller::class,
            'club_roles_admin_controller'                    => \Racketmanager\Admin\Controllers\Club_Roles_Admin_Controller::class,
            'finances_charges_admin_controller'              => \Racketmanager\Admin\Controllers\Finances_Charges_Admin_Controller::class,
            'finances_home_admin_controller'                 => \Racketmanager\Admin\Controllers\Finances_Home_Admin_Controller::class,
            'finances_invoices_admin_controller'             => \Racketmanager\Admin\Controllers\Finances_Invoices_Admin_Controller::class,
            'finances_charge_admin_controller'               => \Racketmanager\Admin\Controllers\Finances_Charge_Admin_Controller::class,
            'finances_invoice_admin_controller'              => \Racketmanager\Admin\Controllers\Finances_Invoice_Admin_Controller::class,
            'player_admin_controller'                        => \Racketmanager\Admin\Controllers\Player_Admin_Controller::class,
            'player_errors_admin_controller'                 => \Racketmanager\Admin\Controllers\Player_Errors_Admin_Controller::class,
            'player_requests_admin_controller'               => \Racketmanager\Admin\Controllers\Player_Requests_Admin_Controller::class,
            'players_admin_controller'                       => \Racketmanager\Admin\Controllers\Players_Admin_Controller::class,
            'cup_competitions_admin_controller'              => \Racketmanager\Admin\Controllers\Cup_Competitions_Admin_Controller::class,
            'cup_overview_admin_controller'                  => \Racketmanager\Admin\Controllers\Cup_Overview_Admin_Controller::class,
            'cup_setup_admin_controller'                     => \Racketmanager\Admin\Controllers\Cup_Setup_Admin_Controller::class,
            'cup_setup_event_admin_controller'               => \Racketmanager\Admin\Controllers\Cup_Setup_Event_Admin_Controller::class,
            'cup_draw_admin_controller'                      => \Racketmanager\Admin\Controllers\Cup_Draw_Admin_Controller::class,
            'cup_matches_admin_controller'                   => \Racketmanager\Admin\Controllers\Cup_Matches_Admin_Controller::class,
            'cup_match_admin_controller'                     => \Racketmanager\Admin\Controllers\Cup_Match_Admin_Controller::class,
            'cup_plan_admin_controller'                      => \Racketmanager\Admin\Controllers\Cup_Plan_Admin_Controller::class,
            'league_competitions_admin_controller'           => \Racketmanager\Admin\Controllers\League_Competitions_Admin_Controller::class,
            'league_overview_admin_controller'               => \Racketmanager\Admin\Controllers\League_Overview_Admin_Controller::class,
            'league_setup_admin_controller'                  => \Racketmanager\Admin\Controllers\League_Setup_Admin_Controller::class,
            'league_setup_event_admin_controller'            => \Racketmanager\Admin\Controllers\League_Setup_Event_Admin_Controller::class,
            'league_event_admin_controller'                  => \Racketmanager\Admin\Controllers\League_Event_Admin_Controller::class,
            'league_constitution_admin_controller'           => \Racketmanager\Admin\Controllers\League_Constitution_Admin_Controller::class,
            'league_schedule_admin_controller'               => \Racketmanager\Admin\Controllers\League_Schedule_Admin_Controller::class,
            'league_matches_admin_controller'                => \Racketmanager\Admin\Controllers\League_Matches_Admin_Controller::class,
            'league_match_admin_controller'                  => \Racketmanager\Admin\Controllers\League_Match_Admin_Controller::class,
            'league_standings_admin_controller'              => \Racketmanager\Admin\Controllers\League_Standings_Admin_Controller::class,
            'league_team_admin_service'                      => \Racketmanager\Services\Admin\League_Team_Admin_Service::class,
            'teams_admin_controller'                         => \Racketmanager\Admin\Controllers\Teams_Admin_Controller::class,
            'contact_admin_controller'                       => \Racketmanager\Admin\Controllers\Contact_Admin_Controller::class,
            'competition_seasons_admin_controller'           => \Racketmanager\Admin\Controllers\Competition_Seasons_Admin_Controller::class,
            'tournament_admin_controller'                    => \Racketmanager\Admin\Controllers\Tournament_Admin_Controller::class,
            'tournament_tournaments_admin_controller'        => \Racketmanager\Admin\Controllers\Tournament_Tournaments_Admin_Controller::class,
            'tournament_competitions_admin_controller'       => \Racketmanager\Admin\Controllers\Tournament_Competitions_Admin_Controller::class,
            'tournament_overview_admin_controller'           => \Racketmanager\Admin\Controllers\Tournament_Overview_Admin_Controller::class,
            'tournament_setup_admin_controller'              => \Racketmanager\Admin\Controllers\Tournament_Setup_Admin_Controller::class,
            'tournament_competition_config_admin_controller' => \Racketmanager\Admin\Controllers\Tournament_Competition_Config_Admin_Controller::class,
            'tournament_plan_admin_controller'               => \Racketmanager\Admin\Controllers\Tournament_Plan_Admin_Controller::class,
            'tournament_event_config_admin_controller'       => \Racketmanager\Admin\Controllers\Tournament_Event_Config_Admin_Controller::class,
            'tournament_team_admin_controller'               => \Racketmanager\Admin\Controllers\Tournament_Team_Admin_Controller::class,
            'tournament_setup_event_admin_controller'        => \Racketmanager\Admin\Controllers\Tournament_Setup_Event_Admin_Controller::class,
            'tournament_contact_admin_controller'            => \Racketmanager\Admin\Controllers\Contact_Admin_Controller::class,
            'tournament_information_admin_controller'        => \Racketmanager\Admin\Controllers\Tournament_Information_Admin_Controller::class,
            'tournament_fixtures_admin_controller'           => \Racketmanager\Admin\Controllers\Tournament_Fixtures_Admin_Controller::class,
            'tournament_draw_admin_controller'               => \Racketmanager\Admin\Controllers\Tournament_Draw_Admin_Controller::class,
            'admin_competition_screen'                       => \Racketmanager\Admin\Admin_Competition::class,
            'admin_club_screen'                              => \Racketmanager\Admin\Admin_Club::class,
            'admin_finances_screen'                          => \Racketmanager\Admin\Admin_Finances::class,
            'admin_player_screen'                            => \Racketmanager\Admin\Admin_Player::class,
            'admin_event_screen'                             => \Racketmanager\Admin\Admin_Event::class,
            'admin_league_screen'                            => \Racketmanager\Admin\Admin_League::class,
            'admin_cup_screen'                               => \Racketmanager\Admin\Admin_Cup::class,
            'admin_tournament_screen'                        => \Racketmanager\Admin\Admin_Tournament::class,
            'admin'                                          => \Racketmanager\Admin::class,
        ];

        foreach ( $screens_provider_mappings as $string_id => $class_or_interface ) {
            $this->assertTrue( $this->container->has( $string_id ), "Missing string ID: $string_id" );
            $this->assertTrue( $this->container->has_definition( $string_id ), "Missing definition for: $string_id" );
            $this->assertTrue( $this->container->has( $class_or_interface ), "Missing class/interface: $class_or_interface" );
            $this->assertTrue( $this->container->has_definition( $class_or_interface ), "Missing class/interface definition: $class_or_interface" );

            $from_string = $this->container->get( $string_id );
            $from_class  = $this->container->get( $class_or_interface );

            $this->assertInstanceOf( $class_or_interface, $from_string );
            $this->assertSame( $from_string, $from_class, "Instance mismatch for $string_id vs $class_or_interface" );
        }

        $interface_mappings = [
            \Racketmanager\Application\Admin\Ports\Flash_Message_Store_Interface::class => \Racketmanager\Admin\Flash\Admin_Flash_Message_Store::class,
            \Racketmanager\Application\Admin\Ports\Championship_Finals_Presenter_Interface::class => \Racketmanager\Admin\Presenters\Admin_Championship_Finals_Presenter::class,
        ];

        foreach ( $interface_mappings as $interface => $concrete ) {
            $this->assertTrue( $this->container->has( $interface ), "Missing interface: $interface" );
            $this->assertTrue( $this->container->has_definition( $interface ), "Missing interface definition: $interface" );
            $from_interface = $this->container->get( $interface );
            $from_concrete  = $this->container->get( $concrete );
            $this->assertInstanceOf( $interface, $from_interface );
            $this->assertSame( $from_interface, $from_concrete, "Instance mismatch for $interface vs $concrete" );
        }
    }

    public function test_ajax_adapters_controllers_and_shortcode_adapters_resolve_without_recursion(): void {
        $fixture_adapter = $this->container->get( \Racketmanager\Infrastructure\Wordpress\Ajax\Fixture_Ajax_Adapter::class );
        $this->assertInstanceOf( \Racketmanager\Infrastructure\Wordpress\Ajax\Fixture_Ajax_Adapter::class, $fixture_adapter );
        $this->assertSame( $fixture_adapter, $this->container->get( 'fixture_ajax_adapter' ) );

        $fixture_controller = $this->container->get( \Racketmanager\Infrastructure\Wordpress\Ajax\Fixture_Ajax_Controller::class );
        $this->assertInstanceOf( \Racketmanager\Infrastructure\Wordpress\Ajax\Fixture_Ajax_Controller::class, $fixture_controller );
        $this->assertSame( $fixture_controller, $this->container->get( 'fixture_ajax_controller' ) );

        $admin_controller = $this->container->get( \Racketmanager\Infrastructure\Wordpress\Ajax\Admin_Ajax_Controller::class );
        $this->assertInstanceOf( \Racketmanager\Infrastructure\Wordpress\Ajax\Admin_Ajax_Controller::class, $admin_controller );
        $this->assertSame( $admin_controller, $this->container->get( 'admin_ajax_controller' ) );

        $tournament_adapter = $this->container->get( \Racketmanager\Infrastructure\Wordpress\Shortcodes\Tournament_Shortcode_Adapter::class );
        $this->assertInstanceOf( \Racketmanager\Infrastructure\Wordpress\Shortcodes\Tournament_Shortcode_Adapter::class, $tournament_adapter );
        $this->assertSame( $tournament_adapter, $this->container->get( 'tournament_shortcode_adapter' ) );

        $general_adapter = $this->container->get( \Racketmanager\Infrastructure\Wordpress\Shortcodes\General_Shortcode_Adapter::class );
        $this->assertInstanceOf( \Racketmanager\Infrastructure\Wordpress\Shortcodes\General_Shortcode_Adapter::class, $general_adapter );
        $this->assertSame( $general_adapter, $this->container->get( 'general_shortcode_adapter' ) );
    }

    public function test_autowired_class_resolves_repository_interface_dependencies_without_explicit_registration(): void {
        $consumer = $this->container->get( Bootstrap_Autowire_Test_Consumer::class );

        $this->assertInstanceOf( Bootstrap_Autowire_Test_Consumer::class, $consumer );
        $this->assertSame( $this->container->get( 'club_repository' ), $consumer->club_repo );
        $this->assertSame( $this->container->get( 'player_repository' ), $consumer->player_repo );
        $this->assertSame( $this->container->get( 'fixture_repository' ), $consumer->fixture_repo );
        $this->assertSame( $this->container->get( 'club_service' ), $consumer->club_service );

        // Shared instance check on repeated resolution
        $this->assertSame( $consumer, $this->container->get( Bootstrap_Autowire_Test_Consumer::class ) );
    }
}

final class Bootstrap_Autowire_Test_Consumer {
    public function __construct(
        public \Racketmanager\Repositories\Interfaces\Club_Repository_Interface $club_repo,
        public \Racketmanager\Repositories\Interfaces\Player_Repository_Interface $player_repo,
        public \Racketmanager\Repositories\Interfaces\Fixture_Repository_Interface $fixture_repo,
        public \Racketmanager\Services\Club_Service $club_service,
    ) {}
}
