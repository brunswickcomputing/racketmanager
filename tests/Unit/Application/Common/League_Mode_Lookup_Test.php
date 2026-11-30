<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Application\Common;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Common\League_Mode_Lookup;

require_once dirname( __DIR__, 3 ) . '/wp-stubs.php';

final class League_Mode_Lookup_Test extends TestCase {

    protected function tearDown(): void {
        unset( $GLOBALS['wp_stubs_translate_callback'] );
        unset( $GLOBALS['wp_stubs_added_filters']['racketmanager_modes'] );
        parent::tearDown();
    }

    public function test_all_returns_default_modes(): void {
        $modes = League_Mode_Lookup::all();

        $this->assertSame(
            [
                'default'      => 'Default',
                'championship' => 'Championship',
            ],
            $modes
        );
    }

    public function test_label_returns_localized_label_or_false(): void {
        $this->assertSame( 'Default', League_Mode_Lookup::label( 'default' ) );
        $this->assertSame( 'Championship', League_Mode_Lookup::label( 'championship' ) );
        $this->assertFalse( League_Mode_Lookup::label( 'unknown' ) );
        $this->assertFalse( League_Mode_Lookup::label( null ) );
    }

    public function test_filter_can_modify_modes(): void {
        $GLOBALS['wp_stubs_added_filters']['racketmanager_modes'][] = [
            'callback'      => static function ( array $modes ): array {
                $modes['custom'] = 'Custom Mode';
                return $modes;
            },
            'accepted_args' => 1,
        ];

        $modes = League_Mode_Lookup::all();
        $this->assertArrayHasKey( 'custom', $modes );
        $this->assertSame( 'Custom Mode', League_Mode_Lookup::label( 'custom' ) );
    }
}
