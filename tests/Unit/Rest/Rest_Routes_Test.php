<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Rest;

use Racketmanager\Application\Player\Ports\Registration_Service_Interface;
use Racketmanager\Application\Ports\Charge_Service_Interface;
use Racketmanager\Application\Ports\Invoice_Command_Service_Interface;
use Racketmanager\Application\Ports\Invoice_Query_Service_Interface;
use Racketmanager\Application\Ports\Payment_Service_Interface;
use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Export\Ports\Data_Exporter_Interface;
use Racketmanager\Infrastructure\Wordpress\Rest\Rest_Controller_Adapter;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Domain\Fixture\Ports\Rubber_Repository_Interface;
use Racketmanager\Infrastructure\Wordpress\Rest\Rest_Routes;
use Racketmanager\Services\Club_Service;
use Racketmanager\Services\Competition_Service;
use Racketmanager\Services\Competition\League_Query_Service;
use Racketmanager\Services\Container\Simple_Container;
use Racketmanager\Services\Export\Export_Service;
use Racketmanager\Services\Finance_Service;
use Racketmanager\Services\Player_Service;
use Racketmanager\Services\Registration_Service;
use Racketmanager\Services\Season_Service;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;

require_once __DIR__ . '/../../wp-stubs.php';

final class Rest_Routes_Test extends TestCase {
    use Manages_Wordpress_Globals;

    private Simple_Container $container;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();

        $container = new Simple_Container();
        $container->set( Competition_Service::class, fn() => $this->createStub( Competition_Service::class ) );
        $container->set( Club_Service::class, fn() => $this->createStub( Club_Service::class ) );
        $container->set( Season_Service::class, fn() => $this->createStub( Season_Service::class ) );
        $container->set( Player_Service::class, fn() => $this->createStub( Player_Service::class ) );
        $container->set( Registration_Service_Interface::class, fn() => $this->createStub( Registration_Service::class ) );
        $container->set( Finance_Service::class, fn() => $this->createStub( Finance_Service::class ) );
        $container->alias( Invoice_Query_Service_Interface::class, Finance_Service::class );
        $container->alias( Invoice_Command_Service_Interface::class, Finance_Service::class );
        $container->alias( Charge_Service_Interface::class, Finance_Service::class );
        $container->alias( Payment_Service_Interface::class, Finance_Service::class );
        $container->set( Rest_Controller_Adapter::class, fn() => $this->createStub( Rest_Controller_Adapter::class ) );
        $container->set( Data_Exporter_Interface::class, fn() => $this->createStub( Export_Service::class ) );
        $event_repository = $this->createStub( Event_Repository_Interface::class );
        $event_repository->method( 'find_all' )->willReturn( [] );
        $container->set( Event_Repository_Interface::class, $event_repository );
        $league_repository = $this->createStub( League_Repository_Interface::class );
        $league_repository->method( 'find_all' )->willReturn( [] );
        $container->set( League_Repository_Interface::class, $league_repository );
        $container->set(
            League_Query_Service::class,
            new League_Query_Service(
                $this->createStub( League_Repository_Interface::class ),
                $this->createStub( Fixture_Repository_Interface::class ),
                $this->createStub( Rubber_Repository_Interface::class )
            )
        );

        $this->container = $container;
        $GLOBALS['wp_stubs_registered_rest_routes'] = [];
    }

    protected function tearDown(): void {
        $this->restore_globals();
        parent::tearDown();
    }

    public function test_constructor_registers_rest_api_init_action(): void {
        $routes = new Rest_Routes( $this->container );

        self::assertNotFalse( has_action( 'rest_api_init', [ $routes, 'register_rest_routes' ] ) );
    }

    public function test_register_rest_routes_registers_all_endpoints(): void {
        $routes = new Rest_Routes( $this->container );
        $routes->register_rest_routes();

        $registered = $GLOBALS['wp_stubs_registered_rest_routes']['racketmanager/v1'] ?? [];

        self::assertArrayHasKey( '/standings', $registered );
        self::assertArrayHasKey( '/stripe', $registered );
        self::assertArrayHasKey( '/export/calendar', $registered );
        self::assertArrayHasKey( '/export/results', $registered );
        self::assertArrayHasKey( '/export/fixtures', $registered );
    }

    public function test_stripe_route_accepts_post_only(): void {
        $routes = new Rest_Routes( $this->container );
        $routes->register_rest_routes();

        $registered = $GLOBALS['wp_stubs_registered_rest_routes']['racketmanager/v1']['/stripe'] ?? [];

        self::assertCount( 1, $registered );
        self::assertSame( \WP_REST_Server::CREATABLE, $registered[0]['methods'] );
    }
}
