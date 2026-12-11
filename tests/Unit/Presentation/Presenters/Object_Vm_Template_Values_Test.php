<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Presentation\Presenters;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Ports\View_Renderer_Interface;
use Racketmanager\Presentation\Presenters\Club_Presenter;
use Racketmanager\Presentation\Presenters\Competition_Shortcode_Presenter;
use Racketmanager\Presentation\Presenters\League_Standings_Presenter;
use Racketmanager\Presentation\Presenters\Player_Presenter;
use Racketmanager\Presentation\View_Models\Competition_Header_View_Model;
use Racketmanager\Presentation\View_Models\Competition_View_Model;
use Racketmanager\Presentation\View_Models\League_Standings_View_Model;
use Racketmanager\Presentation\View_Models\Matches_List_View_Model;

/**
 * Presenters that render with a typed object $vm must expose every template-consumed value on that $vm,
 * keep the typed class (templates use instanceof) and keep the legacy $vars for theme overrides.
 */
final class Object_Vm_Template_Values_Test extends TestCase {

    private function capturing_renderer(): object {
        return new class() implements View_Renderer_Interface {
            public array $calls = [];

            public function render( string $template_path, object|array $view_model, array $additional_vars = [] ): void {
                echo $this->render_to_string( $template_path, $view_model, $additional_vars );
            }

            public function render_to_string( string $template_path, object|array $view_model, array $additional_vars = [] ): string {
                $this->calls[] = [ $template_path, $view_model, $additional_vars ];
                return 'rendered';
            }

            public function template_exists( string $template_path ): bool {
                return false;
            }
        };
    }

    public function test_standings_vm_carries_computed_team_links_and_stays_typed(): void {
        $renderer  = $this->capturing_renderer();
        $presenter = new League_Standings_Presenter( $renderer, new Club_Presenter(), new Player_Presenter() );
        $league    = (object) [ 'title' => 'Mens A', 'current_season' => [ 'name' => '2026' ], 'event' => null ];
        $team      = (object) [ 'id' => 3, 'title' => 'Leigh 1' ];
        $vm        = new League_Standings_View_Model( template: '', league: $league, teams: [ $team ] );

        $this->assertSame( 'rendered', $presenter->render( $vm ) );

        [ $template, $passed, $vars ] = $renderer->calls[0];
        $this->assertSame( 'standings', $template );
        $this->assertInstanceOf( League_Standings_View_Model::class, $passed );
        $this->assertSame( $league, $passed->league );
        $this->assertNotEmpty( $passed->team_links );
        $this->assertSame( $passed->team_links['3'], $passed->team_links['Leigh 1'] );
        $this->assertSame( $passed->team_links, $vars['team_links'] );
        $this->assertArrayHasKey( 'club_presenter', $vars );
        $this->assertArrayHasKey( 'player_presenter', $vars );
    }

    public function test_standings_vm_with_precomputed_links_keeps_identity(): void {
        $renderer  = $this->capturing_renderer();
        $presenter = new League_Standings_Presenter( $renderer, new Club_Presenter(), new Player_Presenter() );
        $vm        = new League_Standings_View_Model(
            league: (object) [ 'title' => 'Mens A' ],
            teams: [ (object) [ 'id' => 3, 'title' => 'Leigh 1' ] ],
            team_links: [ '3' => '/custom/' ]
        );

        $presenter->render( $vm );

        $this->assertSame( $vm, $renderer->calls[0][1] );
        $this->assertSame( [ '3' => '/custom/' ], $renderer->calls[0][2]['team_links'] );
    }

    public function test_competition_vm_carries_header_and_stays_typed(): void {
        $renderer    = $this->capturing_renderer();
        $presenter   = new Competition_Shortcode_Presenter( $renderer, new Club_Presenter(), new Player_Presenter() );
        $competition = (object) [ 'id' => 5, 'name' => 'Summer League', 'type' => 'league' ];
        $vm          = new Competition_View_Model( competition: $competition, pagename: 'summer-league' );

        $presenter->render( $vm );

        [ , $passed, $vars ] = $renderer->calls[0];
        $this->assertInstanceOf( Competition_View_Model::class, $passed );
        $this->assertSame( $competition, $passed->competition );
        $this->assertInstanceOf( Competition_Header_View_Model::class, $passed->competition_header );
        $this->assertSame( $passed->competition_header, $vars['competition_header'] );
        $this->assertArrayHasKey( 'club_presenter', $vars );
    }

    public function test_competition_vm_with_existing_header_keeps_identity(): void {
        $renderer  = $this->capturing_renderer();
        $presenter = new Competition_Shortcode_Presenter( $renderer, new Club_Presenter(), new Player_Presenter() );
        $header    = $presenter->present_header( (object) [ 'id' => 5, 'name' => 'Cup', 'type' => 'cup' ] );
        $vm        = new Competition_View_Model( competition: (object) [ 'id' => 5, 'name' => 'Cup' ], competition_header: $header );

        $presenter->render( $vm );

        $this->assertSame( $vm, $renderer->calls[0][1] );
        $this->assertSame( $header, $renderer->calls[0][2]['competition_header'] );
    }

