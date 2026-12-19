<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Messages;

use PHPUnit\Framework\TestCase;
use Racketmanager\Infrastructure\Wordpress\Messages\Age_Group_Lookup;

require_once dirname( __DIR__, 4 ) . '/wp-stubs.php';

final class Age_Group_Lookup_Test extends TestCase {

    protected function tearDown(): void {
        unset( $GLOBALS['wp_stubs_translate_callback'] );
        parent::tearDown();
    }

    public function test_all_returns_three_localized_groups(): void {
        $groups = Age_Group_Lookup::all();

        $this->assertCount( 3, $groups );
        $this->assertSame( 'Open', $groups['open'] );
        $this->assertSame( 'Junior', $groups['junior'] );
        $this->assertSame( 'Senior', $groups['senior'] );
    }

    public function test_label_returns_localized_label_or_false(): void {
        $this->assertSame( 'Open', Age_Group_Lookup::label( 'open' ) );
        $this->assertSame( 'Junior', Age_Group_Lookup::label( 'junior' ) );
        $this->assertSame( 'Senior', Age_Group_Lookup::label( 'senior' ) );
        $this->assertFalse( Age_Group_Lookup::label( 'invalid' ) );
        $this->assertFalse( Age_Group_Lookup::label( null ) );
    }

    public function test_translation_callback_is_applied(): void {
        $GLOBALS['wp_stubs_translate_callback'] = static fn ( string $text, string $domain ): string => 'racketmanager' === $domain ? 'tx_' . $text : $text;

        $all = Age_Group_Lookup::all();
        $this->assertSame( 'tx_Open', $all['open'] );
        $this->assertSame( 'tx_Junior', $all['junior'] );
        $this->assertSame( 'tx_Senior', $all['senior'] );

        $this->assertSame( 'tx_Open', Age_Group_Lookup::label( 'open' ) );
        $this->assertSame( 'tx_Junior', Age_Group_Lookup::label( 'junior' ) );
        $this->assertSame( 'tx_Senior', Age_Group_Lookup::label( 'senior' ) );
    }
}
