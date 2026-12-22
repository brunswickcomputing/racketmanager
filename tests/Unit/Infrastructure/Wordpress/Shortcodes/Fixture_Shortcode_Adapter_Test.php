<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Shortcodes;

use Racketmanager\Application\Fixture\DTOs\Fixture_Header_Read_Model;
use Racketmanager\Application\Fixture\DTOs\Fixture_Detail_Read_Model;
use Racketmanager\Application\Fixture\DTOs\Fixture_Details_DTO;
use Racketmanager\Application\Fixture\Queries\Get_Fixture_Details_Handler;
use Racketmanager\Application\Fixture\Queries\Get_Fixture_Legs_Handler;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Infrastructure\Wordpress\Request\Wp_Query_Vars;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\Fixture_Shortcode_Adapter;
use Racketmanager\Presentation\Presenters\Fixture_Presenter;
use PHPUnit\Framework\TestCase;

class Fixture_Shortcode_Adapter_Test extends TestCase {
    private Fixture_Shortcode_Adapter $adapter;
    private Get_Fixture_Details_Handler $handler;
    private Fixture_Presenter $presenter;
    private Get_Fixture_Legs_Handler $legs_handler;

    protected function setUp(): void {
        parent::setUp();

        $this->handler = $this->createStub( Get_Fixture_Details_Handler::class );
        $this->presenter = $this->createStub( Fixture_Presenter::class );
        $this->legs_handler = $this->createStub( Get_Fixture_Legs_Handler::class );
        $this->adapter = new Fixture_Shortcode_Adapter( $this->handler, $this->legs_handler, $this->presenter, new Wp_Query_Vars() );

        if ( ! function_exists( 'shortcode_atts' ) ) {
            // phpcs:ignore Squiz.PHP.Eval.Discouraged -- test stub.
            eval( 'function shortcode_atts($pairs, $atts) { return array_merge($pairs, $atts); }' );
        }
        if ( ! function_exists( 'get_query_var' ) ) {
            // phpcs:ignore Squiz.PHP.Eval.Discouraged -- test stub.
            eval( 'function get_query_var($var) { return $GLOBALS["query_vars"][$var] ?? null; }' );
        }
        $GLOBALS['query_vars'] = [];
    }

    public function test_handle_decodes_slugs_with_seo_slug_and_nulls_empty_vars(): void {
        $GLOBALS['query_vars'] = [
            'league_name' => 'Premier_League',
            'teamHome' => 'Leigh-Westcliff_A',
            'teamAway' => 'team-b',
            'match_day' => '0', // Should be null
            'leg' => '', // Should be null
            'season' => '2023',
        ];

        $captured_query = null;
        $this->handler->method( 'handle' )->willReturnCallback(
            function ( $query ) use ( &$captured_query ) {
                $captured_query = $query;
                return null;
            }
        );

        $this->adapter->handle( [] );

        $this->assertNotNull( $captured_query );
        $criteria = $captured_query->slug_criteria;

        $this->assertEquals( 'premier-league', $criteria['league_slug'] );
        $this->assertEquals( 'leigh westcliff-a', $criteria['home_team_slug'] );
        $this->assertEquals( 'team b', $criteria['away_team_slug'] );
        $this->assertNull( $criteria['match_day'] );
        $this->assertNull( $criteria['leg'] );
        $this->assertEquals( '2023', $criteria['season'] );
    }

    public function test_handle_returns_not_found_if_no_fixture_found(): void {
        $this->handler->method( 'handle' )->willReturn( null );

        $result = $this->adapter->handle( [ 'match_id' => 123 ] );

        $this->assertEquals( 'not found', $result );
    }

    public function test_handle_renders_header(): void {
        $fixture = $this->createStub( Fixture::class );
        $dto = new Fixture_Details_DTO( $fixture );
        $this->handler->method( 'handle' )->willReturn( $dto );

        $header_model = $this->createStub( Fixture_Header_Read_Model::class );
        $this->presenter->method( 'map_to_header_read_model' )->willReturn( $header_model );
        $this->presenter->method( 'render_header' )->willReturn( '<div id="match-header"><header>Header</header></div>' );

        $this->presenter->method( 'map_to_detail_read_model' )->willReturn( $this->createStub( Fixture_Detail_Read_Model::class ) );
        $this->presenter->method( 'render_detail' )->willReturn( '<div>Detail</div>' );

        $result = $this->adapter->handle( [ 'match_id' => 123 ] );

        $this->assertStringContainsString( '<div id="match-header">', $result );
        $this->assertStringContainsString( '<header>Header</header>', $result );
        $this->assertStringContainsString( '<div>Detail</div>', $result );
        $this->assertStringNotContainsString( '<script type="text/javascript">', $result );
        $this->assertStringNotContainsString( 'function matchHeaderListener ()', $result );

        // Ensure the div is ONLY around the header in the output from presenter
        // In this test, we mock render_header to include it, so we just check it's present.
        $this->assertStringStartsWith( '<div id="match-header">', $result );
    }

