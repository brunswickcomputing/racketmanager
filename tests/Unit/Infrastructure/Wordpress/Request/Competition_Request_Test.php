<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Request;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Ports\Query_Vars_Interface;
use Racketmanager\Infrastructure\Wordpress\Request\Competition_Request;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;

#[AllowMockObjectsWithoutExpectations]
final class Competition_Request_Test extends TestCase {
    use Manages_Wordpress_Globals;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();
        $_GET     = [];
        $_POST    = [];
        $_REQUEST = [];
        unset( $GLOBALS['wp'] );
    }

    protected function tearDown(): void {
        $_GET     = [];
        $_POST    = [];
        $_REQUEST = [];
        unset( $GLOBALS['wp'] );
        $this->restore_globals();
        parent::tearDown();
    }

    public function test_season_precedence_post_over_get_and_query_vars(): void {
        $_POST['season']    = '2027';
        $_GET['season']     = '2026';
        $_GET['season_42']  = '2025';
        $GLOBALS['wp']      = (object) [ 'query_vars' => [ 'season' => '2024', 'season_42' => '2023' ] ]; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

        // When include_post is true, POST wins.
        $this->assertSame( '2027', Competition_Request::season( 42, true ) );

        // When include_post is false, POST is ignored and GET 'season' wins.
        $this->assertSame( '2026', Competition_Request::season( 42, false ) );

        unset( $_GET['season'] );
        // GET 'season_42' wins over query vars.
        $this->assertSame( '2025', Competition_Request::season( 42, false ) );

        unset( $_GET['season_42'] );
        // Query var 'season' wins over query var 'season_42'.
        $this->assertSame( '2024', Competition_Request::season( 42, false ) );

        unset( $GLOBALS['wp']->query_vars['season'] );
        // Query var 'season_42' is used when earlier sources are absent.
        $this->assertSame( '2023', Competition_Request::season( 42, false ) );

        unset( $GLOBALS['wp']->query_vars['season_42'] );
        // Null when nothing is set.
        $this->assertNull( Competition_Request::season( 42, false ) );
    }

    public function test_season_with_injected_query_vars_avoids_global_fallback(): void {
        // Global $wp has a season value, but injected query vars returns null.
        $GLOBALS['wp'] = (object) [ 'query_vars' => [ 'season' => 'global-season' ] ]; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

        $query_vars = $this->createMock( Query_Vars_Interface::class );
        $query_vars->expects( $this->exactly( 2 ) )
            ->method( 'get' )
            ->willReturn( null );

        $result = Competition_Request::season( 42, false, $query_vars );
        // Injected port must not fall back to global $wp.
        $this->assertNull( $result );
    }

    public function test_season_with_injected_query_vars_returns_port_value(): void {
        $query_vars = $this->createMock( Query_Vars_Interface::class );
        $query_vars->method( 'get' )
            ->willReturnCallback( static fn( string $key ): ?string => 'season_42' === $key ? '2025-2026' : null );

        $this->assertSame( '2025-2026', Competition_Request::season( 42, false, $query_vars ) );
    }

    public function test_season_sanitizes_html_tags_and_special_characters(): void {
        $_GET['season'] = '  <script>alert(1)</script>2026 & "summer"  ';
        $result         = Competition_Request::season( 42, false );

        $this->assertSame( 'alert(1)2026 &amp; &quot;summer&quot;', $result );
    }

    public function test_tab_resolution(): void {
        $this->assertNull( Competition_Request::tab( 0 ) );
        $this->assertNull( Competition_Request::tab( 42 ) );

        $_GET['match_day_42'] = '1';
        $this->assertSame( 2, Competition_Request::tab( 42 ) );
        unset( $_GET['match_day_42'] );

        $_GET['team_id_42'] = '5';
        $this->assertSame( 2, Competition_Request::tab( 42 ) );
        unset( $_GET['team_id_42'] );

        $_GET['match_paged_42'] = '3';
        $this->assertSame( 2, Competition_Request::tab( 42 ) );
        unset( $_GET['match_paged_42'] );

        $_GET['team_42'] = '10';
        $this->assertSame( 3, Competition_Request::tab( 42 ) );
        unset( $_GET['team_42'] );

        $_GET['match_42'] = '7';
        $this->assertSame( 2, Competition_Request::tab( 42 ) );
        unset( $_GET['match_42'] );
    }

    public function test_final_round_resolution(): void {
        $this->assertNull( Competition_Request::final_round() );

        $_GET['final'] = 'semi';
        $this->assertSame( 'semi', Competition_Request::final_round() );

        $_GET['final'] = '';
        $this->assertNull( Competition_Request::final_round() );

        unset( $_GET['final'] );
        $GLOBALS['wp'] = (object) [ 'query_vars' => [ 'final' => 'quarter' ] ]; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
        $this->assertSame( 'quarter', Competition_Request::final_round() );
    }
}
