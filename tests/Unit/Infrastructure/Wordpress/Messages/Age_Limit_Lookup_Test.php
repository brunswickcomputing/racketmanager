<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Messages;

use PHPUnit\Framework\TestCase;
use Racketmanager\Infrastructure\Wordpress\Messages\Age_Limit_Lookup;

require_once dirname( __DIR__, 4 ) . '/wp-stubs.php';

final class Age_Limit_Lookup_Test extends TestCase {

    protected function tearDown(): void {
        unset( $GLOBALS['wp_stubs_translate_callback'] );
        parent::tearDown();
    }

    public function test_for_range_returns_expected_limits_by_category(): void {
        $open = Age_Limit_Lookup::for_range( 'open' );
        $this->assertCount( 1, $open );
        $this->assertSame( [ 'open' => 'Open' ], $open );

        $junior = Age_Limit_Lookup::for_range( 'junior' );
        $this->assertCount( 9, $junior );
        $this->assertSame( 'Under 8', $junior['8'] );
        $this->assertSame( 'Under 21', $junior['21'] );

        $senior = Age_Limit_Lookup::for_range( 'senior' );
        $this->assertCount( 12, $senior );
        $this->assertSame( 'Over 30', $senior['30'] );
        $this->assertSame( 'Over 85', $senior['85'] );

        $all = Age_Limit_Lookup::all();
        $this->assertCount( 22, $all );
    }

    public function test_label_returns_localized_label_or_open(): void {
        $this->assertSame( 'Open', Age_Limit_Lookup::label( 'open' ) );
        $this->assertSame( 'Under 8', Age_Limit_Lookup::label( '8' ) );
        $this->assertSame( 'Over 40', Age_Limit_Lookup::label( '40' ) );
        $this->assertSame( 'Open', Age_Limit_Lookup::label( 'unknown' ) );
        $this->assertSame( 'Open', Age_Limit_Lookup::label( null ) );
    }

    public function test_translation_callback_is_applied(): void {
        $GLOBALS['wp_stubs_translate_callback'] = static fn ( string $text, string $domain ): string => 'racketmanager' === $domain ? 'tx_' . $text : $text;

        $this->assertSame( 'tx_Under 10', Age_Limit_Lookup::label( '10' ) );
        $this->assertSame( 'tx_Open', Age_Limit_Lookup::label( null ) );
    }
}
