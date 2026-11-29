<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Application\Tournament\Queries;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Tournament\Queries\Get_Tournament_Query;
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

    public function test_from_atts_defaults_when_empty_inputs_provided(): void {
        $query = Get_Tournament_Query::from_atts( [] );

        $this->assertNull( $query->tournament );
        $this->assertSame( '', $query->template );
        $this->assertNull( $query->tab );
        $this->assertSame( '', $query->post_id );
        $this->assertSame( '', $query->pagename );
        $this->assertNull( $query->match_day );
        $this->assertNull( $query->team_id );
        $this->assertNull( $query->event );
    }

    public function test_from_atts_handles_non_array_atts_gracefully(): void {
        $query = Get_Tournament_Query::from_atts( 'invalid-shortcode-atts', [ 'tournament' => 'winter_open' ] );

        $this->assertSame( 'winter-open', $query->tournament );
        $this->assertSame( '', $query->template );
        $this->assertNull( $query->tab );
    }

    public function test_from_atts_resolves_tournament_slug_from_atts(): void {
        $query = Get_Tournament_Query::from_atts( [ 'tournament' => 'annual_championship-2025' ] );

        $this->assertSame( 'annual-championship 2025', $query->tournament );
    }

    public function test_from_atts_resolves_numeric_integer_tournament_from_atts(): void {
        $query = Get_Tournament_Query::from_atts( [ 'tournament' => 42 ] );

        $this->assertSame( 42, $query->tournament );
    }

    public function test_from_atts_resolves_numeric_string_tournament_from_atts_as_decoded_string(): void {
        $query = Get_Tournament_Query::from_atts( [ 'tournament' => '42' ] );

        $this->assertSame( '42', $query->tournament );
    }

    public function test_from_atts_falls_back_to_get_tournament_with_sanitization(): void {
        $get = [
            'tournament' => '<b>summer_open</b>',
        ];

        $query = Get_Tournament_Query::from_atts( [], [], $get );

        $this->assertSame( 'summer-open', $query->tournament );

        $query_escaped = Get_Tournament_Query::from_atts(
            [],
            [],
            [ 'tournament' => "o\\'neil_&_co" ]
        );
        $this->assertSame( 'o&#039;neil-&amp;-co', $query_escaped->tournament );
    }

    public function test_from_atts_falls_back_to_query_vars_tournament(): void {
        $query_vars = [
            'tournament' => 'winter_cup',
        ];

        $query = Get_Tournament_Query::from_atts( [], $query_vars );

        $this->assertSame( 'winter-cup', $query->tournament );

        $query_numeric = Get_Tournament_Query::from_atts( [], [ 'tournament' => 42 ] );
        $this->assertSame( 42, $query_numeric->tournament );

        $query_null = Get_Tournament_Query::from_atts( [], [ 'tournament' => null ] );
        $this->assertNull( $query_null->tournament );
    }

    public function test_from_atts_tournament_priority_atts_over_get_over_query_vars(): void {
        $atts       = [ 'tournament' => 'priority_atts' ];
        $query_vars = [ 'tournament' => 'priority_query_vars' ];
        $get        = [ 'tournament' => 'priority_get' ];

        $query_from_all = Get_Tournament_Query::from_atts( $atts, $query_vars, $get );
        $this->assertSame( 'priority-atts', $query_from_all->tournament );

        $query_from_get_and_vars = Get_Tournament_Query::from_atts( [], $query_vars, $get );
        $this->assertSame( 'priority-get', $query_from_get_and_vars->tournament );
    }

    public function test_from_atts_normalizes_missing_or_empty_tournament_to_null(): void {
        $query_empty_string = Get_Tournament_Query::from_atts( [ 'tournament' => '' ] );
        $this->assertNull( $query_empty_string->tournament );

        $query_missing = Get_Tournament_Query::from_atts( [] );
        $this->assertNull( $query_missing->tournament );
    }

    public function test_from_atts_handles_whitespace_only_tournament_string(): void {
        $query_atts_whitespace = Get_Tournament_Query::from_atts(
            [ 'tournament' => '   ' ],
            [],
            [ 'tournament' => 'summer_cup' ]
        );
        $this->assertNull( $query_atts_whitespace->tournament );

        $query_get_whitespace = Get_Tournament_Query::from_atts(
            [],
            [ 'tournament' => 'fallback_cup' ],
            [ 'tournament' => '   ' ]
        );
        $this->assertNull( $query_get_whitespace->tournament );
    }

    public function test_from_atts_handles_falsey_zero_tournament(): void {
        $query_zero_string_no_fallback = Get_Tournament_Query::from_atts( [ 'tournament' => '0' ] );
        $this->assertSame( '0', $query_zero_string_no_fallback->tournament );

        $query_zero_string_with_get_fallback = Get_Tournament_Query::from_atts(
            [ 'tournament' => '0' ],
            [],
            [ 'tournament' => 'summer_open' ]
        );
        $this->assertSame( 'summer-open', $query_zero_string_with_get_fallback->tournament );

        $query_zero_string_with_var_fallback = Get_Tournament_Query::from_atts(
            [ 'tournament' => '0' ],
            [ 'tournament' => 'winter_cup' ]
        );
        $this->assertSame( 'winter-cup', $query_zero_string_with_var_fallback->tournament );

        $query_zero_int_no_fallback = Get_Tournament_Query::from_atts( [ 'tournament' => 0 ] );
        $this->assertSame( 0, $query_zero_int_no_fallback->tournament );

        $query_get_zero_falls_through_to_query_vars = Get_Tournament_Query::from_atts(
            [],
            [ 'tournament' => 'autumn_league' ],
            [ 'tournament' => '0' ]
        );
        $this->assertSame( 'autumn-league', $query_get_zero_falls_through_to_query_vars->tournament );

        $query_vars_zero_string = Get_Tournament_Query::from_atts(
            [],
            [ 'tournament' => '0' ]
        );
        $this->assertSame( '0', $query_vars_zero_string->tournament );
    }

    public function test_from_atts_tab_precedence_get_over_atts_over_query_vars(): void {
        $atts       = [ 'tab' => 'matches' ];
        $query_vars = [ 'tab' => 'draws' ];
        $get        = [ 'tab' => 'overview' ];

        $query_all = Get_Tournament_Query::from_atts( $atts, $query_vars, $get );
        $this->assertSame( 'overview', $query_all->tab );

        $query_atts = Get_Tournament_Query::from_atts( $atts, $query_vars );
        $this->assertSame( 'matches', $query_atts->tab );

        $query_vars_only = Get_Tournament_Query::from_atts( [], $query_vars );
        $this->assertSame( 'draws', $query_vars_only->tab );
    }

    public function test_from_atts_tab_sanitizes_html_tags_and_slashes(): void {
        $get = [
            'tab' => '<em>draws</em>\\\'',
        ];

        $query = Get_Tournament_Query::from_atts( [], [], $get );

        $this->assertSame( "draws'", $query->tab );
    }

    public function test_from_atts_tab_falls_back_when_get_tab_is_empty_or_falsey_zero(): void {
        $query_empty_get = Get_Tournament_Query::from_atts(
            [ 'tab' => 'matches' ],
            [],
            [ 'tab' => '' ]
        );
        $this->assertSame( 'matches', $query_empty_get->tab );

        $query_zero_get = Get_Tournament_Query::from_atts(
            [ 'tab' => 'matches' ],
            [],
            [ 'tab' => '0' ]
        );
        $this->assertSame( 'matches', $query_zero_get->tab );
    }

    public function test_from_atts_tab_returns_null_when_all_tab_sources_empty(): void {
        $query = Get_Tournament_Query::from_atts( [ 'tab' => '' ], [ 'tab' => '' ], [ 'tab' => '' ] );
        $this->assertNull( $query->tab );
    }

    public function test_from_atts_post_id_resolves_from_atts(): void {
        $query_int = Get_Tournament_Query::from_atts( [ 'post_id' => 123 ] );
        $this->assertSame( 123, $query_int->post_id );

        $query_string = Get_Tournament_Query::from_atts( [ 'post_id' => '123' ] );
        $this->assertSame( '123', $query_string->post_id );

        $query_zero_int = Get_Tournament_Query::from_atts( [ 'post_id' => 0 ] );
        $this->assertSame( 0, $query_zero_int->post_id );

        $query_zero_string = Get_Tournament_Query::from_atts( [ 'post_id' => '0' ] );
        $this->assertSame( '0', $query_zero_string->post_id );
    }

    public function test_from_atts_post_id_falls_back_to_query_vars(): void {
        $query = Get_Tournament_Query::from_atts( [], [ 'post_id' => 456 ] );
        $this->assertSame( 456, $query->post_id );

        $query_atts_over_vars = Get_Tournament_Query::from_atts(
            [ 'post_id' => 5 ],
            [ 'post_id' => 6 ]
        );
        $this->assertSame( 5, $query_atts_over_vars->post_id );

        $GLOBALS['wp_stubs_the_ID'] = 789;
        $query_vars_over_global    = Get_Tournament_Query::from_atts( [], [ 'post_id' => 6 ] );
        $this->assertSame( 6, $query_vars_over_global->post_id );

        $query_null_atts = Get_Tournament_Query::from_atts(
            [ 'post_id' => null ],
            [ 'post_id' => 6 ]
        );
        $this->assertSame( 6, $query_null_atts->post_id );
    }

    public function test_from_atts_post_id_falls_back_to_get_the_id_when_available(): void {
        $post     = new stdClass();
        $post->ID = 789;
        // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
        $GLOBALS['post'] = $post;

        $query = Get_Tournament_Query::from_atts( [] );
        $this->assertSame( 789, $query->post_id );

        $GLOBALS['wp_stubs_the_ID'] = '15';
        $query_numeric_string_id    = Get_Tournament_Query::from_atts( [] );
        $this->assertSame( 15, $query_numeric_string_id->post_id );
    }

    public function test_from_atts_post_id_defaults_to_empty_string_when_no_post_set(): void {
        $query = Get_Tournament_Query::from_atts( [] );
        $this->assertSame( '', $query->post_id );

        $GLOBALS['wp_stubs_the_ID'] = false;
        $query_false_id             = Get_Tournament_Query::from_atts( [] );
        $this->assertSame( '', $query_false_id->post_id );
    }

    public function test_from_atts_post_id_coerces_non_int_non_string_to_empty_string(): void {
        $query_array = Get_Tournament_Query::from_atts( [ 'post_id' => [ 'invalid' ] ] );
        $this->assertSame( '', $query_array->post_id );

        $query_bool = Get_Tournament_Query::from_atts( [ 'post_id' => false ] );
        $this->assertSame( '', $query_bool->post_id );

        $query_obj = Get_Tournament_Query::from_atts( [ 'post_id' => (object) [ 'id' => 1 ] ] );
        $this->assertSame( '', $query_obj->post_id );
    }

    public function test_from_atts_pagename_resolves_from_atts(): void {
        $query_string = Get_Tournament_Query::from_atts( [ 'pagename' => 'championships' ] );
        $this->assertSame( 'championships', $query_string->pagename );

        $query_int = Get_Tournament_Query::from_atts( [ 'pagename' => 123 ] );
        $this->assertSame( '123', $query_int->pagename );
    }

    public function test_from_atts_pagename_falls_back_to_query_vars(): void {
        $query = Get_Tournament_Query::from_atts( [], [ 'pagename' => 'summer-cup' ] );
        $this->assertSame( 'summer-cup', $query->pagename );

        $GLOBALS['query_vars']['pagename'] = 'global-page';
        $query_vars_over_global            = Get_Tournament_Query::from_atts( [], [ 'pagename' => 'query-page' ] );
        $this->assertSame( 'query-page', $query_vars_over_global->pagename );

        $query_empty_atts = Get_Tournament_Query::from_atts(
            [ 'pagename' => '' ],
            [ 'pagename' => 'query-page' ]
        );
        $this->assertSame( '', $query_empty_atts->pagename );
    }

    public function test_from_atts_pagename_atts_take_precedence_over_query_vars(): void {
        $query = Get_Tournament_Query::from_atts(
            [ 'pagename' => 'atts-page' ],
            [ 'pagename' => 'query-page' ]
        );

        $this->assertSame( 'atts-page', $query->pagename );
    }

    public function test_from_atts_pagename_falls_back_to_wp_get_query_var(): void {
        $GLOBALS['query_vars']['pagename'] = 'global-page';

        $query = Get_Tournament_Query::from_atts( [] );
        $this->assertSame( 'global-page', $query->pagename );
    }

    public function test_from_atts_pagename_coerces_non_string_non_int_to_empty_string(): void {
        $query_array = Get_Tournament_Query::from_atts( [ 'pagename' => [ 'invalid' ] ] );
        $this->assertSame( '', $query_array->pagename );

        $query_bool = Get_Tournament_Query::from_atts( [ 'pagename' => true ] );
        $this->assertSame( '', $query_bool->pagename );
    }

    public function test_from_atts_match_day_precedence_get_over_query_vars_over_get_query_var(): void {
        $query_get = Get_Tournament_Query::from_atts( [], [], [ 'match_day' => '3' ] );
        $this->assertSame( '3', $query_get->match_day );

        $query_get_over_vars = Get_Tournament_Query::from_atts(
            [],
            [ 'match_day' => '2' ],
            [ 'match_day' => '3' ]
        );
        $this->assertSame( '3', $query_get_over_vars->match_day );

        $query_vars = Get_Tournament_Query::from_atts( [], [ 'match_day' => '2' ] );
        $this->assertSame( '2', $query_vars->match_day );

        $GLOBALS['query_vars']['match_day'] = '1';
        $query_global = Get_Tournament_Query::from_atts( [] );
        $this->assertSame( '1', $query_global->match_day );

        $query_vars_over_global = Get_Tournament_Query::from_atts( [], [ 'match_day' => '2' ] );
        $this->assertSame( '2', $query_vars_over_global->match_day );
    }

    public function test_from_atts_match_day_treats_empty_and_falsey_zero_as_missing(): void {
        $query_zero_get = Get_Tournament_Query::from_atts(
            [],
            [ 'match_day' => '4' ],
            [ 'match_day' => '0' ]
        );
        $this->assertSame( '4', $query_zero_get->match_day );

        $GLOBALS['query_vars']['match_day'] = '0';
        $query_all_zero = Get_Tournament_Query::from_atts(
            [],
            [ 'match_day' => '0' ],
            [ 'match_day' => '0' ]
        );
        $this->assertNull( $query_all_zero->match_day );
    }

    public function test_from_atts_team_id_resolves_from_get_and_falls_back_to_query_vars(): void {
        $query_get = Get_Tournament_Query::from_atts( [], [], [ 'team_id' => 10 ] );
        $this->assertSame( 10, $query_get->team_id );

        $query_get_string = Get_Tournament_Query::from_atts( [], [], [ 'team_id' => 'team-alpha' ] );
        $this->assertSame( 'team-alpha', $query_get_string->team_id );

        $query_get_zero = Get_Tournament_Query::from_atts( [], [ 'team_id' => 20 ], [ 'team_id' => 0 ] );
        $this->assertSame( 0, $query_get_zero->team_id );

        $query_vars = Get_Tournament_Query::from_atts( [], [ 'team_id' => 20 ] );
        $this->assertSame( 20, $query_vars->team_id );

        $query_none = Get_Tournament_Query::from_atts( [] );
        $this->assertNull( $query_none->team_id );
    }

    public function test_from_atts_event_resolves_from_atts_and_falls_back_to_query_vars(): void {
        $query_atts = Get_Tournament_Query::from_atts( [ 'event' => 'mens-singles' ] );
        $this->assertSame( 'mens-singles', $query_atts->event );

        $query_atts_over_vars = Get_Tournament_Query::from_atts(
            [ 'event' => 'x' ],
            [ 'event' => 'y' ]
        );
        $this->assertSame( 'x', $query_atts_over_vars->event );

        $query_atts_int = Get_Tournament_Query::from_atts( [ 'event' => 15 ] );
        $this->assertSame( '15', $query_atts_int->event );

        $query_vars = Get_Tournament_Query::from_atts( [], [ 'event' => 'womens-doubles' ] );
        $this->assertSame( 'womens-doubles', $query_vars->event );
    }

    public function test_from_atts_event_treats_falsey_zero_as_null(): void {
        $query_zero_string = Get_Tournament_Query::from_atts( [ 'event' => '0' ] );
        $this->assertNull( $query_zero_string->event );

        $query_zero_with_query_var = Get_Tournament_Query::from_atts(
            [ 'event' => '0' ],
            [ 'event' => 'y' ]
        );
        $this->assertNull( $query_zero_with_query_var->event );

        $query_query_var_zero = Get_Tournament_Query::from_atts( [], [ 'event' => '0' ] );
        $this->assertNull( $query_query_var_zero->event );

        $query_zero_int = Get_Tournament_Query::from_atts( [ 'event' => 0 ] );
        $this->assertNull( $query_zero_int->event );

        $query_empty_string = Get_Tournament_Query::from_atts( [ 'event' => '' ] );
        $this->assertNull( $query_empty_string->event );
    }

    public function test_from_atts_resolves_template(): void {
        $query = Get_Tournament_Query::from_atts( [ 'template' => 'bracket' ] );
        $this->assertSame( 'bracket', $query->template );

        $query_default = Get_Tournament_Query::from_atts( [] );
        $this->assertSame( '', $query_default->template );
    }

    public function test_from_atts_match_day_lazily_evaluates_get_query_var(): void {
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

        $query = Get_Tournament_Query::from_atts( [], [], [ 'match_day' => '5' ] );
        $this->assertSame( '5', $query->match_day );
        $this->assertFalse( $called, 'get_query_var must not be called when GET match_day is non-empty' );

        $query_var = Get_Tournament_Query::from_atts( [], [ 'match_day' => '4' ] );
        $this->assertSame( '4', $query_var->match_day );
        $this->assertFalse( $called, 'get_query_var must not be called when query_vars match_day is non-empty' );
    }

    public function test_from_atts_pagename_lazily_evaluates_get_query_var(): void {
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

        $query_atts = Get_Tournament_Query::from_atts( [ 'pagename' => 'my-page' ] );
        $this->assertSame( 'my-page', $query_atts->pagename );
        $this->assertFalse( $called, 'get_query_var must not be called when atts pagename is provided' );

        $query_empty = Get_Tournament_Query::from_atts( [ 'pagename' => '' ] );
        $this->assertSame( '', $query_empty->pagename );
        $this->assertFalse( $called, 'get_query_var must not be called when atts pagename is empty string' );
    }

    public function test_from_atts_match_day_global_falsey_values_resolve_to_null_without_warning(): void {
        global $wp_query;
        foreach ( [ [], false, 0, '0', '' ] as $index => $value ) {
            // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
            $wp_query = new class( $value ) {
                public function __construct( private mixed $value ) {}

                public function get( string $key, mixed $fallback = '' ): mixed {
                    return 'match_day' === $key ? $this->value : $fallback;
                }
            };

            $query = Get_Tournament_Query::from_atts( [] );
            $this->assertNull( $query->match_day, 'match_day must be null for falsey global value at index ' . $index );
        }
    }

    public function test_from_atts_match_day_global_truthy_value_resolves_to_string(): void {
        global $wp_query;
        // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
        $wp_query = new class() {
            public function get( string $key, mixed $fallback = '' ): mixed {
                return 'match_day' === $key ? 7 : $fallback;
            }
        };

        $query = Get_Tournament_Query::from_atts( [] );
        $this->assertSame( '7', $query->match_day );
    }
}
