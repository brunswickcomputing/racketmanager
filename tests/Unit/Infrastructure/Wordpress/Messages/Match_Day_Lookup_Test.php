<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Messages;

use PHPUnit\Framework\TestCase;
use Racketmanager\Infrastructure\Wordpress\Messages\Match_Day_Lookup;

require_once dirname( __DIR__, 4 ) . '/wp-stubs.php';

final class Match_Day_Lookup_Test extends TestCase {

    protected function tearDown(): void {
        unset( $GLOBALS['wp_stubs_translate_callback'] );
        parent::tearDown();
    }

    public function test_all_returns_seven_localized_days(): void {
        $days = Match_Day_Lookup::all();

        $this->assertCount( 7, $days );
        $this->assertSame( 'Monday', $days['0'] );
        $this->assertSame( 'Tuesday', $days['1'] );
        $this->assertSame( 'Wednesday', $days['2'] );
        $this->assertSame( 'Thursday', $days['3'] );
        $this->assertSame( 'Friday', $days['4'] );
        $this->assertSame( 'Saturday', $days['5'] );
        $this->assertSame( 'Sunday', $days['6'] );
    }

    public function test_label_returns_localized_day_or_unknown(): void {
        $this->assertSame( 'Monday', Match_Day_Lookup::label( 0 ) );
        $this->assertSame( 'Monday', Match_Day_Lookup::label( '0' ) );
        $this->assertSame( 'Tuesday', Match_Day_Lookup::label( 1 ) );
        $this->assertSame( 'Sunday', Match_Day_Lookup::label( '6' ) );
        $this->assertSame( 'Unknown', Match_Day_Lookup::label( 7 ) );
        $this->assertSame( 'Unknown', Match_Day_Lookup::label( 'invalid' ) );
    }

    public function test_label_unusual_inputs_safely_return_unknown(): void {
        foreach ( [ '', 'abc', '01', '1.5', ' 1' ] as $unusual ) {
            $this->assertSame( 'Unknown', Match_Day_Lookup::label( $unusual ) );
        }
    }

    public function test_number_returns_day_number_or_zero(): void {
        $this->assertSame( 0, Match_Day_Lookup::number( 'Monday' ) );
        $this->assertSame( 1, Match_Day_Lookup::number( 'Tuesday' ) );
        $this->assertSame( 2, Match_Day_Lookup::number( 'Wednesday' ) );
        $this->assertSame( 3, Match_Day_Lookup::number( 'Thursday' ) );
        $this->assertSame( 4, Match_Day_Lookup::number( 'Friday' ) );
        $this->assertSame( 5, Match_Day_Lookup::number( 'Saturday' ) );
        $this->assertSame( 6, Match_Day_Lookup::number( 'Sunday' ) );
        $this->assertSame( 0, Match_Day_Lookup::number( 'Unknown' ) );
        $this->assertSame( 0, Match_Day_Lookup::number( '' ) );
    }

    public function test_localized_translation_callback_is_respected(): void {
        $GLOBALS['wp_stubs_translate_callback'] = static fn ( string $text, string $domain ): string => 'racketmanager' === $domain ? 'fr_' . $text : $text;

        $this->assertSame( 'fr_Monday', Match_Day_Lookup::label( 0 ) );
        $this->assertSame( 1, Match_Day_Lookup::number( 'fr_Tuesday' ) );
        $this->assertSame( 'fr_Unknown', Match_Day_Lookup::label( 99 ) );
    }
}
