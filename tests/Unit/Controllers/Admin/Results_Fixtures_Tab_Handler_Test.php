<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Controllers\Admin;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Racketmanager\Admin\Controllers\Results_Fixtures_Tab_Handler;
use Racketmanager\Admin\Presenters\Admin_Date_Presenter;
use Racketmanager\Admin\Presenters\Admin_Results_Match_Presenter;
use Racketmanager\Admin\View_Models\Admin_Results_Match_View_Model;
use Racketmanager\Application\Fixture\Ports\Fixture_Link_Service_Interface;
use Racketmanager\Admin\DTO\Results\Admin_Results_Match_DTO;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Infrastructure\Wordpress\Options\Option_Service;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Services\Fixture\Fixture_Relation_Loader;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;
use ReflectionMethod;

require_once __DIR__ . '/../../../wp-stubs.php';

#[AllowMockObjectsWithoutExpectations]
final class Results_Fixtures_Tab_Handler_Test extends TestCase {
    use Manages_Wordpress_Globals;

    private Fixture_Repository_Interface $fixture_repository;
    private League_Repository_Interface $league_repository;
    private Admin_Results_Match_Presenter $match_presenter;
    private Option_Service $option_service;
    private Fixture_Relation_Loader $relation_loader;
    private Fixture_Link_Service_Interface $link_service;
    private Results_Fixtures_Tab_Handler $handler;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();

        $this->fixture_repository = $this->createMock( Fixture_Repository_Interface::class );
        $this->league_repository  = $this->createMock( League_Repository_Interface::class );
        $this->match_presenter    = new Admin_Results_Match_Presenter(
            new Admin_Date_Presenter( new \Racketmanager\Infrastructure\Gateways\Option\Wp_Option_Gateway() ),
            $this->league_repository
        );
        $this->option_service     = $this->createMock( Option_Service::class );
        $this->relation_loader    = new Fixture_Relation_Loader( $this->league_repository );
        $this->link_service       = new \Racketmanager\Services\Fixture\Fixture_Link_Service();

