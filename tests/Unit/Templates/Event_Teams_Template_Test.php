<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Templates;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Ports\Option_Gateway_Interface;
use Racketmanager\Application\Ports\Settings_Service_Interface;
use Racketmanager\Presentation\Presenters\Team_Details_Presenter;
use Racketmanager\Presentation\Presenters\Club_Presenter;
use Racketmanager\Presentation\Presenters\Player_Presenter;
use Racketmanager\Presentation\View\Shortcode_Template_Renderer;
use Racketmanager\Presentation\View_Models\Team_Row_View_Model;
use Racketmanager\Services\View\Php_View_Renderer;

final class Event_Teams_Template_Test extends TestCase {

    private function render_row( Team_Row_View_Model $row ): string {
        $renderer = new Shortcode_Template_Renderer( new Php_View_Renderer( RACKETMANAGER_PATH . 'templates/' ), new Club_Presenter(), new Player_Presenter() );
        return $renderer->render( 'team', [ 'vm' => [ 'team' => $row ] ], 'includes' );
    }

    public function test_cup_rows_use_team_id_not_shared_league_id_and_escape_club_attributes(): void {
        $presenter = new Team_Details_Presenter( $this->createStub( Option_Gateway_Interface::class ), $this->createStub( Settings_Service_Interface::class ) );
        $event     = (object) [
            'id' => 7,
            'current_season' => [ 'name' => '2026' ],
            'competition' => (object) [ 'type' => 'cup' ],
        ];
        $teams = [
            (object) [ 'id' => 9, 'team_id' => 301, 'name' => 'Alpha 1st', 'club' => (object) [ 'id' => 10, 'shortcode' => 'ALPH' ], 'league_title' => 'Premier', 'player_count' => 4 ],
            (object) [ 'id' => 9, 'team_id' => 302, 'name' => 'Alpha 2nd', 'club' => (object) [ 'id' => 11, 'shortcode' => 'BETA' ], 'league_name' => 'First', 'player_count' => 6 ],
        ];
        $links = [
            301 => [ 'team_link' => '/team/alpha-1st/', 'club_link' => '/club/alph/?q="on"', 'league_link' => '/league/premier/' ],
            302 => [ 'team_link' => '/team/alpha-2nd/', 'club_link' => '', 'league_link' => '' ],
        ];

        $rows = $presenter->present_cup_team_rows( $teams, $event, '/cup/alpha/2026', $links );
        $this->assertSame( [ 301, 302 ], array_map( static fn( Team_Row_View_Model $row ): int => $row->id, $rows ) );
        $this->assertSame( [ '-7-301', '-7-302' ], array_map( static fn( Team_Row_View_Model $row ): string => $row->suffix, $rows ) );
        $this->assertStringContainsString( 'data-link-id="301" data-link-type="teams"', $rows[0]->data_attrs );
        $this->assertStringContainsString( 'data-link-id="302" data-link-type="teams"', $rows[1]->data_attrs );
        $this->assertSame( '/team/alpha-1st/', $rows[0]->link );
        $this->assertSame( '/team/alpha-2nd/', $rows[1]->link );
        $this->assertSame( 'Premier', $rows[0]->league_name );
        $this->assertSame( 4, $rows[0]->player_count );
        $html = $this->render_row( $rows[0] );
        $this->assertStringContainsString( 'data-link-id="301" data-link-type="teams"', $html );
        $this->assertStringContainsString( 'data-link-id="10" data-link-type="clubs"', $html );
        $this->assertStringContainsString( 'data-link="' . esc_attr( $links[301]['club_link'] ) . '"', $html );
        $this->assertStringContainsString( '4 Players', $html );
        $this->assertStringContainsString( 'Premier', $html );
        $this->assertStringContainsString( 'ALPH', $html );
        $this->assertStringContainsString( 'data-link-id="302" data-link-type="teams"', $this->render_row( $rows[1] ) );
        $this->assertStringNotContainsString( 'data-link-type="clubs"', $this->render_row( $rows[1] ) );
        $this->assertStringContainsString( '<span class="nav--link"><span class="nav-link__value">BETA</span></span>', $this->render_row( $rows[1] ) );

        $event->is_box = true;
        $box_rows = $presenter->present_cup_team_rows( $teams, $event, '/cup/alpha/2026', $links );
        $this->assertNull( $box_rows[0]->club_shortcode );
        $this->assertNull( $box_rows[0]->player_count );
        $this->assertSame( 'Premier', $box_rows[0]->league_name );
        $box_html = $this->render_row( $box_rows[0] );
        $this->assertStringNotContainsString( 'data-link-type="clubs"', $box_html );
        $this->assertStringNotContainsString( '4 Players', $box_html );
        $this->assertStringContainsString( 'Premier', $box_html );
    }

    public function test_cup_team_list_renders_shared_row_with_cup_details(): void {
        $row = ( new Team_Row_View_Model(
            id: 5,
            title: 'Alpha 1',
            initials: 'A1',
            link: '/cup/x/2026/team/alpha-1/',
            data_attrs: 'class="nav--link tabDataLink" data-type="event" data-type-id="7" data-season="2026" data-link="/cup/x/2026/team/alpha-1/" data-link-id="5" data-link-type="teams"',
        ) )->with_cup_details(
            'Alpha',
            '/cup/x/2026/club/alpha/',
            3,
            '2026',
            'Premier',
            '',
            6
        );
        $vm  = (object) [ 'team_rows_html' => [ $this->render_row( $row ) ] ];
        ob_start();
        require RACKETMANAGER_PATH . 'templates/event/teams.php';
        $html = (string) ob_get_clean();

        $this->assertStringContainsString( '<ol class="list list--bordered">', $html );
        $this->assertStringContainsString( 'data-link-id="5" data-link-type="teams"', $html );
        $this->assertStringContainsString( 'data-link-type="clubs"', $html );
        $this->assertStringContainsString( 'Alpha 1', $html );
        $this->assertStringContainsString( 'Premier', $html );
        $this->assertStringContainsString( '6 Players', $html );
    }

    public function test_empty_cup_team_list_shows_message(): void {
        $vm = (object) [ 'team_rows_html' => [] ];
        ob_start();
        require RACKETMANAGER_PATH . 'templates/event/teams.php';
        $html = (string) ob_get_clean();
        $this->assertStringContainsString( 'No teams found', $html );
    }
}
