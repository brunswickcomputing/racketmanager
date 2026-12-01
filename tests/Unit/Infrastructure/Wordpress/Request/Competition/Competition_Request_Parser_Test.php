<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Request\Competition;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Racketmanager\Infrastructure\Wordpress\Request\Competition\Competition_Request_Parser;

require_once dirname( __DIR__, 5 ) . '/wp-stubs.php';

final class Competition_Request_Parser_Test extends TestCase {
    #[DataProvider( 'competition_sub_page_identifier_cases' )]
    public function test_competition_sub_pages_resolve_identifier_sources_in_precedence_order(
        string $method,
        array|string $atts,
        array $query_vars,
        array $get,
        ?int $expected_id,
        ?string $expected_name
    ): void {
        $query = Competition_Request_Parser::$method( $atts, $query_vars, $get );

        $this->assertSame( $expected_id, $query->competition_id );
        $this->assertSame( $expected_name, $query->competition_name );
    }

    public static function competition_sub_page_identifier_cases(): array {
        $methods = [
            'competition_overview',
            'competition_events',
            'competition_teams',
            'competition_clubs',
            'competition_players',
            'competition_winners',
        ];
        $query_vars = [
            'competition'      => '81',
            'competition_id'   => '82',
            'competition_name' => 'Lower priority',
        ];
        $scenarios = [
            'atts id before atts competition' => [
                [ 'id' => '41', 'competition' => 'At this level' ],
                $query_vars,
                [ 'competition' => 'GET Cup', 'id' => '52' ],
                41,
                null,
            ],
            'atts competition before GET'     => [
                [ 'competition' => 'Autumn Cup' ],
                $query_vars,
                [ 'competition' => 'GET Cup', 'id' => '52' ],
                null,
                'Autumn Cup',
            ],
            'GET competition before GET id'   => [
                [],
                $query_vars,
                [ 'competition' => '<i>GET Cup</i>', 'id' => '52' ],
                null,
                'GET Cup',
            ],
            'GET id before query variables'   => [
                [],
                $query_vars,
                [ 'id' => '<b>52</b>' ],
                52,
                null,
            ],
            'query competition before id'     => [
                [],
                $query_vars,
                [],
                81,
                null,
            ],
            'query competition id before name' => [
                [],
                [ 'competition_id' => '82', 'competition_name' => 'Lower priority' ],
                [],
                82,
                null,
            ],
            'query competition name'          => [
                [],
                [ 'competition_name' => 'Winter Classic' ],
                [],
                null,
                'Winter Classic',
            ],
            'missing identifier'              => [
                [],
                [],
                [],
                null,
                null,
            ],
        ];

        $cases = [];
        foreach ( $methods as $method ) {
            foreach ( $scenarios as $label => $scenario ) {
                $cases[ $method . ' - ' . $label ] = [ $method, ...$scenario ];
            }
        }

        return $cases;
    }

    #[DataProvider( 'competition_sub_page_season_cases' )]
    public function test_competition_sub_pages_validate_and_resolve_seasons(
        string $method,
        array|string $atts,
        array $query_vars,
        ?int $expected_season
    ): void {
        $query = Competition_Request_Parser::$method( $atts, $query_vars );

        $this->assertSame( $expected_season, $query->season );
    }

    public static function competition_sub_page_season_cases(): array {
        $methods = [
            'competition_overview',
            'competition_events',
            'competition_teams',
            'competition_clubs',
            'competition_players',
            'competition_winners',
        ];
        $scenarios = [
            'attributes take precedence' => [ [ 'season' => '2026' ], [ 'season' => '2025' ], 2026 ],
            'query variable fallback'    => [ [], [ 'season' => '2025' ], 2025 ],
            'blank attribute is invalid' => [ [ 'season' => '' ], [ 'season' => '2025' ], null ],
            'space attribute is invalid' => [ [ 'season' => ' ' ], [ 'season' => '2025' ], null ],
            'nonnumeric attribute'       => [ [ 'season' => 'abc' ], [ 'season' => '2025' ], null ],
            'blank query variable'       => [ [], [ 'season' => '' ], null ],
            'nonnumeric query variable'  => [ [], [ 'season' => 'abc' ], null ],
        ];

        $cases = [];
        foreach ( $methods as $method ) {
            foreach ( $scenarios as $label => $scenario ) {
                $cases[ $method . ' - ' . $label ] = [ $method, ...$scenario ];
            }
        }

        return $cases;
    }

