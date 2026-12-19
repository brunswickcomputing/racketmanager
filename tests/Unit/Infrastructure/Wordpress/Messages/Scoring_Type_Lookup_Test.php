<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Messages;

use PHPUnit\Framework\TestCase;
use Racketmanager\Infrastructure\Wordpress\Messages\Scoring_Type_Lookup;

require_once dirname( __DIR__, 4 ) . '/wp-stubs.php';

final class Scoring_Type_Lookup_Test extends TestCase {

    protected function tearDown(): void {
        unset( $GLOBALS['wp_stubs_translate_callback'] );
        parent::tearDown();
    }

    public function test_all_returns_all_expected_scoring_types(): void {
        $types = Scoring_Type_Lookup::all();

        $this->assertCount( 10, $types );
        $this->assertSame( 'Fast 4', $types['F4'] );
        $this->assertSame( 'Fast 4 with match tie break', $types['FM'] );
        $this->assertSame( 'Pro', $types['PR'] );
        $this->assertSame( 'Tie break', $types['TB'] );
        $this->assertSame( 'Tie break with match tie break in final', $types['TBM'] );
        $this->assertSame( 'Tie break with match tie break', $types['TM'] );
        $this->assertSame( 'Tie break with tie break playoff', $types['TP'] );
        $this->assertSame( 'Tie break with match tie break playoff', $types['MP'] );
        $this->assertSame( 'Tie break with match tie break playoff in 2nd Leg', $types['MPL'] );
        $this->assertSame( 'Match tie break', $types['MTB'] );
    }

    public function test_label_returns_label_or_unknown(): void {
        $this->assertSame( 'Fast 4', Scoring_Type_Lookup::label( 'F4' ) );
        $this->assertSame( 'Tie break', Scoring_Type_Lookup::label( 'TB' ) );
        $this->assertSame( 'Unknown', Scoring_Type_Lookup::label( 'INVALID' ) );
        $this->assertSame( 'Unknown', Scoring_Type_Lookup::label( null ) );
    }

    public function test_translation_callback_is_applied(): void {
        $GLOBALS['wp_stubs_translate_callback'] = static fn ( string $text, string $domain ): string => 'racketmanager' === $domain ? 'tx_' . $text : $text;

        $this->assertSame( 'tx_Fast 4', Scoring_Type_Lookup::label( 'F4' ) );
        $this->assertSame( 'tx_Unknown', Scoring_Type_Lookup::label( 'NONEXISTENT' ) );
    }
}
