<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Admin;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Admin\Ports\Controller_Locator_Interface;
use Racketmanager\Infrastructure\Wordpress\Admin\Container_Controller_Locator;
use Racketmanager\Services\Container\Simple_Container;
use stdClass;

final class Container_Controller_Locator_Test extends TestCase {

    public function test_implements_controller_locator_interface(): void {
        $container = new Simple_Container();
        $locator   = new Container_Controller_Locator( $container );

        self::assertInstanceOf( Controller_Locator_Interface::class, $locator );
    }

    public function test_defers_factory_invocation_until_get_called(): void {
        $container = new Simple_Container();
        $invoked   = false;

        $container->set(
            'Test_Service',
            function () use ( &$invoked ) {
                $invoked = true;
                return new stdClass();
            }
        );

        $locator = new Container_Controller_Locator( $container );
        self::assertFalse( $invoked, 'Factory should not be invoked upon locator construction.' );

        $resolved = $locator->get( 'Test_Service' );
        self::assertTrue( $invoked, 'Factory should be invoked when get() is called.' );
        self::assertInstanceOf( stdClass::class, $resolved );
    }

    public function test_repeated_get_returns_same_instance_as_container(): void {
        $container = new Simple_Container();
        $container->set( 'Test_Service', fn() => new stdClass() );

        $locator   = new Container_Controller_Locator( $container );
        $instance1 = $locator->get( 'Test_Service' );
        $instance2 = $locator->get( 'Test_Service' );

        self::assertSame( $instance1, $instance2 );
        self::assertSame( $instance1, $container->get( 'Test_Service' ) );
    }
}
