<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Request\League;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Racketmanager\Infrastructure\Wordpress\Request\League\League_Request_Parser;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;

require_once dirname( __DIR__, 5 ) . '/wp-stubs.php';

final class League_Request_Parser_Test extends TestCase {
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

    #[DataProvider( 'league_id_precedence_cases' )]
    public function test_league_id_precedence_matches_each_query(
        string $method,
        array $atts,
        int $expected_id
    ): void {
        $query = call_user_func( [ League_Request_Parser::class, $method ], $atts );

        $this->assertSame( $expected_id, $query->league_id );
    }

    public static function league_id_precedence_cases(): array {
        $league_id_first = [
            'league_championship',
            'league_standings',
            'league_crosstable',
            'league_matches',
            'league_teams',
            'league_players',
        ];
        $id_first = [
            'league_last_5',
            'league_match_dropdown',
            'league_season_dropdown',
        ];

        $cases = [];
        foreach ( $league_id_first as $method ) {
            $cases[ $method . ' prefers league_id' ] = [ $method, [ 'id' => '11', 'league_id' => '12' ], 12 ];
            $cases[ $method . ' falls back to id' ]    = [ $method, [ 'id' => '11' ], 11 ];
        }
        foreach ( $id_first as $method ) {
            $cases[ $method . ' prefers id' ]         = [ $method, [ 'id' => '11', 'league_id' => '12' ], 11 ];
            $cases[ $method . ' falls back to league_id' ] = [ $method, [ 'league_id' => '12' ], 12 ];
        }

        return $cases;
    }

    public function test_league_id_uses_default_when_attributes_have_no_identifier(): void {
        $this->assertSame( 17, League_Request_Parser::league_championship( [], 17 )->league_id );
    }

    #[DataProvider( 'league_name_precedence_cases' )]
    public function test_archive_league_name_fallback_chain(
        array $atts,
        array $query_vars,
        ?string $default_league_name,
        ?string $expected_name
    ): void {
        $query = League_Request_Parser::league_archive( $atts, $query_vars, $default_league_name );

        $this->assertSame( $expected_name, $query->league_name );
    }

    public static function league_name_precedence_cases(): array {
        return [
            'league_name atts win'       => [ [ 'league_name' => 'League Name', 'league' => 'League Alias' ], [ 'league_name' => 'query-name' ], null, 'League Name' ],
            'league alias atts fallback' => [ [ 'league' => 'League Alias' ], [ 'league_name' => 'query-name' ], null, 'League Alias' ],
            'league_name query slug'     => [ [], [ 'league_name' => 'query-league-name' ], null, 'query league name' ],
            'league query slug fallback' => [ [], [ 'league' => 'query-league' ], null, 'query league' ],
            'default league name fallback' => [ [], [], 'Default League', 'Default League' ],
            'no league name'             => [ [], [], null, null ],
        ];
    }

    public function test_archive_converts_zero_match_day_and_overrides_tab_to_matches(): void {
        $query = League_Request_Parser::league_archive(
            [ 'tab' => 'standings' ],
            [ 'match_day' => '0', 'tab' => 'players' ],
            null,
            [ 'match_day' => '2', 'tab' => 'teams' ]
        );

        $this->assertSame( '-1', $query->match_day );
        $this->assertSame( 'matches', $query->tab );
    }

    public function test_archive_tab_uses_shortcode_value_before_query_and_get_values(): void {
        $query = League_Request_Parser::league_archive(
            [ 'tab' => 'custom-tab' ],
            [ 'tab' => 'query-tab' ],
            null,
            [ 'tab' => 'get-tab' ]
        );

        $this->assertSame( 'custom-tab', $query->tab );
    }
}
