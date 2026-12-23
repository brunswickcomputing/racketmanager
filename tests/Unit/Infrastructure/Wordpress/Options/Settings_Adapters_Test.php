<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Options;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Ports\Option_Gateway_Interface;
use Racketmanager\Infrastructure\Wordpress\Options\Billing_Settings_Adapter;
use Racketmanager\Infrastructure\Wordpress\Options\Integration_Keys_Adapter;
use Racketmanager\Infrastructure\Wordpress\Options\Plugin_Version_Adapter;
use Racketmanager\Infrastructure\Wordpress\Options\Racketmanager_Option_Reader;
use Racketmanager\Infrastructure\Wordpress\Options\Roster_Policy_Adapter;

final class Settings_Adapters_Test extends TestCase {
    private function reader( mixed $stored ): Racketmanager_Option_Reader {
        $gateway = $this->createStub( Option_Gateway_Interface::class );
        $gateway->method( 'get_option' )->willReturn( $stored );
        return new Racketmanager_Option_Reader( $gateway );
    }

    public function test_missing_option_gives_defaults(): void {
        $reader = $this->reader( false );
        $this->assertSame( '', ( new Billing_Settings_Adapter( $reader ) )->billing()->currency );
        $this->assertSame( '', ( new Integration_Keys_Adapter( $reader ) )->keys()->google_maps_key );
        $this->assertFalse( ( new Roster_Policy_Adapter( $reader ) )->rosters()->lta_number_required );
        $this->assertSame( '', ( new Plugin_Version_Adapter( $reader ) )->version() );
    }

    public function test_billing_maps_values_and_selects_key_by_mode(): void {
        $reader  = $this->reader( array( 'billing' => array( 'billingCurrency' => 'GBP', 'stripe_is_live' => '1', 'api_secret_key_live' => 'live', 'api_secret_key_test' => 'test' ) ) );
        $billing = ( new Billing_Settings_Adapter( $reader ) )->billing();
        $this->assertSame( 'GBP', $billing->currency );
        $this->assertSame( 'live', $billing->secret_key() );
    }

    public function test_wrong_types_are_tolerated(): void {
        $reader = $this->reader( array( 'keys' => 'oops', 'rosters' => array( 'btm' => '1', 'rosterEntry' => array() ), 'version' => '1.2' ) );
        $this->assertSame( '', ( new Integration_Keys_Adapter( $reader ) )->keys()->recaptcha_secret_key );
        $rosters = ( new Roster_Policy_Adapter( $reader ) )->rosters();
        $this->assertTrue( $rosters->lta_number_required );
        $this->assertSame( '', $rosters->roster_entry );
        $this->assertSame( '1.2', ( new Plugin_Version_Adapter( $reader ) )->version() );
    }
}
