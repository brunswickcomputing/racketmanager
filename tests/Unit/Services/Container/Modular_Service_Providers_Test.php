<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Services\Container;

use Racketmanager\Admin\Presenters\Admin_Date_Presenter;
use Racketmanager\Admin\Presenters\Admin_Entry_Link_Presenter;
use Racketmanager\Admin\Presenters\Admin_League_Matches_Presenter;
use Racketmanager\Admin\Presenters\Admin_Championship_Finals_Presenter;
use Racketmanager\Admin\Presenters\Admin_Competition_Page_Presenter;
use Racketmanager\Admin\Presenters\Admin_League_Schedule_Presenter;
use Racketmanager\Services\Admin\Admin_Message_Service;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Services\Admin\Championship_Admin_Service;
use Racketmanager\Services\Admin\Championship\Draw_Action_Dispatcher;
use Racketmanager\Infrastructure\Wordpress\Ajax\Frontend_Ajax_Adapter;
use Racketmanager\Application\Competition\Commands\Submit_Cup_Entry_Handler;
use Racketmanager\Application\Competition\Commands\Submit_League_Entry_Handler;
use Racketmanager\Infrastructure\Wordpress\Ajax\Tournament_Ajax_Adapter;
use Racketmanager\Application\Tournament\Commands\Submit_Tournament_Entry_Handler;
use Racketmanager\Application\Tournament\Commands\Withdraw_Tournament_Entry_Handler;
use Racketmanager\Application\Tournament\Commands\Submit_Tournament_Partner_Handler;
use Racketmanager\Application\Tournament\Commands\Create_Tournament_Payment_Handler;
use Racketmanager\Application\Player\Queries\Search_Players_Handler;
use Racketmanager\Application\Player\Queries\Get_Player_Details_Handler;
use Racketmanager\Infrastructure\Wordpress\Ajax\Finance_Ajax_Adapter;
use Racketmanager\Application\Finance\Commands\Set_Purchase_Order_Handler;
use Racketmanager\Application\General\Queries\Get_Purchase_Order_Handler;
use Racketmanager\Services\Admin\Finance\Finance_Charge_Action_Dispatcher;
use Racketmanager\Application\Finance\Commands\Generate_Charge_Invoices_Handler;
use Racketmanager\Services\Admin\Finance\Finance_Invoice_Action_Dispatcher;
use Racketmanager\Application\Finance\Commands\Action_Invoice_Handler;
use Racketmanager\Application\Mail\Mailer_Interface;
use Racketmanager\Application\Payment\Ports\Payment_Gateway_Interface;
use Racketmanager\Domain\Season\Ports\Season_Repository_Interface;
use Racketmanager\Domain\Finance\Ports\Charge_Repository_Interface;
use Racketmanager\Domain\Finance\Ports\Invoice_Repository_Interface;
use Racketmanager\Application\Ports\Invoice_Query_Service_Interface;
use Racketmanager\Application\Ports\Security_Service_Interface;
use Racketmanager\Infrastructure\Wordpress\Options\Option_Service;
use Racketmanager\Domain\Club\Ports\Club_Repository_Interface;
use Racketmanager\Domain\Club\Ports\Registration_Repository_Interface;
use Racketmanager\Domain\Club\Ports\Club_Role_Repository_Interface;
use Racketmanager\Domain\Team\Ports\Team_Repository_Interface;
use Racketmanager\Application\Club\Ports\Club_Query_Service_Interface;
use Racketmanager\Application\Player\Ports\Registration_Service_Interface;
use Racketmanager\Application\Club\Ports\Team_Service_Interface;
use Racketmanager\Presentation\Presenters\Club_Presenter;
use Racketmanager\Domain\Player\Ports\Player_Repository_Interface;
use Racketmanager\Domain\Player\Ports\Player_Error_Repository_Interface;
use Racketmanager\Application\Player\Ports\Player_Query_Service_Interface;
use Racketmanager\Application\Player\Ports\Player_Stats_Service_Interface;
use Racketmanager\Services\Validator\Player_Validation_Service;
use Racketmanager\Infrastructure\Wordpress\Presentation\Ports\Player_Presenter_Interface;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Domain\Fixture\Ports\Rubber_Repository_Interface;
use Racketmanager\Domain\Result\Ports\Result_Repository_Interface;
use Racketmanager\Application\Fixture\Ports\Fixture_Service_Interface;
use Racketmanager\Application\Fixture\Ports\Fixture_Result_Manager_Interface;
use Racketmanager\Application\Fixture\Ports\Fixture_Permission_Service_Interface;
use Racketmanager\Application\Fixture\Ports\Fixture_Detail_Service_Interface;
use Racketmanager\Presentation\Presenters\Fixture_Presenter;
use Racketmanager\Domain\Competition\Ports\Competition_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Team_Repository_Interface;
use Racketmanager\Domain\Tournament\Ports\Tournament_Repository_Interface;
use Racketmanager\Services\Competition_Service;
use Racketmanager\Application\League\Ports\League_Service_Interface;
use Racketmanager\Application\League\Ports\Standings_Service_Interface;
use Racketmanager\Services\Competition\Knockout_Progression_Service;
use Racketmanager\Application\League\Ports\Promotion_Relegation_Service_Interface;
use Racketmanager\Services\Tournament_Service;
use Racketmanager\Domain\Tournament\Ports\Tournament_Entry_Repository_Interface;
use Racketmanager\Admin\Controllers\Competition_Config_Admin_Controller;
use Racketmanager\Admin\Controllers\Competition_Season_Modify_Admin_Controller;
use Racketmanager\Admin\Controllers\Clubs_Admin_Controller;
use Racketmanager\Admin\Controllers\Club_Admin_Controller;
use Racketmanager\Admin\Controllers\Club_Players_Admin_Controller;
use Racketmanager\Admin\Controllers\Club_Teams_Admin_Controller;
use Racketmanager\Admin\Controllers\Club_Team_Admin_Controller;
use Racketmanager\Admin\Controllers\Club_Roles_Admin_Controller;
use Racketmanager\Admin\Admin_Competition;
use Racketmanager\Admin\Admin_Club;
use Racketmanager\Admin\Admin_Player;
use Racketmanager\Admin\Admin_Finances;
use Racketmanager\Admin\Admin_League;
use Racketmanager\Admin\Admin_Cup;
use Racketmanager\Admin\Admin_Tournament;
use Racketmanager\Admin\Flash\Admin_Flash_Message_Store;
use Racketmanager\Admin\Presenters\Admin_Plan_Presenter;
use Racketmanager\Admin\Presenters\Admin_Results_Match_Presenter;
use Racketmanager\Admin\Controllers\Tournament_Admin_Controller;
use Racketmanager\Admin;
use Racketmanager\Presentation\Presenters\Favourite_Presenter;
use Racketmanager\Infrastructure\Wordpress\Presentation\Ports\Invoice_Presenter_Interface;
use Racketmanager\Infrastructure\Wordpress\Presentation\Ports\Message_Presenter_Interface;
use Racketmanager\Application\Notification\Ports\Notification_Presenter_Interface;
use Racketmanager\Presentation\Presenters\Competition_Shortcode_Presenter;
use Racketmanager\Services\Container\Providers\Admin_Service_Provider;
use Racketmanager\Services\Container\Providers\Core_Service_Provider;
use Racketmanager\Services\Container\Simple_Container;
use Racketmanager\Admin\Controllers\Upgrade_Admin_Controller;
use Racketmanager\Presentation\Presenters\Tournament_Presenter;
use Racketmanager\Presentation\Presenters\League_Archive_Presenter;
use Racketmanager\Presentation\Presenters\League_Standings_Presenter;
use Racketmanager\Presentation\Presenters\Order_Of_Play_Presenter;
use Racketmanager\Presentation\Presenters\Team_Details_Presenter;
use Racketmanager\Presentation\Presenters\Club_Shortcode_Presenter;
use Racketmanager\Presentation\Presenters\Team_Match_Row_Presenter;
use Racketmanager\Presentation\Presenters\Results_Checker_Presenter;
use Racketmanager\Presentation\Presenters\Matches_List_Presenter;
use Racketmanager\Presentation\Presenters\Match_Shortcode_Presenter;
use Racketmanager\Application\Ports\Template_Renderer_Interface;
use Racketmanager\Infrastructure\Wordpress\Presentation\Ports\Shortcode_View_Presenter_Interface;
use Racketmanager\Infrastructure\Wordpress\Presentation\Ports\Email_Shortcode_Presenter_Interface;
use Racketmanager\Application\Tournament\Commands\Generate_Tournament_Bracket_Handler;
use Racketmanager\Services\Admin\Cup\Cup_Setup_Action_Dispatcher;
use Racketmanager\Application\Player\Commands\Create_Player_Handler;
use Racketmanager\Application\Player\Commands\Update_Player_Handler;
use Racketmanager\Services\Admin\Player\Player_Action_Dispatcher;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\League_Shortcode_Adapter;
use Racketmanager\Domain\Events\Domain_Event_Dispatcher_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Season_Service_Interface;
use Racketmanager\Services\Fixture\Fixture_Finalization_Service;
use Racketmanager\Services\Competition\League_Query_Service;
use Racketmanager\Application\League\Ports\League_Schedule_Service_Interface;
use Racketmanager\Application\League\Queries\Get_League_Players_Handler;
use Racketmanager\Domain\Competition\Scheduling\Competition_Scheduler;
use Racketmanager\Services\Competition\Competition_Schedule_Service;
use Racketmanager\Services\Competition\Event_Query_Service;
use Racketmanager\Services\Admin\League\League_Schedule_Service;
use Racketmanager\Application\Fixture\Services\Fixture_Details_Assembler;
use Racketmanager\Application\Fixture\Queries\Get_Fixture_Details_Handler;
use Racketmanager\Infrastructure\Wordpress\Rest\Rest_Controller_Adapter;
use Racketmanager\Infrastructure\Wordpress\Ajax\Account_Ajax_Adapter;
use Racketmanager\Infrastructure\Wordpress\Export\Export_Delivery_Adapter;
use PHPUnit\Framework\TestCase;
use Racketmanager\Admin\Admin_Screens_Service_Provider;
use Racketmanager\Presentation\Presentation_Service_Provider;
use Racketmanager\Application\League\Queries\Get_League_Last_Five_Handler;
use Racketmanager\Domain\Ports\Clock_Interface;
use Racketmanager\Infrastructure\Time\Wordpress_Clock;
use Racketmanager\Services\Container\Container_Bootstrap;
use Racketmanager\Services\Container\Providers\Club_Service_Provider;
use Racketmanager\Services\Container\Providers\Competition_Service_Provider;
use Racketmanager\Services\Container\Providers\Fixture_Service_Provider;
use Racketmanager\Services\Container\Providers\Player_Service_Provider;
use Racketmanager\Services\Container\Providers\Service_Provider_Interface;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;
use wpdb;

