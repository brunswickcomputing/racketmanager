<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress;

use PHPUnit\Framework\TestCase;
use Racketmanager\Infrastructure\Wordpress\Messages\League_Mode_Lookup;
use Racketmanager\Infrastructure\Wordpress\Messages\Point_Format_Lookup;
use Racketmanager\Infrastructure\Wordpress\Messages\Sport_Lookup;
use Racketmanager\Application\Finance\Listeners\Invoice_Issued_Listener;
use Racketmanager\Application\Ports\Event_Dispatcher_Interface;
use Racketmanager\Application\Ports\Filter_Gateway_Interface;
use Racketmanager\Domain\Finance\Events\Invoice_Issued_Event;
use Racketmanager\Infrastructure\Wordpress\Wp_Event_Dispatcher;
use Racketmanager\Infrastructure\Wordpress\Wp_Filter_Gateway;

require_once dirname( __DIR__, 3 ) . '/wp-stubs.php';

final class Wp_Hook_Adapters_Test extends TestCase {

    protected function tearDown(): void {
        unset( $GLOBALS['wp_stubs_do_action_callback'], $GLOBALS['wp_stubs_added_filters']['test_hook'] );
        parent::tearDown();
    }

    public function test_dispatcher_forwards_hook_and_arguments_to_do_action(): void {
        $records = [];
        $GLOBALS['wp_stubs_do_action_callback'] = static function ( string $tag, ...$args ) use ( &$records ): void {
            $records[] = [ $tag, $args ];
        };

        ( new Wp_Event_Dispatcher() )->dispatch_action( 'some_hook', 1, 'two', [ 3 ] );

        $this->assertSame( [ [ 'some_hook', [ 1, 'two', [ 3 ] ] ] ], $records );
    }

    public function test_filter_gateway_applies_registered_filter_with_extra_arguments(): void {
        $GLOBALS['wp_stubs_added_filters']['test_hook'][] = [
            'callback'      => static fn( string $value, string $extra ): string => $value . $extra,
            'accepted_args' => 2,
        ];

        $this->assertSame( 'ab', ( new Wp_Filter_Gateway() )->apply( 'test_hook', 'a', 'b' ) );
    }

    public function test_listener_dispatches_expected_hook_and_arguments_through_port(): void {
        $dispatcher = $this->createMock( Event_Dispatcher_Interface::class );
        $dispatcher->expects( $this->once() )
            ->method( 'dispatch_action' )
            ->with( 'racketmanager_invoice_issued', 7, 70, 3, 'tournament', '12.50', 'GBP' );

        ( new Invoice_Issued_Listener( $dispatcher ) )(
            new Invoice_Issued_Event( 7, 70, 3, 'tournament', '12.50', 'GBP', new \DateTimeImmutable( '2026-01-15 10:00:00' ) )
        );
    }

    public function test_lookups_use_filter_port_with_expected_hook_names(): void {
        $gateway = $this->createStub( Filter_Gateway_Interface::class );
        $hooks   = [];
        $gateway->method( 'apply' )->willReturnCallback(
            static function ( string $hook, mixed $value ) use ( &$hooks ): mixed {
                $hooks[] = $hook;
                return $value;
            }
        );

        ( new League_Mode_Lookup( $gateway ) )->all();
        ( new Sport_Lookup( $gateway ) )->all();
        ( new Point_Format_Lookup( $gateway ) )->all();

        $this->assertSame( [ 'racketmanager_modes', 'racketmanager_sports', 'racketmanager_point_formats' ], $hooks );
    }
}
