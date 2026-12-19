<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Messages;

use PHPUnit\Framework\TestCase;
use Racketmanager\Infrastructure\Wordpress\Messages\Email_Opt_In_Lookup;

final class Email_Opt_In_Lookup_Test extends TestCase {

    public function test_all_returns_expected_opt_ins(): void {
        $opt_ins = Email_Opt_In_Lookup::all();

        $this->assertSame(
            [
                '1' => 'Tournament notification',
            ],
            $opt_ins
        );
    }

    public function test_label_returns_expected_text_for_known_and_unknown(): void {
        $this->assertSame( 'Tournament notification', Email_Opt_In_Lookup::label( '1' ) );

        $this->assertSame( 'Unknown', Email_Opt_In_Lookup::label( 'unknown' ) );
        $this->assertSame( 'Unknown', Email_Opt_In_Lookup::label( '' ) );
    }

    public function test_all_and_label_use_translation(): void {
        $GLOBALS['wp_stubs_translate_callback'] = static fn ( string $text, string $domain ): string => 'racketmanager' === $domain ? 'translated: ' . $text : $text;

        try {
            $all = Email_Opt_In_Lookup::all();
            $this->assertSame( 'translated: Tournament notification', $all['1'] );
            $this->assertSame( 'translated: Tournament notification', Email_Opt_In_Lookup::label( '1' ) );
            $this->assertSame( 'translated: Unknown', Email_Opt_In_Lookup::label( 'invalid' ) );
        } finally {
            unset( $GLOBALS['wp_stubs_translate_callback'] );
        }
    }
}
