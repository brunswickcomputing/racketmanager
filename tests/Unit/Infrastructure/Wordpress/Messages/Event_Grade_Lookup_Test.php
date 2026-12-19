<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Messages;

use PHPUnit\Framework\TestCase;
use Racketmanager\Infrastructure\Wordpress\Messages\Event_Grade_Lookup;

require_once dirname( __DIR__, 4 ) . '/wp-stubs.php';

final class Event_Grade_Lookup_Test extends TestCase {

    protected function tearDown(): void {
        unset( $GLOBALS['wp_stubs_translate_callback'] );
        parent::tearDown();
    }

    public function test_all_returns_expected_grades(): void {
        $grades = Event_Grade_Lookup::all();

        $this->assertSame(
            [
                '1' => 'National',
                '2' => 'National',
                '3' => 'Regional',
                '4' => 'County',
                '5' => 'Local',
                '6' => 'Match plays',
                '7' => 'Internal',
                'U' => 'Ungraded',
            ],
            $grades
        );
    }

    public function test_label_returns_localized_label_or_unknown(): void {
        $this->assertSame( 'National', Event_Grade_Lookup::label( '1' ) );
        $this->assertSame( 'Regional', Event_Grade_Lookup::label( '3' ) );
        $this->assertSame( 'Ungraded', Event_Grade_Lookup::label( 'U' ) );
        $this->assertSame( 'Unknown', Event_Grade_Lookup::label( 'invalid' ) );
    }

    public function test_translation_callback_is_applied(): void {
        $GLOBALS['wp_stubs_translate_callback'] = static fn ( string $text, string $domain ): string => 'racketmanager' === $domain ? 'tx_' . $text : $text;

        $this->assertSame( 'tx_National', Event_Grade_Lookup::label( '1' ) );
        $this->assertSame( 'tx_Unknown', Event_Grade_Lookup::label( 'invalid' ) );
    }
}
