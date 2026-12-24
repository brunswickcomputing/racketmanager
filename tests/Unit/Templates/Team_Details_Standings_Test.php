<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Templates;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Ports\Option_Gateway_Interface;
use Racketmanager\Application\Ports\Settings_Service_Interface;
use Racketmanager\Presentation\Presenters\Team_Details_Presenter;
use Racketmanager\Presentation\View_Models\Team_Details_View_Model;

final class Team_Details_Standings_Test extends TestCase {

    private function presenter(): Team_Details_Presenter {
        return new Team_Details_Presenter( $this->createStub( Option_Gateway_Interface::class ), $this->createStub( Settings_Service_Interface::class ) );
    }

    private function team(): object {
        return new class() {
            public ?object $info = null;
            public function get_id(): int {
                return 301;
            }
            public function get_name(): string {
                return 'Alpha 1st';
            }
        };
    }

    private function details( object $team ): object {
        return (object) [
            'team'  => $team,
            'club'  => (object) [ 'name' => 'Alpha Club', 'address' => '1 Road', 'shortcode' => 'ALPH', 'website' => '' ],
            'match_secretary' => null,
        ];
    }

    private function object_team( ?object $standings = null ): object {
        $team = (object) [
            'matches' => [],
            'players' => [],
            'info'    => (object) [ 'captain' => 'Cap', 'players' => [], 'match_day' => 'Monday' ],
        ];
        if ( $standings ) {
            $team->standings = $standings;
        }
        return $team;
    }

    private function competition( string $type ): object {
        return (object) [ 'type' => $type, 'is_team_entry' => true, 'is_player_entry' => false ];
    }

    private function event( bool $championship, bool $standings ): object {
        return (object) [
            'id'              => 7,
            'name'            => 'Summer',
            'current_season'  => [ 'name' => '2026' ],
            'competition'     => $this->competition( 'cup' ),
            'is_championship' => $championship,
            'team'            => $this->object_team( $standings ? (object) [ 'rank' => 1, 'done_matches' => 1, 'points_formatted' => [ 'primary' => '3' ] ] : null ),
        ];
    }

    private function render( Team_Details_View_Model $vm ): string {
        $warnings = [];
        set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler
            static function ( $errno, $errstr ) use ( &$warnings ) {
                $warnings[] = $errstr;
                return true;
            }
        );
        ob_start();
        try {
            include dirname( __DIR__, 3 ) . '/templates/team-details.php';
        } finally {
            restore_error_handler();
        }
        $html = (string) ob_get_clean();
        $this->assertSame( [], $warnings );
        return $html;
    }

    public function test_presenter_show_standings_true_for_league_false_for_event(): void {
        $team   = $this->team();
        $league = (object) [
            'id'             => 5,
            'title'          => 'Premier',
            'current_season' => [ 'name' => '2026' ],
            'event'          => (object) [ 'competition' => $this->competition( 'league' ) ],
        ];
        $event  = $this->event( false, false );

        $league_vm = $this->presenter()->present( $league, $this->details( $team ) );
        $event_vm  = $this->presenter()->present( $event, $this->details( $team ) );

        $this->assertTrue( $league_vm->show_standings );
        $this->assertFalse( $event_vm->show_standings );
        $this->assertNotSame( '', $league_vm->calendar_url );
        $this->assertSame( '', $event_vm->calendar_url );
    }

    public function test_selected_cup_event_hides_standings_and_empty_calendar_link(): void {
        $team  = $this->team();
        $event = $this->event( false, true );
        $vm    = $this->presenter()->present_with_context( $event, $this->details( $team ) );

        $html = $this->render( $vm );

        $this->assertStringContainsString( 'Alpha 1st', $html );
        $this->assertStringContainsString( 'Alpha Club', $html );
        $this->assertStringNotContainsString( 'data-link-type="standings"', $html );
        $this->assertStringNotContainsString( 'calendar-add', $html );
    }

    public function test_selected_non_championship_event_without_standings_renders_without_warnings(): void {
        $team  = $this->team();
        $event = $this->event( false, false );
        $vm    = $this->presenter()->present_with_context( $event, $this->details( $team ) );

        $html = $this->render( $vm );

        $this->assertStringContainsString( 'Alpha 1st', $html );
        $this->assertStringNotContainsString( 'data-link-type="standings"', $html );
    }

    public function test_selected_league_shows_standings(): void {
        $team   = $this->team();
        $league = (object) [
            'id'             => 5,
            'title'          => 'Premier',
            'current_season' => [ 'name' => '2026' ],
            'event'          => (object) [ 'id' => 7, 'competition' => $this->competition( 'league' ) ],
            'team'           => $this->object_team( (object) [ 'rank' => 2, 'done_matches' => 3, 'points_formatted' => [ 'primary' => '4' ] ] ),
        ];
        $vm = $this->presenter()->present_with_context( $league, $this->details( $team ), false, $league );

        $html = $this->render( $vm );

        $this->assertStringContainsString( 'data-link-type="standings"', $html );
    }
}
