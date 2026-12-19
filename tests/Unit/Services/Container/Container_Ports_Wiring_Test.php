<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Services\Container;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Admin\Commands\Competition_Season_Handler;
use Racketmanager\Application\Admin\Ports\Admin_Message_Service_Interface;
use Racketmanager\Application\Competition\Ports\Season_Service_Interface;
use Racketmanager\Services\Admin\Admin_Message_Service;
use Racketmanager\Services\Season_Service;
use Racketmanager\Application\Competition\Ports\Competition_Season_Config_Validator_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Entry_Service_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Season_Service_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Event_Removal_Interface;
use Racketmanager\Services\Competition\Event_Query_Service;
use Racketmanager\Application\Finance\Commands\Update_Payment_Handler;
use Racketmanager\Application\Ports\Competition_Config_Validator_Factory_Interface;
use Racketmanager\Application\Ports\Charge_Service_Interface;
use Racketmanager\Application\Ports\Invoice_Query_Service_Interface;
use Racketmanager\Application\Ports\Invoice_Command_Service_Interface;
use Racketmanager\Application\Ports\Payment_Service_Interface;
use Racketmanager\Application\Ports\Settings_Service_Interface;
use Racketmanager\Services\Competition\Competition_Season_Service;
use Racketmanager\Services\Competition_Entry_Service;
use Racketmanager\Services\Competition_Service;
use Racketmanager\Services\Container\Container_Bootstrap;
use Racketmanager\Services\Finance_Service;
use Racketmanager\Services\Settings_Service;
use Racketmanager\Services\Tournament_Service;
use Racketmanager\Services\Validator\Competition_Config_Validator_Factory;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;
use wpdb;

final class Container_Ports_Wiring_Test extends TestCase {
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

    public function test_container_resolves_season_and_admin_message_ports(): void {
        $container = Container_Bootstrap::boot();

        self::assertInstanceOf( Season_Service::class, $container->get( Season_Service_Interface::class ) );
        self::assertInstanceOf( Admin_Message_Service::class, $container->get( Admin_Message_Service_Interface::class ) );
    }

    public function test_container_resolves_admin_support_service_ports(): void {
        $container = Container_Bootstrap::boot();

        foreach ( array(
            \Racketmanager\Application\Fixture\Ports\Fixture_Relation_Loader_Interface::class => \Racketmanager\Services\Fixture\Fixture_Relation_Loader::class,
            \Racketmanager\Application\Tournament\Ports\Championship_Manager_Interface::class => \Racketmanager\Services\Championship_Manager::class,
            \Racketmanager\Application\League\Ports\League_Team_Admin_Service_Interface::class => \Racketmanager\Services\Admin\League_Team_Admin_Service::class,
            \Racketmanager\Application\Tournament\Ports\Tournament_Fixtures_Admin_Service_Interface::class => \Racketmanager\Services\Admin\Tournament\Tournament_Fixtures_Admin_Service::class,
        ) as $port => $concrete ) {
            self::assertInstanceOf( $concrete, $container->get( $port ) );
            self::assertSame( $container->get( $concrete ), $container->get( $port ) );
        }
    }

    public function test_container_resolves_admin_action_dispatcher_ports(): void {
        $container = Container_Bootstrap::boot();

        foreach ( glob( dirname( __DIR__, 4 ) . '/src/php/Application/Admin/Ports/*_Action_Dispatcher_Interface.php' ) as $file ) {
            $port = 'Racketmanager\\Application\\Admin\\Ports\\' . basename( $file, '.php' );
            $implementation = $container->get( $port );
            self::assertInstanceOf( $port, $implementation );
            $dispatcher_files = glob( dirname( __DIR__, 4 ) . '/src/php/Services/Admin/*/' . substr( basename( $file, '.php' ), 0, -strlen( '_Interface' ) ) . '.php' );
            self::assertCount( 1, $dispatcher_files );
            $concrete = 'Racketmanager\\Services\\Admin\\' . basename( dirname( $dispatcher_files[0] ) ) . '\\' . basename( $dispatcher_files[0], '.php' );
            self::assertSame( $implementation, $container->get( $concrete ) );
        }
    }

    public function test_container_resolves_narrow_finance_ports_to_the_finance_service(): void {
        $container = Container_Bootstrap::boot();
        $finance   = $container->get( Finance_Service::class );

        self::assertInstanceOf( Finance_Service::class, $finance );
        foreach ( [ Invoice_Query_Service_Interface::class, Invoice_Command_Service_Interface::class, Charge_Service_Interface::class, Payment_Service_Interface::class ] as $port ) {
            $resolved = $container->get( $port );
            self::assertInstanceOf( $port, $resolved );
            self::assertSame( $finance, $resolved );
        }
    }

    public function test_container_resolves_finance_and_settings_service_interfaces(): void {
        $container = Container_Bootstrap::boot();

        self::assertTrue( $container->has( Invoice_Query_Service_Interface::class ) );
        $finance_service = $container->get( Invoice_Query_Service_Interface::class );
        self::assertInstanceOf( Invoice_Query_Service_Interface::class, $finance_service );
        self::assertInstanceOf( Finance_Service::class, $finance_service );
        self::assertSame( $finance_service, $container->get( Invoice_Query_Service_Interface::class ) );

        self::assertTrue( $container->has( Settings_Service_Interface::class ) );
        $settings_service = $container->get( Settings_Service_Interface::class );
        self::assertInstanceOf( Settings_Service_Interface::class, $settings_service );
        self::assertInstanceOf( Settings_Service::class, $settings_service );
        self::assertSame( $settings_service, $container->get( Settings_Service_Interface::class ) );
    }