    public function test_handle_includes_detail_even_for_result_action(): void {
        $GLOBALS['query_vars']['action'] = 'result';
        $fixture = $this->createStub( Fixture::class );
        $dto = new Fixture_Details_DTO( $fixture );
        $this->handler->method( 'handle' )->willReturn( $dto );

        $this->presenter->method( 'render_header' )->willReturn( 'Header' );
        $this->presenter->method( 'render_detail' )->willReturn( 'Detail' );

        $result = $this->adapter->handle( [ 'match_id' => 123 ] );

        $this->assertStringContainsString( 'Header', $result );
        $this->assertStringContainsString( 'Detail', $result );
    }

    public function test_handle_renders_leg_list_when_no_leg_and_multiple_fixtures(): void {
        $GLOBALS['query_vars'] = [ 'league_name' => 'premier', 'teamHome' => 'a', 'teamAway' => 'b', 'round' => 'final', 'action' => 'result' ];
        $this->handler->method( 'handle' )->willReturn( null );
        $legs = [ new Fixture_Details_DTO( $this->createStub( Fixture::class ) ) ];
        $this->legs_handler->method( 'handle' )->willReturn( $legs );
        $presenter = $this->createMock( Fixture_Presenter::class );
        $presenter->expects( $this->once() )
            ->method( 'render_leg_list' )
            ->with( $legs, 'result' )
            ->willReturn( '<ul>legs</ul>' );
        $adapter = new Fixture_Shortcode_Adapter( $this->handler, $this->legs_handler, $presenter, new Wp_Query_Vars() );

        $this->assertSame( '<ul>legs</ul>', $adapter->handle( [] ) );
    }

    public function test_handle_renders_single_fixture_without_listing_legs_when_leg_is_empty(): void {
        $GLOBALS['query_vars'] = [ 'league_name' => 'premier', 'teamHome' => 'a', 'teamAway' => 'b' ];
        $this->handler->method( 'handle' )->willReturn( new Fixture_Details_DTO( $this->createStub( Fixture::class ) ) );
        $legs_handler = $this->createMock( Get_Fixture_Legs_Handler::class );
        $legs_handler->expects( $this->never() )->method( 'handle' );
        $this->presenter->method( 'render_header' )->willReturn( 'Header' );
        $this->presenter->method( 'render_detail' )->willReturn( 'Detail' );
        $adapter = new Fixture_Shortcode_Adapter( $this->handler, $legs_handler, $this->presenter, new Wp_Query_Vars() );

        $result = $adapter->handle( [] );

        $this->assertStringContainsString( 'Header', $result );
        $this->assertStringContainsString( 'Detail', $result );
    }

    public function test_handle_returns_not_found_when_no_leg_matches_and_leg_list_is_empty(): void {
        $GLOBALS['query_vars'] = [ 'league_name' => 'premier', 'teamHome' => 'a', 'teamAway' => 'b' ];
        $this->handler->method( 'handle' )->willReturn( null );
        $legs_handler = $this->createMock( Get_Fixture_Legs_Handler::class );
        $legs_handler->expects( $this->once() )->method( 'handle' )->willReturn( [] );
        $presenter = $this->createMock( Fixture_Presenter::class );
        $presenter->expects( $this->never() )->method( 'render_leg_list' );
        $adapter = new Fixture_Shortcode_Adapter( $this->handler, $legs_handler, $presenter, new Wp_Query_Vars() );

        $this->assertSame( 'not found', $adapter->handle( [] ) );
    }

    public function test_handle_does_not_list_legs_when_leg_given(): void {
        $GLOBALS['query_vars'] = [ 'league_name' => 'premier', 'teamHome' => 'a', 'teamAway' => 'b', 'leg' => '2' ];
        $this->handler->method( 'handle' )->willReturn( null );
        $mock = $this->createMock( Get_Fixture_Legs_Handler::class );
        $mock->expects( $this->never() )->method( 'handle' );
        $adapter = new Fixture_Shortcode_Adapter( $this->handler, $mock, $this->presenter, new Wp_Query_Vars() );

        $this->assertSame( 'not found', $adapter->handle( [] ) );
    }
}
