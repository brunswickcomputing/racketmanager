<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Templates;

use PHPUnit\Framework\TestCase;

final class Club_Players_Template_Test extends TestCase {

    private function render( bool $lta_required ): string {
        $vm = (object) [
            'id'                  => 3,
            'club'                => (object) [ 'id' => 3, 'name' => 'Club', 'shortcode' => 'CLUB' ],
            'user_can_update'     => true,
            'players'             => [],
            'rating_header'       => 'WTN',
            'lta_number_required' => $lta_required,
        ];
        ob_start();
        require RACKETMANAGER_PATH . 'templates/club/players.php';
        return (string) ob_get_clean();
    }

    public function test_hidden_player_id_field_is_rendered_empty(): void {
        $html = $this->render( true );

        $this->assertStringContainsString( 'type="hidden" name="playerId" id="playerId" value=""', $html );
    }

    public function test_lookup_step_is_rendered_when_lta_number_required(): void {
        $html = $this->render( true );

        $this->assertStringContainsString( 'data-lta-required="1"', $html );
        $this->assertStringContainsString( 'id="btmLookup"', $html );
        $this->assert_shared_loading_modal_only( $html );
        $this->assertSame( 1, preg_match_all( '/id="clubPlayerLookupSubmit"/', $html ) );
    }

    private function assert_shared_loading_modal_only( string $html ): void {
        $this->assertStringNotContainsString( 'loadingModal', $html );
        $this->assertStringNotContainsString( 'modal-loading', $html );
        $this->assertSame( 1, substr_count( $html, 'id="splash"' ), 'The inline splash id must be unique.' );
        $this->assertSame( 1, substr_count( $html, 'spinner-border' ), 'Only the inline splash may contain a spinner.' );
        $this->assertMatchesRegularExpression( '/class="modal-body">\s*<div id="splash" class="container d-none">/', $html );
        $this->assertSame( 1, preg_match_all( '/id="clubPlayerUpdateSubmit"/', $html ) );
        preg_match_all( '/<button[^>]*id="clubPlayer(?:Lookup|Update)Submit".*?<\/button>/s', $html, $buttons );
        foreach ( $buttons[0] as $button ) {
            $this->assertStringNotContainsString( '<span', $button );
        }
    }

    public function test_lookup_step_is_absent_when_lta_number_not_required(): void {
        $html = $this->render( false );

        $this->assertStringContainsString( 'data-lta-required="0"', $html );
        $this->assertStringNotContainsString( 'id="btmLookup"', $html );
        $this->assert_shared_loading_modal_only( $html );
    }
}
