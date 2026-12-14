<?php
declare(strict_types=1);

namespace Racketmanager\Tests\Unit\Services\Container;

use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Racketmanager\Application\Ports\Site_Info_Interface;
use Racketmanager\Infrastructure\Wordpress\Options\Option_Service;
use Racketmanager\Presentation\Presenters\Email_Shortcode_Presenter;
use Racketmanager\Presentation\Presenters\Notification_Presenter;
use Racketmanager\Services\Container\Container_Bootstrap;
use Racketmanager\Services\Container\Simple_Container;
use Racketmanager\Services\Fixture\Fixture_Permission_Service;
use Racketmanager\Services\Seo\Page_Title_Service;

final class Site_Info_Wiring_Test extends TestCase {
    private function boot(): Simple_Container {
        $port = $this->createStub( Option_Service::class );
        $port->method( 'get_site_name' )->willReturn( 'Port Site' );
        $port->method( 'get_site_url' )->willReturn( 'https://port.test' );

        $concrete = $this->createStub( Option_Service::class );
        $concrete->method( 'get_site_name' )->willReturn( 'Concrete Site' );
        $concrete->method( 'get_site_url' )->willReturn( 'https://concrete.test' );
        $concrete->method( 'get_options' )->willReturn( [ 'rosters' => [ 'x' => 1 ] ] );

        $container = Container_Bootstrap::boot();
        // Port first: setting an alias id also overwrites its target and drops the alias.
        $container->set( Site_Info_Interface::class, static fn() => $port );
        $container->set( Option_Service::class, static fn() => $concrete );
        return $container;
    }

    private function prop( object $object, string $name ): mixed {
        return ( new ReflectionProperty( $object, $name ) )->getValue( $object );
    }

    public function test_page_title_service_gets_port_site_name(): void {
        $service = $this->boot()->get( Page_Title_Service::class );
        self::assertSame( 'Port Site', $this->prop( $service, 'site_name' ) );
    }

    public function test_presenters_get_port_site_url_and_name(): void {
        $container = $this->boot();
        foreach ( [ Notification_Presenter::class, Email_Shortcode_Presenter::class ] as $class ) {
            $presenter = $container->get( $class );
            self::assertSame( 'https://port.test', $this->prop( $presenter, 'site_url' ), $class );
            self::assertSame( 'Port Site', $this->prop( $presenter, 'site_name' ), $class );
        }
    }

    public function test_fixture_permission_service_gets_option_service_options(): void {
        $service = $this->boot()->get( Fixture_Permission_Service::class );
        self::assertSame( [ 'rosters' => [ 'x' => 1 ] ], $this->prop( $service, 'options' ) );
    }
}