        $this->handler = new Results_Fixtures_Tab_Handler(
            $this->fixture_repository,
            $this->match_presenter,
            $this->option_service,
            $this->relation_loader,
            $this->link_service
        );
    }

    protected function tearDown(): void {
        $this->restore_globals();
        parent::tearDown();
    }

    public function test_get_tab_data_queries_all_six_tabs_with_grouped_options(): void {
        $this->option_service->method( 'get_options' )
            ->willReturnCallback(
                function ( string|false $group = false ) {
                    if ( 'league' === $group ) {
                        return array( 'resultPending' => '3' );
                    }
                    if ( 'tournament' === $group ) {
                        return array( 'resultPending' => '5' );
                    }
                    return array();
                }
            );

        $sample_match = (object) array(
            'id'          => 1,
            'league_id'   => 10,
            'date'        => '2025-05-01',
            'match_title' => 'Sample Match',
            'link'        => 'https://example.test/match/1/',
        );

        $queries = array();
        $this->fixture_repository->method( 'find_all' )
            ->willReturnCallback(
                function ( array $args ) use ( &$queries, $sample_match ) {
                    $queries[] = $args;
                    return array( $sample_match );
                }
            );

        $data = $this->handler->get_tab_data();

        self::assertCount( 6, $queries );

        // 1. Pending league matches.
        self::assertSame( 'outstanding', $queries[0]['time'] );
        self::assertSame( 'league', $queries[0]['competition_type'] );
        self::assertSame( '3', $queries[0]['resultPending'] );

        // 2. Awaiting confirmation matches.
        self::assertSame( 'P', $queries[1]['status'] );
        self::assertArrayNotHasKey( 'resultPending', $queries[1] );

        // 3. Challenged results matches.
        self::assertSame( 'C', $queries[2]['status'] );
        self::assertArrayNotHasKey( 'resultPending', $queries[2] );

        // 4. Approved results matches.
        self::assertSame( 'A', $queries[3]['status'] );
        self::assertArrayNotHasKey( 'resultPending', $queries[3] );

        // 5. Postponed matches.
        self::assertSame( 'D', $queries[4]['status'] );
        self::assertSame( '3', $queries[4]['resultPending'] );

        // 6. Tournament matches.
        self::assertSame( 'outstanding', $queries[5]['time'] );
        self::assertSame( 'tournament', $queries[5]['competition_type'] );
        self::assertSame( '5', $queries[5]['resultPending'] );

        self::assertCount( 1, $data['pending_results_matches'] );
        self::assertInstanceOf( Admin_Results_Match_View_Model::class, $data['pending_results_matches'][0] );
        self::assertSame( 'Sample Match', $data['pending_results_matches'][0]->match_title );

        self::assertCount( 1, $data['awaiting_confirmation_matches'] );
        self::assertCount( 1, $data['challenged_results_matches'] );
        self::assertCount( 1, $data['approved_results_matches'] );
        self::assertCount( 1, $data['postponed_matches'] );
        self::assertCount( 1, $data['tournament_results_matches'] );
    }

    public function test_get_tab_data_with_missing_options_omits_result_pending_and_hydrates_numeric_ids(): void {
        $this->option_service->method( 'get_options' )
            ->willReturn( array() );

        $hydrated_match = new Fixture();
        $hydrated_match->set_id( 42 );
        $hydrated_match->set_match_title( 'Hydrated Match' );
        $hydrated_match->set_link( 'https://example.test/match/42/' );

        $queries = array();
        $this->fixture_repository->method( 'find_all' )
            ->willReturnCallback(
                function ( array $args ) use ( &$queries ) {
                    $queries[] = $args;
                    if ( ( $args['status'] ?? '' ) === 'P' ) {
                        return array( 42 );
                    }
                    return array();
                }
            );

        $this->fixture_repository->expects( self::once() )
            ->method( 'find_by_id' )
            ->with( 42 )
            ->willReturn( $hydrated_match );

        $data = $this->handler->get_tab_data();

        self::assertCount( 6, $queries );
        self::assertArrayNotHasKey( 'resultPending', $queries[0] );
        self::assertArrayNotHasKey( 'resultPending', $queries[1] );
        self::assertArrayNotHasKey( 'resultPending', $queries[2] );
        self::assertArrayNotHasKey( 'resultPending', $queries[3] );
        self::assertArrayNotHasKey( 'resultPending', $queries[4] );
        self::assertArrayNotHasKey( 'resultPending', $queries[5] );

        self::assertCount( 1, $data['awaiting_confirmation_matches'] );
        self::assertInstanceOf( Admin_Results_Match_View_Model::class, $data['awaiting_confirmation_matches'][0] );
        self::assertSame( 'Hydrated Match', $data['awaiting_confirmation_matches'][0]->match_title );
    }

    public function test_get_tab_data_hydrates_partial_objects_with_id(): void {
        $this->option_service->method( 'get_options' )
            ->willReturn( array() );

        $hydrated_match = new Fixture();
        $hydrated_match->set_id( 77 );
        $hydrated_match->set_match_title( 'Partially Hydrated Match' );
        $hydrated_match->set_link( 'https://example.test/match/77/' );

        $this->fixture_repository->method( 'find_all' )
            ->willReturnCallback(
                function ( array $args ) {
                    if ( ( $args['status'] ?? '' ) === 'A' ) {
                        return array( (object) array( 'id' => 77 ) );
                    }
                    return array();
                }
            );

        $this->fixture_repository->expects( self::once() )
            ->method( 'find_by_id' )
            ->with( 77 )
            ->willReturn( $hydrated_match );

        $data = $this->handler->get_tab_data();

        self::assertCount( 1, $data['approved_results_matches'] );
        self::assertSame( 'Partially Hydrated Match', $data['approved_results_matches'][0]->match_title );
    }

    public function test_hydrate_match_resolves_object_with_id_and_fetches_from_repository(): void {
        $hydrated_match = new Fixture();
        $hydrated_match->set_id( 15 );
        $hydrated_match->set_match_title( 'Fixture 15' );

        $this->fixture_repository->expects( self::once() )
            ->method( 'find_by_id' )
            ->with( 15 )
            ->willReturn( $hydrated_match );

        $method = new ReflectionMethod( $this->handler, 'hydrate_match' );
        $result = $method->invoke( $this->handler, (object) array( 'id' => 15 ) );

        self::assertInstanceOf( Admin_Results_Match_DTO::class, $result );
        self::assertSame( 15, $result->id );
        self::assertSame( 'Fixture 15', $result->match_title );
    }

    public function test_hydrate_match_resolves_numeric_id_and_numeric_string(): void {
        $hydrated_match = new Fixture();
        $hydrated_match->set_id( 25 );

        $this->fixture_repository->expects( self::exactly( 2 ) )
            ->method( 'find_by_id' )
            ->willReturnCallback(
                function ( int $id ) use ( $hydrated_match ) {
                    return 25 === $id ? $hydrated_match : null;
                }
            );

        $method = new ReflectionMethod( $this->handler, 'hydrate_match' );

        $result_int    = $method->invoke( $this->handler, 25 );
        $result_string = $method->invoke( $this->handler, '25' );

        self::assertInstanceOf( Admin_Results_Match_DTO::class, $result_int );
        self::assertSame( 25, $result_int->id );
        self::assertInstanceOf( Admin_Results_Match_DTO::class, $result_string );
        self::assertSame( 25, $result_string->id );
    }

    public function test_hydrate_match_bypasses_repository_for_pre_hydrated_objects(): void {
        $this->fixture_repository->expects( self::never() )
            ->method( 'find_by_id' );

        $method = new ReflectionMethod( $this->handler, 'hydrate_match' );

        $match_with_link          = (object) array(
            'id'   => 10,
            'link' => 'https://example.test/match/10/',
        );
        $match_with_match_title   = (object) array(
            'id'          => 11,
            'match_title' => 'Title',
        );
        $match_with_fixture_title = (object) array(
            'id'            => 12,
            'fixture_title' => 'Fixture Title',
        );

        $result_link = $method->invoke( $this->handler, $match_with_link );
        self::assertInstanceOf( Admin_Results_Match_DTO::class, $result_link );
        self::assertSame( 'https://example.test/match/10/', $result_link->link );

        $result_match_title = $method->invoke( $this->handler, $match_with_match_title );
        self::assertInstanceOf( Admin_Results_Match_DTO::class, $result_match_title );
        self::assertSame( 'Title', $result_match_title->match_title );

        $result_fixture_title = $method->invoke( $this->handler, $match_with_fixture_title );
        self::assertInstanceOf( Admin_Results_Match_DTO::class, $result_fixture_title );
        self::assertSame( 'Fixture Title', $result_fixture_title->match_title );
    }

    public function test_hydrate_match_returns_fallback_for_non_numeric_and_unhydrated_inputs(): void {
        $this->fixture_repository->expects( self::never() )
            ->method( 'find_by_id' );

        $method = new ReflectionMethod( $this->handler, 'hydrate_match' );

        $unhydrated_no_id = (object) array( 'name' => 'no_id' );
        $object_zero_id   = (object) array( 'id' => 0 );

        $result_no_id = $method->invoke( $this->handler, $unhydrated_no_id );
        self::assertInstanceOf( Admin_Results_Match_DTO::class, $result_no_id );
        self::assertNull( $result_no_id->id );

        $result_zero_id = $method->invoke( $this->handler, $object_zero_id );
        self::assertInstanceOf( Admin_Results_Match_DTO::class, $result_zero_id );
        self::assertSame( 0, $result_zero_id->id );

        self::assertNull( $method->invoke( $this->handler, null ) );
        self::assertNull( $method->invoke( $this->handler, false ) );
        self::assertNull( $method->invoke( $this->handler, 'invalid-non-numeric' ) );
    }

    public function test_characterization_dto_input_is_returned_unchanged(): void {
        $this->fixture_repository->expects( self::never() )->method( 'find_by_id' );
        $dto = Admin_Results_Match_DTO::from_match( (object) array( 'id' => 3, 'match_title' => 'X' ) );

        $method = new ReflectionMethod( $this->handler, 'hydrate_match' );

        self::assertSame( $dto, $method->invoke( $this->handler, $dto ) );
    }

    public function test_characterization_numeric_id_with_missing_record_returns_null(): void {
        $this->fixture_repository->expects( self::once() )
            ->method( 'find_by_id' )
            ->with( 42 )
            ->willReturn( null );

        $method = new ReflectionMethod( $this->handler, 'hydrate_match' );

        self::assertNull( $method->invoke( $this->handler, 42 ) );
    }

    public function test_characterization_id_only_row_falls_back_to_original_row(): void {
        $this->fixture_repository->expects( self::once() )
            ->method( 'find_by_id' )
            ->with( 7 )
            ->willReturn( null );

        $method = new ReflectionMethod( $this->handler, 'hydrate_match' );
        $result = $method->invoke( $this->handler, (object) array( 'id' => '7', 'confirmed' => 'A' ) );

        self::assertInstanceOf( Admin_Results_Match_DTO::class, $result );
        self::assertSame( 7, $result->id );
        self::assertSame( 'Approved', $result->confirmed_display );
    }

    public function test_characterization_row_preserves_nonempty_confirmed_display(): void {
        $this->fixture_repository->expects( self::never() )->method( 'find_by_id' );
        $match = (object) array(
            'id'                 => 70,
            'match_title'        => 'X',
            'confirmed_display'  => 'Custom',
            'confirmed'          => 'A',
        );

        $method = new ReflectionMethod( $this->handler, 'hydrate_match' );
        $result = $method->invoke( $this->handler, $match );

        self::assertSame( 'Custom', $result->confirmed_display );
    }

    public function test_characterization_fixture_input_is_not_looked_up(): void {
        $this->fixture_repository->expects( self::never() )->method( 'find_by_id' );
        $fixture = new Fixture();
        $fixture->set_id( 8 );
        $fixture->set_match_title( 'Direct' );

        $method = new ReflectionMethod( $this->handler, 'hydrate_match' );
        $result = $method->invoke( $this->handler, $fixture );

        self::assertSame( 8, $result->id );
        self::assertSame( 'Direct', $result->match_title );
    }

    public function test_characterization_fixture_reads_league_from_cache(): void {
        $this->league_repository->expects( self::never() )->method( 'find_by_id' );
        $league  = (object) array( 'id' => 5, 'title' => 'Cached League' );
        $fixture = new Fixture();
        $fixture->set_id( 1 );
        $fixture->set_league_id( 5 );
        $fixture->set_match_title( 'T' );
        $fixture->set_link( '/fallback/' );
        $cache = array( 5 => $league );

        $method = new ReflectionMethod( $this->handler, 'hydrate_match' );
        $method->invokeArgs( $this->handler, array( $fixture, null, &$cache ) );

        self::assertSame( $league, $fixture->get_league() );
        self::assertSame( $league, $cache[5] );
    }

    public function test_characterization_fixture_writes_loaded_league_to_cache(): void {
        $league = $this->createStub( \Racketmanager\Domain\Competition\League::class );
        $this->league_repository->expects( self::once() )
            ->method( 'find_by_id' )
            ->with( 6 )
            ->willReturn( $league );
        $fixture = new Fixture();
        $fixture->set_id( 2 );
        $fixture->set_league_id( 6 );
        $fixture->set_match_title( 'T' );
        $fixture->set_link( '/fallback/' );
        $cache = array();

        $method = new ReflectionMethod( $this->handler, 'hydrate_match' );
        $method->invokeArgs( $this->handler, array( $fixture, null, &$cache ) );

        self::assertSame( array( 6 => $league ), $cache );
    }

    public function test_characterization_fixture_without_league_uses_get_link_and_get_title(): void {
        $fixture = new Fixture();
        $fixture->set_id( 3 );
        $fixture->set_link( '/match/fallback/' );
        $fixture->set_confirmed( 'P' );
        $fixture->set_teams(
            array(
                'home' => (object) array( 'title' => 'Home Team' ),
                'away' => (object) array( 'title' => 'Away Team' ),
            )
        );
        $cache = array();

        $method = new ReflectionMethod( $this->handler, 'hydrate_match' );
        $result = $method->invokeArgs( $this->handler, array( $fixture, null, &$cache ) );

        self::assertSame( '/match/fallback/', $result->link );
        self::assertSame( 'Home Team - Away Team', $result->match_title );
        self::assertSame( 'Awaiting confirmation', $result->confirmed_display );
        self::assertSame( array(), $cache );
    }

    public function test_hydrate_match_handles_failed_repository_lookup(): void {
        $this->fixture_repository->expects( self::exactly( 2 ) )
            ->method( 'find_by_id' )
            ->with( 99 )
            ->willReturn( null );

        $method = new ReflectionMethod( $this->handler, 'hydrate_match' );

        $match_obj = (object) array( 'id' => 99 );
        $result_obj = $method->invoke( $this->handler, $match_obj );
        self::assertInstanceOf( Admin_Results_Match_DTO::class, $result_obj );
        self::assertSame( 99, $result_obj->id );

        self::assertNull( $method->invoke( $this->handler, 99 ) );
    }

    public function test_hydrate_match_enriches_fixture_entity_with_presentation_properties(): void {
        $fixture = new Fixture();
        $fixture->set_id( 50 );
        $fixture->set_match_title( 'Team A vs Team B' );
        $fixture->set_link( 'https://example.test/fixture/50/' );
        $fixture->set_confirmed( 'P' );
        $fixture->set_home_points( '4' );
        $fixture->set_away_points( '2' );

        $this->fixture_repository->expects( self::once() )
            ->method( 'find_by_id' )
            ->with( 50 )
            ->willReturn( $fixture );

        $method   = new ReflectionMethod( $this->handler, 'hydrate_match' );
        $hydrated = $method->invoke( $this->handler, 50 );

        self::assertInstanceOf( Admin_Results_Match_DTO::class, $hydrated );
        self::assertSame( 50, $hydrated->id );
        self::assertSame( 'Team A vs Team B', $hydrated->match_title );
        self::assertSame( 'https://example.test/fixture/50/', $hydrated->link );
        self::assertSame( '4 - 2', $hydrated->score );
        self::assertSame( 'Awaiting confirmation', $hydrated->confirmed_display );
    }

    public function test_hydrate_match_fixture_fallbacks_for_title_link_and_score(): void {
        $fixture = new Fixture();
        $fixture->set_id( 55 );
        $fixture->set_teams(
            array(
                'home' => (object) array( 'title' => 'Club Red' ),
                'away' => (object) array( 'title' => 'Club Blue' ),
            )
        );
        $fixture->set_confirmed( 'P' );
        // Home/away points automatically populate result_score (instance of Score)
        $fixture->set_home_points( '6' );
        $fixture->set_away_points( '4' );

        $this->fixture_repository->expects( self::once() )
            ->method( 'find_by_id' )
            ->with( 55 )
            ->willReturn( $fixture );

        $method   = new ReflectionMethod( $this->handler, 'hydrate_match' );
        $hydrated = $method->invoke( $this->handler, 55 );

        self::assertInstanceOf( Admin_Results_Match_DTO::class, $hydrated );
        self::assertSame( 'Club Red - Club Blue', $hydrated->match_title );
        self::assertSame( '', $hydrated->link );
        self::assertSame( '6 - 4', $hydrated->score );
        self::assertSame( 'Awaiting confirmation', $hydrated->confirmed_display );
    }

    public function test_hydrate_match_enriches_stdclass_and_computes_confirmed_label(): void {
        $method = new ReflectionMethod( $this->handler, 'hydrate_match' );

        $match = (object) array(
            'id'          => 51,
            'match_title' => 'Club Alpha vs Club Beta',
            'link'        => 'https://example.test/match/51/',
            'score'       => '6-4, 6-2',
            'confirmed'   => 'C',
        );

        $hydrated = $method->invoke( $this->handler, $match );

        self::assertInstanceOf( Admin_Results_Match_DTO::class, $hydrated );
        self::assertSame( 'Club Alpha vs Club Beta', $hydrated->match_title );
        self::assertSame( 'https://example.test/match/51/', $hydrated->link );
        self::assertSame( '6-4, 6-2', $hydrated->score );
        self::assertSame( 'Challenged', $hydrated->confirmed_display );
    }

    public function test_hydrate_match_computes_overdue_properties_when_threshold_applies(): void {
        $method = new ReflectionMethod( $this->handler, 'hydrate_match' );

        $match = (object) array(
            'id'          => 52,
            'match_title' => 'Overdue Match',
            'date'        => '2020-01-01 10:00:00',
            'confirmed'   => 'P',
        );

        $hydrated = $method->invoke( $this->handler, $match, 3 );

        self::assertInstanceOf( Admin_Results_Match_DTO::class, $hydrated );
        self::assertNotEmpty( $hydrated->result_overdue_date );
        self::assertSame( '2020-01-01 13:00:00', $hydrated->result_overdue_date );
        self::assertNotNull( $hydrated->overdue_time );
        self::assertGreaterThan( 0.0, $hydrated->overdue_time );
    }

    public function test_hydrate_match_preserves_db_supplied_overdue_data(): void {
        $method = new ReflectionMethod( $this->handler, 'hydrate_match' );

        $match = (object) array(
            'id'                  => 56,
            'match_title'         => 'DB Overdue Match',
            'date'                => '2020-01-01 10:00:00',
            'result_overdue_date' => '2020-01-02 00:00:00',
            'overdue_time'        => 1.5,
        );

        $hydrated = $method->invoke( $this->handler, $match, 3 );

        self::assertInstanceOf( Admin_Results_Match_DTO::class, $hydrated );
        self::assertSame( '2020-01-02 00:00:00', $hydrated->result_overdue_date );
        self::assertSame( 1.5, $hydrated->overdue_time );
    }

    public function test_hydrate_match_future_date_clamps_overdue_time_to_zero(): void {
        $method = new ReflectionMethod( $this->handler, 'hydrate_match' );

        $future_date = ( new \DateTime( '+10 days' ) )->format( 'Y-m-d H:i:s' );
        $match = (object) array(
            'id'          => 57,
            'match_title' => 'Future Match',
            'date'        => $future_date,
        );

        $hydrated = $method->invoke( $this->handler, $match, 3 );

        self::assertInstanceOf( Admin_Results_Match_DTO::class, $hydrated );
        self::assertNotNull( $hydrated->overdue_time );
        self::assertSame( 0.0, (float) $hydrated->overdue_time );
    }

    public function test_hydrate_match_handles_unparseable_date_without_throwing(): void {
        $method = new ReflectionMethod( $this->handler, 'hydrate_match' );

        $match = (object) array(
            'id'          => 58,
            'match_title' => 'Invalid Date Match',
            'date'        => 'not-a-valid-date-string-12345',
        );

        $hydrated = $method->invoke( $this->handler, $match, 3 );

        self::assertInstanceOf( Admin_Results_Match_DTO::class, $hydrated );
        self::assertNull( $hydrated->result_overdue_date );
        self::assertNull( $hydrated->overdue_time );
    }

    public function test_hydrate_match_does_not_set_overdue_when_threshold_is_omitted(): void {
        $method = new ReflectionMethod( $this->handler, 'hydrate_match' );

        $match = (object) array(
            'id'          => 53,
            'match_title' => 'Current Match',
            'date'        => '2020-01-01 10:00:00',
        );

        $hydrated = $method->invoke( $this->handler, $match, null );

        self::assertInstanceOf( Admin_Results_Match_DTO::class, $hydrated );
        self::assertNull( $hydrated->result_overdue_date );
        self::assertNull( $hydrated->overdue_time );
    }

    public function test_hydrate_match_maps_all_fixture_confirmed_statuses(): void {
        $method = new ReflectionMethod( $this->handler, 'hydrate_match' );

        $test_cases = array(
            array( 'P', 'Awaiting confirmation' ),
            array( 'A', 'Approved' ),
            array( 'C', 'Challenged' ),
            array( 'Y', 'Confirmed' ),
            array( null, '' ),
            array( '', '' ),
            array( 'invalid', '' ),
        );

        foreach ( $test_cases as [$raw_status, $expected_label] ) {
            $match = (object) array(
                'id'          => 60,
                'match_title' => 'Test Status',
                'confirmed'   => $raw_status,
            );

            $hydrated = $method->invoke( $this->handler, $match );
            self::assertSame( $expected_label, $hydrated->confirmed_display, 'Failed for status: ' . (string) $raw_status );
        }
    }

    public function test_get_tab_data_end_to_end_hydrates_and_presents_match_view_models(): void {
        $this->option_service->method( 'get_options' )
            ->willReturn( array( 'resultPending' => '4' ) );

        $fixture = new Fixture();
        $fixture->set_id( 101 );
        $fixture->set_league_id( 20 );
        $fixture->set_teams(
            array(
                'home' => (object) array( 'title' => 'Lawn Tennis Club' ),
                'away' => (object) array( 'title' => 'Court Club' ),
            )
        );
        $fixture->set_confirmed( 'P' );
        $fixture->set_date( '2024-01-01 10:00:00' );
        $fixture->set_home_points( '5' );
        $fixture->set_away_points( '1' );

        $this->fixture_repository->method( 'find_all' )
            ->willReturn( array( $fixture ) );

        $tab_data = $this->handler->get_tab_data();

        self::assertArrayHasKey( 'awaiting_confirmation_matches', $tab_data );
        $matches = $tab_data['awaiting_confirmation_matches'];
        self::assertCount( 1, $matches );

        $vm = $matches[0];
        self::assertInstanceOf( Admin_Results_Match_View_Model::class, $vm );
        self::assertSame( 20, $vm->league_id );
        self::assertSame( 'Lawn Tennis Club - Court Club', $vm->match_title );
        self::assertSame( '5 - 1', $vm->score );
        self::assertSame( 'Awaiting confirmation', $vm->confirmed_display );
        self::assertSame( '2024-01-01', $vm->formatted_date );
    }

    public function test_hydrate_match_translates_confirmed_label_via_wordpress_translation(): void {
        $method = new ReflectionMethod( $this->handler, 'hydrate_match' );

        $GLOBALS['wp_stubs_translate_callback'] = static fn( string $text ): string => 'xx-' . $text;
        try {
            $hydrated = $method->invoke(
                $this->handler,
                (object) array(
                    'id'          => 62,
                    'match_title' => 'Translated Status',
                    'confirmed'   => 'A',
                )
            );
        } finally {
            unset( $GLOBALS['wp_stubs_translate_callback'] );
        }

        self::assertSame( 'xx-Approved', $hydrated->confirmed_display );
    }

    public function test_hydrate_match_translates_bye_and_unknown_title_fallbacks(): void {
        $fixture = new Fixture();
        $fixture->set_id( 63 );
        $fixture->set_confirmed( 'P' );

        $this->fixture_repository->expects( self::once() )
            ->method( 'find_by_id' )
            ->with( 63 )
            ->willReturn( $fixture );

        $method = new ReflectionMethod( $this->handler, 'hydrate_match' );

        $GLOBALS['wp_stubs_translate_callback'] = static fn( string $text ): string => 'xx-' . $text;
        try {
            $hydrated = $method->invoke( $this->handler, 63 );
        } finally {
            unset( $GLOBALS['wp_stubs_translate_callback'] );
        }

        self::assertSame( 'xx-Unknown - xx-Unknown', $hydrated->match_title );
    }

    public function test_pending_tab_fixture_past_due_shows_overdue_tooltip_without_repository_lookup(): void {
        $this->option_service->method( 'get_options' )
            ->willReturn( array( 'resultPending' => '4' ) );

        $fixture = new Fixture();
        $fixture->set_id( 102 );
        $fixture->set_league_id( 20 );
        $fixture->set_teams(
            array(
                'home' => (object) array( 'title' => 'Lawn Tennis Club' ),
                'away' => (object) array( 'title' => 'Court Club' ),
            )
        );
        $fixture->set_confirmed( 'P' );
        $fixture->set_date( '2024-01-01 10:00:00' );
        $fixture->set_home_points( '5' );
        $fixture->set_away_points( '1' );

        $this->fixture_repository->expects( self::never() )
            ->method( 'find_by_id' );
        $this->fixture_repository->method( 'find_all' )
            ->willReturn( array( $fixture ) );

        $tab_data = $this->handler->get_tab_data();

        self::assertCount( 1, $tab_data['pending_results_matches'] );
        $vm = $tab_data['pending_results_matches'][0];
        self::assertInstanceOf( Admin_Results_Match_View_Model::class, $vm );
        self::assertSame( 'Lawn Tennis Club - Court Club', $vm->match_title );
        self::assertSame( '5 - 1', $vm->score );
        self::assertSame( 'Awaiting confirmation', $vm->confirmed_display );
        self::assertMatchesRegularExpression( '/^Result overdue by \d+ days$/', $vm->tooltip );
        self::assertGreaterThan( 1000, (int) filter_var( $vm->tooltip, FILTER_SANITIZE_NUMBER_INT ) );
    }

    public function test_pending_tab_fixture_not_yet_due_shows_default_tooltip(): void {
        $this->option_service->method( 'get_options' )
            ->willReturn( array( 'resultPending' => '4' ) );

        $fixture = new Fixture();
        $fixture->set_id( 103 );
        $fixture->set_league_id( 20 );
        $fixture->set_teams(
            array(
                'home' => (object) array( 'title' => 'Lawn Tennis Club' ),
                'away' => (object) array( 'title' => 'Court Club' ),
            )
        );
        $fixture->set_date( ( new \DateTime( '+10 days' ) )->format( 'Y-m-d H:i:s' ) );

        $this->fixture_repository->method( 'find_all' )
            ->willReturn( array( $fixture ) );

        $tab_data = $this->handler->get_tab_data();

        self::assertCount( 1, $tab_data['pending_results_matches'] );
        self::assertSame( 'Result pending', $tab_data['pending_results_matches'][0]->tooltip );
    }

    public function test_hydrate_match_preserves_score_zero(): void {
        $method = new ReflectionMethod( $this->handler, 'hydrate_match' );

        $stub = new \stdClass();
        $stub->id = 104;
        $stub->score = '0';

        $hydrated = $method->invoke( $this->handler, $stub );

        self::assertSame( '0', $hydrated->score );
    }

    public function test_hydrate_match_enriches_fixture_with_relation_loader_and_generates_canonical_link(): void {
        $relation_loader = $this->createMock( Fixture_Relation_Loader::class );
        $link_service    = $this->createMock( Fixture_Link_Service_Interface::class );

        $handler = new Results_Fixtures_Tab_Handler(
            $this->fixture_repository,
            $this->match_presenter,
            $this->option_service,
            $relation_loader,
            $link_service
        );

        $league = (object) array(
            'id'    => 10,
            'title' => 'Premier Division',
        );
        $home_team = (object) array( 'title' => 'Lawn Tennis Club' );
        $away_team = (object) array( 'title' => 'Court Club' );

        $fixture = new Fixture();
        $fixture->set_id( 201 );
        $fixture->set_league_id( 10 );

        $relation_loader->expects( self::once() )
            ->method( 'load' )
            ->with( $fixture )
            ->willReturnCallback(
                function ( Fixture $f ) use ( $league, $home_team, $away_team ) {
                    $f->set_league( $league );
                    $f->set_teams(
                        array(
                            'home' => $home_team,
                            'away' => $away_team,
                        )
                    );
                    return $f;
                }
            );

        $link_service->expects( self::once() )
            ->method( 'get_fixture_link' )
            ->with( $fixture, $league, $home_team, $away_team )
            ->willReturn( 'https://example.test/league/premier/fixture/201/' );

        $method = new ReflectionMethod( $handler, 'hydrate_match' );
        $dto    = $method->invoke( $handler, $fixture );

        self::assertInstanceOf( Admin_Results_Match_DTO::class, $dto );
        self::assertSame( 201, $dto->id );
        self::assertSame( 10, $dto->league_id );
        self::assertSame( 'Premier Division', $dto->league_name );
        self::assertSame( 'Lawn Tennis Club - Court Club', $dto->match_title );
        self::assertSame( 'https://example.test/league/premier/fixture/201/', $dto->link );
    }

    public function test_hydrate_match_falls_back_to_fixture_link_when_service_returns_empty_with_league(): void {
        $relation_loader = $this->createMock( Fixture_Relation_Loader::class );
        $link_service    = $this->createMock( Fixture_Link_Service_Interface::class );
        $handler         = new Results_Fixtures_Tab_Handler(
            $this->fixture_repository,
            $this->match_presenter,
            $this->option_service,
            $relation_loader,
            $link_service
        );

        $league  = $this->createStub( \Racketmanager\Domain\Competition\League::class );
        $fixture = new Fixture();
        $fixture->set_id( 203 );
        $fixture->set_league_id( 11 );
        $fixture->set_match_title( 'Fixture with empty service link' );
        $fixture->set_link( '/fallback/203/' );

        $relation_loader->expects( self::once() )
            ->method( 'load' )
            ->with( $fixture )
            ->willReturnCallback(
                function ( Fixture $loaded_fixture ) use ( $league ) {
                    $loaded_fixture->set_league( $league );
                    return $loaded_fixture;
                }
            );

        $link_service->expects( self::once() )
            ->method( 'get_fixture_link' )
            ->with( $fixture, $league, null, null )
            ->willReturn( '' );

        $method = new ReflectionMethod( $handler, 'hydrate_match' );
        $dto    = $method->invoke( $handler, $fixture );

        self::assertSame( '/fallback/203/', $dto->link );
    }

    public function test_hydrate_match_falls_back_gracefully_when_link_service_returns_empty(): void {
        $relation_loader = $this->createMock( Fixture_Relation_Loader::class );
        $link_service    = $this->createMock( Fixture_Link_Service_Interface::class );

        $handler = new Results_Fixtures_Tab_Handler(
            $this->fixture_repository,
            $this->match_presenter,
            $this->option_service,
            $relation_loader,
            $link_service
        );

        $fixture = new Fixture();
        $fixture->set_id( 202 );
        $fixture->set_link( 'https://example.test/default/202/' );

        $relation_loader->expects( self::once() )
            ->method( 'load' )
            ->with( $fixture )
            ->willReturn( $fixture );

        $link_service->expects( self::never() )
            ->method( 'get_fixture_link' );

        $method = new ReflectionMethod( $handler, 'hydrate_match' );
        $dto    = $method->invoke( $handler, $fixture );

        self::assertInstanceOf( Admin_Results_Match_DTO::class, $dto );
        self::assertSame( 202, $dto->id );
        self::assertSame( 'https://example.test/default/202/', $dto->link );
        self::assertSame( 'Unknown - Unknown', $dto->match_title );
    }

    public function test_hydrate_match_handles_placeholder_titles_without_calling_nonexistent_method(): void {
        $fixture = new Fixture();
        $fixture->set_id( 203 );
        $fixture->set_match_title( '-' );
        $fixture->set_teams(
            array(
                'home' => (object) array( 'title' => 'Home Club' ),
                'away' => (object) array( 'title' => 'Away Club' ),
            )
        );

        $method = new ReflectionMethod( $this->handler, 'hydrate_match' );
        $dto    = $method->invoke( $this->handler, $fixture );

        self::assertInstanceOf( Admin_Results_Match_DTO::class, $dto );
        self::assertSame( 'Home Club - Away Club', $dto->match_title );

        $fixture_spaced = new Fixture(
            new \Racketmanager\Domain\DTO\Fixture\Fixture_Hydration_DTO(
                id: 204,
                fixture_title: ' - ',
            )
        );
        $fixture_spaced->set_teams(
            array(
                'home' => (object) array( 'title' => 'Alpha Team' ),
                'away' => (object) array( 'title' => 'Beta Team' ),
            )
        );

        $dto_spaced = $method->invoke( $this->handler, $fixture_spaced );
        self::assertSame( 'Alpha Team - Beta Team', $dto_spaced->match_title );
    }

    public function test_hydrate_match_reuses_cached_league_across_fixtures(): void {
        $league_repo = $this->createMock( League_Repository_Interface::class );
        $league      = new \Racketmanager\Domain\Competition\League(
            new \Racketmanager\Domain\DTO\Competition\League_Hydration_DTO(
                id: 15,
                name: 'Championship',
            )
        );

        // find_by_id should only be called ONCE for league 15 despite hydrating 2 fixtures.
        $league_repo->expects( self::once() )
            ->method( 'find_by_id' )
            ->with( 15 )
            ->willReturn( $league );

        $real_relation_loader = new Fixture_Relation_Loader( $league_repo );
        $link_service         = $this->createMock( Fixture_Link_Service_Interface::class );

        $handler = new Results_Fixtures_Tab_Handler(
            $this->fixture_repository,
            $this->match_presenter,
            $this->option_service,
            $real_relation_loader,
            $link_service
        );

        $fixture1 = new Fixture();
        $fixture1->set_id( 301 );
        $fixture1->set_league_id( 15 );

        $fixture2 = new Fixture();
        $fixture2->set_id( 302 );
        $fixture2->set_league_id( 15 );

        $link_service->expects( self::exactly( 2 ) )
            ->method( 'get_fixture_link' )
            ->willReturn( 'https://example.test/link/' );

        $method = new ReflectionMethod( $handler, 'hydrate_match' );
        $cache  = array();

        $dto1 = $method->invokeArgs( $handler, array( $fixture1, null, &$cache ) );
        self::assertSame( $league, $cache[15] );
        self::assertSame( $league, $fixture1->get_league() );

        // Prior to second hydration, fixture2 has no league set.
        self::assertNull( $fixture2->get_league() );
        $dto2 = $method->invokeArgs( $handler, array( $fixture2, null, &$cache ) );

        // Should have received the cached league without triggering a second repository fetch.
        self::assertSame( $league, $fixture2->get_league() );
        self::assertSame( 'Championship', $dto1->league_name );
        self::assertSame( 'Championship', $dto2->league_name );
    }

    public function test_hydrate_match_end_to_end_with_real_relation_loader_and_real_link_service(): void {
        $league_repo = $this->createMock( League_Repository_Interface::class );
        $league      = new \Racketmanager\Domain\Competition\League(
            new \Racketmanager\Domain\DTO\Competition\League_Hydration_DTO(
                id: 10,
                name: 'Premier Division',
            )
        );

        $league_repo->expects( self::once() )
            ->method( 'find_by_id' )
            ->with( 10 )
            ->willReturn( $league );

        $team_resolver = $this->createMock( \Racketmanager\Domain\Fixture\Fixture_Team_Resolver_Interface::class );
        $home_team_obj = new \Racketmanager\Domain\Team\Team(
            new \Racketmanager\Domain\DTO\Team\Team_Hydration_DTO(
                id: 1,
                title: 'Westcliff Hard',
            )
        );
        $away_team_obj = new \Racketmanager\Domain\Team\Team(
            new \Racketmanager\Domain\DTO\Team\Team_Hydration_DTO(
                id: 2,
                title: 'Leigh CC',
            )
        );

        $team_resolver->method( 'get_team_details' )
            ->willReturnCallback(
                function ( int $team_id ) use ( $home_team_obj, $away_team_obj ) {
                    $team = 1 === $team_id ? $home_team_obj : $away_team_obj;
                    return new \Racketmanager\Domain\DTO\Team\Team_Details_DTO(
                        team: $team,
                    );
                }
            );

        $real_relation_loader = new Fixture_Relation_Loader( $league_repo, $team_resolver );
        $real_link_service    = new \Racketmanager\Services\Fixture\Fixture_Link_Service();

        $handler = new Results_Fixtures_Tab_Handler(
            $this->fixture_repository,
            $this->match_presenter,
            $this->option_service,
            $real_relation_loader,
            $real_link_service
        );

        $fixture = new Fixture();
        $fixture->set_id( 501 );
        $fixture->set_league_id( 10 );
        $fixture->set_home_team( 1 );
        $fixture->set_away_team( 2 );
        $fixture->set_season( '2026' );
        $fixture->set_match_day( 1 );

        $method = new ReflectionMethod( $handler, 'hydrate_match' );
        $dto    = $method->invoke( $handler, $fixture );

        self::assertInstanceOf( Admin_Results_Match_DTO::class, $dto );
        self::assertSame( 'Westcliff Hard - Leigh CC', $dto->match_title );
        self::assertSame( 'Premier Division', $dto->league_name );
        self::assertStringContainsString( '/match/premier-division/2026/day1/westcliff-hard-vs-leigh-cc/', $dto->link );
    }
}
