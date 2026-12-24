<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Shortcodes;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Event\DTOs\Event_Clubs_Result;
use Racketmanager\Application\Event\DTOs\Event_Draw_Result;
use Racketmanager\Application\Event\DTOs\Event_Dropdown_Result;
use Racketmanager\Application\Event\DTOs\Event_Matches_Result;
use Racketmanager\Application\Event\DTOs\Event_Page_Result;
use Racketmanager\Application\Event\DTOs\Event_Partner_Result;
use Racketmanager\Application\Event\DTOs\Event_Players_Result;
use Racketmanager\Application\Event\DTOs\Event_Standings_Result;
use Racketmanager\Application\Event\DTOs\Event_Team_Matches_Result;
use Racketmanager\Application\Event\DTOs\Event_Teams_Result;
use Racketmanager\Application\Event\DTOs\Team_Order_Players_Result;
use Racketmanager\Application\Event\Queries\Get_Event_Clubs_Handler;
use Racketmanager\Application\Event\Queries\Get_Event_Draw_Handler;
use Racketmanager\Application\Event\Queries\Get_Event_Dropdown_Handler;
use Racketmanager\Application\Event\Queries\Get_Event_Handler;
use Racketmanager\Application\Event\Queries\Get_Event_Matches_Handler;
use Racketmanager\Application\Event\Queries\Get_Event_Partner_Handler;
use Racketmanager\Application\Event\Queries\Get_Event_Players_Handler;
use Racketmanager\Application\Event\Queries\Get_Event_Standings_Handler;
use Racketmanager\Application\Event\Queries\Get_Event_Team_Matches_Handler;
use Racketmanager\Application\Event\Queries\Get_Event_Teams_Handler;
use Racketmanager\Application\Event\Queries\Get_Team_Order_Players_Handler;
use Racketmanager\Domain\Club\Ports\Club_Repository_Interface;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\Event_Shortcode_Adapter;
use Racketmanager\Presentation\Presenters\Competition_Shortcode_Presenter;
use Racketmanager\Presentation\Presenters\Fixture_Presentation_Adapter;
use Racketmanager\Presentation\Presenters\Tournament_Presenter;
use Racketmanager\Presentation\View_Models\Shortcode_View_Model;
use Racketmanager\Presentation\Presenters\Shortcode_View_Presenter;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;

