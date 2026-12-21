<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Services;

use Racketmanager\Infrastructure\Wordpress\Request\Tournament\Tournament_Request_Factory;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Domain\Competition\Competition_Type;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\Competition\Season_Collection;
use Racketmanager\Domain\Competition\Competition_Settings;
use Racketmanager\Domain\Competition\Exceptions\Competition_Not_Found_Exception;
use Racketmanager\Domain\Season\Exceptions\Season_Not_Found_Exception;
use Racketmanager\Application\Tournament\DTO\Championship_Rounds_Request_DTO;
use Racketmanager\Domain\Club\Ports\Club_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\Competition_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Team_Repository_Interface;
use Racketmanager\Domain\Season\Ports\Season_Repository_Interface;
use Racketmanager\Domain\Team\Ports\Team_Repository_Interface;
use Racketmanager\Services\Competition_Service;
use Racketmanager\Tests\Helpers\Competition_Test_Factory;
use stdClass;

#[AllowMockObjectsWithoutExpectations]
class Competition_Service_Test extends TestCase {
    private $service;
    private $competition_repository;
    private $league_repository;
    private $league_team_repository;
    private $event_repository;
    private $app;

    protected function setUp(): void {
        parent::setUp();

        $this->app = new \stdClass();
        $this->competition_repository = $this->createMock( Competition_Repository_Interface::class );
        $this->event_repository = $this->createMock( Event_Repository_Interface::class );
        $this->league_repository = $this->createMock( League_Repository_Interface::class );
        $this->league_team_repository = $this->createMock( League_Team_Repository_Interface::class );

        $this->service = new Competition_Service(
            new \Racketmanager\Tests\Support\Fixed_Clock( '2026-06-01 12:00:00' ),
            $this->createStub( \Racketmanager\Application\Ports\View_Renderer_Interface::class ),
            $this->createStub( \Racketmanager\Infrastructure\Wordpress\Options\Option_Service::class ),
            $this->competition_repository,
            $this->createMock( Club_Repository_Interface::class ),
            $this->event_repository,
            $this->league_repository,
            $this->league_team_repository,
            $this->createMock( Season_Repository_Interface::class ),
            $this->createMock( Team_Repository_Interface::class )
        );

        // Clear global competition before each test
        unset( $GLOBALS['competition'] );
    }

    protected function tearDown(): void {
        unset( $GLOBALS['competition'] );
        parent::tearDown();
    }

    public function test_get_competition_returns_object_if_passed() {
        $competition = $this->createStub( Competition::class );
        $result = $this->service->get_competition( $competition );
        $this->assertSame( $competition, $result );
    }

    public function test_get_competition_does_not_use_global_if_no_id_passed(): void {
        $GLOBALS['competition'] = $this->createStub( Competition::class );
        $this->competition_repository->expects( $this->once() )->method( 'find_by_id' )
            ->with( 0 )->willReturn( null );

        $this->expectException( Competition_Not_Found_Exception::class );
        $this->service->get_competition();
    }

