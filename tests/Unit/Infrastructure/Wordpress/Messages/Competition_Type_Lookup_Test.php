<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Messages;

use PHPUnit\Framework\TestCase;
use Racketmanager\Infrastructure\Wordpress\Messages\Competition_Type_Lookup;

require_once dirname( __DIR__, 4 ) . '/wp-stubs.php';

final class Competition_Type_Lookup_Test extends TestCase {

    protected function tearDown(): void {
        unset( $GLOBALS['wp_stubs_translate_callback'] );
        parent::tearDown();
    }

    public function test_all_returns_expected_types(): void {
        $types = Competition_Type_Lookup::all();

        $this->assertSame(
            [
                'cup'        => 'cup',
                'league'     => 'league',
                'tournament' => 'tournament',
            ],
            $types
        );
    }

    public function test_label_returns_localized_label_or_false(): void {
        $this->assertSame( 'cup', Competition_Type_Lookup::label( 'cup' ) );
        $this->assertSame( 'league', Competition_Type_Lookup::label( 'league' ) );
        $this->assertSame( 'tournament', Competition_Type_Lookup::label( 'tournament' ) );
        $this->assertFalse( Competition_Type_Lookup::label( 'invalid' ) );
        $this->assertFalse( Competition_Type_Lookup::label( null ) );
    }

    public function test_translation_callback_is_applied(): void {
        $GLOBALS['wp_stubs_translate_callback'] = static fn ( string $text, string $domain ): string => 'racketmanager' === $domain ? 'tx_' . $text : $text;

        $this->assertSame( 'tx_cup', Competition_Type_Lookup::label( 'cup' ) );
        $this->assertSame( 'tx_league', Competition_Type_Lookup::label( 'league' ) );
        $this->assertSame( 'tx_tournament', Competition_Type_Lookup::label( 'tournament' ) );
    }
}
