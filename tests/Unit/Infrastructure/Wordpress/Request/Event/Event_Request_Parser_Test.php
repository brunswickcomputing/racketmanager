<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Request\Event;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Racketmanager\Infrastructure\Wordpress\Request\Event\Event_Request_Parser;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;

require_once dirname( __DIR__, 5 ) . '/wp-stubs.php';

final class Event_Request_Parser_Test extends TestCase {
    use Manages_Wordpress_Globals;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();
        $_GET     = [];
        $_POST    = [];
        $_REQUEST = [];
        unset( $GLOBALS['wp_query'] );
        $GLOBALS['query_vars'] = [];
    }

    protected function tearDown(): void {
        $this->restore_globals();
        parent::tearDown();
    }

    #[DataProvider( 'event_identifier_cases' )]
    public function test_identifier_precedence_is_consistent_across_all_queries(
        string $method,
        array $atts,
        array $query_vars,
        ?int $expected_id,
        ?string $expected_name
    ): void {
        $query = call_user_func( [ Event_Request_Parser::class, $method ], $atts, $query_vars );

        $this->assertSame( $expected_id, $query->event_id );
        $this->assertSame( $expected_name, $query->event_name );
    }

    public static function event_identifier_cases(): array {
        $methods = [
            'event',
            'event_standings',
            'event_draw',
            'event_matches',
            'event_clubs',
            'event_teams',
            'event_players',
            'event_partner',
            'event_team_matches',
            'team_order_players',
            'event_dropdown',
        ];
        $identifiers = [
            'shortcode id wins' => [
                [ 'id' => '42', 'event_id' => '41', 'event_name' => 'ignored name', 'event' => 'ignored event' ],
                [],
                42,
                null,
            ],
            'event id follows shortcode id' => [
                [ 'event_id' => '41', 'event_name' => 'ignored name' ],
                [],
                41,
                null,
            ],
            'event name wins over event alias' => [
                [ 'event_name' => 'named event', 'event' => 'event alias' ],
                [ 'event' => 'query event' ],
                null,
                'named event',
            ],
            'event alias wins over query var' => [
                [ 'event' => 'event alias' ],
                [ 'event' => 'query-event' ],
                null,
                'event alias',
            ],
            'query var event slug is decoded' => [
                [],
                [ 'event' => 'query-event-name' ],
                null,
                'query event name',
            ],
            'zero id falls through to event id' => [
                [ 'id' => '0', 'event_id' => '7', 'event_name' => 'ignored name' ],
                [],
                7,
                null,
            ],
            'non-numeric id falls through to event name' => [
                [ 'id' => 'abc', 'event_name' => 'fallback event' ],
                [],
                null,
                'fallback event',
            ],
            'missing identifier stays null' => [
                [],
                [],
                null,
                null,
            ],
        ];

        $cases = [];
        foreach ( $methods as $method ) {
            foreach ( $identifiers as $label => [ $atts, $query_vars, $expected_id, $expected_name ] ) {
                $cases[ $method . ': ' . $label ] = [ $method, $atts, $query_vars, $expected_id, $expected_name ];
            }
        }

        return $cases;
    }

    public function test_blank_season_and_template_keep_event_query_types(): void {
        $query = Event_Request_Parser::event_standings( [ 'season' => '', 'template' => '' ] );

        $this->assertNull( $query->season );
        $this->assertSame( '', $query->template );
    }

    public function test_event_tab_prefers_get_then_shortcode_attributes_then_query_vars(): void {
        $this->assertSame(
            'get-tab',
            Event_Request_Parser::event( [ 'tab' => 'shortcode-tab' ], [ 'tab' => 'query-tab' ], [ 'tab' => 'get-tab' ] )->tab
        );
        $this->assertSame(
            'shortcode-tab',
            Event_Request_Parser::event( [ 'tab' => 'shortcode-tab' ], [ 'tab' => 'query-tab' ] )->tab
        );
        $this->assertSame( 'query-tab', Event_Request_Parser::event( [], [ 'tab' => 'query-tab' ] )->tab );
    }

    #[DataProvider( 'singular_tab_cases' )]
    public function test_event_infers_singular_tabs_from_request_identifiers( array $query_vars, array $get, string $expected_tab ): void {
        $query = Event_Request_Parser::event( [], $query_vars, $get );

        $this->assertSame( $expected_tab, $query->tab );
        $this->assertTrue( $query->is_singular );
    }

    public static function singular_tab_cases(): array {
        return [
            'player query var' => [ [ 'player_id' => 'player-name' ], [], 'players' ],
            'club query var'   => [ [ 'club_name' => 'club-name' ], [], 'clubs' ],
            'team query var'   => [ [ 'team' => 'team-name' ], [], 'teams' ],
            'player GET value' => [ [], [ 'player_id' => 'player-name' ], 'players' ],
            'club GET value'   => [ [], [ 'club_name' => 'club-name' ], 'clubs' ],
            'team GET value'   => [ [], [ 'team' => 'team-name' ], 'teams' ],
        ];
    }

    public function test_event_club_team_and_player_identifiers_use_expected_fallbacks(): void {
        $this->assertSame( 'club-list', Event_Request_Parser::event_clubs( [ 'clubs' => 'club-list', 'club_id' => 'ignored' ] )->club_id );
        $this->assertSame( 'club-id', Event_Request_Parser::event_clubs( [ 'club_id' => 'club-id' ] )->club_id );
        $this->assertSame( 'east club', Event_Request_Parser::event_clubs( [], [ 'club_name' => 'east-club' ] )->club_id );

        $this->assertSame( 'team-name', Event_Request_Parser::event_teams( [ 'team' => 'team-name', 'team_id' => 'ignored' ] )->team );
        $this->assertSame( 'team-id', Event_Request_Parser::event_teams( [ 'team_id' => 'team-id' ] )->team );
        $this->assertSame( '301', Event_Request_Parser::event_teams( [ 'teams' => '301' ] )->team, 'AJAX tab_data passes the selected team as `teams`.' );
        $this->assertSame( 'women team', Event_Request_Parser::event_teams( [], [ 'team' => 'women-team' ] )->team );

        $this->assertSame( 'player-list', Event_Request_Parser::event_players( [ 'players' => 'player-list', 'player_id' => 'ignored' ] )->player_id );
        $this->assertSame( 'player-id', Event_Request_Parser::event_players( [ 'player_id' => 'player-id' ] )->player_id );
        $this->assertSame( 'john smith', Event_Request_Parser::event_players( [], [ 'player_id' => 'John-Smith' ] )->player_id );
    }

    public function test_event_partner_converts_numeric_identifiers_and_preserves_strings(): void {
        $query = Event_Request_Parser::event_partner(
            [ 'player' => '23', 'partner_id' => 'partner-name', 'tournament_id' => '17' ]
        );

        $this->assertSame( 23, $query->player_id );
        $this->assertSame( 'partner-name', $query->partner_id );
        $this->assertSame( 17, $query->tournament_id );
    }
}
