<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Messages;

use PHPUnit\Framework\TestCase;
use Racketmanager\Infrastructure\Wordpress\Messages\Match_Status_Lookup;

require_once dirname( __DIR__, 4 ) . '/wp-stubs.php';

final class Match_Status_Lookup_Test extends TestCase {

    protected function tearDown(): void {
        unset( $GLOBALS['wp_stubs_translate_callback'] );
        parent::tearDown();
    }

    public function test_all_returns_expected_statuses(): void {
        $statuses = Match_Status_Lookup::all();

        $this->assertSame(
            [
                '0' => 'Complete',
                '1' => 'Not played',
                '2' => 'Retired',
                '3' => 'Not played',
                '5' => 'Rescheduled',
                '6' => 'Abandoned',
                '7' => 'Withdrawn',
                '8' => 'Cancelled',
                '9' => 'Invalid',
            ],
            $statuses
        );
    }

    public function test_label_returns_localized_label_or_unknown(): void {
        $this->assertSame( 'Complete', Match_Status_Lookup::label( 0 ) );
        $this->assertSame( 'Complete', Match_Status_Lookup::label( '0' ) );
        $this->assertSame( 'Not played', Match_Status_Lookup::label( 1 ) );
        $this->assertSame( 'Retired', Match_Status_Lookup::label( 2 ) );
        $this->assertSame( 'Unknown', Match_Status_Lookup::label( 999 ) );
        $this->assertSame( 'Unknown', Match_Status_Lookup::label( null ) );
    }

    public function test_code_resolves_status_code_or_zero(): void {
        $this->assertSame( 0, Match_Status_Lookup::code( 'Complete' ) );
        $this->assertSame( 0, Match_Status_Lookup::code( 'complete' ) );
        $this->assertSame( 2, Match_Status_Lookup::code( 'retired' ) );
        $this->assertSame( 5, Match_Status_Lookup::code( 'Rescheduled' ) );
        $this->assertSame( 0, Match_Status_Lookup::code( 'unknown status' ) );
        $this->assertSame( 0, Match_Status_Lookup::code( null ) );
    }

    public function test_translation_callback_is_applied(): void {
        $GLOBALS['wp_stubs_translate_callback'] = static fn ( string $text, string $domain ): string => 'racketmanager' === $domain ? 'tx_' . $text : $text;

        $this->assertSame( 'tx_Complete', Match_Status_Lookup::label( 0 ) );
        $this->assertSame( 'tx_Unknown', Match_Status_Lookup::label( 99 ) );
    }
}
