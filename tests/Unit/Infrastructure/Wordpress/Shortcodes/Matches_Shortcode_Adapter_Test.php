<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Shortcodes;

use Racketmanager\Application\Fixture\Ports\Fixture_Permission_Service_Interface;
use Racketmanager\Services\Competition_Service;
use Racketmanager\Application\Fixture\Ports\Fixture_Service_Interface;
use Racketmanager\Application\Club\Ports\Team_Service_Interface;
use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Fixture\Ports\Fixture_Detail_Service_Interface;
use Racketmanager\Application\Matches\Queries\Get_Daily_Matches_Handler;
use Racketmanager\Application\Matches\Queries\Get_Latest_Results_Handler;
use Racketmanager\Application\Matches\Queries\Get_Match_Detail_Handler;
use Racketmanager\Application\Matches\Queries\Get_Match_Header_Handler;
use Racketmanager\Application\Matches\Queries\Get_Match_Score_Handler;
use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Domain\Player\Player;
use Racketmanager\Domain\Player\Exceptions\Player_Not_Found_Exception;
use Racketmanager\Presentation\Presenters\Match_Shortcode_Presenter;
use Racketmanager\Presentation\Presenters\Fixture_Presenter;
use Racketmanager\Application\Ports\Option_Gateway_Interface;
use Racketmanager\Services\Fixture\Fixture_Link_Service;
use Racketmanager\Presentation\Presenters\Shortcode_View_Presenter;
use Racketmanager\Services\Player_Service;
use Racketmanager\Presentation\View\Shortcode_Template_Renderer;
use Racketmanager\Domain\Club\Club;
use Racketmanager\Domain\Competition\Competition_Type;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\DTO\Fixture\Fixture_Details_DTO;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Infrastructure\Persistence\Legacy_Fixture_Listing_Finder;
use Racketmanager\Infrastructure\Wordpress\Shortcodes\Matches_Shortcode_Adapter;
use Racketmanager\Infrastructure\Wordpress\Request\Wp_Http_Request;
use Racketmanager\Presentation\Presenters\Club_Presenter;
use Racketmanager\Presentation\Presenters\Matches_List_Presenter;
use Racketmanager\Presentation\Presenters\Player_Presenter;
use Racketmanager\Presentation\Presenters\Tournament_Presenter;
use Racketmanager\Domain\Club\Ports\Club_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\Competition_Repository_Interface;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Services\Fixture_Service;
use Racketmanager\Services\Fixture\Fixture_Permission_Service;
use Racketmanager\Services\View\Php_View_Renderer;
use Racketmanager\Application\Ports\View_Renderer_Interface;
use Racketmanager\Tests\Helpers\Club_Test_Factory;
use Racketmanager\Tests\Helpers\Competition_Test_Factory;
use Racketmanager\Tests\Helpers\Creates_Team_Match_Row_Presenter;
use Racketmanager\Tests\Helpers\Creates_Test_Container;
use Racketmanager\Tests\Helpers\Fixture_Test_Factory;
use Racketmanager\Tests\Helpers\League_Test_Factory;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;
use Racketmanager\Tests\Helpers\Player_Test_Factory;

class Matches_Shortcode_Adapter_Test extends TestCase {
    use Creates_Test_Container;
    use Creates_Team_Match_Row_Presenter;
    use Manages_Wordpress_Globals;