class Modular_Service_Providers_Test extends TestCase {
    use Manages_Wordpress_Globals;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();

        $wpdb_mock = $this->createStub( wpdb::class );
        $wpdb_mock->prefix = 'wp_';
        // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
        $GLOBALS['wpdb'] = $wpdb_mock;
    }

    protected function tearDown(): void {
        $this->restore_globals();
        parent::tearDown();
    }

    public function test_providers_implement_service_provider_interface(): void {
        $providers = [
            new Core_Service_Provider(),
            new Club_Service_Provider(),
            new Player_Service_Provider(),
            new Fixture_Service_Provider(),
            new Competition_Service_Provider(),
            new Presentation_Service_Provider(),
            new Admin_Service_Provider(),
            new Admin_Screens_Service_Provider(),
        ];

        foreach ( $providers as $provider ) {
            $this->assertInstanceOf( Service_Provider_Interface::class, $provider );
        }
    }

    public function test_core_service_provider_registers_expected_keys(): void {
        $container = new Simple_Container();
        $provider  = new Core_Service_Provider();
        $provider->register( $container );

        $this->assertTrue( $container->has( Mailer_Interface::class ) );
        $this->assertTrue( $container->has( Clock_Interface::class ) );
        $this->assertInstanceOf( Wordpress_Clock::class, $container->get( Clock_Interface::class ) );
        $this->assertTrue( $container->has( Payment_Gateway_Interface::class ) );
        $this->assertFalse( $container->has( 'rating_gateway' ) );
        $this->assertTrue( $container->has( \Racketmanager\Domain\Ports\Rating_Gateway_Interface::class ) );
        $this->assertFalse( $container->has( 'wtn_api_client' ) );
        $this->assertTrue( $container->has( Season_Repository_Interface::class ) );
        $this->assertTrue( $container->has( Charge_Repository_Interface::class ) );
        $this->assertTrue( $container->has( Invoice_Repository_Interface::class ) );
        $this->assertTrue( $container->has( Invoice_Query_Service_Interface::class ) );
        $this->assertTrue( $container->has( Security_Service_Interface::class ) );
        $this->assertTrue( $container->has( Option_Service::class ) );
        $this->assertTrue( $container->has( \Racketmanager\Infrastructure\Wordpress\Options\Option_Service::class ) );
    }

    public function test_club_service_provider_registers_expected_keys(): void {
        $container = new Simple_Container();
        $provider  = new Club_Service_Provider();
        $provider->register( $container );

        $this->assertTrue( $container->has( Club_Repository_Interface::class ) );
        $this->assertTrue( $container->has( Registration_Repository_Interface::class ) );
        $this->assertTrue( $container->has( Club_Role_Repository_Interface::class ) );
        $this->assertTrue( $container->has( Team_Repository_Interface::class ) );
        $this->assertTrue( $container->has( Club_Query_Service_Interface::class ) );
        $this->assertTrue( $container->has( \Racketmanager\Services\Club_Service::class ) );
        $this->assertTrue( $container->has( Registration_Service_Interface::class ) );
        $this->assertTrue( $container->has( \Racketmanager\Services\Registration_Service::class ) );
        $this->assertTrue( $container->has( \Racketmanager\Application\Player\Ports\Registration_Service_Interface::class ) );
        $this->assertTrue( $container->has( Team_Service_Interface::class ) );
        $this->assertTrue( $container->has( \Racketmanager\Services\Team_Service::class ) );
        $this->assertTrue( $container->has( \Racketmanager\Application\Club\Ports\Club_Query_Service_Interface::class ) );
        $this->assertTrue( $container->has( \Racketmanager\Application\Club\Ports\Team_Service_Interface::class ) );
        $this->assertTrue( $container->has( \Racketmanager\Application\Club\Ports\Club_Validator_Factory_Interface::class ) );
        $this->assertFalse( $container->has_definition( Club_Presenter::class ) );
    }

    public function test_player_service_provider_registers_expected_keys(): void {
        $container = new Simple_Container();
        $provider  = new Player_Service_Provider();
        $provider->register( $container );

        $this->assertTrue( $container->has( Player_Repository_Interface::class ) );
        $this->assertTrue( $container->has( Player_Error_Repository_Interface::class ) );
        $this->assertTrue( $container->has( Player_Query_Service_Interface::class ) );
        $this->assertTrue( $container->has( \Racketmanager\Services\Player_Query_Service::class ) );
        $this->assertTrue( $container->has( \Racketmanager\Application\Player\Ports\Player_Query_Service_Interface::class ) );
        $this->assertTrue( $container->has( Player_Stats_Service_Interface::class ) );
        $this->assertTrue( $container->has( \Racketmanager\Services\Player_Stats_Service::class ) );
        $this->assertTrue( $container->has( \Racketmanager\Application\Player\Ports\Player_Stats_Service_Interface::class ) );
        $this->assertTrue( $container->has( \Racketmanager\Application\Player\Ports\Player_Directory_Interface::class ) );
        $this->assertTrue( $container->has( \Racketmanager\Services\Player_Service::class ) );
        $this->assertTrue( $container->has( \Racketmanager\Application\Player\Ports\Player_Reader_Interface::class ) );
        $this->assertTrue( $container->has( Player_Validation_Service::class ) );
        $this->assertFalse( $container->has( Player_Presenter_Interface::class ) );
    }

    public function test_fixture_service_provider_registers_expected_keys(): void {
        $container = new Simple_Container();
        $provider  = new Fixture_Service_Provider();
        $provider->register( $container );

        $this->assertTrue( $container->has( Fixture_Repository_Interface::class ) );
        $this->assertTrue( $container->has( Rubber_Repository_Interface::class ) );
        $this->assertTrue( $container->has( Result_Repository_Interface::class ) );
        $this->assertTrue( $container->has( Fixture_Service_Interface::class ) );
        $this->assertTrue( $container->has( \Racketmanager\Services\Fixture_Service::class ) );
        $this->assertTrue( $container->has( Fixture_Result_Manager_Interface::class ) );
        $this->assertTrue( $container->has( Fixture_Permission_Service_Interface::class ) );
        $this->assertTrue( $container->has( Fixture_Detail_Service_Interface::class ) );
        $this->assertTrue( $container->has( \Racketmanager\Application\Fixture\Listeners\Fixture_Scheduled_Listener::class ) );
        $this->assertTrue( $container->has( \Racketmanager\Application\Fixture\Listeners\Fixture_Result_Recorded_Listener::class ) );
        $this->assertTrue( $container->has( \Racketmanager\Application\Fixture\Listeners\Update_League_Standings_Listener::class ) );
        $this->assertFalse( $container->has_definition( Fixture_Presenter::class ) );
    }

    public function test_fixture_service_provider_subscribes_listeners_when_dispatcher_present(): void {
        $dispatcher = $this->createMock( \Racketmanager\Domain\Events\Domain_Event_Dispatcher_Interface::class );
        $subscribed = [];
        $dispatcher->expects( $this->exactly( 11 ) )
            ->method( 'subscribe' )
            ->willReturnCallback(
                function ( string $event_class ) use ( &$subscribed ): void {
                    $subscribed[] = $event_class;
                }
            );

        $container = new Simple_Container();
        $container->set( \Racketmanager\Domain\Events\Domain_Event_Dispatcher_Interface::class, fn(): \Racketmanager\Domain\Events\Domain_Event_Dispatcher_Interface => $dispatcher );

        $provider = new Fixture_Service_Provider();
        $provider->register( $container );

        $this->assertContains( \Racketmanager\Domain\Fixture\Events\Fixture_Result_Finalized_Event::class, $subscribed );
        $this->assertContains( \Racketmanager\Domain\Fixture\Events\Fixture_Scheduled_Event::class, $subscribed );
        $this->assertContains( \Racketmanager\Domain\Fixture\Events\Fixture_Result_Recorded_Event::class, $subscribed );
    }

    public function test_fixture_service_provider_wires_result_recorded_listener_with_queue_and_registers_handler(): void {
        $queue = $this->createMock( \Racketmanager\Domain\Events\Async_Domain_Event_Queue_Interface::class );
        $registered = [];
        $queue->expects( $this->exactly( 6 ) )
            ->method( 'register_async_handler' )
            ->willReturnCallback(
                function ( string $event_class ) use ( &$registered ): void {
                    $registered[] = $event_class;
                }
            );

        $container = new Simple_Container();
        $container->set( \Racketmanager\Domain\Events\Async_Domain_Event_Queue_Interface::class, fn(): \Racketmanager\Domain\Events\Async_Domain_Event_Queue_Interface => $queue );

        $provider = new Fixture_Service_Provider();
        $provider->register( $container );

        $this->assertContains( \Racketmanager\Domain\Fixture\Events\Fixture_Result_Recorded_Event::class, $registered );
        $this->assertContains( \Racketmanager\Domain\Fixture\Events\Fixture_Teams_Determined_Event::class, $registered );
        $this->assertContains( \Racketmanager\Domain\Fixture\Events\Fixture_Date_Changed_Event::class, $registered );
        $this->assertContains( \Racketmanager\Domain\Fixture\Events\Fixture_Result_Chased_Event::class, $registered );
        $this->assertContains( \Racketmanager\Domain\Fixture\Events\Fixture_Result_Approval_Chased_Event::class, $registered );
        $this->assertContains( \Racketmanager\Domain\Fixture\Events\Team_Withdrawn_From_Fixture_Event::class, $registered );

        $container->set( \Racketmanager\Application\Fixture\Ports\Fixture_Result_Notifier_Interface::class, fn(): \Racketmanager\Application\Fixture\Ports\Fixture_Result_Notifier_Interface => $this->createStub( \Racketmanager\Application\Fixture\Ports\Fixture_Result_Notifier_Interface::class ) );
        $container->set( \Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface::class, fn(): \Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface => $this->createStub( \Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface::class ) );

        $handler = $container->get( \Racketmanager\Application\Fixture\Notifications\Notify_Fixture_Result_Favourites_Handler::class );
        $this->assertInstanceOf( \Racketmanager\Application\Fixture\Notifications\Notify_Fixture_Result_Favourites_Handler::class, $handler );

        $container->set( \Racketmanager\Application\Ports\Event_Dispatcher_Interface::class, fn() => new \Racketmanager\Infrastructure\Wordpress\Wp_Event_Dispatcher() );
        $listener = $container->get( \Racketmanager\Application\Fixture\Listeners\Fixture_Result_Recorded_Listener::class );
        $this->assertInstanceOf( \Racketmanager\Application\Fixture\Listeners\Fixture_Result_Recorded_Listener::class, $listener );
    }

    public function test_competition_service_provider_registers_expected_keys(): void {
        $container = new Simple_Container();
        $provider  = new Competition_Service_Provider();
        $provider->register( $container );

        $this->assertTrue( $container->has( Competition_Repository_Interface::class ) );
        $this->assertTrue( $container->has( Event_Repository_Interface::class ) );
        $this->assertTrue( $container->has( League_Repository_Interface::class ) );
        $this->assertTrue( $container->has( League_Team_Repository_Interface::class ) );
        $this->assertTrue( $container->has( Tournament_Repository_Interface::class ) );
        $this->assertTrue( $container->has( Competition_Service::class ) );
        $this->assertTrue( $container->has( League_Service_Interface::class ) );
        $this->assertTrue( $container->has( \Racketmanager\Services\League_Service::class ) );
        $this->assertTrue( $container->has( Standings_Service_Interface::class ) );
        $this->assertTrue( $container->has( Knockout_Progression_Service::class ) );
        $this->assertTrue( $container->has( Promotion_Relegation_Service_Interface::class ) );
        $this->assertTrue( $container->has( \Racketmanager\Services\Competition\Promotion_Relegation_Service::class ) );
        $this->assertTrue( $container->has( Tournament_Service::class ) );
        $this->assertTrue( $container->has( Tournament_Entry_Repository_Interface::class ) );
        $this->assertTrue( $container->has( \Racketmanager\Domain\Tournament\Ports\Tournament_Entry_Repository_Interface::class ) );
        $this->assertTrue( $container->has( \Racketmanager\Application\Tournament\Listeners\Tournament_Entry_Audit_Listener::class ) );
        $this->assertTrue( $container->has( \Racketmanager\Application\Tournament\Listeners\Tournament_Entry_Withdrawn_Listener::class ) );
        $this->assertTrue( $container->has( \Racketmanager\Application\Tournament\Listeners\Tournament_Entry_Accepted_Listener::class ) );
        $this->assertTrue( $container->has( \Racketmanager\Application\Tournament\Listeners\Tournament_Partner_Removed_Listener::class ) );
        $this->assertTrue( $container->has( \Racketmanager\Application\Tournament\Notifications\Send_Tournament_Payment_Receipt_Email_Handler::class ) );
    }

    public function test_competition_service_provider_wires_partner_removed_listener_with_queue_and_registers_handler(): void {
        $queue = $this->createMock( \Racketmanager\Domain\Events\Async_Domain_Event_Queue_Interface::class );
        $registered = array();
        $queue->expects( $this->exactly( 2 ) )
            ->method( 'register_async_handler' )
            ->willReturnCallback(
                function ( string $event_class ) use ( &$registered ): void {
                    $registered[] = $event_class;
                }
            );

        $container = new Simple_Container();
        $container->set( \Racketmanager\Domain\Events\Async_Domain_Event_Queue_Interface::class, fn(): \Racketmanager\Domain\Events\Async_Domain_Event_Queue_Interface => $queue );

        $handler = new \Racketmanager\Application\Tournament\Notifications\Send_Tournament_Partner_Removed_Email_Handler(
            $this->createStub( \Racketmanager\Domain\Tournament\Ports\Tournament_Repository_Interface::class ),
            $this->createStub( \Racketmanager\Domain\Player\Ports\Player_Repository_Interface::class ),
            $this->createStub( \Racketmanager\Application\Ports\Site_Info_Interface::class ),
            $this->createStub( \Racketmanager\Application\Tournament\Ports\Tournament_Notification_Mailer_Interface::class )
        );

        $provider = new Competition_Service_Provider();
        $provider->register( $container );

        // Override handler factory after register so resolving Tournament_Partner_Removed_Listener doesn't invoke default Send_Tournament_Partner_Removed_Email_Handler factory which needs Player_Repository_Interface.
        $container->set( \Racketmanager\Application\Tournament\Notifications\Send_Tournament_Partner_Removed_Email_Handler::class, fn(): \Racketmanager\Application\Tournament\Notifications\Send_Tournament_Partner_Removed_Email_Handler => $handler );

        $container->set( \Racketmanager\Application\Ports\Event_Dispatcher_Interface::class, fn() => new \Racketmanager\Infrastructure\Wordpress\Wp_Event_Dispatcher() );
        $listener = $container->get( \Racketmanager\Application\Tournament\Listeners\Tournament_Partner_Removed_Listener::class );
        $this->assertInstanceOf( \Racketmanager\Application\Tournament\Listeners\Tournament_Partner_Removed_Listener::class, $listener );
        $this->assertContains( \Racketmanager\Domain\Tournament\Events\Tournament_Partner_Removed_Event::class, $registered );
        $this->assertContains( \Racketmanager\Domain\Competition\Events\Competition_Entry_Submitted_Event::class, $registered );
    }

    public function test_competition_service_provider_subscribes_tournament_entry_listeners_when_dispatcher_present(): void {
        $dispatcher = $this->createMock( \Racketmanager\Domain\Events\Domain_Event_Dispatcher_Interface::class );
        $subscribed = [];
        $callbacks  = [];
        $dispatcher->expects( $this->exactly( 6 ) )
            ->method( 'subscribe' )
            ->willReturnCallback(
                function ( string $event_class, callable $listener ) use ( &$subscribed, &$callbacks ): void {
                    $subscribed[] = $event_class;
                    $callbacks[ $event_class ] = $listener;
                }
            );

        $container = new Simple_Container();
        $container->set( \Racketmanager\Domain\Events\Domain_Event_Dispatcher_Interface::class, fn(): \Racketmanager\Domain\Events\Domain_Event_Dispatcher_Interface => $dispatcher );

        $provider = new Competition_Service_Provider();
        $provider->register( $container );

        $this->assertContains( \Racketmanager\Domain\Tournament\Events\Tournament_Entry_Submitted_Event::class, $subscribed );
        $this->assertContains( \Racketmanager\Domain\Tournament\Events\Tournament_Entry_Withdrawn_Event::class, $subscribed );
        $this->assertContains( \Racketmanager\Domain\Tournament\Events\Tournament_Entry_Accepted_Event::class, $subscribed );
        $this->assertContains( \Racketmanager\Domain\Tournament\Events\Tournament_Partner_Removed_Event::class, $subscribed );
        $this->assertContains( \Racketmanager\Domain\Competition\Events\Competition_Entry_Submitted_Event::class, $subscribed );
        $this->assertContains( \Racketmanager\Domain\League\Events\League_Team_Withdrawn_Event::class, $subscribed );

        $league = $this->createStub( \Racketmanager\Domain\Competition\League::class );
        $league_repository = $this->createMock( \Racketmanager\Domain\Competition\Ports\League_Repository_Interface::class );
        $league_repository->expects( $this->once() )->method( 'find_by_id' )->with( 5 )->willReturn( $league );
        $notification_service = $this->createMock( \Racketmanager\Services\Competition\Competition_Notification_Service::class );
        $notification_service->expects( $this->once() )
            ->method( 'notify_withdrawn_team' )
            ->with( $league, 50, '2026' )
            ->willReturn( true );
        $container->set( \Racketmanager\Domain\Competition\Ports\League_Repository_Interface::class, $league_repository );
        $container->set( \Racketmanager\Services\Competition\Competition_Notification_Service::class, $notification_service );

        $this->assertArrayHasKey( \Racketmanager\Domain\League\Events\League_Team_Withdrawn_Event::class, $callbacks );
        $callbacks[ \Racketmanager\Domain\League\Events\League_Team_Withdrawn_Event::class ](
            new \Racketmanager\Domain\League\Events\League_Team_Withdrawn_Event( 5, 50, '2026', new \DateTimeImmutable( '2026-01-15 10:00:00' ) )
        );
    }

    public function test_admin_service_provider_registers_expected_keys(): void {
        $container = new Simple_Container();
        $provider  = new Admin_Service_Provider();
        $provider->register( $container );

        $this->assertTrue( $container->has_definition( Admin_Message_Service::class ) );
        $this->assertTrue( $container->has_definition( Action_Guard_Interface::class ) );
        $this->assertTrue( $container->has_definition( Championship_Admin_Service::class ) );
        $this->assertTrue( $container->has_definition( Draw_Action_Dispatcher::class ) );
        $this->assertFalse( $container->has_definition( Admin_Flash_Message_Store::class ) );
        $this->assertFalse( $container->has_definition( Tournament_Admin_Controller::class ) );
        $this->assertFalse( $container->has_definition( \Racketmanager\Admin\Admin_Page_Router::class ) );
        $this->assertFalse( $container->has_definition( Admin::class ) );
        $this->assertFalse( $container->has_definition( \Racketmanager\Admin::class ) );
    }

    public function test_admin_screens_service_provider_registers_expected_keys(): void {
        $container = new Simple_Container();
        $provider  = new Admin_Screens_Service_Provider();
        $provider->register( $container );

        $this->assertTrue( $container->has( Competition_Config_Admin_Controller::class ) );
        $this->assertTrue( $container->has( Competition_Season_Modify_Admin_Controller::class ) );
        $this->assertTrue( $container->has( Clubs_Admin_Controller::class ) );
        $this->assertTrue( $container->has( Club_Admin_Controller::class ) );
        $this->assertTrue( $container->has( Club_Players_Admin_Controller::class ) );
        $this->assertTrue( $container->has( Club_Teams_Admin_Controller::class ) );
        $this->assertTrue( $container->has( Club_Team_Admin_Controller::class ) );
        $this->assertTrue( $container->has( Club_Roles_Admin_Controller::class ) );
        $this->assertTrue( $container->has( Admin_Competition::class ) );
        $this->assertTrue( $container->has( Admin_Club::class ) );
        $this->assertTrue( $container->has( Admin_Player::class ) );
        $this->assertTrue( $container->has( Admin_Finances::class ) );
        $this->assertTrue( $container->has( Admin_League::class ) );
        $this->assertTrue( $container->has( Admin_Cup::class ) );
        $this->assertTrue( $container->has( Admin_Tournament::class ) );
        $this->assertTrue( $container->has( Admin_Flash_Message_Store::class ) );
        $this->assertTrue( $container->has( Admin_Plan_Presenter::class ) );
        $this->assertTrue( $container->has( Admin_Results_Match_Presenter::class ) );
        $this->assertTrue( $container->has( Tournament_Admin_Controller::class ) );
        $this->assertTrue( $container->has( \Racketmanager\Admin\Admin_Page_Router::class ) );
        $this->assertTrue( $container->has( Admin::class ) );
        $this->assertTrue( $container->has( \Racketmanager\Admin::class ) );

        // Screen class keys.
        $this->assertTrue( $container->has( \Racketmanager\Admin\Admin_Club::class ) );
        $this->assertTrue( $container->has( \Racketmanager\Admin\Admin_Finances::class ) );
        $this->assertTrue( $container->has( \Racketmanager\Admin\Admin_Player::class ) );
        $this->assertTrue( $container->has( \Racketmanager\Admin\Admin_Event::class ) );
        $this->assertTrue( $container->has( \Racketmanager\Admin\Admin_League::class ) );
        $this->assertTrue( $container->has( \Racketmanager\Admin\Admin_Cup::class ) );
        $this->assertTrue( $container->has( \Racketmanager\Admin\Admin_Tournament::class ) );
        $this->assertTrue( $container->has( \Racketmanager\Admin\Admin_Upgrade::class ) );
        $this->assertTrue( $container->has( \Racketmanager\Admin\Admin_Season::class ) );
        $this->assertTrue( $container->has( \Racketmanager\Admin\Admin_Options::class ) );
        $this->assertTrue( $container->has( \Racketmanager\Admin\Admin_Import::class ) );
        $this->assertTrue( $container->has( \Racketmanager\Admin\Admin_Championship::class ) );
        $this->assertTrue( $container->has( \Racketmanager\Admin\Admin_Index::class ) );
        $this->assertTrue( $container->has( \Racketmanager\Admin\Admin_Result::class ) );

        // Admin_Competition is registered canonically with a legacy string alias.
        $this->assertTrue( $container->has_definition( Admin_Competition::class ) );
        $this->assertTrue( $container->has_definition( \Racketmanager\Admin\Admin_Competition::class ) );

        // Screens without legacy string aliases.
        $this->assertFalse( $container->has( 'admin_upgrade_screen' ) );
        $this->assertFalse( $container->has( 'admin_season_screen' ) );
        $this->assertFalse( $container->has( 'admin_options_screen' ) );
        $this->assertFalse( $container->has( 'admin_import_screen' ) );
        $this->assertFalse( $container->has( 'admin_championship_screen' ) );
        $this->assertFalse( $container->has( 'admin_index_screen' ) );
        $this->assertFalse( $container->has( 'admin_result_screen' ) );

        // Secondary controllers and tab handlers.
        $this->assertTrue( $container->has( \Racketmanager\Admin\Controllers\Upgrade_Admin_Controller::class ) );
        $this->assertTrue( $container->has( \Racketmanager\Admin\Controllers\Seasons_Admin_Controller::class ) );
        $this->assertTrue( $container->has( \Racketmanager\Admin\Controllers\Options_Admin_Controller::class ) );
        $this->assertTrue( $container->has( \Racketmanager\Admin\Controllers\Import_Admin_Controller::class ) );
        $this->assertTrue( $container->has( \Racketmanager\Admin\Controllers\Championship_Admin_Controller::class ) );
        $this->assertTrue( $container->has( \Racketmanager\Admin\Controllers\Index_Admin_Controller::class ) );
        $this->assertTrue( $container->has( \Racketmanager\Admin\Controllers\Results_Checker_Tab_Handler::class ) );
        $this->assertTrue( $container->has( \Racketmanager\Admin\Controllers\Results_Fixtures_Tab_Handler::class ) );
        $this->assertTrue( $container->has( \Racketmanager\Admin\Controllers\Results_Admin_Controller::class ) );
    }

    public function test_presentation_service_provider_registers_expected_keys(): void {
        $container = new Simple_Container();
        $provider  = new Presentation_Service_Provider();
        $provider->register( $container );

        $this->assertTrue( $container->has( Club_Presenter::class ) );
        $this->assertTrue( $container->has( Player_Presenter_Interface::class ) );
        $this->assertTrue( $container->has( Favourite_Presenter::class ) );
        $this->assertTrue( $container->has( Invoice_Presenter_Interface::class ) );
        $this->assertTrue( $container->has( Message_Presenter_Interface::class ) );
        $this->assertTrue( $container->has( Notification_Presenter_Interface::class ) );
        $this->assertTrue( $container->has( Competition_Shortcode_Presenter::class ) );
        $this->assertTrue( $container->has( Tournament_Presenter::class ) );
        $this->assertTrue( $container->has( League_Archive_Presenter::class ) );
        $this->assertTrue( $container->has( League_Standings_Presenter::class ) );
        $this->assertTrue( $container->has( Order_Of_Play_Presenter::class ) );
        $this->assertTrue( $container->has( Team_Details_Presenter::class ) );
        $this->assertTrue( $container->has( Club_Shortcode_Presenter::class ) );
        $this->assertTrue( $container->has( Team_Match_Row_Presenter::class ) );
        $this->assertTrue( $container->has( Fixture_Presenter::class ) );
        $this->assertTrue( $container->has( Results_Checker_Presenter::class ) );
        $this->assertTrue( $container->has( Matches_List_Presenter::class ) );
        $this->assertTrue( $container->has( Match_Shortcode_Presenter::class ) );
        $this->assertTrue( $container->has( Template_Renderer_Interface::class ) );
        $this->assertTrue( $container->has( Shortcode_View_Presenter_Interface::class ) );
        $this->assertTrue( $container->has( Email_Shortcode_Presenter_Interface::class ) );
    }

    public function test_container_bootstrap_boots_all_providers(): void {
        $container = Container_Bootstrap::boot();

        $this->assertTrue( $container->has( Mailer_Interface::class ) );
        $this->assertTrue( $container->has( Club_Repository_Interface::class ) );
        $this->assertTrue( $container->has( Player_Repository_Interface::class ) );
        $this->assertTrue( $container->has( Fixture_Repository_Interface::class ) );
        $this->assertTrue( $container->has( League_Repository_Interface::class ) );
        $this->assertTrue( $container->has( Tournament_Admin_Controller::class ) );
        $this->assertTrue( $container->has( Club_Presenter::class ) );
        $this->assertTrue( $container->has( Player_Presenter_Interface::class ) );
        $this->assertTrue( $container->has( Fixture_Presenter::class ) );
        $this->assertTrue( $container->has( Template_Renderer_Interface::class ) );
        $this->assertTrue( $container->has( Admin_Flash_Message_Store::class ) );
        $this->assertTrue( $container->has( Admin_Club::class ) );
        $this->assertTrue( $container->has( Admin_Competition::class ) );
        $this->assertInstanceOf(
            \Racketmanager\Services\Competition\Promotion_Relegation_Service::class,
            $container->get( Promotion_Relegation_Service_Interface::class )
        );
    }

    public function test_booted_container_resolves_moved_presentation_and_admin_keys(): void {
        $container = Container_Bootstrap::boot();

        $presentation_keys = [
            Club_Presenter::class                  => \Racketmanager\Presentation\Presenters\Club_Presenter::class,
            Player_Presenter_Interface::class                => \Racketmanager\Presentation\Presenters\Player_Presenter::class,
            Favourite_Presenter::class             => \Racketmanager\Presentation\Presenters\Favourite_Presenter::class,
            Invoice_Presenter_Interface::class               => \Racketmanager\Presentation\Presenters\Invoice_Presenter::class,
            Message_Presenter_Interface::class               => \Racketmanager\Presentation\Presenters\Message_Presenter::class,
            Notification_Presenter_Interface::class          => \Racketmanager\Presentation\Presenters\Notification_Presenter::class,
            Competition_Shortcode_Presenter::class => \Racketmanager\Presentation\Presenters\Competition_Shortcode_Presenter::class,
            Tournament_Presenter::class            => \Racketmanager\Presentation\Presenters\Tournament_Presenter::class,
            League_Archive_Presenter::class        => \Racketmanager\Presentation\Presenters\League_Archive_Presenter::class,
            League_Standings_Presenter::class      => \Racketmanager\Presentation\Presenters\League_Standings_Presenter::class,
            Order_Of_Play_Presenter::class         => \Racketmanager\Presentation\Presenters\Order_Of_Play_Presenter::class,
            Team_Details_Presenter::class          => \Racketmanager\Presentation\Presenters\Team_Details_Presenter::class,
            Club_Shortcode_Presenter::class        => \Racketmanager\Presentation\Presenters\Club_Shortcode_Presenter::class,
            Team_Match_Row_Presenter::class        => \Racketmanager\Presentation\Presenters\Team_Match_Row_Presenter::class,
            Fixture_Presenter::class               => \Racketmanager\Presentation\Presenters\Fixture_Presenter::class,
            Results_Checker_Presenter::class       => \Racketmanager\Presentation\Presenters\Results_Checker_Presenter::class,
            Matches_List_Presenter::class          => \Racketmanager\Presentation\Presenters\Matches_List_Presenter::class,
            Match_Shortcode_Presenter::class       => \Racketmanager\Presentation\Presenters\Match_Shortcode_Presenter::class,
            Template_Renderer_Interface::class     => \Racketmanager\Presentation\View\Shortcode_Template_Renderer::class,
            Shortcode_View_Presenter_Interface::class        => \Racketmanager\Presentation\Presenters\Shortcode_View_Presenter::class,
            Email_Shortcode_Presenter_Interface::class       => \Racketmanager\Presentation\Presenters\Email_Shortcode_Presenter::class,
        ];

        foreach ( $presentation_keys as $key => $class ) {
            $this->assertTrue( $container->has( $key ), $key );
            $this->assertInstanceOf( $class, $container->get( $key ), $key );
        }

        $admin_keys = [
            Admin_Flash_Message_Store::class         => \Racketmanager\Admin\Flash\Admin_Flash_Message_Store::class,
            Admin_Date_Presenter::class              => \Racketmanager\Admin\Presenters\Admin_Date_Presenter::class,
            Admin_Entry_Link_Presenter::class        => \Racketmanager\Admin\Presenters\Admin_Entry_Link_Presenter::class,
            Admin_League_Matches_Presenter::class    => \Racketmanager\Admin\Presenters\Admin_League_Matches_Presenter::class,
            Admin_Championship_Finals_Presenter::class => \Racketmanager\Admin\Presenters\Admin_Championship_Finals_Presenter::class,
            Admin_Results_Match_Presenter::class     => \Racketmanager\Admin\Presenters\Admin_Results_Match_Presenter::class,
            Admin_Competition_Page_Presenter::class  => \Racketmanager\Admin\Presenters\Admin_Competition_Page_Presenter::class,
            Admin_Plan_Presenter::class              => \Racketmanager\Admin\Presenters\Admin_Plan_Presenter::class,
            Admin_League_Schedule_Presenter::class   => \Racketmanager\Admin\Presenters\Admin_League_Schedule_Presenter::class,
            Tournament_Admin_Controller::class       => \Racketmanager\Admin\Controllers\Tournament_Admin_Controller::class,
            \Racketmanager\Admin\Admin_Page_Router::class => \Racketmanager\Admin\Admin_Page_Router::class,
            Admin::class                             => \Racketmanager\Admin::class,
            \Racketmanager\Admin\Controllers\Results_Fixtures_Tab_Handler::class => \Racketmanager\Admin\Controllers\Results_Fixtures_Tab_Handler::class,
        ];

        foreach ( $admin_keys as $key => $class ) {
            $this->assertTrue( $container->has( $key ), $key );
            $this->assertInstanceOf( $class, $container->get( $key ), $key );
        }

        $tab_handler = $container->get( \Racketmanager\Admin\Controllers\Results_Fixtures_Tab_Handler::class );
        $ref_handler = new \ReflectionClass( $tab_handler );
        $loader_prop = $ref_handler->getProperty( 'relation_loader' );
        $link_prop   = $ref_handler->getProperty( 'link_service' );
        $this->assertInstanceOf( \Racketmanager\Services\Fixture\Fixture_Relation_Loader::class, $loader_prop->getValue( $tab_handler ) );
        $this->assertInstanceOf( \Racketmanager\Application\Fixture\Ports\Fixture_Link_Service_Interface::class, $link_prop->getValue( $tab_handler ) );
    }

    public function test_competition_and_tournament_commands_are_wired_into_production_adapters(): void {
        $container = Container_Bootstrap::boot();
        $bindings = [
            Submit_Cup_Entry_Handler::class => [ Frontend_Ajax_Adapter::class, 'submit_cup_entry_handler' ],
            Submit_League_Entry_Handler::class => [ Frontend_Ajax_Adapter::class, 'submit_league_entry_handler' ],
            Submit_Tournament_Entry_Handler::class => [ Tournament_Ajax_Adapter::class, 'submit_tournament_entry_handler' ],
            Withdraw_Tournament_Entry_Handler::class => [ Tournament_Ajax_Adapter::class, 'withdraw_tournament_entry_handler' ],
            Submit_Tournament_Partner_Handler::class => [ Tournament_Ajax_Adapter::class, 'submit_tournament_partner_handler' ],
            Create_Tournament_Payment_Handler::class => [ Tournament_Ajax_Adapter::class, 'create_tournament_payment_handler' ],
            Generate_Tournament_Bracket_Handler::class => [ Draw_Action_Dispatcher::class, 'generate_tournament_bracket_handler' ],
        ];

        foreach ( $bindings as $key => [ $adapter_key, $property ] ) {
            $this->assertTrue( $container->has( $key ), $key );
            $this->assertSame( $container->get( $key ), ( new \ReflectionProperty( $container->get( $adapter_key ), $property ) )->getValue( $container->get( $adapter_key ) ), $adapter_key );
        }
        $this->assertSame(
            $container->get( Generate_Tournament_Bracket_Handler::class ),
            ( new \ReflectionProperty( $container->get( Cup_Setup_Action_Dispatcher::class ), 'generate_tournament_bracket_handler' ) )->getValue( $container->get( Cup_Setup_Action_Dispatcher::class ) )
        );
    }

    public function test_player_commands_and_queries_are_wired_into_production_adapters(): void {
        $container = Container_Bootstrap::boot();
        $bindings = [
            Update_Player_Handler::class      => [ Frontend_Ajax_Adapter::class, 'update_player_handler' ],
            Search_Players_Handler::class     => [ Frontend_Ajax_Adapter::class, 'search_players_handler' ],
            Get_Player_Details_Handler::class => [ Frontend_Ajax_Adapter::class, 'get_player_details_handler' ],
        ];

        foreach ( $bindings as $key => [ $adapter_key, $property ] ) {
            $this->assertTrue( $container->has( $key ), $key );
            $this->assertSame( $container->get( $key ), ( new \ReflectionProperty( $container->get( $adapter_key ), $property ) )->getValue( $container->get( $adapter_key ) ), $adapter_key );
        }

        $this->assertTrue( $container->has( Create_Player_Handler::class ) );
        $this->assertSame(
            $container->get( Update_Player_Handler::class ),
            ( new \ReflectionProperty( $container->get( Player_Action_Dispatcher::class ), 'update_player_handler' ) )->getValue( $container->get( Player_Action_Dispatcher::class ) )
        );
        $this->assertSame(
            $container->get( Create_Player_Handler::class ),
            ( new \ReflectionProperty( $container->get( Player_Action_Dispatcher::class ), 'create_player_handler' ) )->getValue( $container->get( Player_Action_Dispatcher::class ) )
        );
    }

    public function test_finance_commands_and_queries_are_wired_into_production_adapters(): void {
        $container = Container_Bootstrap::boot();
        $bindings = [
            Set_Purchase_Order_Handler::class        => [ Finance_Ajax_Adapter::class, 'set_purchase_order_handler' ],
            Get_Purchase_Order_Handler::class        => [ Finance_Ajax_Adapter::class, 'get_purchase_order_handler' ],
            Shortcode_View_Presenter_Interface::class          => [ Finance_Ajax_Adapter::class, 'view_presenter' ],
            Generate_Charge_Invoices_Handler::class  => [ Finance_Charge_Action_Dispatcher::class, 'generate_charge_invoices_handler' ],
            Action_Invoice_Handler::class            => [ Finance_Invoice_Action_Dispatcher::class, 'action_invoice_handler' ],
        ];

        foreach ( $bindings as $key => [ $adapter_key, $property ] ) {
            $this->assertTrue( $container->has( $key ), $key );
            $this->assertSame(
                $container->get( $key ),
                ( new \ReflectionProperty( $container->get( $adapter_key ), $property ) )->getValue( $container->get( $adapter_key ) ),
                $adapter_key
            );
        }
    }

    public function test_last_5_handler_is_wired_with_fixture_presenter(): void {
        $container = Container_Bootstrap::boot();
        $adapter = $container->get( League_Shortcode_Adapter::class );

        $this->assertInstanceOf( \Racketmanager\Infrastructure\Wordpress\Shortcodes\League_Shortcode_Adapter::class, $adapter );
        $this->assertSame(
            $container->get( Fixture_Presenter::class ),
            ( new \ReflectionProperty( \Racketmanager\Infrastructure\Wordpress\Shortcodes\League_Shortcode_Adapter::class, 'fixture_presenter' ) )->getValue( $adapter )
        );
    }

    public function test_providers_wire_domain_event_dispatcher_to_services(): void {
        $container = Container_Bootstrap::boot();

        $dispatcher = $container->get( Domain_Event_Dispatcher_Interface::class );
        $this->assertInstanceOf( \Racketmanager\Domain\Events\Domain_Event_Dispatcher_Interface::class, $dispatcher );

        $season_service = $container->get( Competition_Season_Service_Interface::class );
        $ref_season     = new \ReflectionProperty( \Racketmanager\Services\Competition\Competition_Season_Service::class, 'event_dispatcher' );
        $this->assertSame( $dispatcher, $ref_season->getValue( $season_service ) );

        $reg_service = $container->get( Registration_Service_Interface::class );
        $ref_reg     = new \ReflectionProperty( \Racketmanager\Services\Registration_Service::class, 'event_dispatcher' );
        $this->assertSame( $dispatcher, $ref_reg->getValue( $reg_service ) );

        $fixture_finalization = $container->get( Fixture_Finalization_Service::class );
        $ref_fixture          = new \ReflectionProperty( \Racketmanager\Services\Fixture\Fixture_Finalization_Service::class, 'event_dispatcher' );
        $this->assertSame( $dispatcher, $ref_fixture->getValue( $fixture_finalization ) );

        $maintenance_service = $container->get( \Racketmanager\Application\Fixture\Ports\Fixture_Maintenance_Service_Interface::class );
        $ref_maintenance     = new \ReflectionProperty( \Racketmanager\Services\Fixture\Fixture_Maintenance_Service::class, 'event_dispatcher' );
        $this->assertSame( $dispatcher, $ref_maintenance->getValue( $maintenance_service ) );

        $result_service = $container->get( \Racketmanager\Services\Result_Service::class );
        $ref_result     = new \ReflectionProperty( \Racketmanager\Services\Result_Service::class, 'event_dispatcher' );
        $this->assertSame( $dispatcher, $ref_result->getValue( $result_service ) );

        $finance_service = $container->get( \Racketmanager\Application\Ports\Invoice_Query_Service_Interface::class );
        $ref_finance     = new \ReflectionProperty( \Racketmanager\Services\Finance_Service::class, 'event_dispatcher' );
        $this->assertSame( $dispatcher, $ref_finance->getValue( $finance_service ) );

        $tournament_entry_repo = $container->get( \Racketmanager\Domain\Tournament\Ports\Tournament_Entry_Repository_Interface::class );
        $ref_tournament_entry  = new \ReflectionProperty( \Racketmanager\Repositories\Tournament_Entry_Repository::class, 'dispatcher' );
        $this->assertSame( $dispatcher, $ref_tournament_entry->getValue( $tournament_entry_repo ) );

        $invoice_repo = $container->get( \Racketmanager\Domain\Finance\Ports\Invoice_Repository_Interface::class );
        $ref_invoice  = new \ReflectionProperty( \Racketmanager\Repositories\Invoice_Repository::class, 'dispatcher' );
        $this->assertSame( $dispatcher, $ref_invoice->getValue( $invoice_repo ) );

        $fixture_repo = $container->get( \Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface::class );
        $ref_fixture  = new \ReflectionProperty( \Racketmanager\Repositories\Fixture_Repository::class, 'dispatcher' );
        $this->assertSame( $dispatcher, $ref_fixture->getValue( $fixture_repo ) );
    }

    public function test_container_boot_wires_shared_league_query_service_for_five_consumers(): void {
        $container = Container_Bootstrap::boot();

        $shared_service = $container->get( League_Query_Service::class );
        $this->assertInstanceOf( \Racketmanager\Services\Competition\League_Query_Service::class, $shared_service );

        $consumers = [
            $container->get( Standings_Service_Interface::class ),
            $container->get( Knockout_Progression_Service::class ),
            $container->get( League_Service_Interface::class ),
            $container->get( League_Schedule_Service_Interface::class ),
        ];

        $players_handler = $container->get( Get_League_Players_Handler::class );
        $this->assertSame( $shared_service, ( new \ReflectionProperty( $players_handler, 'league_team_queries' ) )->getValue( $players_handler ) );
        $this->assertSame( $shared_service, ( new \ReflectionProperty( $players_handler, 'league_view_state' ) )->getValue( $players_handler ) );
        $this->assertSame( $shared_service, $container->get( \Racketmanager\Application\League\Ports\League_Match_Query_Interface::class ) );
        $this->assertSame( $shared_service, $container->get( \Racketmanager\Application\League\Ports\League_Team_Query_Interface::class ) );
        $this->assertSame( $shared_service, $container->get( \Racketmanager\Application\League\Ports\League_View_State_Interface::class ) );

        foreach ( $consumers as $consumer ) {
            $ref = new \ReflectionClass( $consumer );
            $method = $ref->getMethod( 'league_query' );
            $resolved_service = $method->invoke( $consumer );
            $this->assertSame( $shared_service, $resolved_service );
        }
    }

    public function test_competition_provider_wires_competition_schedule_service(): void {
        $container = Container_Bootstrap::boot();

        $this->assertTrue( $container->has( Competition_Scheduler::class ) );
        $this->assertTrue( $container->has( Competition_Schedule_Service::class ) );

        $scheduler = $container->get( Competition_Scheduler::class );
        $this->assertInstanceOf( \Racketmanager\Domain\Competition\Scheduling\Competition_Scheduler::class, $scheduler );

        $service = $container->get( Competition_Schedule_Service::class );
        $this->assertInstanceOf( \Racketmanager\Services\Competition\Competition_Schedule_Service::class, $service );
        $this->assertSame( $scheduler, ( new \ReflectionProperty( $service, 'scheduler' ) )->getValue( $service ) );
        $this->assertSame( $container->get( Fixture_Service_Interface::class ), ( new \ReflectionProperty( $service, 'fixture_service' ) )->getValue( $service ) );
        $this->assertSame( $container->get( League_Query_Service::class ), ( new \ReflectionProperty( $service, 'league_query_service' ) )->getValue( $service ) );
        $this->assertSame( $container->get( \Racketmanager\Services\Competition\Event_Query_Service::class ), ( new \ReflectionProperty( $service, 'event_query_service' ) )->getValue( $service ) );
    }

    public function test_admin_provider_wires_league_schedule_service_to_competition_schedule_service(): void {
        $container = Container_Bootstrap::boot();

        $service = $container->get( League_Schedule_Service::class );
        $this->assertInstanceOf( \Racketmanager\Services\Admin\League\League_Schedule_Service::class, $service );
        $this->assertSame( $container->get( Competition_Schedule_Service::class ), ( new \ReflectionProperty( $service, 'competition_schedule_service' ) )->getValue( $service ) );
        $this->assertSame( $container->get( Event_Repository_Interface::class ), ( new \ReflectionProperty( $service, 'event_repository' ) )->getValue( $service ) );
        $this->assertSame( $container->get( League_Team_Repository_Interface::class ), ( new \ReflectionProperty( $service, 'league_team_repository' ) )->getValue( $service ) );
        $this->assertSame( $container->get( League_Query_Service::class ), ( new \ReflectionProperty( $service, 'league_query_service' ) )->getValue( $service ) );
    }

    public function test_fixture_service_provider_wires_fixture_details_assembler_and_handler(): void {
        $container = Container_Bootstrap::boot();

        $this->assertTrue( $container->has( Fixture_Details_Assembler::class ) );
        $this->assertTrue( $container->has( \Racketmanager\Application\Fixture\Services\Fixture_Details_Assembler::class ) );
        $this->assertTrue( $container->has( Get_Fixture_Details_Handler::class ) );
        $this->assertTrue( $container->has( \Racketmanager\Application\Fixture\Queries\Get_Fixture_Details_Handler::class ) );

        $service = $container->get( Fixture_Details_Assembler::class );
        $this->assertInstanceOf( \Racketmanager\Application\Fixture\Services\Fixture_Details_Assembler::class, $service );

        $handler = $container->get( Get_Fixture_Details_Handler::class );
        $this->assertInstanceOf( \Racketmanager\Application\Fixture\Queries\Get_Fixture_Details_Handler::class, $handler );
    }

    public function test_container_boot_wires_rest_account_and_export_adapters(): void {
        $container = Container_Bootstrap::boot();

        $rest_adapter = $container->get( Rest_Controller_Adapter::class );
        $this->assertInstanceOf( \Racketmanager\Infrastructure\Wordpress\Rest\Rest_Controller_Adapter::class, $rest_adapter );
        $this->assertSame(
            $container->get( League_Repository_Interface::class ),
            ( new \ReflectionProperty( $rest_adapter, 'league_repository' ) )->getValue( $rest_adapter )
        );
        $this->assertSame(
            $container->get( Team_Repository_Interface::class ),
            ( new \ReflectionProperty( $rest_adapter, 'team_repository' ) )->getValue( $rest_adapter )
        );
        $this->assertSame(
            $container->get( Competition_Service::class ),
            ( new \ReflectionProperty( $rest_adapter, 'competition_service' ) )->getValue( $rest_adapter )
        );

        $account_adapter = $container->get( Account_Ajax_Adapter::class );
        $this->assertInstanceOf( \Racketmanager\Infrastructure\Wordpress\Ajax\Account_Ajax_Adapter::class, $account_adapter );
        $this->assertSame(
            $container->get( Option_Service::class ),
            ( new \ReflectionProperty( $account_adapter, 'option_service' ) )->getValue( $account_adapter )
        );

        $export_adapter = $container->get( Export_Delivery_Adapter::class );
        $this->assertInstanceOf( \Racketmanager\Infrastructure\Wordpress\Export\Export_Delivery_Adapter::class, $export_adapter );
    }

    public function test_player_and_registration_ports_resolve_from_container(): void {
        $container = Container_Bootstrap::boot();

        $this->assertInstanceOf(
            \Racketmanager\Services\Player_Service::class,
            $container->get( \Racketmanager\Application\Player\Ports\Player_Reader_Interface::class )
        );
        $this->assertInstanceOf(
            \Racketmanager\Services\Player_Stats_Service::class,
            $container->get( \Racketmanager\Application\Player\Ports\Player_Stats_Service_Interface::class )
        );
        $this->assertInstanceOf(
            \Racketmanager\Services\Player_Query_Service::class,
            $container->get( \Racketmanager\Application\Player\Ports\Player_Query_Service_Interface::class )
        );
        $this->assertInstanceOf(
            \Racketmanager\Services\Registration_Service::class,
            $container->get( \Racketmanager\Application\Player\Ports\Registration_Service_Interface::class )
        );
    }

    public function test_send_tournament_payment_receipt_email_handler_resolves_with_charge_and_tournament_repositories(): void {
        $container = Container_Bootstrap::boot();

        $this->assertTrue( $container->has( \Racketmanager\Application\Tournament\Notifications\Send_Tournament_Payment_Receipt_Email_Handler::class ) );

        $handler = $container->get( \Racketmanager\Application\Tournament\Notifications\Send_Tournament_Payment_Receipt_Email_Handler::class );
        $this->assertInstanceOf( \Racketmanager\Application\Tournament\Notifications\Send_Tournament_Payment_Receipt_Email_Handler::class, $handler );

        $ref = new \ReflectionClass( $handler );
        $charge_repo_prop = $ref->getProperty( 'charge_repository' );
        $tourn_repo_prop  = $ref->getProperty( 'tournament_repository' );

        $this->assertInstanceOf( \Racketmanager\Domain\Finance\Ports\Charge_Repository_Interface::class, $charge_repo_prop->getValue( $handler ) );
        $this->assertInstanceOf( \Racketmanager\Domain\Tournament\Ports\Tournament_Repository_Interface::class, $tourn_repo_prop->getValue( $handler ) );
    }

    public function test_admin_screens_provider_wires_admin_league_schedule_presenter_with_and_without_url_resolver(): void {
        $provider = new \Racketmanager\Admin\Admin_Screens_Service_Provider();

        // 1. Container without Manage_Url_Resolver_Interface
        $container_without_resolver = new \Racketmanager\Services\Container\Simple_Container();
        $provider->register( $container_without_resolver );

        $this->assertTrue( $container_without_resolver->has( Admin_League_Schedule_Presenter::class ) );
        $presenter_without = $container_without_resolver->get( Admin_League_Schedule_Presenter::class );
        $this->assertInstanceOf( Admin_League_Schedule_Presenter::class, $presenter_without );

        $ref_without = new \ReflectionClass( $presenter_without );
        $resolver_prop_without = $ref_without->getProperty( 'url_resolver' );
        $this->assertNull( $resolver_prop_without->getValue( $presenter_without ) );

        // 2. Container with Manage_Url_Resolver_Interface
        $container_with_resolver = new \Racketmanager\Services\Container\Simple_Container();
        $mock_resolver = $this->createStub( \Racketmanager\Application\Ports\Manage_Url_Resolver_Interface::class );
        $container_with_resolver->set( \Racketmanager\Application\Ports\Manage_Url_Resolver_Interface::class, fn() => $mock_resolver );
        $provider->register( $container_with_resolver );

        $this->assertTrue( $container_with_resolver->has( Admin_League_Schedule_Presenter::class ) );
        $presenter_with = $container_with_resolver->get( Admin_League_Schedule_Presenter::class );
        $this->assertInstanceOf( Admin_League_Schedule_Presenter::class, $presenter_with );

        $ref_with = new \ReflectionClass( $presenter_with );
        $resolver_prop_with = $ref_with->getProperty( 'url_resolver' );
        $this->assertSame( $mock_resolver, $resolver_prop_with->getValue( $presenter_with ) );
    }

    public function test_upgrade_admin_controller_resolves_runner_and_options(): void {
        $container = new Simple_Container();
        $core_provider = new Core_Service_Provider();
        $core_provider->register( $container );
        $admin_provider = new Admin_Service_Provider();
        $admin_provider->register( $container );
        $screens_provider = new Admin_Screens_Service_Provider();
        $screens_provider->register( $container );
        $container->set( \Racketmanager\Services\Club_Service::class, $this->createStub( \Racketmanager\Services\Club_Service::class ) );

        $controller = $container->get( Upgrade_Admin_Controller::class );
        $this->assertSame(
            $container->get( \Racketmanager\Infrastructure\Wordpress\Options\Option_Service::class ),
            ( new \ReflectionProperty( $controller, 'option_service' ) )->getValue( $controller )
        );
        $runner = $container->get( \Racketmanager\Application\Admin\Ports\Database_Upgrade_Runner_Interface::class );
        $this->assertInstanceOf( \Racketmanager\Infrastructure\Wordpress\Admin\Database_Upgrade_Runner::class, $runner );
    }
}
