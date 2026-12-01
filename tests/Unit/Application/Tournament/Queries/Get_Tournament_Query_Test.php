<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Application\Tournament\Queries;

use PHPUnit\Framework\TestCase;
use Racketmanager\Infrastructure\Wordpress\Request\Tournament\Tournament_Request_Parser;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;
use stdClass;

final class Get_Tournament_Query_Test extends TestCase {
    use Manages_Wordpress_Globals;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();
        $_GET                  = [];
        $GLOBALS['query_vars'] = [];
        unset( $GLOBALS['post'], $GLOBALS['wp_stubs_the_ID'] );
    }

    protected function tearDown(): void {
        unset( $GLOBALS['post'], $GLOBALS['wp_stubs_the_ID'] );
        $this->restore_globals();
        parent::tearDown();
    }

    public function test_tournament_parser_defaults_when_empty_inputs_provided(): void {
        $query = Tournament_Request_Parser::tournament( [] );

        $this->assertNull( $query->tournament );
        $this->assertSame( '', $query->template );
        $this->assertNull( $query->tab );
        $this->assertSame( '', $query->post_id );
        $this->assertSame( '', $query->pagename );
        $this->assertNull( $query->match_day );
        $this->assertNull( $query->team_id );
        $this->assertNull( $query->event );
    }

    public function test_tournament_parser_handles_non_array_atts_gracefully(): void {
        $query = Tournament_Request_Parser::tournament( 'invalid-shortcode-atts', [ 'tournament' => 'winter_open' ] );

        $this->assertSame( 'winter-open', $query->tournament );
        $this->assertSame( '', $query->template );
        $this->assertNull( $query->tab );
    }

    public function test_tournament_parser_resolves_tournament_slug_from_atts(): void {
        $query = Tournament_Request_Parser::tournament( [ 'tournament' => 'annual_championship-2025' ] );

        $this->assertSame( 'annual-championship 2025', $query->tournament );
    }

    public function test_tournament_parser_resolves_numeric_integer_tournament_from_atts(): void {
        $query = Tournament_Request_Parser::tournament( [ 'tournament' => 42 ] );

        $this->assertSame( 42, $query->tournament );
    }

    public function test_tournament_parser_resolves_numeric_string_tournament_from_atts_as_decoded_string(): void {
        $query = Tournament_Request_Parser::tournament( [ 'tournament' => '42' ] );

        $this->assertSame( '42', $query->tournament );
    }

    public function test_tournament_parser_falls_back_to_get_tournament_with_sanitization(): void {
        $get = [
            'tournament' => '<b>summer_open</b>',
        ];

        $query = Tournament_Request_Parser::tournament( [], [], $get );

        $this->assertSame( 'summer-open', $query->tournament );

        $query_escaped = Tournament_Request_Parser::tournament(
            [],
            [],
            [ 'tournament' => "o\\'neil_&_co" ]
        );
        $this->assertSame( 'o&#039;neil-&amp;-co', $query_escaped->tournament );
    }

    public function test_tournament_parser_falls_back_to_query_vars_tournament(): void {
        $query_vars = [
            'tournament' => 'winter_cup',
        ];

        $query = Tournament_Request_Parser::tournament( [], $query_vars );

        $this->assertSame( 'winter-cup', $query->tournament );

        $query_numeric = Tournament_Request_Parser::tournament( [], [ 'tournament' => 42 ] );
        $this->assertSame( 42, $query_numeric->tournament );

        $query_null = Tournament_Request_Parser::tournament( [], [ 'tournament' => null ] );
        $this->assertNull( $query_null->tournament );
    }

    public function test_tournament_parser_tournament_priority_atts_over_get_over_query_vars(): void {
        $atts       = [ 'tournament' => 'priority_atts' ];
        $query_vars = [ 'tournament' => 'priority_query_vars' ];
        $get        = [ 'tournament' => 'priority_get' ];

        $query_from_all = Tournament_Request_Parser::tournament( $atts, $query_vars, $get );
        $this->assertSame( 'priority-atts', $query_from_all->tournament );

        $query_from_get_and_vars = Tournament_Request_Parser::tournament( [], $query_vars, $get );
        $this->assertSame( 'priority-get', $query_from_get_and_vars->tournament );
    }

    public function test_tournament_parser_normalizes_missing_or_empty_tournament_to_null(): void {
        $query_empty_string = Tournament_Request_Parser::tournament( [ 'tournament' => '' ] );
        $this->assertNull( $query_empty_string->tournament );

        $query_missing = Tournament_Request_Parser::tournament( [] );
        $this->assertNull( $query_missing->tournament );
    }

    public function test_tournament_parser_handles_whitespace_only_tournament_string(): void {
        $query_atts_whitespace = Tournament_Request_Parser::tournament(
            [ 'tournament' => '   ' ],
            [],
            [ 'tournament' => 'summer_cup' ]
        );
        $this->assertNull( $query_atts_whitespace->tournament );

        $query_get_whitespace = Tournament_Request_Parser::tournament(
            [],
            [ 'tournament' => 'fallback_cup' ],
            [ 'tournament' => '   ' ]
        );
        $this->assertNull( $query_get_whitespace->tournament );
    }

    public function test_tournament_parser_handles_falsey_zero_tournament(): void {
        $query_zero_string_no_fallback = Tournament_Request_Parser::tournament( [ 'tournament' => '0' ] );
        $this->assertSame( '0', $query_zero_string_no_fallback->tournament );

        $query_zero_string_with_get_fallback = Tournament_Request_Parser::tournament(
            [ 'tournament' => '0' ],
            [],
            [ 'tournament' => 'summer_open' ]
        );
        $this->assertSame( 'summer-open', $query_zero_string_with_get_fallback->tournament );

        $query_zero_string_with_var_fallback = Tournament_Request_Parser::tournament(
            [ 'tournament' => '0' ],
            [ 'tournament' => 'winter_cup' ]
        );
        $this->assertSame( 'winter-cup', $query_zero_string_with_var_fallback->tournament );

        $query_zero_int_no_fallback = Tournament_Request_Parser::tournament( [ 'tournament' => 0 ] );
        $this->assertSame( 0, $query_zero_int_no_fallback->tournament );

        $query_get_zero_falls_through_to_query_vars = Tournament_Request_Parser::tournament(
            [],
            [ 'tournament' => 'autumn_league' ],
            [ 'tournament' => '0' ]
        );
        $this->assertSame( 'autumn-league', $query_get_zero_falls_through_to_query_vars->tournament );

        $query_vars_zero_string = Tournament_Request_Parser::tournament(
            [],
            [ 'tournament' => '0' ]
        );
        $this->assertSame( '0', $query_vars_zero_string->tournament );
    }

    public function test_tournament_parser_tab_precedence_get_over_atts_over_query_vars(): void {
        $atts       = [ 'tab' => 'matches' ];
        $query_vars = [ 'tab' => 'draws' ];
        $get        = [ 'tab' => 'overview' ];

        $query_all = Tournament_Request_Parser::tournament( $atts, $query_vars, $get );
        $this->assertSame( 'overview', $query_all->tab );

        $query_atts = Tournament_Request_Parser::tournament( $atts, $query_vars );
        $this->assertSame( 'matches', $query_atts->tab );

        $query_vars_only = Tournament_Request_Parser::tournament( [], $query_vars );
        $this->assertSame( 'draws', $query_vars_only->tab );
    }

    public function test_tournament_parser_tab_sanitizes_html_tags_and_slashes(): void {
        $get = [
            'tab' => '<em>draws</em>\\\'',
        ];

        $query = Tournament_Request_Parser::tournament( [], [], $get );

        $this->assertSame( "draws'", $query->tab );
    }

    public function test_tournament_parser_tab_falls_back_when_get_tab_is_empty_or_falsey_zero(): void {
        $query_empty_get = Tournament_Request_Parser::tournament(
            [ 'tab' => 'matches' ],
            [],
            [ 'tab' => '' ]
        );
        $this->assertSame( 'matches', $query_empty_get->tab );

        $query_zero_get = Tournament_Request_Parser::tournament(
            [ 'tab' => 'matches' ],
            [],
            [ 'tab' => '0' ]
        );
        $this->assertSame( 'matches', $query_zero_get->tab );
    }

    public function test_tournament_parser_tab_returns_null_when_all_tab_sources_empty(): void {
        $query = Tournament_Request_Parser::tournament( [ 'tab' => '' ], [ 'tab' => '' ], [ 'tab' => '' ] );
        $this->assertNull( $query->tab );
    }

    public function test_tournament_parser_post_id_resolves_from_atts(): void {
        $query_int = Tournament_Request_Parser::tournament( [ 'post_id' => 123 ] );
        $this->assertSame( 123, $query_int->post_id );

        $query_string = Tournament_Request_Parser::tournament( [ 'post_id' => '123' ] );
        $this->assertSame( '123', $query_string->post_id );

        $query_zero_int = Tournament_Request_Parser::tournament( [ 'post_id' => 0 ] );
        $this->assertSame( 0, $query_zero_int->post_id );

        $query_zero_string = Tournament_Request_Parser::tournament( [ 'post_id' => '0' ] );
        $this->assertSame( '0', $query_zero_string->post_id );
    }

    public function test_tournament_parser_post_id_falls_back_to_query_vars(): void {
        $query = Tournament_Request_Parser::tournament( [], [ 'post_id' => 456 ] );
        $this->assertSame( 456, $query->post_id );

        $query_atts_over_vars = Tournament_Request_Parser::tournament(
            [ 'post_id' => 5 ],
            [ 'post_id' => 6 ]
        );
        $this->assertSame( 5, $query_atts_over_vars->post_id );

        $GLOBALS['wp_stubs_the_ID'] = 789;
        $query_vars_over_global    = Tournament_Request_Parser::tournament( [], [ 'post_id' => 6 ] );
        $this->assertSame( 6, $query_vars_over_global->post_id );

        $query_null_atts = Tournament_Request_Parser::tournament(
            [ 'post_id' => null ],
            [ 'post_id' => 6 ]
        );
        $this->assertSame( 6, $query_null_atts->post_id );
    }

    public function test_tournament_parser_post_id_falls_back_to_get_the_id_when_available(): void {
        $post     = new stdClass();
        $post->ID = 789;
        // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
        $GLOBALS['post'] = $post;

        $query = Tournament_Request_Parser::tournament( [] );
        $this->assertSame( 789, $query->post_id );

        $GLOBALS['wp_stubs_the_ID'] = '15';
        $query_numeric_string_id    = Tournament_Request_Parser::tournament( [] );
        $this->assertSame( 15, $query_numeric_string_id->post_id );
    }

    public function test_tournament_parser_post_id_defaults_to_empty_string_when_no_post_set(): void {
        $query = Tournament_Request_Parser::tournament( [] );
        $this->assertSame( '', $query->post_id );

        $GLOBALS['wp_stubs_the_ID'] = false;
        $query_false_id             = Tournament_Request_Parser::tournament( [] );
        $this->assertSame( '', $query_false_id->post_id );
    }

    public function test_tournament_parser_post_id_coerces_non_int_non_string_to_empty_string(): void {
        $query_array = Tournament_Request_Parser::tournament( [ 'post_id' => [ 'invalid' ] ] );
        $this->assertSame( '', $query_array->post_id );

        $query_bool = Tournament_Request_Parser::tournament( [ 'post_id' => false ] );
        $this->assertSame( '', $query_bool->post_id );

        $query_obj = Tournament_Request_Parser::tournament( [ 'post_id' => (object) [ 'id' => 1 ] ] );
        $this->assertSame( '', $query_obj->post_id );
    }

    public function test_tournament_parser_pagename_resolves_from_atts(): void {
        $query_string = Tournament_Request_Parser::tournament( [ 'pagename' => 'championships' ] );
        $this->assertSame( 'championships', $query_string->pagename );

        $query_int = Tournament_Request_Parser::tournament( [ 'pagename' => 123 ] );
        $this->assertSame( '123', $query_int->pagename );
    }

    public function test_tournament_parser_pagename_falls_back_to_query_vars(): void {
        $query = Tournament_Request_Parser::tournament( [], [ 'pagename' => 'summer-cup' ] );
        $this->assertSame( 'summer-cup', $query->pagename );

        $GLOBALS['query_vars']['pagename'] = 'global-page';
        $query_vars_over_global            = Tournament_Request_Parser::tournament( [], [ 'pagename' => 'query-page' ] );
        $this->assertSame( 'query-page', $query_vars_over_global->pagename );

        $query_empty_atts = Tournament_Request_Parser::tournament(
            [ 'pagename' => '' ],
            [ 'pagename' => 'query-page' ]
        );
        $this->assertSame( '', $query_empty_atts->pagename );
    }

    public function test_tournament_parser_pagename_atts_take_precedence_over_query_vars(): void {
        $query = Tournament_Request_Parser::tournament(
            [ 'pagename' => 'atts-page' ],
            [ 'pagename' => 'query-page' ]
        );

        $this->assertSame( 'atts-page', $query->pagename );
    }

    public function test_tournament_parser_pagename_falls_back_to_wp_get_query_var(): void {
        $GLOBALS['query_vars']['pagename'] = 'global-page';

        $query = Tournament_Request_Parser::tournament( [] );
        $this->assertSame( 'global-page', $query->pagename );
    }

    public function test_tournament_parser_pagename_coerces_non_string_non_int_to_empty_string(): void {
        $query_array = Tournament_Request_Parser::tournament( [ 'pagename' => [ 'invalid' ] ] );
        $this->assertSame( '', $query_array->pagename );

        $query_bool = Tournament_Request_Parser::tournament( [ 'pagename' => true ] );
        $this->assertSame( '', $query_bool->pagename );
    }

    public function test_tournament_parser_match_day_precedence_get_over_query_vars_over_get_query_var(): void {
        $query_get = Tournament_Request_Parser::tournament( [], [], [ 'match_day' => '3' ] );
        $this->assertSame( '3', $query_get->match_day );

        $query_get_over_vars = Tournament_Request_Parser::tournament(
            [],
            [ 'match_day' => '2' ],
            [ 'match_day' => '3' ]
        );
        $this->assertSame( '3', $query_get_over_vars->match_day );

        $query_vars = Tournament_Request_Parser::tournament( [], [ 'match_day' => '2' ] );
        $this->assertSame( '2', $query_vars->match_day );

        $GLOBALS['query_vars']['match_day'] = '1';
        $query_global = Tournament_Request_Parser::tournament( [] );
        $this->assertSame( '1', $query_global->match_day );

        $query_vars_over_global = Tournament_Request_Parser::tournament( [], [ 'match_day' => '2' ] );
        $this->assertSame( '2', $query_vars_over_global->match_day );
    }

    public function test_tournament_parser_match_day_treats_empty_and_falsey_zero_as_missing(): void {
        $query_zero_get = Tournament_Request_Parser::tournament(
            [],
            [ 'match_day' => '4' ],
            [ 'match_day' => '0' ]
        );
        $this->assertSame( '4', $query_zero_get->match_day );

        $GLOBALS['query_vars']['match_day'] = '0';
        $query_all_zero = Tournament_Request_Parser::tournament(
            [],
            [ 'match_day' => '0' ],
            [ 'match_day' => '0' ]
        );
        $this->assertNull( $query_all_zero->match_day );
    }

    public function test_tournament_parser_team_id_resolves_from_get_and_falls_back_to_query_vars(): void {
        $query_get = Tournament_Request_Parser::tournament( [], [], [ 'team_id' => 10 ] );
        $this->assertSame( 10, $query_get->team_id );

        $query_get_string = Tournament_Request_Parser::tournament( [], [], [ 'team_id' => 'team-alpha' ] );
        $this->assertSame( 'team-alpha', $query_get_string->team_id );

        $query_get_zero = Tournament_Request_Parser::tournament( [], [ 'team_id' => 20 ], [ 'team_id' => 0 ] );
        $this->assertSame( 0, $query_get_zero->team_id );

        $query_vars = Tournament_Request_Parser::tournament( [], [ 'team_id' => 20 ] );
        $this->assertSame( 20, $query_vars->team_id );

        $query_none = Tournament_Request_Parser::tournament( [] );
        $this->assertNull( $query_none->team_id );
    }

    public function test_tournament_parser_event_resolves_from_atts_and_falls_back_to_query_vars(): void {
        $query_atts = Tournament_Request_Parser::tournament( [ 'event' => 'mens-singles' ] );
        $this->assertSame( 'mens-singles', $query_atts->event );

        $query_atts_over_vars = Tournament_Request_Parser::tournament(
            [ 'event' => 'x' ],
            [ 'event' => 'y' ]
        );
        $this->assertSame( 'x', $query_atts_over_vars->event );

        $query_atts_int = Tournament_Request_Parser::tournament( [ 'event' => 15 ] );
        $this->assertSame( '15', $query_atts_int->event );

        $query_vars = Tournament_Request_Parser::tournament( [], [ 'event' => 'womens-doubles' ] );
        $this->assertSame( 'womens-doubles', $query_vars->event );
    }

    public function test_tournament_parser_event_treats_falsey_zero_as_null(): void {
        $query_zero_string = Tournament_Request_Parser::tournament( [ 'event' => '0' ] );
        $this->assertNull( $query_zero_string->event );

        $query_zero_with_query_var = Tournament_Request_Parser::tournament(
            [ 'event' => '0' ],
            [ 'event' => 'y' ]
        );
        $this->assertNull( $query_zero_with_query_var->event );

        $query_query_var_zero = Tournament_Request_Parser::tournament( [], [ 'event' => '0' ] );
        $this->assertNull( $query_query_var_zero->event );

        $query_zero_int = Tournament_Request_Parser::tournament( [ 'event' => 0 ] );
        $this->assertNull( $query_zero_int->event );

        $query_empty_string = Tournament_Request_Parser::tournament( [ 'event' => '' ] );
        $this->assertNull( $query_empty_string->event );
    }

    public function test_tournament_parser_resolves_template(): void {
        $query = Tournament_Request_Parser::tournament( [ 'template' => 'bracket' ] );
        $this->assertSame( 'bracket', $query->template );

        $query_default = Tournament_Request_Parser::tournament( [] );
        $this->assertSame( '', $query_default->template );
    }

    public function test_tournament_parser_match_day_lazily_evaluates_get_query_var(): void {
        global $wp_query;
        $called = false;
        // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
        $wp_query = new class( $called ) {
            private bool $called;

            public function __construct( bool &$called ) {
                $this->called = &$called;
            }

            public function get( string $key, mixed $fallback = '' ): mixed {
                if ( 'match_day' === $key ) {
                    $this->called = true;
                }
                return $fallback;
            }
        };

        $query = Tournament_Request_Parser::tournament( [], [], [ 'match_day' => '5' ] );
        $this->assertSame( '5', $query->match_day );
        $this->assertFalse( $called, 'get_query_var must not be called when GET match_day is non-empty' );

        $query_var = Tournament_Request_Parser::tournament( [], [ 'match_day' => '4' ] );
        $this->assertSame( '4', $query_var->match_day );
        $this->assertFalse( $called, 'get_query_var must not be called when query_vars match_day is non-empty' );
    }

    public function test_tournament_parser_pagename_lazily_evaluates_get_query_var(): void {
        global $wp_query;
        $called = false;
        // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
        $wp_query = new class( $called ) {
            private bool $called;

            public function __construct( bool &$called ) {
                $this->called = &$called;
            }

            public function get( string $key, mixed $fallback = '' ): mixed {
                if ( 'pagename' === $key ) {
                    $this->called = true;
                }
                return $fallback;
            }
        };

        $query_atts = Tournament_Request_Parser::tournament( [ 'pagename' => 'my-page' ] );
        $this->assertSame( 'my-page', $query_atts->pagename );
        $this->assertFalse( $called, 'get_query_var must not be called when atts pagename is provided' );

        $query_empty = Tournament_Request_Parser::tournament( [ 'pagename' => '' ] );
        $this->assertSame( '', $query_empty->pagename );
        $this->assertFalse( $called, 'get_query_var must not be called when atts pagename is empty string' );
    }

    public function test_tournament_parser_match_day_global_falsey_values_resolve_to_null_without_warning(): void {
        global $wp_query;
        foreach ( [ [], false, 0, '0', '' ] as $index => $value ) {
            // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
            $wp_query = new class( $value ) {
                public function __construct( private readonly mixed $value ) {}

                public function get( string $key, mixed $fallback = '' ): mixed {
                    return 'match_day' === $key ? $this->value : $fallback;
                }
            };

            $query = Tournament_Request_Parser::tournament( [] );
            $this->assertNull( $query->match_day, 'match_day must be null for falsey global value at index ' . $index );
        }
    }

    public function test_tournament_parser_match_day_global_truthy_value_resolves_to_string(): void {
        global $wp_query;
        // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
        $wp_query = new class() {
            public function get( string $key, mixed $fallback = '' ): mixed {
                return 'match_day' === $key ? 7 : $fallback;
            }
        };

        $query = Tournament_Request_Parser::tournament( [] );
        $this->assertSame( '7', $query->match_day );
    }
}
