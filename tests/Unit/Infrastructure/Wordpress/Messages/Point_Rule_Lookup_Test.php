<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Messages;

use PHPUnit\Framework\TestCase;
use Racketmanager\Infrastructure\Wordpress\Messages\Point_Rule_Lookup;

require_once dirname( __DIR__, 4 ) . '/wp-stubs.php';

final class Point_Rule_Lookup_Test extends TestCase {

    protected function tearDown(): void {
        unset( $GLOBALS['wp_stubs_translate_callback'] );
        parent::tearDown();
    }

    public function test_all_returns_sorted_rules(): void {
        $rules = Point_Rule_Lookup::all();

        $this->assertCount( 11, $rules );
        $this->assertArrayHasKey( 'manual', $rules );
        $this->assertArrayHasKey( 'one', $rules );
        $this->assertArrayHasKey( 'two', $rules );
        $this->assertArrayHasKey( 'three', $rules );
        $this->assertArrayHasKey( 'score', $rules );
        $this->assertArrayHasKey( 'user', $rules );
        $this->assertArrayHasKey( 'tennis', $rules );
        $this->assertArrayHasKey( 'tennisNoPenalty', $rules );
        $this->assertArrayHasKey( 'tennisSummer', $rules );
        $this->assertArrayHasKey( 'tennisSummerNoPenalty', $rules );
        $this->assertArrayHasKey( 'tennisRubber', $rules );

        $values = array_values( $rules );
        $sorted = $values;
        sort( $sorted );
        $this->assertSame( $sorted, $values );
    }

    public function test_label_returns_localized_label_or_false(): void {
        $this->assertSame( 'One-Point-Rule', Point_Rule_Lookup::label( 'one' ) );
        $this->assertSame( 'Tennis', Point_Rule_Lookup::label( 'tennis' ) );
        $this->assertFalse( Point_Rule_Lookup::label( 'nonexistent' ) );
        $this->assertFalse( Point_Rule_Lookup::label( null ) );
    }

    public function test_translation_callback_is_applied(): void {
        $GLOBALS['wp_stubs_translate_callback'] = static fn ( string $text, string $domain ): string => 'racketmanager' === $domain ? 'tx_' . $text : $text;

        $this->assertSame( 'tx_One-Point-Rule', Point_Rule_Lookup::label( 'one' ) );
    }
}
