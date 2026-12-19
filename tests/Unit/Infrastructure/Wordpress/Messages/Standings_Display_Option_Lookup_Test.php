<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Messages;

use PHPUnit\Framework\TestCase;
use Racketmanager\Infrastructure\Wordpress\Messages\Standings_Display_Option_Lookup;

require_once dirname( __DIR__, 4 ) . '/wp-stubs.php';

final class Standings_Display_Option_Lookup_Test extends TestCase {

    protected function tearDown(): void {
        unset( $GLOBALS['wp_stubs_translate_callback'] );
        parent::tearDown();
    }

    public function test_all_returns_expected_options(): void {
        $options = Standings_Display_Option_Lookup::all();

        $this->assertSame(
            [
                'status'     => 'Team Status',
                'pld'        => 'Played Games',
                'won'        => 'Won Games',
                'tie'        => 'Tie Games',
                'lost'       => 'Lost Games',
                'winPercent' => 'Win Percentage',
                'last5'      => 'Last 5 Matches',
                'sets'       => 'Sets',
                'games'      => 'Games',
            ],
            $options
        );
    }

    public function test_label_returns_localized_label_or_false(): void {
        $this->assertSame( 'Team Status', Standings_Display_Option_Lookup::label( 'status' ) );
        $this->assertSame( 'Sets', Standings_Display_Option_Lookup::label( 'sets' ) );
        $this->assertFalse( Standings_Display_Option_Lookup::label( 'invalid' ) );
        $this->assertFalse( Standings_Display_Option_Lookup::label( null ) );
    }

    public function test_translation_callback_is_applied(): void {
        $GLOBALS['wp_stubs_translate_callback'] = static fn ( string $text, string $domain ): string => 'racketmanager' === $domain ? 'tx_' . $text : $text;

        $this->assertSame( 'tx_Team Status', Standings_Display_Option_Lookup::label( 'status' ) );
    }
}
