<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Messages;

use PHPUnit\Framework\TestCase;
use Racketmanager\Infrastructure\Wordpress\Messages\Standing_Status_Lookup;

require_once dirname( __DIR__, 4 ) . '/wp-stubs.php';

final class Standing_Status_Lookup_Test extends TestCase {

    protected function tearDown(): void {
        unset( $GLOBALS['wp_stubs_translate_callback'] );
        parent::tearDown();
    }

    public function test_all_returns_all_expected_standing_statuses(): void {
        $statuses = Standing_Status_Lookup::all();

        $this->assertCount( 18, $statuses );
        $this->assertSame( 'Champions', $statuses['C'] );
        $this->assertSame( 'Promoted in first place', $statuses['P1'] );
        $this->assertSame( 'Withdrawn', $statuses['W'] );
        $this->assertSame( 'Move up', $statuses['+'] );
        $this->assertSame( 'Move down', $statuses['-'] );
        $this->assertSame( 'No movement', $statuses['='] );
    }

    public function test_label_returns_localized_label_or_unknown(): void {
        $this->assertSame( 'Champions', Standing_Status_Lookup::label( 'C' ) );
        $this->assertSame( 'Promoted in first place', Standing_Status_Lookup::label( 'P1' ) );
        $this->assertSame( 'Unknown', Standing_Status_Lookup::label( 'invalid' ) );
        $this->assertSame( 'Unknown', Standing_Status_Lookup::label( null ) );
    }

    public function test_translation_callback_is_applied(): void {
        $GLOBALS['wp_stubs_translate_callback'] = static fn ( string $text, string $domain ): string => 'racketmanager' === $domain ? 'tx_' . $text : $text;

        $this->assertSame( 'tx_Champions', Standing_Status_Lookup::label( 'C' ) );
        $this->assertSame( 'tx_Unknown', Standing_Status_Lookup::label( null ) );
    }
}
