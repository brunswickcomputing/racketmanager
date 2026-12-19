<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Messages;

use PHPUnit\Framework\TestCase;
use Racketmanager\Infrastructure\Wordpress\Messages\Entry_Type_Lookup;

require_once dirname( __DIR__, 4 ) . '/wp-stubs.php';

final class Entry_Type_Lookup_Test extends TestCase {

    protected function tearDown(): void {
        unset( $GLOBALS['wp_stubs_translate_callback'] );
        parent::tearDown();
    }

    public function test_all_returns_expected_types(): void {
        $types = Entry_Type_Lookup::all();

        $this->assertSame(
            [
                'team'   => 'Team',
                'player' => 'Player',
            ],
            $types
        );
    }

    public function test_label_returns_localized_label_or_false(): void {
        $this->assertSame( 'Team', Entry_Type_Lookup::label( 'team' ) );
        $this->assertSame( 'Player', Entry_Type_Lookup::label( 'player' ) );
        $this->assertFalse( Entry_Type_Lookup::label( 'invalid' ) );
        $this->assertFalse( Entry_Type_Lookup::label( null ) );
    }

    public function test_translation_callback_is_applied(): void {
        $GLOBALS['wp_stubs_translate_callback'] = static fn ( string $text, string $domain ): string => 'racketmanager' === $domain ? 'tx_' . $text : $text;

        $this->assertSame( 'tx_Team', Entry_Type_Lookup::label( 'team' ) );
        $this->assertSame( 'tx_Player', Entry_Type_Lookup::label( 'player' ) );
    }
}