class Event_Shortcode_Adapter_Test extends TestCase {
    use \Racketmanager\Tests\Helpers\Creates_Event_Row_Collaborators;
    use Manages_Wordpress_Globals;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();
        global $wp;
        // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Intentional: the shortcode adapter reads the WordPress query global.
        $wp = (object) [ 'query_vars' => [] ];
    }

    protected function tearDown(): void {
        $this->restore_globals();
        parent::tearDown();
    }

    private function create_adapter( array $overrides = [] ): Event_Shortcode_Adapter {
        return new Event_Shortcode_Adapter(
            competition_shortcode_presenter: $overrides['competition_shortcode_presenter'] ?? new \Racketmanager\Presentation\Presenters\Competition_Shortcode_Presenter(
                new \Racketmanager\Services\View\Php_View_Renderer( RACKETMANAGER_PATH . 'templates/' ),
                new \Racketmanager\Presentation\Presenters\Club_Presenter(),
                new \Racketmanager\Presentation\Presenters\Player_Presenter()
            ),
            tournament_presenter: $overrides['tournament_presenter'] ?? new \Racketmanager\Presentation\Presenters\Tournament_Presenter(),
            player_presenter: $overrides['player_presenter'] ?? new \Racketmanager\Presentation\Presenters\Player_Presenter(),
            team_details_presenter: $overrides['team_details_presenter'] ?? new \Racketmanager\Presentation\Presenters\Team_Details_Presenter( new \Racketmanager\Infrastructure\Gateways\Option\Wp_Option_Gateway(), new \Racketmanager\Services\Settings_Service() ),
            current_user: $overrides['current_user'] ?? $this->create_current_user(),
            fixture_row_handler: $overrides['fixture_row_handler'] ?? $this->create_fixture_row_handler(),
            template_renderer: $overrides['template_renderer'] ?? new \Racketmanager\Presentation\View\Shortcode_Template_Renderer( new \Racketmanager\Services\View\Php_View_Renderer( RACKETMANAGER_PATH . 'templates/' ), new \Racketmanager\Presentation\Presenters\Club_Presenter(), new \Racketmanager\Presentation\Presenters\Player_Presenter() ),
            view_presenter: $overrides['view_presenter'] ?? $this->createStub( Shortcode_View_Presenter::class ),
            event_handler: $overrides['event_handler'] ?? $this->createStub( Get_Event_Handler::class ),
            standings_handler: $overrides['standings_handler'] ?? $this->createStub( Get_Event_Standings_Handler::class ),
            draw_handler: $overrides['draw_handler'] ?? $this->createStub( Get_Event_Draw_Handler::class ),
            matches_handler: $overrides['matches_handler'] ?? $this->createStub( Get_Event_Matches_Handler::class ),
            clubs_handler: $overrides['clubs_handler'] ?? $this->createStub( Get_Event_Clubs_Handler::class ),
            teams_handler: $overrides['teams_handler'] ?? $this->createStub( Get_Event_Teams_Handler::class ),
            players_handler: $overrides['players_handler'] ?? $this->createStub( Get_Event_Players_Handler::class ),
            partner_handler: $overrides['partner_handler'] ?? $this->createStub( Get_Event_Partner_Handler::class ),
            team_matches_handler: $overrides['team_matches_handler'] ?? $this->createStub( Get_Event_Team_Matches_Handler::class ),
            team_order_players_handler: $overrides['team_order_players_handler'] ?? $this->createStub( Get_Team_Order_Players_Handler::class ),
            dropdown_handler: $overrides['dropdown_handler'] ?? $this->createStub( Get_Event_Dropdown_Handler::class ),
            query_vars: $overrides['query_vars'] ?? new \Racketmanager\Infrastructure\Wordpress\Request\Wp_Query_Vars()
        );
    }

    public function test_all_shortcode_methods_dispatch_to_handlers(): void {
        $methods = [
            'show_event'              => [ 'event_handler', Get_Event_Handler::class, new Event_Page_Result() ],
            'show_event_standings'    => [ 'standings_handler', Get_Event_Standings_Handler::class, new Event_Standings_Result() ],
            'show_event_draw'         => [ 'draw_handler', Get_Event_Draw_Handler::class, new Event_Draw_Result() ],
            'show_event_matches'      => [ 'matches_handler', Get_Event_Matches_Handler::class, new Event_Matches_Result() ],
            'show_event_clubs'        => [ 'clubs_handler', Get_Event_Clubs_Handler::class, new Event_Clubs_Result() ],
            'show_event_teams'        => [ 'teams_handler', Get_Event_Teams_Handler::class, new Event_Teams_Result() ],
            'show_event_players'      => [ 'players_handler', Get_Event_Players_Handler::class, new Event_Players_Result() ],
            'show_event_partner'      => [ 'partner_handler', Get_Event_Partner_Handler::class, new Event_Partner_Result() ],
            'show_event_team_matches' => [ 'team_matches_handler', Get_Event_Team_Matches_Handler::class, new Event_Team_Matches_Result() ],
            'show_team_order_players' => [ 'team_order_players_handler', Get_Team_Order_Players_Handler::class, new Team_Order_Players_Result() ],
            'show_dropdown'           => [ 'dropdown_handler', Get_Event_Dropdown_Handler::class, new Event_Dropdown_Result() ],
        ];

        foreach ( $methods as $method => [ $key, $class, $result_dto ] ) {
            $handler = $this->createMock( $class );
            $handler->expects( $this->once() )->method( 'handle' )->willReturn( $result_dto );
            $presenter = $this->createMock( Shortcode_View_Presenter::class );
            $presenter->expects( $this->once() )->method( 'render' )->willReturn( "output_for_{$method}" );

            $adapter = $this->create_adapter(
                [
                    $key             => $handler,
                    'view_presenter' => $presenter,
                ]
            );

            $result = $adapter->$method( [ 'id' => 10 ] );
            $this->assertSame( "output_for_{$method}", $result, "Failed for {$method}" );
        }
    }

    public function test_every_event_method_maps_query_error_codes_to_text(): void {
        $methods = [
            'show_event'              => [ 'event_handler', Get_Event_Handler::class, Event_Page_Result::class ],
            'show_event_standings'    => [ 'standings_handler', Get_Event_Standings_Handler::class, Event_Standings_Result::class ],
            'show_event_draw'         => [ 'draw_handler', Get_Event_Draw_Handler::class, Event_Draw_Result::class ],
            'show_event_matches'      => [ 'matches_handler', Get_Event_Matches_Handler::class, Event_Matches_Result::class ],
            'show_event_clubs'        => [ 'clubs_handler', Get_Event_Clubs_Handler::class, Event_Clubs_Result::class ],
            'show_event_teams'        => [ 'teams_handler', Get_Event_Teams_Handler::class, Event_Teams_Result::class ],
            'show_event_players'      => [ 'players_handler', Get_Event_Players_Handler::class, Event_Players_Result::class ],
            'show_event_partner'      => [ 'partner_handler', Get_Event_Partner_Handler::class, Event_Partner_Result::class ],
            'show_event_team_matches' => [ 'team_matches_handler', Get_Event_Team_Matches_Handler::class, Event_Team_Matches_Result::class ],
            'show_team_order_players' => [ 'team_order_players_handler', Get_Team_Order_Players_Handler::class, Team_Order_Players_Result::class ],
            'show_dropdown'           => [ 'dropdown_handler', Get_Event_Dropdown_Handler::class, Event_Dropdown_Result::class ],
        ];
        foreach ( $methods as $method => [ $key, $class, $dto ] ) {
            $handler = $this->createStub( $class );
            $handler->method( 'handle' )->willReturn( $dto::error( \Racketmanager\Application\Common\Query_Error::EVENT_NOT_FOUND_FOR_COMPETITION->value ) );
            $presenter = $this->createMock( Shortcode_View_Presenter::class );
            $presenter->expects( $this->once() )->method( 'render' )
                ->with( $this->callback( fn( Shortcode_View_Model $vm ): bool => 'Event not found for competition' === $vm->error_message ) )
                ->willReturn( 'ok' );
            $adapter = $this->create_adapter( [ $key => $handler, 'view_presenter' => $presenter ] );
            $this->assertSame( 'ok', $adapter->$method( [ 'id' => 10 ] ), $method );
        }
    }

    public function test_present_event_maps_menu_label_codes(): void {
        $vm = $this->create_adapter()->present_event(
            new Event_Page_Result(
                template: 'event',
                menu_options: [ 'draw' => [ 'description' => 'draw' ], 'standings' => [ 'description' => 'standings' ] ]
            )
        );
        $this->assertSame( 'Draw', $vm->vars['menu_options']['draw']['description'] );
        $this->assertSame( 'Standings', $vm->vars['menu_options']['standings']['description'] );
    }

    public function test_partner_error_is_rendered_as_modal_and_other_errors_as_generic(): void {
        foreach ( [
            [ 'show_event_partner', 'partner_handler', Get_Event_Partner_Handler::class, Event_Partner_Result::error( 'Partner unavailable' ), 'modal', 'Partner unavailable' ],
            [ 'show_event', 'event_handler', Get_Event_Handler::class, Event_Page_Result::error( 'Event unavailable' ), null, 'Event unavailable' ],
        ] as [ $method, $key, $class, $result, $variant, $message ] ) {
            $handler = $this->createMock( $class );
            $handler->expects( $this->once() )->method( 'handle' )->willReturn( $result );
            $presenter = $this->createMock( Shortcode_View_Presenter::class );
            $presenter->expects( $this->once() )->method( 'render' )
                ->with(
                    $this->callback(
                        function ( Shortcode_View_Model $vm ) use ( $variant, $message ): bool {
                            $this->assertTrue( $vm->is_error() );
                            $this->assertSame( $message, $vm->error_message );
                            $this->assertSame( $variant, $vm->error_variant );
                            return true;
                        }
                    )
                )->willReturn( 'error rendered' );

            $this->assertSame(
                'error rendered',
                $this->create_adapter(
                    [
                        $key             => $handler,
                        'view_presenter' => $presenter,
                    ]
                )->$method( [ 'id' => 10 ] )
            );
        }
    }

    public function test_teams_list_uses_default_team_details_presenter_when_not_injected(): void {
        $event = (object) [ 'name' => 'Summer Open', 'competition' => (object) [ 'type' => 'league' ] ];
        $vm = $this->create_adapter()->present_teams(
            new Event_Teams_Result(
                event: $event,
                teams: [],
                curr_season: '2026',
                template: 'teams-list'
            )
        );

        $this->assertSame( 'teams-list', $vm->template );
        $this->assertSame( [], $vm->vars['team_rows'] );
        $this->assertSame( 'event', $vm->template_type );
    }

    public function test_cup_event_teams_render_shared_rows_with_distinct_team_ids(): void {
        $teams = [
            (object) [ 'id' => 9, 'team_id' => 301, 'name' => 'Alpha 1st', 'league_title' => 'Premier', 'club' => (object) [ 'id' => 10, 'shortcode' => 'ALPH' ], 'player_count' => 4 ],
            (object) [ 'id' => 9, 'team_id' => 302, 'name' => 'Alpha 2nd', 'league_title' => 'Premier', 'club' => (object) [ 'id' => 10, 'shortcode' => 'ALPH' ], 'player_count' => 6 ],
        ];
        $event = (object) [
            'id' => 7,
            'name' => 'Summer Cup',
            'teams' => $teams,
            'current_season' => [ 'name' => '2026' ],
            'competition' => (object) [ 'type' => 'cup' ],
        ];

        $vm = $this->create_adapter()->present_teams( new Event_Teams_Result( event: $event, teams: $teams, curr_season: '2026', template: 'teams' ) );

        $this->assertSame( 'teams', $vm->template );
        $this->assertSame( [ 301, 302 ], array_map( static fn( $row ): int => $row->id, $vm->vars['team_rows'] ) );
        $this->assertCount( 2, $vm->vars['team_rows_html'] );
        $this->assertStringContainsString( 'data-link-id="301" data-link-type="teams"', $vm->vars['team_rows_html'][0] );
        $this->assertStringContainsString( 'data-link-id="302" data-link-type="teams"', $vm->vars['team_rows_html'][1] );
        $this->assertStringContainsString( '4 Players', $vm->vars['team_rows_html'][0] );
        $this->assertStringContainsString( '6 Players', $vm->vars['team_rows_html'][1] );
    }

    public function test_finals_assemble_fixture_rows_without_membership_lookup_until_presenter_maps_flag(): void {
        $fixture = new Fixture();
        $fixture->set_home_team( '10' );
        $fixture->set_away_team( '20' );

        $clubs = $this->createMock( Club_Repository_Interface::class );
        $clubs->expects( self::never() )->method( 'is_player_in_club' );

        $tournament_presenter = $this->createMock( Tournament_Presenter::class );
        $tournament_presenter->expects( self::once() )->method( 'is_tournament_competition' )->with( null )->willReturn( false );
        $tournament_presenter->expects( self::once() )
            ->method( 'present_match_list' )
            ->with(
                self::callback(
                    function ( array $matches ) use ( $fixture ): bool {
                        self::assertCount( 1, $matches );
                        self::assertInstanceOf( Fixture_Presentation_Adapter::class, $matches[0] );
                        self::assertSame( $fixture, $matches[0]->fixture );
                        return true;
                    }
                ),
                false,
                array( 'show_header' => false )
            )
            ->willReturn( [] );

        $event = (object) array(
            'leagues' => array(
                (object) array(
                    'finals' => array(
                        (object) array( 'matches' => array( $fixture ) ),
                    ),
                ),
            ),
        );
        $adapter = $this->create_adapter(
            array(
                'tournament_presenter' => $tournament_presenter,
                'fixture_row_handler'  => $this->create_fixture_row_handler( $clubs ),
            )
        );

        $adapter->present_matches( new Event_Matches_Result( event: $event ) );
    }

    public function test_finals_logged_in_member_sets_membership_flag_on_adapter(): void {
        $fixture = new Fixture();
        $fixture->set_home_team( '10' );
        $fixture->set_away_team( '20' );

        $clubs = $this->createMock( Club_Repository_Interface::class );
        $clubs->expects( self::once() )->method( 'is_player_in_club' )
            ->with( array( 'team' => 10, 'player' => 7, 'active' => true ) )->willReturn( true );

        $tournament_presenter = $this->createMock( Tournament_Presenter::class );
        $tournament_presenter->method( 'is_tournament_competition' )->willReturn( false );
        $tournament_presenter->expects( self::once() )->method( 'present_match_list' )
            ->with(
                self::callback(
                    function ( array $matches ): bool {
                        self::assertTrue( $matches[0]->player_in_either_club );
                        return true;
                    }
                ),
                false,
                array( 'show_header' => false )
            )->willReturn( [] );

        $event = (object) array( 'leagues' => array( (object) array( 'finals' => array( (object) array( 'matches' => array( $fixture ) ) ) ) ) );
        $adapter = $this->create_adapter(
            array(
                'tournament_presenter' => $tournament_presenter,
                'fixture_row_handler'  => $this->create_fixture_row_handler( $clubs ),
                'current_user'         => $this->create_current_user( 7 ),
            )
        );
        $adapter->present_matches( new Event_Matches_Result( event: $event ) );
    }

    public function test_highlighted_team_assembles_rows_without_membership_lookup(): void {
        $fixture = new Fixture();
        $fixture->set_home_team( '10' );
        $fixture->set_away_team( '20' );

        $clubs = $this->createMock( Club_Repository_Interface::class );
        $clubs->expects( self::never() )->method( 'is_player_in_club' );

        $competition = (object) array( 'is_player_entry' => false );
        $tournament_presenter = $this->createMock( Tournament_Presenter::class );
        $tournament_presenter->expects( self::once() )->method( 'is_tournament_competition' )->with( $competition )->willReturn( false );
        $tournament_presenter->expects( self::once() )
            ->method( 'present_match_list' )
            ->with(
                self::callback(
                    function ( array $matches ) use ( $fixture ): bool {
                        self::assertCount( 1, $matches );
                        self::assertInstanceOf( Fixture_Presentation_Adapter::class, $matches[0] );
                        self::assertSame( $fixture, $matches[0]->fixture );
                        return true;
                    }
                ),
                false,
                array( 'current_team' => 10, 'show_header' => false )
            )
            ->willReturn( [] );

        $event = (object) array( 'competition' => $competition );
        $team  = (object) array( 'id' => 10, 'matches' => array( $fixture ) );
        $competition_presenter = $this->createStub( Competition_Shortcode_Presenter::class );
        $competition_presenter->method( 'present_event_teams_links' )->willReturn( [] );
        $adapter = $this->create_adapter(
            array(
                'competition_shortcode_presenter' => $competition_presenter,
                'tournament_presenter'            => $tournament_presenter,
                'fixture_row_handler'             => $this->create_fixture_row_handler( $clubs ),
            )
        );

        $adapter->present_teams( new Event_Teams_Result( event: $event, team: $team ) );
    }

    public function test_club_match_and_result_groups_assemble_rows_without_membership_lookup(): void {
        $fixture = new Fixture();
        $fixture->set_home_team( '10' );
        $fixture->set_away_team( '20' );

        $clubs = $this->createMock( Club_Repository_Interface::class );
        $clubs->expects( self::never() )->method( 'is_player_in_club' );

        $competition          = (object) array( 'is_player_entry' => false );
        $tournament_presenter = $this->createMock( Tournament_Presenter::class );
        $tournament_presenter->method( 'is_tournament_competition' )->willReturn( false );
        $tournament_presenter->expects( self::exactly( 2 ) )
            ->method( 'present_match_group' )
            ->with(
                '2026-01-01',
                self::callback(
                    function ( array $matches ) use ( $fixture ): bool {
                        self::assertCount( 1, $matches );
                        self::assertInstanceOf( Fixture_Presentation_Adapter::class, $matches[0] );
                        self::assertSame( $fixture, $matches[0]->fixture );
                        return true;
                    }
                ),
                false,
                array( 'current_club' => 10, 'show_header' => true, 'by_date' => true )
            )
            ->willReturnCallback(
                static fn( string $key ): \Racketmanager\Presentation\View_Models\Team_Matches_Group_View_Model => new \Racketmanager\Presentation\View_Models\Team_Matches_Group_View_Model( key: $key, header: '' )
            );

        $event      = (object) array( 'competition' => $competition );
        $event_club = (object) array(
            'id'      => 10,
            'matches' => array( '2026-01-01' => array( $fixture ) ),
            'results' => array( '2026-01-01' => array( $fixture ) ),
        );
        $competition_presenter = $this->createStub( Competition_Shortcode_Presenter::class );
        $competition_presenter->method( 'present_event_club_detail_links' )->willReturn(
            array( 'club_url' => '', 'team_links' => [], 'player_links' => [] )
        );
        $adapter = $this->create_adapter(
            array(
                'competition_shortcode_presenter' => $competition_presenter,
                'tournament_presenter'            => $tournament_presenter,
                'fixture_row_handler'             => $this->create_fixture_row_handler( $clubs ),
            )
        );

        $adapter->present_clubs( new Event_Clubs_Result( event: $event, event_club: $event_club ) );
    }

    public function test_normalize_atts_resolves_event_id_and_name_from_query_vars(): void {
        global $wp;

        $handler = $this->createMock( Get_Event_Handler::class );
        $handler->expects( $this->once() )
            ->method( 'handle' )
            ->with(
                $this->callback(
                    function ( $query ) {
                        return 42 === $query->event_id;
                    }
                )
            )
            ->willReturn( new Event_Page_Result() );

        $presenter = $this->createStub( Shortcode_View_Presenter::class );
        $presenter->method( 'render' )->willReturn( 'rendered_event' );

        // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Intentional: exercise event id resolution from the WordPress query global.
        $wp = (object) [ 'query_vars' => [ 'event_id' => '42' ] ];
        $adapter = $this->create_adapter(
            [
                'event_handler'  => $handler,
                'view_presenter' => $presenter,
            ]
        );

        $output = $adapter->show_event( [] );
        $this->assertSame( 'rendered_event', $output );

        // Test name resolution from the event query var with hyphen replacement
        // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Intentional: exercise event name resolution from the WordPress query global.
        $wp = (object) [ 'query_vars' => [ 'event' => 'mens-singles' ] ];
        $name_handler = $this->createMock( Get_Event_Handler::class );
        $name_handler->expects( $this->once() )
            ->method( 'handle' )
            ->with(
                $this->callback(
                    function ( $query ) {
                        return 'mens singles' === $query->event_name;
                    }
                )
            )
            ->willReturn( new Event_Page_Result() );

        $adapter2 = $this->create_adapter(
            [
                'event_handler'  => $name_handler,
                'view_presenter' => $presenter,
            ]
        );

        $output2 = $adapter2->show_event( [] );
        $this->assertSame( 'rendered_event', $output2 );
    }
}