    /** @var array<int, array> Recorded get_matches() calls. */
    private array $get_matches_calls = [];

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();
        global $wp;
        $wp                    = (object) [ 'query_vars' => [] ]; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
        $GLOBALS['query_vars'] = [];
    }

    protected function tearDown(): void {
        $this->restore_globals();
        parent::tearDown();
    }

    // ---------------------------------------------------------------------
    // [dailymatches]
    // ---------------------------------------------------------------------

    public function test_daily_matches_renders_teams_fixture_link_and_selected_date(): void {
        $adapter = $this->build_adapter( [ $this->fixture( 201, '1', '2', null ) ] );

        $output = $adapter->show_daily_matches( [ 'match_date' => '2026-10-12' ] );

        $this->assertStringContainsString( 'Daily matches', $output );
        $this->assertStringContainsString( 'id="match_date" class="form-control match-date" value="2026-10-12"', $output );
        $this->assertStringContainsString( 'Red Club 1st Team', $output );
        $this->assertStringContainsString( 'Blue Club 2nd Team', $output );
        $this->assertStringContainsString( 'href="https://example.test/match/201/"', $output );
        $this->assertSame( [ [ 'match_date' => '2026-10-12', 'competition_type' => 'league' ] ], $this->get_matches_calls );
    }

    public function test_daily_matches_renders_form_without_wp_query(): void {
        unset( $GLOBALS['wp_query'], $GLOBALS['post'] );

        $output = $this->build_adapter( [] )->show_daily_matches( [ 'match_date' => '2026-10-12' ] );

        $this->assertStringContainsString( 'action="" id="racketmanager_daily_matches"', $output );
        $this->assertStringContainsString( 'name="page_id" value="0"', $output );
    }

    public function test_daily_matches_adapter_supplies_form_target(): void {
        $GLOBALS['wp_query'] = (object) [ 'post' => (object) [ 'ID' => 87 ] ]; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

        $output = $this->build_adapter( [] )->show_daily_matches( [ 'match_date' => '2026-10-12' ] );

        $this->assertStringContainsString( 'action="https://example.test/page/87"', $output );
        $this->assertStringContainsString( 'name="page_id" value="87"', $output );
    }

    public function test_daily_matches_shows_result_link_only_when_update_allowed(): void {
        $allowed = $this->build_adapter( [ $this->fixture( 201, '1', '2', null ) ], true )->show_daily_matches( [ 'match_date' => '2026-10-12' ] );
        $this->assertStringContainsString( 'href="https://example.test/match/201/result/"', $allowed );
        $this->assertStringContainsString( 'class="btn match__btn"', $allowed );

        $denied = $this->build_adapter( [ $this->fixture( 201, '1', '2', null ) ], false )->show_daily_matches( [ 'match_date' => '2026-10-12' ] );
        $this->assertStringContainsString( 'href="https://example.test/match/201/"', $denied );
        $this->assertStringNotContainsString( 'href="https://example.test/match/201/result/"', $denied );
        $this->assertStringNotContainsString( 'class="btn match__btn"', $denied );
    }

    public function test_daily_matches_marks_rows_selected_for_logged_in_club_member(): void {
        $member_clubs = $this->createMock( Club_Repository_Interface::class );
        $member_clubs->expects( $this->once() )->method( 'is_player_in_club' )
            ->with( [ 'team' => 1, 'player' => 9, 'active' => true ] )->willReturn( true );

        $output = $this->build_adapter( [ $this->fixture( 201, '1', '2', null ) ], null, null, $member_clubs, 9 )
            ->show_daily_matches( [ 'match_date' => '2026-10-12' ] );

        $this->assertStringContainsString( 'match--team-match is-selected', $output );
    }

    public function test_daily_matches_anonymous_user_is_not_selected_and_skips_membership_lookup(): void {
        $member_clubs = $this->createMock( Club_Repository_Interface::class );
        $member_clubs->expects( $this->never() )->method( 'is_player_in_club' );

        $output = $this->build_adapter( [ $this->fixture( 201, '1', '2', null ) ], null, null, $member_clubs )
            ->show_daily_matches( [ 'match_date' => '2026-10-12' ] );

        $this->assertStringContainsString( 'Red Club 1st Team', $output );
        $this->assertStringNotContainsString( 'is-selected', $output );
    }

    public function test_daily_matches_prioritizes_query_vars_date(): void {
        $GLOBALS['query_vars']['match_date'] = '2025-01-04';
        $_GET['match_date']                  = '2025-02-08';

        $this->build_adapter( [] )->show_daily_matches( [] );

        $this->assertSame( '2025-01-04', $this->get_matches_calls[0]['match_date'] );
    }

    public function test_daily_matches_uses_get_parameter_when_query_vars_not_set(): void {
        $_GET['match_date'] = '2025-02-08';

        $output = $this->build_adapter( [] )->show_daily_matches( [] );

        $this->assertSame( '2025-02-08', $this->get_matches_calls[0]['match_date'] );
        $this->assertStringContainsString( 'value="2025-02-08"', $output );
        $this->assertStringContainsString( 'No Matches on selected day', $output );
    }

    public function test_daily_matches_defaults_to_today_and_rejects_invalid_dates(): void {
        $this->build_adapter( [] )->show_daily_matches( [] );
        $this->assertSame( gmdate( 'Y-m-d' ), $this->get_matches_calls[0]['match_date'] );

        $_GET['match_date'] = "2025-02-08' OR '1'='1";
        $output             = $this->build_adapter( [] )->show_daily_matches( [] );
        $this->assertSame( gmdate( 'Y-m-d' ), $this->get_matches_calls[0]['match_date'] );
        $this->assertStringNotContainsString( "OR '1'='1", $output );
    }

    public function test_daily_matches_competition_type_from_seo_query_var(): void {
        global $wp;
        $wp->query_vars['competition_type']        = 'cup';
        $GLOBALS['query_vars']['competition_type'] = 'Cup';

        $this->build_adapter( [] )->show_daily_matches( [ 'match_date' => '2026-10-12' ] );

        $this->assertSame( 'cup', $this->get_matches_calls[0]['competition_type'] );
    }

    public function test_daily_matches_renders_adapter_fixture_output(): void {
        $fixtures = [ $this->fixture( 201, '1', '2', null ), $this->fixture( 202, '3', '4', 10 ) ];
        $output   = $this->build_adapter( $fixtures, true )->show_daily_matches( [ 'match_date' => '2026-10-12' ] );

        $this->assertStringContainsString( 'href="https://example.test/match/201/result/"', $output );
        $this->assertStringContainsString( 'href="https://example.test/match/202/result/"', $output );
    }

    // ---------------------------------------------------------------------
    // [latest_results]
    // ---------------------------------------------------------------------

    public function test_latest_results_groups_by_league_and_honours_header_level(): void {
        $adapter = $this->build_adapter( [ $this->fixture( 202, '3', '4', 10 ) ] );

        $output = $adapter->show_latest_results( [ 'days' => 7, 'header_level' => 2 ] );

        $this->assertStringContainsString( '<h2 class="module__title">Latest Results</h2>', $output );
        $this->assertStringContainsString( 'Division 2', $output );
        $this->assertStringContainsString( 'Green Team', $output );
        $this->assertStringContainsString( 'Yellow Team', $output );
        $this->assertSame( 'latest', $this->get_matches_calls[0]['time'] );
        $this->assertSame( 7, $this->get_matches_calls[0]['history'] );
    }

    public function test_latest_results_resolves_club_name_query_var(): void {
        global $wp;
        $wp->query_vars['club_name']        = 'leigh-park';
        $GLOBALS['query_vars']['club_name'] = 'leigh-park';
        $club                               = Club_Test_Factory::create( id: 42 );
        $clubs                              = $this->createMock( Club_Repository_Interface::class );
        $clubs->expects( $this->once() )->method( 'find_by_id' )->with( 'leigh park', 'shortcode' )->willReturn( $club );

        $this->build_adapter( [], false, $clubs )->show_latest_results( [] );

        $this->assertSame( 42, $this->get_matches_calls[0]['club'] );
    }

    public function test_latest_results_unknown_club_renders_empty_state_without_querying(): void {
        global $wp;
        $wp->query_vars['club_name']        = 'nowhere';
        $GLOBALS['query_vars']['club_name'] = 'nowhere';

        $output = $this->build_adapter( [ $this->fixture( 202, '3', '4', 10 ) ] )->show_latest_results( [] );

        $this->assertStringContainsString( 'No recent results', $output );
        $this->assertSame( [], $this->get_matches_calls );
    }

    public function test_latest_results_renders_adapter_fixture_output(): void {
        $fixtures = [ $this->fixture( 202, '3', '4', 10 ) ];
        $output   = $this->build_adapter( $fixtures, true )->show_latest_results( [ 'days' => 7 ] );

        $this->assertStringContainsString( 'Division 2', $output );
        $this->assertStringContainsString( 'Green Team', $output );
        $this->assertStringContainsString( 'Yellow Team', $output );
    }

    public function test_missing_template_renders_alert_and_restores_output_buffer(): void {
        $level  = ob_get_level();
        $output = $this->build_adapter( [] )->show_latest_results( [ 'template' => 'does-not-exist' ] );

        $this->assertStringContainsString( 'Could not load template matches-does-not-exist.php from templates directory', $output );
        $this->assertSame( $level, ob_get_level() );
    }

    // ---------------------------------------------------------------------
    // [score]
    // ---------------------------------------------------------------------

    public function test_show_score_returns_error_when_no_match_id(): void {
        $output = $this->build_native_adapter( $this->details_service( null ) )->show_score( [ 'id' => 0 ] );

        $this->assertStringContainsString( 'alert--danger', $output );
        $this->assertStringContainsString( 'Match id not found', $output );
    }

    public function test_show_score_returns_error_when_match_not_found(): void {
        $output = $this->build_native_adapter( $this->details_service( null ) )->show_score( [ 'id' => 42 ] );

        $this->assertStringContainsString( 'alert--danger', $output );
        $this->assertStringContainsString( 'Match not found', $output );
    }

    public function test_show_score_unplayed_match_without_home_away_is_blank_placeholder(): void {
        $dto = $this->details_dto( $this->fixture( 42, '1', '2', 10 ) );

        $output = $this->build_native_adapter( $this->details_service( $dto ) )->show_score( [ 'id' => 42 ] );

        $this->assertSame( "<span class='unplayedMatch'>&nbsp;</span>", $output );
    }

    public function test_show_score_unplayed_match_with_home_away_shows_match_day_and_date(): void {
        $dto = $this->details_dto( $this->fixture( 42, '1', '2', 10 ) );

        $output = $this->build_native_adapter( $this->details_service( $dto ) )->show_score( [ 'id' => 42, 'home_away' => true ] );

        $this->assertStringContainsString( 'unplayedMatch', $output );
        $this->assertStringContainsString( 'Match Day 1', $output );
        $this->assertStringContainsString( '<br/>', $output );
    }

    public function test_show_score_unplayed_match_without_date_shows_not_available(): void {
        $dto = $this->details_dto( $this->played_fixture( 42, '1', '2', null, null, null, null, '0000-00-00' ) );

        $output = $this->build_native_adapter( $this->details_service( $dto ) )->show_score( [ 'id' => 42, 'home_away' => true ] );

        $this->assertStringContainsString( 'N/A', $output );
    }

    public function test_show_score_winner_at_home(): void {
        $dto = $this->details_dto( $this->played_fixture( 42, '1', '2', 1, 2, '6.0', '2.0' ) );

        $output = $this->build_native_adapter( $this->details_service( $dto ) )
            ->show_score( [ 'id' => 42, 'team' => '1', 'opponent' => '2', 'home_away' => true ] );

        $this->assertStringContainsString( 'score winner', $output );
        $this->assertMatchesRegularExpression( '/is-team-1">6<\/span>/', $output );
        $this->assertMatchesRegularExpression( '/is-team-2">2<\/span>/', $output );
        $this->assertStringContainsString( 'title="Match Day 1"', $output );
        $this->assertStringContainsString( 'href="https://example.test/match/42/"', $output );
    }

    public function test_show_score_loser_at_home(): void {
        $dto = $this->details_dto( $this->played_fixture( 42, '1', '2', 2, 1, '1.0', '5.0' ) );

        $output = $this->build_native_adapter( $this->details_service( $dto ) )
            ->show_score( [ 'id' => 42, 'team' => '1', 'opponent' => '2', 'home_away' => true ] );

        $this->assertStringContainsString( 'score loser', $output );
        $this->assertMatchesRegularExpression( '/is-team-1">1<\/span>/', $output );
        $this->assertMatchesRegularExpression( '/is-team-2">5<\/span>/', $output );
    }

    public function test_show_score_swaps_points_when_requested_team_is_away(): void {
        $dto = $this->details_dto( $this->played_fixture( 42, '1', '2', 1, 2, '6.0', '2.0' ) );

        $output = $this->build_native_adapter( $this->details_service( $dto ) )
            ->show_score( [ 'id' => 42, 'team' => '2', 'opponent' => '1', 'home_away' => true ] );

        $this->assertStringContainsString( 'score loser', $output );
        $this->assertMatchesRegularExpression( '/is-team-1">2<\/span>/', $output );
        $this->assertMatchesRegularExpression( '/is-team-2">6<\/span>/', $output );
    }

    public function test_show_score_tie_is_classified_as_tie(): void {
        $dto = $this->details_dto( $this->played_fixture( 42, '1', '2', -1, -1, '4.0', '4.0' ) );

        $output = $this->build_native_adapter( $this->details_service( $dto ) )
            ->show_score( [ 'id' => 42, 'team' => '1', 'opponent' => '2' ] );

        $this->assertStringContainsString( 'score tie', $output );
        $this->assertStringNotContainsString( 'score-separator', $output );
        $this->assertStringContainsString( 'title=""', $output );
    }

    public function test_show_score_resolves_fixture_by_attribute_id(): void {
        $service = $this->createMock( Fixture_Detail_Service_Interface::class );
        $service->expects( $this->once() )->method( 'get_fixture_with_details' )->with( 77 )->willReturn( null );

        $this->build_native_adapter( $service )->show_score( [ 'id' => '77' ] );
    }

    // ---------------------------------------------------------------------
    // [match-header]
    // ---------------------------------------------------------------------

    public function test_show_match_header_renders_via_handler_and_presenter(): void {
        $league = $this->createStub( League::class );
        League_Test_Factory::set_property( $league, 'title', 'Division 1 Men' );
        $event  = new Event();
        $event->set_name( 'Division 1' );
        $competition = Competition_Test_Factory::create( type: Competition_Type::LEAGUE );
        $dto         = $this->details_dto( $this->fixture( 42, '1', '2', 10 ), $league, $event, $competition );

        $output = $this->build_native_adapter( $this->details_service( $dto ) )->show_match_header( [ 'id' => 42 ] );

        $this->assertStringContainsString( 'Division 1 Men', $output );
        $this->assertStringContainsString( 'Match Day 1', $output );
    }

    public function test_show_match_header_errors(): void {
        $adapter = $this->build_native_adapter( $this->details_service( null ) );

        $this->assertStringContainsString( 'Match id not found', $adapter->show_match_header( [] ) );
        $this->assertStringContainsString( 'Match not found', $adapter->show_match_header( [ 'id' => 5 ] ) );
    }

    // ---------------------------------------------------------------------
    // [match-detail]
    // ---------------------------------------------------------------------

    public function test_show_match_detail_errors(): void {
        $adapter = $this->build_native_adapter( $this->details_service( null ) );

        $this->assertStringContainsString( 'Match id not found', $adapter->show_match_detail( [] ) );
        $this->assertStringContainsString( 'Match not found', $adapter->show_match_detail( [ 'id' => 5 ] ) );
    }

    public function test_show_match_detail_passes_round_type_and_player_as_template_vars_without_mutating_fixture(): void {
        $fixture = \Racketmanager\Domain\Fixture\Fixture_Factory::from_array( [ 'id' => 42, 'final' => 'semi' ] );
        $rubber = \Racketmanager\Domain\Fixture\Rubber_Factory::from_object(
            (object) [
                'id'      => 101,
                'players' => [ 'home' => [ 1 => (object) [ 'user_id' => 9 ] ] ],
            ]
        );
        $rubbers = $this->createStub( \Racketmanager\Domain\Fixture\Ports\Rubber_Repository_Interface::class );
        $league  = $this->createStub( League::class );
        League_Test_Factory::set_property( $league, 'num_rubbers', 4 );
        $dto     = $this->details_dto( $fixture, $league );

        $player  = Player_Test_Factory::create( id: 9 );
        $players = $this->createStub( Player_Service::class );
        $players->method( 'get_player' )->willReturn( $player );

        $captured = null;
        $renderer = $this->createStub( View_Renderer_Interface::class );
        $renderer->method( 'render_to_string' )->willReturnCallback(
            function ( string $path, $vm, array $vars ) use ( &$captured ): string {
                $captured = [ 'path' => $path, 'vars' => $vars ];

                return 'rendered-detail';
            }
        );

        $service = $this->createMock( Fixture_Detail_Service_Interface::class );
        $service->expects( $this->once() )->method( 'get_fixture_with_details' )
            ->with( 42, false, 9 )
            ->willReturnCallback(
                function () use ( $fixture, $rubber, $dto ) {
                    $fixture->set_rubbers( [ $rubber ] );

                    return $dto;
                }
            );
        $adapter = $this->build_native_adapter( $service, $players, $renderer, $rubbers );
        $output  = $adapter->show_match_detail( [ 'id' => 42, 'player' => '9' ] );

        $this->assertSame( 'rendered-detail', $output );
        $this->assertSame( 'match/detail-teams-scores', $captured['path'] );
        $this->assertSame( 'semi', $captured['vars']['match_round'] );
        $this->assertSame( 'tournament', $captured['vars']['match_type'] );
        $this->assertSame( $player, $captured['vars']['match_player'] );
        $this->assertSame( $fixture, $captured['vars']['match'] );
        $this->assertFalse( ( new \ReflectionClass( Fixture::class ) )->hasProperty( 'round' ), 'Fixture must not be given a dynamic round property' );
        $this->assertSame( [ $rubber ], $fixture->rubbers );
    }

    public function test_show_match_detail_league_fixture_uses_plain_template_and_ignores_unknown_player(): void {
        $fixture = $this->createStub( Fixture::class );
        $fixture->method( 'get_final' )->willReturn( null );
        $fixture->method( 'get_rubbers' )->willReturn( [] );
        $dto = $this->details_dto( $fixture );

        $players = $this->createStub( Player_Service::class );
        $players->method( 'get_player' )->willThrowException( new Player_Not_Found_Exception( 'nope' ) );

        $captured = null;
        $renderer = $this->createStub( View_Renderer_Interface::class );
        $renderer->method( 'render_to_string' )->willReturnCallback(
            function ( string $path, $vm, array $vars ) use ( &$captured ): string {
                $captured = [ 'path' => $path, 'vars' => $vars ];

                return 'ok';
            }
        );

        $this->build_native_adapter( $this->details_service( $dto ), $players, $renderer )
            ->show_match_detail( [ 'id' => 42, 'player' => '999', 'template' => 'custom' ] );

        $this->assertSame( 'match/detail-custom', $captured['path'] );
        $this->assertSame( '', $captured['vars']['match_round'] );
        $this->assertSame( 'league', $captured['vars']['match_type'] );
        $this->assertNull( $captured['vars']['match_player'] );
    }

    public function test_missing_match_template_renders_alert_naming_the_template(): void {
        $dto = $this->details_dto( $this->played_fixture( 42, '1', '2', 1, 2, '6.0', '2.0' ) );

        $output = $this->build_native_adapter( $this->details_service( $dto ) )
            ->show_score( [ 'id' => 42, 'team' => '1', 'template' => 'does-not-exist' ] );

        $this->assertStringContainsString( 'Could not load template score-does-not-exist.php', $output );
    }

    // ---------------------------------------------------------------------
    // Architecture guards
    // ---------------------------------------------------------------------

    public function test_adapter_has_no_legacy_cycle_or_service_locator(): void {
        $adapter = (string) file_get_contents( RACKETMANAGER_PATH . 'src/php/Infrastructure/Wordpress/Shortcodes/Matches_Shortcode_Adapter.php' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

        $this->assertStringNotContainsString( 'Racketmanager\\Public\\', $adapter );
        $this->assertStringNotContainsString( 'match_handler', $adapter );
        $this->assertStringNotContainsString( 'container', $adapter );
    }

    // ---------------------------------------------------------------------
    // Helpers
    // ---------------------------------------------------------------------

    public function test_rows_skip_row_handler_for_tournament_fixtures(): void {
        $competition = (object) array( 'type' => \Racketmanager\Domain\Competition\Competition_Type::TOURNAMENT );
        $tournament  = $this->fixture( 301, '1', '2', null );
        $tournament->set_league( (object) array( 'event' => (object) array( 'competition' => $competition ) ) );
        $league_fixture = $this->fixture( 302, '3', '4', null );

        $lookup = $this->createMock( \Racketmanager\Application\Competition\Ports\Competition_Event_Lookup_Interface::class );
        $lookup->expects( $this->never() )->method( 'find_league_by_id' );
        $teams = $this->createMock( Team_Service_Interface::class );
        $teams->expects( $this->exactly( 2 ) )->method( 'get_team_details' );
        $teams->expects( $this->never() )->method( 'derive_team_details' );
        $permissions = $this->createMock( Fixture_Permission_Service_Interface::class );
        $permissions->expects( $this->once() )->method( 'is_update_allowed' )->willReturn( (object) array( 'user_can_update' => false ) );
        $handler = new \Racketmanager\Application\Fixture\Queries\Get_Fixture_Presentation_Row_Handler(
            $lookup,
            $teams,
            $this->createStub( \Racketmanager\Domain\Fixture\Ports\Rubber_Repository_Interface::class ),
            $this->createStub( \Racketmanager\Application\Fixture\Ports\Fixture_Link_Service_Interface::class ),
            $permissions,
            new \Racketmanager\Application\Fixture\Queries\Fixture_Club_Membership_Query( $this->createStub( \Racketmanager\Domain\Club\Ports\Club_Repository_Interface::class ) )
        );
        $renderer = $this->createStub( View_Renderer_Interface::class );
        $adapter  = $this->new_adapter(
            $renderer,
            $this->createStub( Fixture_Detail_Service_Interface::class ),
            $this->createStub( Player_Service::class ),
            new Get_Daily_Matches_Handler( new Legacy_Fixture_Listing_Finder( $this->createStub( Fixture_Repository_Interface::class ) ) ),
            new Get_Latest_Results_Handler( new Legacy_Fixture_Listing_Finder( $this->createStub( Fixture_Repository_Interface::class ) ), $this->createStub( Club_Repository_Interface::class ), $this->createStub( Competition_Repository_Interface::class ) ),
            new Matches_List_Presenter( $renderer, new Tournament_Presenter( team_match_row_presenter: $this->create_team_match_row_presenter() ), new Club_Presenter(), new Player_Presenter() ),
            null,
            $handler
        );

        $method = new \ReflectionMethod( $adapter, 'rows' );
        $rows   = $method->invoke( $adapter, new \Racketmanager\Application\Matches\DTOs\Match_List_Result( array( $tournament, $league_fixture ) ) );

        $this->assertSame( $tournament, $rows[0] );
        $this->assertInstanceOf( \Racketmanager\Application\Fixture\DTO\Fixture_Presentation_Row::class, $rows[1] );
    }

    private function build_adapter( array $fixtures, ?bool $can_update = null, ?Club_Repository_Interface $clubs = null, ?Club_Repository_Interface $member_clubs = null, int $user_id = 0 ): Matches_Shortcode_Adapter {
        $this->get_matches_calls = [];
        $calls                   = &$this->get_matches_calls;

        $container = $this->create_test_container(
            [
                '1' => [ 'name' => 'Red Club 1st Team', 'type' => 'T' ],
                '2' => [ 'name' => 'Blue Club 2nd Team', 'type' => 'T' ],
                '3' => [ 'name' => 'Green Team', 'type' => 'T' ],
                '4' => [ 'name' => 'Yellow Team', 'type' => 'T' ],
            ]
        );

        $this->configure_league_repository( $container, 10, 'Division 2' );

        $permission_service = null;
        if ( null !== $can_update ) {
            $permission_service = $this->createStub( Fixture_Permission_Service::class );
            $permission_service->method( 'is_update_allowed' )->willReturn( (object) [ 'user_can_update' => $can_update ] );
            $container->set( Fixture_Permission_Service_Interface::class, fn() => $permission_service );
        }

        $competition_service = $container->get( Competition_Service::class );
        $team_service        = $container->get( Team_Service_Interface::class );
        $tournament_presenter = new Tournament_Presenter( team_match_row_presenter: $this->create_team_match_row_presenter() );
        $container->set( Tournament_Presenter::class, fn() => $tournament_presenter );

        $fixture_repository = $this->createStub( Fixture_Repository_Interface::class );
        $fixture_repository->method( 'find_all' )->willReturnCallback(
            static function ( array $args ) use ( &$calls, $fixtures ) {
                $calls[] = $args;
                return $fixtures;
            }
        );
        $container->set( Fixture_Repository_Interface::class, fn() => $fixture_repository );

        $fixture_service = $this->createStub( Fixture_Service::class );
        $fixture_service->method( 'get_matches' )->willReturnCallback(
            static function ( array $args ) use ( $fixture_repository ) {
                return $fixture_repository->find_all( $args );
            }
        );
        $container->set( Fixture_Service_Interface::class, fn() => $fixture_service );

        $app = new \stdClass();
        $app->container   = $container;
        $app->date_format = 'Y-m-d';

        $finder = new Legacy_Fixture_Listing_Finder( $fixture_repository );
        if ( null === $clubs ) {
            $clubs = $this->createStub( Club_Repository_Interface::class );
            $clubs->method( 'find_by_id' )->willReturn( null );
        }
        $renderer = new Php_View_Renderer( RACKETMANAGER_PATH . 'templates/' );
        $this->assertInstanceOf( View_Renderer_Interface::class, $renderer );

        return $this->new_adapter(
            $renderer,
            $this->createStub( Fixture_Detail_Service_Interface::class ),
            $this->createStub( Player_Service::class ),
            new Get_Daily_Matches_Handler( $finder ),
            new Get_Latest_Results_Handler( $finder, $clubs, $this->createStub( Competition_Repository_Interface::class ) ),
            new Matches_List_Presenter(
                $renderer,
                $tournament_presenter,
                new Club_Presenter(),
                new Player_Presenter()
            ),
            null,
            $this->row_handler( $competition_service, $team_service, $permission_service, $member_clubs ),
            $user_id
        );
    }

    private function build_native_adapter( Fixture_Detail_Service_Interface $service, ?Player_Service $players = null, ?View_Renderer_Interface $renderer = null, ?\Racketmanager\Domain\Fixture\Ports\Rubber_Repository_Interface $rubbers = null ): Matches_Shortcode_Adapter {
        return $this->new_adapter(
            $renderer ?? new Php_View_Renderer( RACKETMANAGER_PATH . 'templates/' ),
            $service,
            $players ?? $this->createStub( Player_Service::class ),
            $this->createStub( Get_Daily_Matches_Handler::class ),
            $this->createStub( Get_Latest_Results_Handler::class ),
            $this->createStub( Matches_List_Presenter::class ),
            $rubbers
        );
    }

    private function new_adapter(
        View_Renderer_Interface $renderer,
        Fixture_Detail_Service_Interface $service,
        Player_Service $players,
        Get_Daily_Matches_Handler $daily,
        Get_Latest_Results_Handler $latest,
        Matches_List_Presenter $list_presenter,
        ?\Racketmanager\Domain\Fixture\Ports\Rubber_Repository_Interface $rubbers = null,
        ?\Racketmanager\Application\Fixture\Queries\Get_Fixture_Presentation_Row_Handler $row_handler = null,
        int $user_id = 0
    ): Matches_Shortcode_Adapter {
        $current_user = $this->createStub( \Racketmanager\Application\Ports\Current_User_Interface::class );
        $current_user->method( 'id' )->willReturn( $user_id );

        return new Matches_Shortcode_Adapter(
            $daily,
            $latest,
            $list_presenter,
            new Get_Match_Score_Handler( $service ),
            new Get_Match_Header_Handler( $service ),
            new Get_Match_Detail_Handler( $service, $players, $rubbers ?? $this->createStub( \Racketmanager\Domain\Fixture\Ports\Rubber_Repository_Interface::class ) ),
            new Match_Shortcode_Presenter( new Shortcode_View_Presenter( new Shortcode_Template_Renderer( $renderer, new Club_Presenter(), new Player_Presenter() ) ), new Fixture_Presenter( new Fixture_Link_Service(), $this->createStub( Option_Gateway_Interface::class ), $renderer ), $players ),
            new Wp_Http_Request(),
            $row_handler ?? $this->row_handler( $this->createStub( Competition_Service::class ), $this->createStub( Team_Service_Interface::class ), null ),
            $current_user,
            new \Racketmanager\Infrastructure\Wordpress\Request\Wp_Query_Vars()
        );
    }

    private function row_handler( object $competition_service, object $team_service, ?object $permission_service, ?Club_Repository_Interface $clubs = null ): \Racketmanager\Application\Fixture\Queries\Get_Fixture_Presentation_Row_Handler {
        if ( null === $permission_service ) {
            $permission_service = $this->createStub( Fixture_Permission_Service_Interface::class );
            $permission_service->method( 'is_update_allowed' )->willReturn( (object) [ 'user_can_update' => false ] );
        }

        return new \Racketmanager\Application\Fixture\Queries\Get_Fixture_Presentation_Row_Handler(
            $competition_service,
            $team_service,
            $this->createStub( \Racketmanager\Domain\Fixture\Ports\Rubber_Repository_Interface::class ),
            $this->createStub( \Racketmanager\Application\Fixture\Ports\Fixture_Link_Service_Interface::class ),
            $permission_service,
            new \Racketmanager\Application\Fixture\Queries\Fixture_Club_Membership_Query( $clubs ?? $this->createStub( \Racketmanager\Domain\Club\Ports\Club_Repository_Interface::class ) )
        );
    }

    private function details_service( ?Fixture_Details_DTO $dto ): Fixture_Detail_Service_Interface {
        $service = $this->createStub( Fixture_Detail_Service_Interface::class );
        $service->method( 'get_fixture_with_details' )->willReturn( $dto );

        return $service;
    }

    private function details_dto( Fixture $fixture, ?League $league = null, ?Event $event = null, ?Competition $competition = null ): Fixture_Details_DTO {
        return new Fixture_Details_DTO(
            fixture: $fixture,
            league: $league ?? $this->createStub( League::class ),
            event: $event ?? $this->createStub( Event::class ),
            competition: $competition ?? $this->createStub( Competition::class ),
            link: 'https://example.test/match/' . $fixture->get_id() . '/'
        );
    }

    private function played_fixture( int $id, string $home, string $away, ?int $winner, ?int $loser, ?string $home_points, ?string $away_points, string $date = '2026-10-12' ): Fixture {
        return Fixture_Test_Factory::create(
            id: $id,
            home_team: $home,
            away_team: $away,
            winner_id: $winner,
            loser_id: $loser,
            home_points: $home_points,
            away_points: $away_points,
            date: $date,
            league_id: 10,
        );
    }

    private function fixture( int $id, string $home, string $away, ?int $league_id ): Fixture {
        return Fixture_Test_Factory::create(
            id: $id,
            home_team: $home,
            away_team: $away,
            league_id: $league_id,
        );
    }
}
