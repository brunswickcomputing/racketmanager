<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Templates;

use PHPUnit\Framework\TestCase;
use Racketmanager\Services\View\Php_View_Renderer;

/**
 * Parents of templates/includes/player-list-names.php must forward data through an explicit child $vm.
 */
final class Player_List_Names_Forwarding_Test extends TestCase {

    private function players(): array {
        return [ 'A' => [ (object) [ 'id' => 7, 'display_name' => 'Ann Able', 'index' => 'Able, Ann' ] ] ];
    }

    private function render( string $template, object|array $vm, array $extra = [] ): string {
        $renderer = new Php_View_Renderer( RACKETMANAGER_PATH . 'templates/' );
        return $renderer->render_to_string( $template, $vm, $extra );
    }

    public function test_tournament_parent_forwards_object_vm_extras_to_partial(): void {
        $vm   = (object) [ 'tournament' => (object) [ 'id' => 42 ], 'tournament_players' => $this->players(), 'player_links' => [ 7 => 'https://x/p/7' ] ];
        $html = $this->render( 'tournament/players', $vm );
        $this->assertStringContainsString( 'Able, Ann', $html );
        $this->assertStringContainsString( 'href="https://x/p/7"', $html );
        $this->assertStringContainsString( 'data-type="tournament"', $html );
        $this->assertStringContainsString( 'data-type-id="42"', $html );
    }

    public function test_competition_parent_forwards_array_vm(): void {
        $competition = (object) [ 'id' => 5, 'player' => null, 'players' => $this->players(), 'current_season' => [ 'name' => '2026' ] ];
        $html        = $this->render( 'competition/players', [ 'competition' => $competition, 'player_links' => [ 7 => 'https://x/c/7' ] ] );
        $this->assertStringContainsString( 'href="https://x/c/7"', $html );
        $this->assertStringContainsString( 'data-type="competition"', $html );
        $this->assertStringContainsString( 'data-season="2026"', $html );
    }

    public function test_event_parent_forwards_and_keeps_parent_vm_intact(): void {
        $event = (object) [ 'id' => 9, 'player' => null, 'players' => $this->players(), 'current_season' => [ 'name' => '2025' ] ];
        $html  = $this->render( 'event/players', [ 'event' => $event, 'player_links' => [ 7 => 'https://x/e/7' ] ] );
        $this->assertStringContainsString( 'href="https://x/e/7"', $html );
        $this->assertStringContainsString( 'data-type="event"', $html );
        $this->assertStringContainsString( 'data-type-id="9"', $html );
    }
}
