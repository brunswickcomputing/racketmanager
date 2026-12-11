<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Presentation\Presenters\Tournament;

use PHPUnit\Framework\TestCase;
use Racketmanager\Presentation\Presenters\Tournament_Presenter;

/**
 * match-tournament.php reads every value from $vm (built from these vars), never from $vars fallbacks.
 */
final class Tournament_Match_Template_Values_Test extends TestCase {

    public function test_match_data_exposes_league_display_name_and_template_keys(): void {
        $vars = ( new Tournament_Presenter() )->present_tournament_match_data( null, null, null );

        $this->assertArrayHasKey( 'league_display_name', $vars );
        $this->assertSame( '', $vars['league_display_name'] );
        foreach ( [ 'fixture_details', 'tournament_link', 'back_url', 'player_urls', 'tournament_head', 'image', 'match_status' ] as $key ) {
            $this->assertArrayHasKey( $key, $vars );
        }
    }
}