    public function test_club_vm_carries_favourite_controls_and_stays_typed(): void {
        $renderer = $this->capturing_renderer();
        $gateway  = $this->createStub( \Racketmanager\Application\Account\Ports\User_Favourites_Gateway_Interface::class );
        $gateway->method( 'get_current_user_favourites' )->willReturn( [] );
        $presenter = new \Racketmanager\Presentation\Presenters\Club_Shortcode_Presenter( $renderer, new Club_Presenter(), new Player_Presenter(), new \Racketmanager\Presentation\Presenters\Favourite_Presenter( $gateway ) );
        $club      = (object) [ 'id' => 4 ];
        $vm        = new \Racketmanager\Presentation\View_Models\Club_View_Model( id: 4, name: 'Leigh', club: $club );

        $presenter->render( $vm );

        [ , $passed, $vars ] = $renderer->calls[0];
        $this->assertInstanceOf( \Racketmanager\Presentation\View_Models\Club_View_Model::class, $passed );
        $this->assertSame( $club, $passed->club );
        $this->assertSame( 'Leigh', $passed->name );
        $this->assertNotNull( $passed->favourite_controls );
        $this->assertSame( $passed->favourite_controls, $vars['favourite_controls'] );
        $this->assertSame( $passed, $vars['vm'] );
    }

    public function test_club_vm_without_favourite_presenter_keeps_identity(): void {
        $renderer  = $this->capturing_renderer();
        $presenter = new \Racketmanager\Presentation\Presenters\Club_Shortcode_Presenter( $renderer, new Club_Presenter(), new Player_Presenter() );
        $vm        = new \Racketmanager\Presentation\View_Models\Club_View_Model( id: 4 );

        $presenter->render( $vm );

        $this->assertSame( $vm, $renderer->calls[0][1] );
    }

    public function test_shortcode_renderer_puts_favourites_on_typed_player_vm(): void {
        $renderer = $this->capturing_renderer();
        $gateway  = $this->createStub( \Racketmanager\Application\Account\Ports\User_Favourites_Gateway_Interface::class );
        $gateway->method( 'get_current_user_favourites' )->willReturn( [] );
        $shortcode = new \Racketmanager\Presentation\View\Shortcode_Template_Renderer( $renderer, new Club_Presenter(), new Player_Presenter(), new \Racketmanager\Presentation\Presenters\Favourite_Presenter( $gateway ) );
        $vm        = new \Racketmanager\Presentation\View_Models\Player_View_Model( template: 'players', display_name: 'Ann', search_string: 'ann' );

        $shortcode->render( 'players', $vm->template_vars() );

        [ , $passed, $vars ] = $renderer->calls[0];
        $this->assertInstanceOf( \Racketmanager\Presentation\View_Models\Player_View_Model::class, $passed );
        $this->assertSame( 'Ann', $passed->display_name );
        $this->assertSame( 'ann', $passed->search_string );
        $this->assertSame( $vars['favourite_controls'], $passed->favourite_controls );
        $this->assertSame( $vars['favourite_rows'], $passed->favourite_rows );
        $this->assertSame( $passed, $vars['vm'] );
    }

    public function test_shortcode_renderer_without_favourites_keeps_player_vm_identity(): void {
        $renderer  = $this->capturing_renderer();
        $shortcode = new \Racketmanager\Presentation\View\Shortcode_Template_Renderer( $renderer, new Club_Presenter(), new Player_Presenter() );
        $vm        = new \Racketmanager\Presentation\View_Models\Player_View_Model( template: 'player' );

        $shortcode->render( 'player', $vm->template_vars() );

        $this->assertSame( $vm, $renderer->calls[0][1] );
    }

    public function test_team_details_vm_carries_template_context(): void {
        $vm      = new \Racketmanager\Presentation\View_Models\Team_Details_View_Model( show_wtn: true, calendar_url: '/cal' );
        $details = (object) [ 'team' => (object) [ 'id' => 1 ] ];
        $league  = (object) [ 'id' => 2 ];
        $with    = $vm->with_context( $details, $league, $league );

        $this->assertInstanceOf( \Racketmanager\Presentation\View_Models\Team_Details_View_Model::class, $with );
        $this->assertSame( $details, $with->team_details );
        $this->assertSame( $league, $with->object );
        $this->assertSame( $league, $with->league );
        $this->assertTrue( $with->show_wtn );
        $this->assertSame( '/cal', $with->calendar_url );
    }

    public function test_matches_list_template_vars_are_all_properties_of_the_typed_vm(): void {
        $vm = new Matches_List_View_Model(
            template: 'matches-daily',
            matches_list: [ 'League' => [ 1 ] ],
            match_date: '2026-12-10',
            header_level: 2,
            post_id: 9,
            form_action: '/matches/'
        );

        foreach ( $vm->template_vars() as $name => $value ) {
            $this->assertTrue( property_exists( $vm, $name ), "Matches_List_View_Model lacks property '$name' that templates read" );
            $this->assertSame( $value, $vm->$name );
        }
    }
}
