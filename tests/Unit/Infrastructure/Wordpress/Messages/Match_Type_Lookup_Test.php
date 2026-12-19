<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Messages;

use PHPUnit\Framework\TestCase;
use Racketmanager\Infrastructure\Wordpress\Messages\Match_Type_Lookup;

require_once dirname( __DIR__, 4 ) . '/wp-stubs.php';

final class Match_Type_Lookup_Test extends TestCase {

    protected function tearDown(): void {
        unset( $GLOBALS['wp_stubs_translate_callback'] );
        parent::tearDown();
    }

    public function test_all_returns_expected_types(): void {
        $types = Match_Type_Lookup::all();

        $this->assertSame(
            [
                'S' => 'Singles',
                'D' => 'Doubles',
            ],
            $types
        );
    }

    public function test_label_returns_localized_label_or_false(): void {
        $this->assertSame( 'Singles', Match_Type_Lookup::label( 'S' ) );
        $this->assertSame( 'Doubles', Match_Type_Lookup::label( 'D' ) );
        $this->assertFalse( Match_Type_Lookup::label( 'Unknown' ) );
        $this->assertFalse( Match_Type_Lookup::label( '' ) );
        $this->assertFalse( Match_Type_Lookup::label( null ) );
    }

    public function test_key_returns_type_key_or_false(): void {
        $this->assertSame( 'S', Match_Type_Lookup::key( 'Singles' ) );
        $this->assertSame( 'D', Match_Type_Lookup::key( 'Doubles' ) );
        $this->assertFalse( Match_Type_Lookup::key( 'singles' ) );
        $this->assertFalse( Match_Type_Lookup::key( 'Unknown' ) );
        $this->assertFalse( Match_Type_Lookup::key( '' ) );
    }

    public function test_translation_callback_is_applied(): void {
        $GLOBALS['wp_stubs_translate_callback'] = static fn ( string $text, string $domain ): string => 'racketmanager' === $domain ? 'tx_' . $text : $text;

        $this->assertSame( 'tx_Singles', Match_Type_Lookup::label( 'S' ) );
        $this->assertSame( 'S', Match_Type_Lookup::key( 'tx_Singles' ) );
        $this->assertFalse( Match_Type_Lookup::key( 'Singles' ) );
    }
}