    public function test_competitions_type_precedence_atts_then_get_then_query_vars(): void {
        $this->assertSame( 'cup', Competition_Request_Parser::competitions(
            [ 'type' => 'cup' ],
            [ 'type' => 'tournament' ],
            [ 'competition_type' => '1', 'type' => 'league' ]
        )->type );

        $this->assertSame( 'league', Competition_Request_Parser::competitions(
            [],
            [ 'type' => 'tournament' ],
            [ 'competition_type' => '1', 'type' => '<b>league</b>' ]
        )->type );

        $this->assertSame( 'tournament', Competition_Request_Parser::competitions(
            [],
            [ 'type' => 'tournament' ],
            []
        )->type );
    }

    public function test_competitions_age_group_query_var_overrides_atts(): void {
        $query = Competition_Request_Parser::competitions( [ 'age_group' => 'junior' ], [ 'age_group' => 'senior' ] );

        $this->assertSame( 'senior', $query->age_group );
    }

    public function test_competitions_user_id_defaults_to_null_for_non_positive_ids(): void {
        $this->assertNull( Competition_Request_Parser::competitions( [], [], [], 0 )->user_id );
        $this->assertSame( 42, Competition_Request_Parser::competitions( [], [], [], 42 )->user_id );
    }

    public function test_competition_resolves_id_before_name_and_strips_get_tags(): void {
        $by_atts = Competition_Request_Parser::competition(
            [ 'competition' => '12' ],
            [ 'competition' => 'Autumn Open' ],
            [ 'competition' => 'summer-cup' ]
        );
        $this->assertSame( 12, $by_atts->competition_id );
        $this->assertNull( $by_atts->competition_name );

        $by_get = Competition_Request_Parser::competition( [], [], [ 'competition' => '<i>summer-cup</i>' ] );
        $this->assertNull( $by_get->competition_id );
        $this->assertSame( 'summer-cup', $by_get->competition_name );
    }

    public function test_competition_missing_keys_default_to_null(): void {
        $query = Competition_Request_Parser::competition( [] );

        $this->assertNull( $query->competition_id );
        $this->assertNull( $query->competition_name );
    }

    public function test_competition_dropdown_sanitises_id_and_template(): void {
        $query = Competition_Request_Parser::competition_dropdown( [ 'id' => '8', 'template' => 'my template!' ] );

        $this->assertSame( 8, $query->competition_id );
        $this->assertSame( 'mytemplate', $query->template );
    }

    public function test_competition_dropdown_missing_keys_default(): void {
        $query = Competition_Request_Parser::competition_dropdown( [] );

        $this->assertNull( $query->competition_id );
        $this->assertSame( '', $query->template );
    }

    public function test_competition_payment_maps_query_vars_and_clears_template_when_complete(): void {
        $open = Competition_Request_Parser::competition_payment(
            [ 'template' => 'pay-now' ],
            [ 'competition_type' => 'tournament', 'tournament' => 'Autumn Open' ],
            7
        );

        $this->assertSame( 'pay-now', $open->template );
        $this->assertSame( 'tournament', $open->competition_type );
        $this->assertSame( 'Autumn Open', $open->tournament_name );
        $this->assertSame( 7, $open->player_id );
        $this->assertFalse( $open->complete );

        $complete = Competition_Request_Parser::competition_payment(
            [ 'template' => 'pay-now' ],
            [ 'competition_type' => 'tournament', 'tournament' => 'Autumn Open' ],
            7,
            [],
            true
        );

        $this->assertSame( '', $complete->template );
        $this->assertTrue( $complete->complete );
    }

    public function test_competition_entry_defaults_when_inputs_missing(): void {
        $query = Competition_Request_Parser::competition_entry();

        $this->assertNull( $query->competition_name );
        $this->assertNull( $query->tournament_name );
        $this->assertNull( $query->competition_type );
        $this->assertNull( $query->season );
        $this->assertNull( $query->club_name );
        $this->assertNull( $query->player_id );
        $this->assertSame( 0, $query->user_id );
        $this->assertFalse( $query->is_admin );
        $this->assertNull( $query->entry_level );
        $this->assertSame( '', $query->template );
    }

    public function test_competition_overview_resolves_all_fields(): void {
        $query = Competition_Request_Parser::competition_overview(
            ['id' => '42', 'season' => '2026', 'template' => 'overview-template'],
            ['season' => '2025']
        );
        $this->assertSame(42, $query->competition_id);
        $this->assertSame(2026, $query->season);
        $this->assertSame('overview-template', $query->template);
    }

    public function test_competition_clubs_falls_back_to_query_var_club_name(): void {
        $query = Competition_Request_Parser::competition_clubs( [], [ 'club_name' => 'riverside-lawn-tennis' ] );

        $this->assertSame( 'riverside lawn tennis', $query->club_identifier );
    }

    public function test_competition_players_falls_back_to_query_var_player_id(): void {
        $query = Competition_Request_Parser::competition_players( [], [ 'player_id' => 'player-42' ] );

        $this->assertSame( 'player-42', $query->player_identifier );
    }
}