    public function test_container_resolves_competition_config_validator_factory_and_update_payment_handler(): void {
        $container = Container_Bootstrap::boot();

        self::assertTrue( $container->has( Competition_Config_Validator_Factory_Interface::class ) );
        $factory = $container->get( Competition_Config_Validator_Factory_Interface::class );
        self::assertInstanceOf( Competition_Config_Validator_Factory_Interface::class, $factory );
        self::assertInstanceOf( Competition_Config_Validator_Factory::class, $factory );

        $validator = $factory->create();
        self::assertInstanceOf( Competition_Season_Config_Validator_Interface::class, $validator );

        self::assertTrue( $container->has( Update_Payment_Handler::class ) );
        $handler = $container->get( Update_Payment_Handler::class );
        self::assertInstanceOf( Update_Payment_Handler::class, $handler );
    }

    public function test_container_resolves_competition_season_handler_with_injected_dependencies(): void {
        $container = Container_Bootstrap::boot();

        self::assertTrue( $container->has( Competition_Season_Handler::class ) );
        $handler = $container->get( Competition_Season_Handler::class );
        self::assertInstanceOf( Competition_Season_Handler::class, $handler );
    }

    public function test_container_resolves_tournament_service_singleton(): void {
        $container = Container_Bootstrap::boot();

        self::assertTrue( $container->has( Tournament_Service::class ) );
        $tournament_service = $container->get( Tournament_Service::class );
        self::assertInstanceOf( Tournament_Service::class, $tournament_service );
        self::assertSame( $tournament_service, $container->get( Tournament_Service::class ) );
    }

    public function test_container_resolves_competition_ports_wiring(): void {
        $container = Container_Bootstrap::boot();

        self::assertTrue( $container->has( Competition_Event_Removal_Interface::class ) );
        $competition_service = $container->get( Competition_Event_Removal_Interface::class );
        self::assertInstanceOf( Competition_Event_Removal_Interface::class, $competition_service );
        self::assertInstanceOf( Competition_Service::class, $competition_service );
        self::assertSame( $competition_service, $container->get( Competition_Service::class ) );
        self::assertSame( $competition_service, $container->get( Competition_Event_Removal_Interface::class ) );

        self::assertTrue( $container->has( Competition_Season_Service_Interface::class ) );
        $season_service = $container->get( Competition_Season_Service_Interface::class );
        self::assertInstanceOf( Competition_Season_Service_Interface::class, $season_service );
        self::assertInstanceOf( Competition_Season_Service::class, $season_service );
        self::assertSame( $season_service, $container->get( Competition_Season_Service::class ) );
        self::assertSame( $season_service, $container->get( Competition_Season_Service_Interface::class ) );

        self::assertTrue( $container->has( Event_Query_Service::class ) );
        $event_query_service = $container->get( Event_Query_Service::class );
        self::assertInstanceOf( Event_Query_Service::class, $event_query_service );
        self::assertInstanceOf( Event_Query_Service::class, $event_query_service );
        self::assertSame( $event_query_service, $container->get( Event_Query_Service::class ) );
        self::assertSame( $event_query_service, $container->get( Event_Query_Service::class ) );

        self::assertTrue( $container->has( Competition_Entry_Service_Interface::class ) );
        $entry_service = $container->get( Competition_Entry_Service_Interface::class );
        self::assertInstanceOf( Competition_Entry_Service_Interface::class, $entry_service );
        self::assertInstanceOf( Competition_Entry_Service::class, $entry_service );
        self::assertSame( $entry_service, $container->get( Competition_Entry_Service::class ) );
        self::assertSame( $entry_service, $container->get( Competition_Entry_Service_Interface::class ) );
    }

    public function test_container_resolves_controller_locator_and_screens(): void {
        $container = Container_Bootstrap::boot();

        self::assertTrue( $container->has( \Racketmanager\Application\Admin\Ports\Controller_Locator_Interface::class ) );
        $locator = $container->get( \Racketmanager\Application\Admin\Ports\Controller_Locator_Interface::class );
        self::assertInstanceOf( \Racketmanager\Application\Admin\Ports\Controller_Locator_Interface::class, $locator );
        self::assertInstanceOf( \Racketmanager\Infrastructure\Wordpress\Admin\Container_Controller_Locator::class, $locator );

        self::assertInstanceOf( \Racketmanager\Admin\Admin_Page_Router::class, $container->get( \Racketmanager\Admin\Admin_Page_Router::class ) );
        self::assertInstanceOf( \Racketmanager\Admin\Admin_Championship::class, $container->get( \Racketmanager\Admin\Admin_Championship::class ) );
        self::assertInstanceOf( \Racketmanager\Admin\Admin_Club::class, $container->get( \Racketmanager\Admin\Admin_Club::class ) );
        self::assertInstanceOf( \Racketmanager\Admin\Admin_Competition::class, $container->get( \Racketmanager\Admin\Admin_Competition::class ) );
        self::assertInstanceOf( \Racketmanager\Admin\Admin_Event::class, $container->get( \Racketmanager\Admin\Admin_Event::class ) );
        self::assertInstanceOf( \Racketmanager\Admin\Admin_Finances::class, $container->get( \Racketmanager\Admin\Admin_Finances::class ) );
        self::assertInstanceOf( \Racketmanager\Admin\Admin_Player::class, $container->get( \Racketmanager\Admin\Admin_Player::class ) );
    }
}
