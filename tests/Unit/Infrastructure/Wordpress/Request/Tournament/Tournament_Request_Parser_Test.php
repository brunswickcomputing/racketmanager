<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Request\Tournament;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Racketmanager\Infrastructure\Wordpress\Request\Request_Context;
use Racketmanager\Infrastructure\Wordpress\Request\Tournament\Tournament_Request_Parser;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;

require_once dirname( __DIR__, 5 ) . '/wp-stubs.php';

final class Tournament_Request_Parser_Test extends TestCase {
    use Manages_Wordpress_Globals;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();
        $_GET     = [];
        $_POST    = [];
        $_REQUEST = [];
        unset( $GLOBALS['wp_query'] );
        $GLOBALS['query_vars'] = [];
        Request_Context::set_query_vars( null );
    }

    protected function tearDown(): void {
        Request_Context::set_query_vars( null );
        $this->restore_globals();
        parent::tearDown();
    }

    #[DataProvider( 'tournament_identifier_cases' )]
    public function test_tournament_identifier_precedence_is_consistent_across_queries(
        string $method,
        array $atts,
        array $query_vars,
        array $get,
        int|string|null $expected_id
    ): void {
        $query = call_user_func( [ Tournament_Request_Parser::class, $method ], $atts, $query_vars, $get );

        $this->assertSame( $expected_id, $query->tournament_id );
    }

    public static function tournament_identifier_cases(): array {
        $methods = [
            'tournament_overview',
            'tournament_events',
            'tournament_draws',
            'tournament_players',
            'tournament_matches',
            'tournament_winners',
            'order_of_play',
        ];
        $identifiers = [
            'shortcode id wins over every request source' => [
                [ 'id' => '42' ],
                [ 'tournament_id' => '40', 'id' => '38' ],
                [ 'tournament_id' => '41', 'id' => '39' ],
                42,
            ],
            'GET tournament_id wins over query var and GET id' => [
                [],
                [ 'tournament_id' => '40', 'id' => '38' ],
                [ 'tournament_id' => '41', 'id' => '39' ],
                41,
            ],
            'query tournament_id wins over GET id' => [
                [],
                [ 'tournament_id' => '40', 'id' => '38' ],
                [ 'id' => '39' ],
                40,
            ],
            'GET id wins over query id' => [
                [],
                [ 'id' => '38' ],
                [ 'id' => '39' ],
                39,
            ],
            'query id is the final fallback' => [ [], [ 'id' => '38' ], [], 38 ],
            'zero shortcode id falls through' => [ [ 'id' => '0' ], [], [ 'tournament_id' => '41' ], 41 ],
            'blank shortcode id falls through' => [ [ 'id' => '' ], [], [ 'tournament_id' => '41' ], 41 ],
            'zero GET tournament id falls through' => [ [], [ 'tournament_id' => '40' ], [ 'tournament_id' => '0' ], 40 ],
            'blank GET tournament id falls through' => [ [], [ 'tournament_id' => '40' ], [ 'tournament_id' => '' ], 40 ],
            'missing identifier stays null' => [ [], [], [], null ],
        ];

        $cases = [];
        foreach ( $methods as $method ) {
            foreach ( $identifiers as $label => [ $atts, $query_vars, $get, $expected_id ] ) {
                $cases[ $method . ': ' . $label ] = [ $method, $atts, $query_vars, $get, $expected_id ];
            }
        }

        return $cases;
    }

    #[DataProvider( 'tournament_filter_precedence_cases' )]
    public function test_filter_precedence_and_source_normalization(
        string $method,
        array $atts,
        array $query_vars,
        array $get,
        string $property,
        int|string|null $expected_value
    ): void {
        $query = call_user_func( [ Tournament_Request_Parser::class, $method ], $atts, $query_vars, $get );

        $this->assertSame( $expected_value, $query->{$property} );
    }

    public static function tournament_filter_precedence_cases(): array {
        return [
            'event attribute wins and hyphen becomes a space' => [
                'tournament_events', [ 'events' => 'women-singles' ], [ 'event' => 'query-event' ], [ 'event' => 'get-event' ], 'event_id', 'women singles',
            ],
            'GET event wins over query var and is stripped' => [
                'tournament_events', [ 'events' => '' ], [ 'event' => 'query-event' ], [ 'event' => '<b>mens-doubles</b>' ], 'event_id', 'mens doubles',
            ],
            'query event is the final fallback' => [
                'tournament_events', [], [ 'event' => 'junior-singles' ], [], 'event_id', 'junior singles',
            ],
            'draw attribute wins and hyphen becomes a space' => [
                'tournament_draws', [ 'draws' => 'main-draw' ], [ 'draw' => 'query-draw' ], [ 'draw' => 'get-draw' ], 'draw_id', 'main draw',
            ],
            'GET draw wins over query var and is stripped' => [
                'tournament_draws', [ 'draws' => '' ], [ 'draw' => 'query-draw' ], [ 'draw' => '<i>qualifying-draw</i>' ], 'draw_id', 'qualifying draw',
            ],
            'query draw is the final fallback' => [
                'tournament_draws', [], [ 'draw' => 'secondary-draw' ], [], 'draw_id', 'secondary draw',
            ],
            'player attribute wins without re-decoding' => [
                'tournament_players', [ 'players' => 'Jane-Smith' ], [ 'player' => 'query-player' ], [ 'player' => 'get-player' ], 'player_id', 'Jane-Smith',
            ],
            'GET player wins and decodes the slug' => [
                'tournament_players', [ 'players' => '' ], [ 'player' => 'query-player' ], [ 'player' => '<b>Jane-Smith</b>' ], 'player_id', 'jane smith',
            ],
            'query player is decoded as the final fallback' => [
                'tournament_players', [], [ 'player' => 'Mary-Smith' ], [], 'player_id', 'mary smith',
            ],
            'match date attribute wins' => [
                'tournament_matches', [ 'match_date' => '2026-04-04' ], [ 'match_date' => '2026-05-05' ], [ 'match_date' => '2026-06-06' ], 'match_date', '2026-04-04',
            ],
            'GET match date wins over query var and is stripped' => [
                'tournament_matches', [ 'match_date' => '' ], [ 'match_date' => '2026-05-05' ], [ 'match_date' => '<b>2026-06-06</b>' ], 'match_date', '2026-06-06',
            ],
            'query match date is the final fallback' => [
                'tournament_matches', [], [ 'match_date' => '2026-07-07' ], [], 'match_date', '2026-07-07',
            ],
        ];
    }

    public function test_tournament_query_decodes_slug_and_prefers_shortcode_over_get_and_query_vars(): void {
        $query = Tournament_Request_Parser::tournament(
            [ 'tournament' => 'Summer-Open', 'event' => 'shortcode-event' ],
            [ 'tournament' => 'query-open', 'event' => 'query-event' ],
            [ 'tournament' => 'get-open' ]
        );

        $this->assertSame( 'summer open', $query->tournament );
        $this->assertSame( 'shortcode-event', $query->event );

        $get_query = Tournament_Request_Parser::tournament( [], [ 'tournament' => 'query-open' ], [ 'tournament' => '<b>Get-Open</b>' ] );
        $this->assertSame( 'get open', $get_query->tournament );

        $query_var_query = Tournament_Request_Parser::tournament( [], [ 'tournament' => 'Query-Open' ] );
        $this->assertSame( 'query open', $query_var_query->tournament );
    }

    public function test_tournament_match_decodes_slugs_converts_match_ids_and_trims_referrer(): void {
        $query = Tournament_Request_Parser::tournament_match(
            [ 'tournament' => 'Summer-Open', 'match_id' => '123' ],
            [ 'tournament' => 'ignored-query', 'match_id' => '456' ],
            [ 'tournament' => 'ignored-get', 'match_id' => '789' ],
            '  /tournaments/results/?round=1  '
        );

        $this->assertSame( 'summer open', $query->tournament );
        $this->assertSame( 123, $query->fixture_id );
        $this->assertSame( '/tournaments/results/?round=1', $query->referrer );

        $get_query = Tournament_Request_Parser::tournament_match(
            [ 'tournament' => '', 'match_id' => '0' ],
            [ 'tournament' => 'query-open', 'match_id' => '456' ],
            [ 'tournament' => '<b>Get-Open</b>', 'match_id' => '789' ],
            '   '
        );
        $this->assertSame( 'get open', $get_query->tournament );
        $this->assertSame( 789, $get_query->fixture_id );
        $this->assertNull( $get_query->referrer );

        $query_var_query = Tournament_Request_Parser::tournament_match( [], [ 'tournament' => 'Query-Open', 'match_id' => '456' ] );
        $this->assertSame( 'query open', $query_var_query->tournament );
        $this->assertSame( 456, $query_var_query->fixture_id );
    }

    public function test_tournament_withdrawal_normalizes_numeric_and_string_ids_and_blank_modal(): void {
        $numeric = Tournament_Request_Parser::tournament_withdrawal( [ 'id' => '42', 'player_id' => '7', 'modal' => 'confirm' ] );
        $this->assertSame( 42, $numeric->tournament_id );
        $this->assertSame( 7, $numeric->player_id );
        $this->assertSame( 'confirm', $numeric->modal );

        $string = Tournament_Request_Parser::tournament_withdrawal( [ 'id' => '  summer-open  ', 'player_id' => 'player-name', 'modal' => '  ' ] );
        $this->assertSame( 'summer-open', $string->tournament_id );
        $this->assertSame( 'player-name', $string->player_id );
        $this->assertNull( $string->modal );

        $this->assertNull( Tournament_Request_Parser::tournament_withdrawal( [] )->tournament_id );
    }

    public function test_latest_tournament_age_group_source_precedence_and_sanitization(): void {
        $attribute = Tournament_Request_Parser::latest_tournament(
            [ 'age_group' => 'U16', 'template' => 'cards' ],
            [ 'age_group' => 'query-age' ],
            [ 'age_group' => 'get-age' ]
        );
        $this->assertSame( 'U16', $attribute->age_group );
        $this->assertSame( 'cards', $attribute->template );

        $get = Tournament_Request_Parser::latest_tournament(
            [ 'age_group' => '' ],
            [ 'age_group' => 'query-age' ],
            [ 'age_group' => '<b>U18 Girls</b>' ]
        );
        $this->assertSame( 'U18 Girls', $get->age_group );

        $query_var = Tournament_Request_Parser::latest_tournament( [], [ 'age_group' => '  U14  ' ] );
        $this->assertSame( 'U14', $query_var->age_group );
        $this->assertNull( Tournament_Request_Parser::latest_tournament( [] )->age_group );
    }

    public function test_generate_tournament_bracket_overrides_post_values_and_defaults_rounds(): void {
        $command = Tournament_Request_Parser::generate_tournament_bracket(
            [
                'league' => '1',
                'league_id' => '2',
                'tournament_id' => '3',
                'tournamentId' => '4',
                'season' => '2026',
                'action' => 'replace',
                'rounds' => [ 'final' => [ 'team1' => 1 ] ],
            ],
            9,
            10,
            '2027'
        );

        $this->assertSame( 9, $command->league_id );
        $this->assertSame( 10, $command->tournament_id );
        $this->assertSame( '2027', $command->season );
        $this->assertSame( 'replace', $command->action );
        $this->assertSame( [ 'final' => [ 'team1' => 1 ] ], $command->rounds );

        $post_values = Tournament_Request_Parser::generate_tournament_bracket(
            [ 'league' => '5', 'league_id' => '6', 'tournament_id' => '7', 'tournamentId' => '8', 'season' => '2028', 'rounds' => 'not-an-array' ]
        );
        $this->assertSame( 5, $post_values->league_id );
        $this->assertSame( 7, $post_values->tournament_id );
        $this->assertSame( '2028', $post_values->season );
        $this->assertSame( 'add', $post_values->action );
        $this->assertSame( [], $post_values->rounds );
    }

    public function test_tournament_payment_integer_fallbacks_prefer_camel_case_and_skip_blank_values(): void {
        $command = Tournament_Request_Parser::create_tournament_payment(
            [
                'invoiceId' => '1',
                'invoice_id' => '2',
                'tournamentId' => '',
                'tournament_id' => '12',
                'playerId' => '3',
                'player_id' => '4',
            ]
        );

        $this->assertSame( 1, $command->invoice_id );
        $this->assertSame( 12, $command->tournament_id );
        $this->assertSame( 3, $command->player_id );
    }
}
