<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Messages;

use PHPUnit\Framework\TestCase;
use Racketmanager\Infrastructure\Wordpress\Messages\League_Mode_Lookup;

require_once dirname( __DIR__, 4 ) . '/wp-stubs.php';

final class League_Mode_Lookup_Test extends TestCase {

    protected function tearDown(): void {
        unset( $GLOBALS['wp_stubs_translate_callback'] );
        unset( $GLOBALS['wp_stubs_added_filters']['racketmanager_modes'] );
        parent::tearDown();
    }

    public function test_all_returns_default_modes(): void {
        $modes = ( new League_Mode_Lookup( new \Racketmanager\Infrastructure\Wordpress\Wp_Filter_Gateway() ) )->all();

        $this->assertSame(
            [
                'default'      => 'Default',
                'championship' => 'Championship',
            ],
            $modes
        );
    }

    public function test_label_returns_localized_label_or_false(): void {
        $this->assertSame( 'Default', ( new League_Mode_Lookup( new \Racketmanager\Infrastructure\Wordpress\Wp_Filter_Gateway() ) )->label( 'default' ) );
        $this->assertSame( 'Championship', ( new League_Mode_Lookup( new \Racketmanager\Infrastructure\Wordpress\Wp_Filter_Gateway() ) )->label( 'championship' ) );
        $this->assertFalse( ( new League_Mode_Lookup( new \Racketmanager\Infrastructure\Wordpress\Wp_Filter_Gateway() ) )->label( 'unknown' ) );
        $this->assertFalse( ( new League_Mode_Lookup( new \Racketmanager\Infrastructure\Wordpress\Wp_Filter_Gateway() ) )->label( null ) );
    }

    public function test_filter_can_modify_modes(): void {
        $GLOBALS['wp_stubs_added_filters']['racketmanager_modes'][] = [
            'callback'      => static function ( array $modes ): array {
                $modes['custom'] = 'Custom Mode';
                return $modes;
            },
            'accepted_args' => 1,
        ];

        $modes = ( new League_Mode_Lookup( new \Racketmanager\Infrastructure\Wordpress\Wp_Filter_Gateway() ) )->all();
        $this->assertArrayHasKey( 'custom', $modes );
        $this->assertSame( 'Custom Mode', ( new League_Mode_Lookup( new \Racketmanager\Infrastructure\Wordpress\Wp_Filter_Gateway() ) )->label( 'custom' ) );
    }
}