    public function test_get_competition_from_object_applies_current_season(): void {
        $data           = new stdClass();
        $data->id       = 124;
        $data->name     = 'Seasoned Comp';
        $data->type     = 'league';
        $data->seasons  = json_encode( [ '2026' => [ 'name' => '2026', 'date_open' => '2026-05-01', 'date_closing' => '2026-06-30', 'date_start' => '2026-07-01', 'date_end' => '2026-08-30' ] ] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
        $data->settings = json_encode( [] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode

        $result = $this->service->get_competition( $data );

        $this->assertSame( '2026', $result->current_season['name'] ?? null );
        $this->assertTrue( $result->is_open );
    }

    public function test_get_competition_hydrates_from_stdclass() {
        $data = new stdClass();
        $data->id = 123;
        $data->name = 'Test Comp';
        $data->type = 'league';
        $data->seasons = json_encode( [] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode
        $data->settings = json_encode( [] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode

        $result = $this->service->get_competition( $data );

        $this->assertInstanceOf( Competition::class, $result );
        $this->assertEquals( 123, $result->id );
        $this->assertEquals( 'Test Comp', $result->name );
        $this->assertNull( $result->current_phase );
        $this->assertFalse( $result->is_complete );
    }

    public function test_get_competition_finds_by_id() {
        $competition = $this->createStub( Competition::class );
        $this->competition_repository->expects( $this->once() )->method( 'find_by_id' )
            ->with( 123 )
            ->willReturn( $competition );

        $result = $this->service->get_competition( 123 );
        $this->assertSame( $competition, $result );
    }

    public function test_find_league_by_id_delegates_to_repository_and_returns_league(): void {
        $league = $this->createStub( League::class );
        $this->league_repository->expects( $this->once() )->method( 'find_by_id' )
            ->with( 42 )
            ->willReturn( $league );

        $this->assertSame( $league, $this->service->find_league_by_id( 42 ) );
    }

    public function test_find_league_by_id_returns_null_when_repository_finds_nothing(): void {
        $this->league_repository->expects( $this->once() )->method( 'find_by_id' )
            ->with( 42 )
            ->willReturn( null );

        $this->assertNull( $this->service->find_league_by_id( 42 ) );
    }

    public function test_get_competition_finds_by_name() {
        $competition = $this->createStub( Competition::class );
        $this->competition_repository->expects( $this->once() )->method( 'find_by_name' )
            ->with( 'Test Comp' )
            ->willReturn( $competition );

        $result = $this->service->get_competition( 'Test Comp', 'name' );
        $this->assertSame( $competition, $result );
    }

    public function test_get_events_for_competition_filters_by_non_numeric_season_name(): void {
        $competition = Competition_Test_Factory::create( id: 7, name: 'Test Competition', type: Competition_Type::LEAGUE );
        $summer_event = $this->createStub( Event::class );
        $summer_event->method( 'get_season_by_name' )->willReturnCallback(
            static fn( $season ): ?array => 'Summer 2025' === $season ? [ 'name' => 'Summer 2025' ] : null
        );
        $winter_event = $this->createStub( Event::class );
        $winter_event->method( 'get_season_by_name' )->willReturn( null );

        $this->competition_repository->expects( self::once() )->method( 'find_by_id' )->with( 7 )->willReturn( $competition );
        $this->event_repository->expects( self::once() )->method( 'find_by_competition_id' )->with( 7 )->willReturn( [ (object) [ 'id' => 10 ], (object) [ 'id' => 20 ] ] );
        $this->event_repository->method( 'find_by_id' )->willReturnMap( [ [ 10, $summer_event ], [ 20, $winter_event ] ] );

        $events = $this->service->get_events_for_competition( 7, 'Summer 2025' );

        $this->assertSame( [ $summer_event ], $events );
    }

    public function test_get_competition_preserves_hyphenated_name(): void {
        $competition = $this->createStub( Competition::class );
        $this->competition_repository->expects( $this->once() )->method( 'find_by_name' )
            ->with( 'Under-18 Cup' )
            ->willReturn( $competition );

        $this->assertSame( $competition, $this->service->get_competition( 'Under-18 Cup', 'name' ) );
    }

    public function test_get_competition_treats_non_numeric_id_string_as_verbatim_name(): void {
        $competition = $this->createStub( Competition::class );
        $this->competition_repository->expects( $this->once() )->method( 'find_by_name' )
            ->with( 'Under-18 Cup' )
            ->willReturn( $competition );

        $this->assertSame( $competition, $this->service->get_competition( 'Under-18 Cup' ) );
    }

    public function test_get_competition_numeric_string_looks_up_id_even_with_global(): void {
        $GLOBALS['competition'] = 'under_18-cup';
        $competition = $this->createStub( Competition::class );
        $this->competition_repository->expects( $this->once() )->method( 'find_by_id' )
            ->with( 12 )
            ->willReturn( $competition );

        $this->assertSame( $competition, $this->service->get_competition( '12' ) );
    }

    public function test_get_competition_does_not_read_global_for_empty_input(): void {
        $GLOBALS['competition'] = $this->createStub( Competition::class );
        $this->competition_repository->expects( $this->exactly( 2 ) )->method( 'find_by_id' )
            ->with( 0 )
            ->willReturn( null );

        foreach ( [ 0, '' ] as $input ) {
            try {
                $this->service->get_competition( $input );
                $this->fail( 'Empty input must not resolve from the global competition.' );
            } catch ( Competition_Not_Found_Exception $e ) {
                $this->addToAssertionCount( 1 );
            }
        }
    }

    public function test_get_competition_throws_exception_if_not_found() {
        $this->competition_repository->method( 'find_by_id' )->willReturn( null );

        $this->expectException( Competition_Not_Found_Exception::class );
        $this->service->get_competition( 999 );
    }

    public function test_save_delegates_to_competition_repository() {
        $competition = $this->createStub( Competition::class );
        $this->competition_repository->expects( $this->once() )
            ->method( 'save' )
            ->with( $competition )
            ->willReturn( true );

        $this->assertTrue( $this->service->save( $competition ) );
    }

    public function test_update_seasons_persists_when_changed() {
        $competition = Competition_Test_Factory::create(
            id: 10,
            name: 'Test Comp',
            seasons: [ '2024' => [ 'name' => '2024' ] ]
        );

        $this->competition_repository->expects( $this->once() )
            ->method( 'save' )
            ->with( $competition )
            ->willReturn( true );

        $result = $this->service->update_seasons( $competition, [ '2025' => [ 'name' => '2025' ] ] );
        $this->assertTrue( $result );
    }

    public function test_update_seasons_does_not_persist_when_unchanged() {
        $competition = Competition_Test_Factory::create(
            id: 10,
            name: 'Test Comp',
            seasons: [ '2025' => [ 'name' => '2025' ] ]
        );

        $this->competition_repository->expects( $this->never() )
            ->method( 'save' );

        $result = $this->service->update_seasons( $competition, [ '2025' => [ 'name' => '2025' ] ] );
        $this->assertFalse( $result );
    }

    public function test_add_season_persists_when_added() {
        $competition = Competition_Test_Factory::create(
            id: 10,
            name: 'Test Comp',
            seasons: [ '2024' => [ 'name' => '2024' ] ]
        );

        $this->competition_repository->expects( $this->once() )
            ->method( 'save' )
            ->with( $competition )
            ->willReturn( true );

        $result = $this->service->add_season( $competition, (object) [ 'name' => '2025' ] );
        $this->assertTrue( $result );
    }

    public function test_update_season_persists_when_updated() {
        $competition = Competition_Test_Factory::create(
            id: 10,
            name: 'Test Comp',
            seasons: [ '2024' => [ 'name' => '2024', 'date_start' => '2024-05-01' ] ]
        );

        $this->competition_repository->expects( $this->once() )
            ->method( 'save' )
            ->with( $competition )
            ->willReturn( true );

        $result = $this->service->update_season( $competition, [ 'name' => '2024', 'date_start' => '2024-06-01' ] );
        $this->assertTrue( $result );
    }

    public function test_get_matches_for_competition_delegates_to_repository() {
        $competition = Competition_Test_Factory::create( id: 10, name: 'Test Comp' );
        $args        = [ 'season' => '2025' ];

        $this->competition_repository->expects( $this->once() )
            ->method( 'find_matches' )
            ->with( 10, $args )
            ->willReturn( [ (object) [ 'id' => 101 ] ] );

        $result = $this->service->get_matches_for_competition( $competition, $args );
        $this->assertCount( 1, $result );
    }

    public function test_get_events_by_query_delegates_to_repository() {
        $competition = Competition_Test_Factory::create( id: 10, name: 'Test Comp' );
        $args        = [ 'season' => '2025' ];

        $this->competition_repository->expects( $this->once() )
            ->method( 'find_events' )
            ->with( 10, $args )
            ->willReturn( [ (object) [ 'id' => 101 ] ] );

        $result = $this->service->get_events_by_query( $competition, $args );
        $this->assertCount( 1, $result );
    }

    public function test_get_teams_by_query_delegates_to_repository() {
        $competition = Competition_Test_Factory::create( id: 10, name: 'Test Comp' );
        $args        = [ 'season' => '2025' ];

        $this->competition_repository->expects( $this->once() )
            ->method( 'find_teams' )
            ->with( 10, $args )
            ->willReturn( [ (object) [ 'id' => 201 ] ] );

        $result = $this->service->get_teams_by_query( $competition, $args );
        $this->assertCount( 1, $result );
    }

    public function test_get_players_for_competition_query_delegates_to_repository() {
        $competition = Competition_Test_Factory::create( id: 10, name: 'Test Comp' );
        $args        = [ 'season' => '2025' ];

        $this->competition_repository->expects( $this->once() )
            ->method( 'find_players' )
            ->with( 10, $args )
            ->willReturn( [ 301, 302 ] );

        $result = $this->service->get_players_for_competition_query( $competition, $args );
        $this->assertSame( [ 301, 302 ], $result );
    }

    private function call_service( object $target, string $method, mixed ...$args ): mixed {
        try {
            return $target->$method( ...$args );
        } catch ( \Racketmanager\Domain\Shared\Validation_Failed_Exception $e ) {
            return $e;
        }
    }

    public function test_set_plan_config_returns_field_coded_validation_errors(): void {
        $competition = Competition_Test_Factory::create(
            id: 10,
            seasons: Competition_Test_Factory::season_map( '2026' )
        );
        $this->competition_repository->expects( $this->once() )
            ->method( 'find_by_id' )
            ->with( 10 )
            ->willReturn( $competition );

        $result = $this->call_service( $this->service, 'set_plan_config', 10, 2026, null, 0, null );

        self::assertInstanceOf( \Racketmanager\Domain\Shared\Validation_Failed_Exception::class, $result );
        self::assertSame( [ 'start_time', 'numCourtsAvailable', 'timeIncrement' ], array_keys( $result->errors ) );
        self::assertSame(
            [
                'start_time_must_be_specified',
                'you_must_specify_the_number_of_courts_available',
                'time_increment_must_be_specified',
            ],
            $result->messages
        );
    }

    private function make_event( int $id, string $name = 'Men Doubles', int $competition_id = 10, array $seasons = [ '2026' => [ 'name' => '2026' ] ] ): \Racketmanager\Domain\Competition\Event {
        $event                 = ( new \ReflectionClass( \Racketmanager\Domain\Competition\Event::class ) )->newInstanceWithoutConstructor();
        $event->set_id( $id );
        $event->set_name( $name );
        $event->set_competition_id( $competition_id );
        $event->set_seasons( $seasons );

        return $event;
    }

    private function make_season_competition( array $seasons = [ '2026' => [ 'name' => '2026' ] ] ): Competition {
        return Competition_Test_Factory::create( id: 10, name: 'Test Comp', seasons: $seasons );
    }

    public function test_delete_seasons_clears_the_competition_cron_events(): void {
        $competition = $this->make_season_competition();
        $this->competition_repository->expects( $this->exactly( 2 ) )
            ->method( 'find_by_id' )
            ->with( 10 )
            ->willReturn( $competition );
        $this->competition_repository->expects( $this->once() )
            ->method( 'save' )
            ->with( $competition )
            ->willReturn( true );

        $cleared_events = array();
        $GLOBALS['wp_stubs_next_scheduled_callback'] = static fn(): int => 1700000000;
        $GLOBALS['wp_stubs_clear_scheduled_hook_callback'] = static function ( string $hook, array $args ) use ( &$cleared_events ): int {
            $cleared_events[] = array( $hook, $args );
            return 1;
        };

        try {
            $this->service->delete_seasons( 10, [ '2026' ] );

            $this->assertSame(
                [
                    [ 'rm_notify_team_entry_open', [ 10, 2026 ] ],
                    [ 'rm_notify_team_entry_reminder', [ 10, 2026 ] ],
                    [ 'rm_calculate_team_ratings', [ 10, 2026 ] ],
                ],
                $cleared_events
            );
        } finally {
            unset( $GLOBALS['wp_stubs_next_scheduled_callback'], $GLOBALS['wp_stubs_clear_scheduled_hook_callback'] );
        }
    }

    public function test_get_competition_events_loads_events_from_repository(): void {
        $competition = $this->make_season_competition();
        $events      = [ $this->make_event( 1 ) ];
        $this->competition_repository->expects( $this->once() )->method( 'find_events' )->with( 10 )->willReturn( $events );

        $this->assertSame( $events, $this->service->get_competition_events( $competition ) );
    }

    public function test_resolve_competition_event_resolves_local_id_slug_and_name_with_one_query_each(): void {
        $competition = $this->make_season_competition();
        $local       = $this->make_event( 11, 'Men Doubles' );
        $this->competition_repository->expects( $this->exactly( 3 ) )->method( 'find_events' )->with( 10 )->willReturn( [ $local ] );

        $this->assertSame( $local, $this->service->resolve_competition_event( $competition, 11, '2026' ) );
        $this->assertSame( $local, $this->service->resolve_competition_event( $competition, 'men-doubles', '2026' ) );
        $this->assertSame( $local, $this->service->resolve_competition_event( $competition, 'Men Doubles', '2026' ) );
    }

    public function test_resolve_competition_event_rejects_foreign_out_of_season_and_unknown_events(): void {
        $competition = $this->make_season_competition();
        $foreign     = $this->make_event( 1, 'Foreign Event', 999 );
        $old         = $this->make_event( 12, 'Old Event', 10, [ '2024' => [ 'name' => '2024' ] ] );
        $this->competition_repository->method( 'find_events' )->willReturn( [ $foreign, $old ] );

        $this->assertNull( $this->service->resolve_competition_event( $competition, 1, '2026' ) );
        $this->assertNull( $this->service->resolve_competition_event( $competition, 'foreign-event', '2026' ) );
        $this->assertNull( $this->service->resolve_competition_event( $competition, 12, '2026' ) );
        $this->assertNull( $this->service->resolve_competition_event( $competition, 999999, '2026' ) );
    }

    public function test_resolve_competition_event_with_event_instance_skips_repository_but_still_checks_scope(): void {
        $competition = $this->make_season_competition();
        $local       = $this->make_event( 11 );
        $foreign     = $this->make_event( 1, 'Foreign', 999 );
        $this->competition_repository->expects( $this->never() )->method( 'find_events' );

        $this->assertSame( $local, $this->service->resolve_competition_event( $competition, $local, '2026' ) );
        $this->assertNull( $this->service->resolve_competition_event( $competition, $foreign, '2026' ) );
    }

    public function test_get_entry_events_and_frontend_events_use_loaded_candidates_and_season_allowlist(): void {
        $competition = $this->make_season_competition( [ '2026' => [ 'name' => '2026', 'entry_events' => [ 11 ] ] ] );
        $events      = [ $this->make_event( 11 ), $this->make_event( 12, 'Ladies Doubles' ), $this->make_event( 1, 'Foreign', 999 ) ];
        $this->competition_repository->expects( $this->exactly( 2 ) )->method( 'find_events' )->with( 10 )->willReturn( $events );

        $entry    = $this->service->get_entry_events( $competition, '2026' );
        $frontend = $this->service->get_frontend_events( $competition, '2026' );

        $this->assertSame( [ 11 ], array_map( static fn( $event ) => $event->id, $entry ) );
        $this->assertSame( [ 11 ], array_map( static fn( $event ) => $event->id, $frontend ) );
    }

    public function test_get_competition_overview_counts_only_allowed_events_for_season(): void {
        $competition = $this->make_season_competition( [ '2026' => [ 'name' => '2026', 'entry_events' => [ 11 ] ] ] );
        $events      = [
            $this->make_event( 11 ),
            $this->make_event( 12, 'Ladies Doubles' ),
            $this->make_event( 13, 'Old Event', 10, [ '2024' => [ 'name' => '2024' ] ] ),
        ];
        $this->competition_repository->method( 'find_by_id' )->willReturn( $competition );
        $this->competition_repository->method( 'find_events' )->willReturn( $events );
        $this->competition_repository->method( 'get_competition_overview' )->willReturn(
            new \Racketmanager\Domain\DTO\Competition\Competition_Overview_DTO(
                (object) [
                    'id'         => 10,
                    'name'       => 'Comp',
                    'settings'   => '{}',
                    'num_events' => 3,
                    'num_teams'  => 0,
                    'num_clubs'  => 0,
                    'num_players' => 0,
                ]
            )
        );

        $overview = $this->service->get_competition_overview( 10, 2026 );

        $this->assertSame( 1, $overview->num_events );
    }

    #[\PHPUnit\Framework\Attributes\DataProvider( 'overview_count_provider' )]
    public function test_get_competition_overview_event_count_scenarios( array $seasons, int $season, int $expected ): void {
        $competition = $this->make_season_competition( $seasons );
        $events      = [
            $this->make_event( 11, 'A', 10, [ '2026' => [ 'name' => '2026' ] ] ),
            $this->make_event( 12, 'B', 10, [ '2026' => [ 'name' => '2026' ], '2025' => [ 'name' => '2025' ] ] ),
            $this->make_event( 13, 'C', 10, [ '2025' => [ 'name' => '2025' ] ] ),
            $this->make_event( 14, 'D', 10, [] ),
        ];
        $this->competition_repository->method( 'find_by_id' )->willReturn( $competition );
        $this->competition_repository->method( 'find_events' )->willReturn( $events );
        $this->competition_repository->method( 'get_competition_overview' )->willReturn(
            new \Racketmanager\Domain\DTO\Competition\Competition_Overview_DTO(
                (object) [ 'id' => 10, 'name' => 'Comp', 'settings' => '{}', 'num_events' => 0, 'num_teams' => 0, 'num_clubs' => 0, 'num_players' => 0 ]
            )
        );

        $this->assertSame( $expected, $this->service->get_competition_overview( 10, $season )->num_events );
    }

    public static function overview_count_provider(): array {
        return [
            'empty allowlist counts all season events'   => [ [ '2026' => [ 'name' => '2026', 'entry_events' => [] ], '2025' => [ 'name' => '2025' ] ], 2026, 2 ],
            'null allowlist, other season only'          => [ [ '2026' => [ 'name' => '2026' ], '2025' => [ 'name' => '2025' ] ], 2025, 2 ],
            'season without config'                      => [ [ '2026' => [ 'name' => '2026' ] ], 2024, 0 ],
            'allowlist of two'                           => [ [ '2026' => [ 'name' => '2026', 'entry_events' => [ 11, 12 ] ] ], 2026, 2 ],
        ];
    }

    public function test_get_competition_by_season_accepts_int_season_against_string_keyed_seasons(): void {
        $competition = $this->make_season_competition();
        $this->competition_repository->method( 'find_by_id' )->willReturn( $competition );

        $this->assertSame( $competition, $this->service->get_competition_by_season( 10, 2026 ) );
        $this->assertSame( [ 'name' => '2026' ], $this->service->is_season_valid_for_competition( $competition, 2026 ) );
    }

    public function test_get_competition_by_season_throws_season_not_found_for_unknown_int_season(): void {
        $competition = $this->make_season_competition();
        $this->competition_repository->method( 'find_by_id' )->willReturn( $competition );

        $this->expectException( Season_Not_Found_Exception::class );
        $this->service->get_competition_by_season( 10, 2030 );
    }

    public function test_set_championship_round_dates_for_competition_season_accepts_string_season_and_int_request_season(): void {
        $competition = $this->make_season_competition();
        $this->competition_repository->method( 'find_by_id' )->willReturn( $competition );
        $this->competition_repository->expects( $this->once() )->method( 'save' )->with( $competition )->willReturn( true );

        $request = Tournament_Request_Factory::championship_rounds(
            [
                'season' => '2026',
                'rounds' => [
                    1 => [ 'key' => 'final', 'num_matches' => 1, 'round' => 1, 'match_date' => '2026-07-20' ],
                    2 => [ 'key' => 'semi', 'num_matches' => 2, 'round' => 2, 'match_date' => '2026-07-13' ],
                ],
            ]
        );

        $this->assertTrue( $this->service->set_championship_round_dates_for_competition_season( 10, '2026', $request ) );
        $season = $competition->get_season_by_name( '2026' );
        $this->assertSame( [ '2026-07-13', '2026-07-20' ], $season['match_dates'] );
        $this->assertSame( 2, $season['num_match_days'] );
    }

    public function test_calculate_team_ratings_resolves_and_attaches_championship_to_cup_matches(): void {
        $competition = Competition_Test_Factory::create(
            id: 15,
            name: 'Cup Competition',
            type: Competition_Type::CUP,
            seasons: [ '2026' => [ 'name' => '2026' ] ]
        );
        $competition->set_is_championship( true );

        $this->competition_repository->expects( $this->once() )
            ->method( 'find_by_id' )
            ->with( 15 )
            ->willReturn( $competition );

        $team_entry = (object) [
            'team_id'  => 10,
            'table_id' => 100,
        ];
        $this->competition_repository->expects( $this->once() )
            ->method( 'find_teams' )
            ->with( 15, [ 'season' => 2026 ] )
            ->willReturn( [ $team_entry ] );

        // Plain league without championship, as returned by repository
        $plain_league = \Racketmanager\Tests\Helpers\League_Test_Factory::create( id: 7, title: 'Cup Round' );

        $match = new \Racketmanager\Domain\Fixture\Fixture(
            new \Racketmanager\Domain\DTO\Fixture\Fixture_Hydration_DTO(
                id: 501,
                league_id: 7,
                winner_id: 10,
                loser_id: 20,
                final: 'final',
                leg: null,
                date: gmdate( 'Y-m-d H:i:s' )
            )
        );
        $match->set_league( $plain_league );

        // Second match in same league verifies the league lookup cache
        $match2 = new \Racketmanager\Domain\Fixture\Fixture(
            new \Racketmanager\Domain\DTO\Fixture\Fixture_Hydration_DTO(
                id: 502,
                league_id: 7,
                winner_id: 10,
                loser_id: 30,
                final: 'semi',
                leg: null,
                date: gmdate( 'Y-m-d H:i:s' )
            )
        );
        $match2->set_league( $plain_league );

        $this->competition_repository->expects( $this->once() )
            ->method( 'find_matches' )
            ->with( 15, $this->anything() )
            ->willReturn( [ $match, $match2 ] );

        // Decorated league resolved via League_Repository_Interface
        $championship = $this->createMock( \Racketmanager\Domain\Tournament\Championship::class );
        $championship->expects( $this->atLeastOnce() )
            ->method( 'get_final_keys' )
            ->with( 1 )
            ->willReturn( 'quarter' );
        $championship->expects( $this->atLeastOnce() )
            ->method( '__get' )
            ->willReturnCallback( static fn( string $name ) => 'is_consolation' === $name ? false : null );

        $decorated_league = \Racketmanager\Tests\Helpers\League_Test_Factory::create( id: 7, title: 'Cup Round' );
        $decorated_league->set_championship( $championship );

        $this->league_repository->expects( $this->once() )
            ->method( 'find_by_id' )
            ->with( 7 )
            ->willReturn( $decorated_league );

        $league_team = $this->createMock( \Racketmanager\Domain\Competition\League_Team::class );
        $league_team->expects( $this->once() )
            ->method( 'set_rating' )
            ->with( 300 ); // winner of final in non-consolation cup gets 300 base points

        $this->league_team_repository->expects( $this->once() )
            ->method( 'find_by_id' )
            ->with( 100 )
            ->willReturn( $league_team );

        $this->service->calculate_team_ratings( 15, 2026 );

        // Assert that the matches were updated with the decorated league
        $this->assertSame( $decorated_league, $match->get_league() );
        $this->assertSame( $championship, $match->get_league()->championship );
        $this->assertSame( $decorated_league, $match2->get_league() );
        $this->assertSame( $championship, $match2->get_league()->championship );
    }
}
