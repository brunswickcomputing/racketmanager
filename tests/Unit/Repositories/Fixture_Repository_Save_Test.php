<?php
declare(strict_types=1);

namespace Racketmanager\Tests\Unit\Repositories;

use DomainException;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Fixture\Ports\Rubber_Repository_Interface;
use Racketmanager\Domain\Fixture\Rubber_Factory;
use Racketmanager\Application\Shared\Exceptions\Repository_Missing_Exception;
use Racketmanager\Repositories\Fixture_Repository;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Fixture\Fixture_Factory;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;
use Racketmanager\Tests\Helpers\Recording_Wpdb;
use wpdb;

#[AllowMockObjectsWithoutExpectations]
class Fixture_Repository_Save_Test extends TestCase {
    use Manages_Wordpress_Globals;

    private $wpdb;
    private Fixture_Repository $repository;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();
        $this->wpdb         = $this->createMock( wpdb::class );
        $this->wpdb->prefix = 'wp_';
        $GLOBALS['wpdb']    = $this->wpdb;

        $this->repository = new Fixture_Repository( $this->wpdb );
    }

    protected function tearDown(): void {
        $this->restore_globals();
        parent::tearDown();
    }

    public function test_save_serializes_comments(): void {
        $fixture_data = (object)[
            'id' => 123,
            'comments' => ['note' => 'test comment']
        ];
        $fixture = Fixture_Factory::from_object($fixture_data);

        // Expect update to be called with serialized comments
        // The table name is constructed in constructor: wp_ + racketmanager_matches
        $expected_table = 'wp_racketmanager_matches';

        $this->wpdb->expects($this->once())
            ->method('update')
            ->with(
                $expected_table,
                $this->callback(function($data) {
                    return isset($data['comments']) && is_string($data['comments']) && str_contains($data['comments'], 'test comment');
                }),
                ['id' => 123],
                $this->anything(),
                ['%d']
            )
            ->willReturn(1);

        $this->repository->save($fixture);
    }

    public function test_save_persists_date_result_confirmed(): void {
        $fixture = Fixture_Factory::from_object(
            (object) [
                'id'                    => 123,
                'confirmed'             => 'Y',
                'date_result_confirmed' => '2026-11-17 10:30:00',
            ]
        );

        $this->wpdb->expects( $this->once() )
            ->method( 'update' )
            ->with(
                'wp_racketmanager_matches',
                $this->callback(
                    function ( $data ) {
                        return array_key_exists( 'date_result_confirmed', $data )
                            && '2026-11-17 10:30:00' === $data['date_result_confirmed'];
                    }
                ),
                [ 'id' => 123 ],
                $this->anything(),
                [ '%d' ]
            )
            ->willReturn( 1 );

        $this->repository->save( $fixture );
    }

    public function test_save_writes_null_date_result_confirmed_when_unconfirmed(): void {
        $fixture = Fixture_Factory::from_object( (object) [ 'id' => 123 ] );

        $this->wpdb->expects( $this->once() )
            ->method( 'update' )
            ->with(
                'wp_racketmanager_matches',
                $this->callback( fn( $data ) => array_key_exists( 'date_result_confirmed', $data ) && null === $data['date_result_confirmed'] ),
                [ 'id' => 123 ],
                $this->anything(),
                [ '%d' ]
            )
            ->willReturn( 1 );

        $this->repository->save( $fixture );
    }

    public function test_save_data_and_format_arrays_stay_aligned(): void {
        $fixture = Fixture_Factory::from_object( (object) [ 'id' => 123, 'date_result_confirmed' => '2026-11-17 10:30:00' ] );
        $captured = [];

        $this->wpdb->expects( $this->once() )
            ->method( 'update' )
            ->willReturnCallback(
                function ( $table, $data, $where, $format ) use ( &$captured ) {
                    $captured = [ $data, $format ];
                    return 1;
                }
            );

        $this->repository->save( $fixture );

        [ $data, $format ] = $captured;
        $keys = array_keys( $data );
        $this->assertSame( count( $keys ), count( $format ) );
        $this->assertSame( '%s', $format[ array_search( 'date_result_confirmed', $keys, true ) ] );
        $this->assertSame( '%s', $format[ array_search( 'confirmed', $keys, true ) ] );
        $this->assertSame( '%d', $format[ array_search( 'home_captain', $keys, true ) ] );
    }

    public function test_save_canonicalizes_datetimes(): void {
        $fixture_data = (object)[
            'id'            => 123,
            'date'          => '2026-05-15T19:30:00+01:00',
            'date_original' => '2026-05-10',
        ];
        $fixture = Fixture_Factory::from_object( $fixture_data );

        $this->wpdb->expects( $this->once() )
            ->method( 'update' )
            ->with(
                'wp_racketmanager_matches',
                $this->callback( function ( $data ) {
                    return '2026-05-15 19:30:00' === $data['date']
                        && '2026-05-10 00:00:00' === $data['date_original'];
                } ),
                [ 'id' => 123 ],
                $this->anything(),
                [ '%d' ]
            )
            ->willReturn( 1 );

        $this->repository->save( $fixture );
    }

    public function test_update_date_canonicalizes_datetime_formats(): void {
        $this->wpdb->expects( $this->once() )
            ->method( 'update' )
            ->with(
                'wp_racketmanager_matches',
                [
                    'date'          => '2026-06-20 18:00:00',
                    'date_original' => '2026-06-15 00:00:00',
                ],
                [ 'id' => 456 ],
                [ '%s', '%s' ],
                [ '%d' ]
            )
            ->willReturn( 1 );

        $result = $this->repository->update_date( 456, '2026-06-20T18:00', '2026-06-15' );
        $this->assertTrue( $result );
    }

    public function test_find_by_id_hydrates_start_time_from_persisted_datetime(): void {
        $raw_row = (object) [
            'id'            => 789,
            'date'          => '2026-05-15 19:30:00',
            'date_original' => '2026-05-01 00:00:00',
            'home_team'     => '1',
            'away_team'     => '2',
            'league_id'     => 10,
            'season'        => '2026',
            'match_day'     => 1,
            'status'        => 0,
        ];

        $this->wpdb->expects( $this->once() )
            ->method( 'prepare' )
            ->willReturn( 'SELECT * FROM wp_racketmanager_matches WHERE `id` = 789 LIMIT 1' );

        $this->wpdb->expects( $this->once() )
            ->method( 'get_row' )
            ->willReturn( $raw_row );

        $fixture = $this->repository->find_by_id( 789 );

        $this->assertNotNull( $fixture );
        $this->assertSame( 789, $fixture->get_id() );
        $this->assertSame( '2026-05-15 19:30:00', $fixture->get_date() );
        $this->assertSame( '19:30', $fixture->get_start_time() );
    }

    public function test_save_and_find_by_id_persistence_round_trip(): void {
        $saved_payload = null;

        $this->wpdb->expects( $this->once() )
            ->method( 'update' )
            ->with(
                'wp_racketmanager_matches',
                $this->callback( function ( $data ) use ( &$saved_payload ) {
                    $saved_payload = $data;
                    return true;
                } ),
                [ 'id' => 999 ],
                $this->anything(),
                [ '%d' ]
            )
            ->willReturn( 1 );

        $fixture_to_save = Fixture_Factory::from_object( (object) [
            'id'   => 999,
            'date' => '2026-07-20T18:45:00+01:00',
        ] );

        $this->repository->save( $fixture_to_save );

        $this->assertNotNull( $saved_payload );
        $this->assertSame( '2026-07-20 18:45:00', $saved_payload['date'] );

        // Mock DB returning row with the exact saved datetime payload
        $persisted_row = (object) [
            'id'            => 999,
            'date'          => $saved_payload['date'],
            'date_original' => $saved_payload['date_original'],
            'home_team'     => '10',
            'away_team'     => '20',
            'league_id'     => 5,
            'season'        => '2026',
            'match_day'     => 2,
            'status'        => 0,
        ];

        $this->wpdb->expects( $this->once() )
            ->method( 'prepare' )
            ->willReturn( 'SELECT * FROM wp_racketmanager_matches WHERE `id` = 999 LIMIT 1' );

        $this->wpdb->expects( $this->once() )
            ->method( 'get_row' )
            ->willReturn( $persisted_row );

        $hydrated_fixture = $this->repository->find_by_id( 999 );

        $this->assertNotNull( $hydrated_fixture );
        $this->assertSame( '2026-07-20 18:45:00', $hydrated_fixture->get_date() );
        $this->assertSame( '18:45', $hydrated_fixture->get_start_time() );
    }

    public function test_value_object_slots_and_points_survive_repository_round_trip(): void {
        $payload = null;
        $this->wpdb->expects( $this->once() )->method( 'update' )
            ->willReturnCallback( function ( $table, $data ) use ( &$payload ) {
                $payload = $data;
                return 1;
            } );

        $fixture = Fixture_Factory::from_object( (object) [
            'id'              => 888,
            'home_team'       => '-1',
            'away_team'       => '1_semi_1',
            'home_points'     => '0',
            'away_points'     => '1.50',
            'home_points_tie' => 3.5,
            'away_points_tie' => 0.0,
            'date'            => '2026-07-20 18:45:00',
        ] );
        $this->repository->save( $fixture );

        $this->assertSame( '-1', $payload['home_team'] );
        $this->assertSame( '1_semi_1', $payload['away_team'] );
        $this->assertSame( '0', $payload['home_points'] );
        $this->assertSame( '1.50', $payload['away_points'] );
        $this->assertEquals( 3.5, $payload['home_points_tie'] );
        $this->assertEquals( 0.0, $payload['away_points_tie'] );

        $this->wpdb->expects( $this->once() )->method( 'prepare' )->willReturn( 'fixture-888' );
        $this->wpdb->expects( $this->once() )->method( 'get_row' )->willReturn( (object) array_merge( $payload, [ 'id' => 888 ] ) );

        $rehydrated = $this->repository->find_by_id( 888 );
        $this->assertNotNull( $rehydrated );
        $this->assertTrue( $rehydrated->get_home_team_slot()->is_bye() );
        $this->assertTrue( $rehydrated->get_away_team_slot()->is_placeholder() );
        $this->assertSame( '1.50', $rehydrated->get_away_points_value()->to_string() );
        $this->assertSame( 1.5, $rehydrated->get_result_score()->get_away_points() );
        $this->assertSame( '2026-07-20 18:45:00', $rehydrated->date );
    }

    public function test_negative_points_and_tie_points_survive_repository_round_trip(): void {
        $payload = null;
        $this->wpdb->expects( $this->once() )->method( 'update' )
            ->willReturnCallback( function ( $table, $data ) use ( &$payload ) {
                $payload = $data;
                return 1;
            } );

        $fixture = Fixture_Factory::from_object( (object) [
            'id'              => 889,
            'home_team'       => '10',
            'away_team'       => '20',
            'home_points'     => '-2',
            'away_points'     => '6.0',
            'home_points_tie' => -1.5,
            'away_points_tie' => 4.0,
            'date'            => '2026-07-20 18:45:00',
        ] );
        $this->repository->save( $fixture );

        $this->assertSame( '-2', $payload['home_points'] );
        $this->assertSame( '6.0', $payload['away_points'] );
        $this->assertEquals( -1.5, $payload['home_points_tie'] );
        $this->assertEquals( 4.0, $payload['away_points_tie'] );

        $this->wpdb->expects( $this->once() )->method( 'prepare' )->willReturn( 'fixture-889' );
        $this->wpdb->expects( $this->once() )->method( 'get_row' )->willReturn( (object) array_merge( $payload, [ 'id' => 889 ] ) );

        $rehydrated = $this->repository->find_by_id( 889 );
        $this->assertNotNull( $rehydrated );
        $this->assertSame( '-2', $rehydrated->home_points );
        $this->assertSame( '6.0', $rehydrated->away_points );
        $this->assertSame( -2.0, $rehydrated->get_home_points_value()?->number() );
        $this->assertSame( 6.0, $rehydrated->get_away_points_value()?->number() );
        $this->assertEquals( -1.5, $rehydrated->home_points_tie );
        $this->assertEquals( -1.5, $rehydrated->get_home_tie_points_value()?->number() );
        $this->assertNull( $rehydrated->get_result_score(), 'Score must be null when points are negative' );
    }

    public function test_save_throws_on_invalid_datetime(): void {
        $fixture = Fixture_Factory::from_object( (object) [ 'id' => 123 ] );
        // Bypass entity setter check using reflection to simulate corrupt domain date reaching persistence
        $ref = new \ReflectionProperty( Fixture::class, 'date' );
        $ref->setValue( $fixture, '2026-13-45 25:99' );

        $this->expectException( InvalidArgumentException::class );
        $this->repository->save( $fixture );
    }

    public function test_update_date_throws_on_invalid_datetime(): void {
        $this->expectException( InvalidArgumentException::class );
        $this->repository->update_date( 123, 'garbage-date' );
    }

    public function test_find_by_post_queries_matches_and_hydrates_fixture(): void {
        $raw_row = (object) [
            'id'            => 789,
            'post_id'       => 42,
            'date'          => '2026-05-15 19:30:00',
            'date_original' => '2026-05-01 00:00:00',
            'home_team'     => '1',
            'away_team'     => '2',
            'league_id'     => 10,
            'season'        => '2026',
            'match_day'     => 1,
            'status'        => 0,
        ];

        $this->wpdb->expects( $this->once() )
            ->method( 'prepare' )
            ->with(
                'SELECT * FROM wp_racketmanager_matches WHERE `post_id` = %d LIMIT 1',
                42
            )
            ->willReturn( 'SELECT * FROM wp_racketmanager_matches WHERE `post_id` = 42 LIMIT 1' );

        $this->wpdb->expects( $this->once() )
            ->method( 'get_row' )
            ->with( 'SELECT * FROM wp_racketmanager_matches WHERE `post_id` = 42 LIMIT 1' )
            ->willReturn( $raw_row );

        $fixture = $this->repository->find_by_post( 42 );

        $this->assertInstanceOf( Fixture::class, $fixture );
        $this->assertSame( 789, $fixture->get_id() );
        $this->assertSame( 10, $fixture->get_league_id() );
        $this->assertSame( '2026', $fixture->get_season() );
    }

    public function test_find_by_post_returns_null_when_row_not_found(): void {
        $this->wpdb->expects( $this->once() )
            ->method( 'prepare' )
            ->willReturn( 'SELECT * FROM wp_racketmanager_matches WHERE `post_id` = 999 LIMIT 1' );

        $this->wpdb->expects( $this->once() )
            ->method( 'get_row' )
            ->willReturn( null );

        $fixture = $this->repository->find_by_post( 999 );

        $this->assertNull( $fixture );
    }

    public function test_find_by_post_returns_null_for_non_positive_post_id(): void {
        $this->wpdb->expects( $this->never() )
            ->method( 'prepare' );

        $this->assertNull( $this->repository->find_by_post( 0 ) );
        $this->assertNull( $this->repository->find_by_post( -5 ) );
    }

    public function test_update_post_id_updates_db_and_invalidates_cache(): void {
        $GLOBALS['wp_stubs_cache_enabled'] = true;
        $GLOBALS['wp_stubs_cache_deleted'] = array();

        $this->wpdb->expects( $this->once() )
            ->method( 'update' )
            ->with(
                'wp_racketmanager_matches',
                array( 'post_id' => 789 ),
                array( 'id' => 123 ),
                array( '%d' ),
                array( '%d' )
            )
            ->willReturn( 1 );

        $result = $this->repository->update_post_id( 123, 789 );

        $this->assertTrue( $result );
        $deleted = $GLOBALS['wp_stubs_cache_deleted'];
        $this->assertContains( array( 123, 'fixtures' ), $deleted );
        $this->assertContains( array( '123_legacy', 'fixtures' ), $deleted );
    }

    public function test_update_post_id_allows_unlinking_with_zero_post_id(): void {
        $GLOBALS['wp_stubs_cache_enabled'] = true;
        $GLOBALS['wp_stubs_cache_deleted'] = array();

        $this->wpdb->expects( $this->once() )
            ->method( 'update' )
            ->with(
                'wp_racketmanager_matches',
                array( 'post_id' => 0 ),
                array( 'id' => 123 ),
                array( '%d' ),
                array( '%d' )
            )
            ->willReturn( 1 );

        $result = $this->repository->update_post_id( 123, 0 );

        $this->assertTrue( $result );
        $deleted = $GLOBALS['wp_stubs_cache_deleted'];
        $this->assertContains( array( 123, 'fixtures' ), $deleted );
        $this->assertContains( array( '123_legacy', 'fixtures' ), $deleted );
    }

    public function test_update_post_id_returns_false_and_skips_cache_invalidation_on_db_failure(): void {
        $GLOBALS['wp_stubs_cache_enabled'] = true;
        $GLOBALS['wp_stubs_cache_deleted'] = array();

        $this->wpdb->expects( $this->once() )
            ->method( 'update' )
            ->willReturn( false );

        $result = $this->repository->update_post_id( 123, 456 );

        $this->assertFalse( $result );
        $this->assertEmpty( $GLOBALS['wp_stubs_cache_deleted'] );
    }

    public function test_update_post_id_returns_false_for_non_positive_id(): void {
        $this->wpdb->expects( $this->never() )
            ->method( 'update' );

        $this->assertFalse( $this->repository->update_post_id( 0, 456 ) );
        $this->assertFalse( $this->repository->update_post_id( -1, 456 ) );
    }

    public function test_find_by_post_and_update_post_id_with_recording_wpdb(): void {
        $db = new class extends wpdb {
            public array $prepared = [];
            public array $executed = [];
            public $get_row_return = null;

            public function __construct() {
                $this->prefix = 'wp_';
                $this->racketmanager_matches = 'wp_racketmanager_matches';
            }

            public function prepare( $query, ...$args ) {
                if ( isset( $args[0] ) && is_array( $args[0] ) && 1 === count( $args ) ) {
                    $args = $args[0];
                }
                $this->prepared[] = [
                    'sql'  => (string) $query,
                    'args' => $args,
                ];
                $this->last_query = (string) $query;
                return (string) $query;
            }

            public function get_row( $query, $output = 'OBJECT' ) {
                $this->last_query = (string) $query;
                return $this->get_row_return;
            }

            public function update( $table, $data, $where, $format = null, $where_format = null ) {
                $this->executed[] = [
                    'method' => 'update',
                    'table'  => $table,
                    'data'   => $data,
                    'where'  => $where,
                ];
                return 1;
            }
        };

        $db->get_row_return = (object) [
            'id'        => 55,
            'post_id'   => 99,
            'home_team' => '1',
            'away_team' => '2',
            'league_id' => 3,
            'season'    => '2026',
        ];

        $repo = new Fixture_Repository( $db );

        $fixture = $repo->find_by_post( 99 );
        $this->assertInstanceOf( Fixture::class, $fixture );
        $this->assertSame( 55, $fixture->get_id() );
        $this->assertNotEmpty( $db->prepared );
        $last_prepared = $db->prepared[ array_key_last( $db->prepared ) ];
        $this->assertStringContainsString( 'WHERE `post_id` = %d LIMIT 1', $last_prepared['sql'] );
        $this->assertSame( array( 99 ), $last_prepared['args'] );

        $updated = $repo->update_post_id( 55, 101 );
        $this->assertTrue( $updated );
        $last_executed = $db->executed[ array_key_last( $db->executed ) ];
        $this->assertSame( 'update', $last_executed['method'] );
        $this->assertSame( 'wp_racketmanager_matches', $last_executed['table'] );
        $this->assertSame( array( 'post_id' => 101 ), $last_executed['data'] );
        $this->assertSame( array( 'id' => 55 ), $last_executed['where'] );
    }

    public function test_save_with_rubbers_persists_fixture_and_rubbers_and_players_in_transaction(): void {
        $rubber_repo = $this->createMock( Rubber_Repository_Interface::class );
        $repo        = new Fixture_Repository( $this->wpdb, $rubber_repo );

        $fixture = Fixture_Factory::from_object( (object) [ 'id' => 123 ] );

        $rubber1 = Rubber_Factory::from_object( (object) [ 'id' => 10, 'match_id' => 123 ] );
        $rubber1->assign_players( [ 'home' => [ 1 => 101 ] ] );

        $rubber2 = Rubber_Factory::from_object( (object) [ 'id' => 20, 'match_id' => 123 ] );
        $rubber2->assign_players( [] );

        $this->record_dirty_rubber( $fixture, $rubber1 );
        $this->record_dirty_rubber( $fixture, $rubber2 );

        $queries = [];
        $this->wpdb->method( 'query' )->willReturnCallback(
            function ( $sql ) use ( &$queries ) {
                $queries[] = $sql;
                return true;
            }
        );

        $this->wpdb->expects( $this->once() )
            ->method( 'update' )
            ->with( 'wp_racketmanager_matches', $this->anything(), [ 'id' => 123 ] )
            ->willReturn( 1 );

        $rubber_repo->expects( $this->exactly( 2 ) )
            ->method( 'save' )
            ->willReturn( true );

        $rubber_repo->expects( $this->once() )
            ->method( 'save_players' )
            ->with( 10, [ 'home' => [ 1 => 101 ] ] )
            ->willReturn( true );

        $rubber_repo->expects( $this->once() )
            ->method( 'delete_players' )
            ->with( 20 )
            ->willReturn( true );

        $result = $repo->save_with_rubbers( $fixture );

        $this->assertTrue( $result );
        $this->assertSame( [ 'START TRANSACTION', 'COMMIT' ], $queries );
    }

    public function test_save_with_rubbers_throws_domain_exception_when_rubber_has_mismatched_match_id(): void {
        $rubber_repo = $this->createMock( Rubber_Repository_Interface::class );
        $repo        = new Fixture_Repository( $this->wpdb, $rubber_repo );

        $fixture = Fixture_Factory::from_object( (object) [ 'id' => 123 ] );
        $foreign = Rubber_Factory::from_object( (object) [ 'id' => 10, 'match_id' => 999 ] );
        $this->inject_dirty_rubber( $fixture, $foreign );

        $this->wpdb->expects( $this->never() )->method( 'query' );
        $this->wpdb->expects( $this->never() )->method( 'update' );
        $rubber_repo->expects( $this->never() )->method( 'save' );
        $rubber_repo->expects( $this->never() )->method( 'save_players' );

        $this->expectException( DomainException::class );
        $this->expectExceptionMessage( 'Rubber does not belong to this fixture' );

        $repo->save_with_rubbers( $fixture );
    }

    public function test_save_with_rubbers_throws_when_rubbers_present_and_rubber_repository_missing(): void {
        $repo    = new Fixture_Repository( $this->wpdb, null );
        $fixture = Fixture_Factory::from_object( (object) [ 'id' => 123 ] );
        $rubber  = Rubber_Factory::from_object( (object) [ 'id' => 10, 'match_id' => 123 ] );
        $this->record_dirty_rubber( $fixture, $rubber );

        $this->wpdb->expects( $this->never() )->method( 'query' );
        $this->wpdb->expects( $this->never() )->method( 'update' );

        $this->expectException( Repository_Missing_Exception::class );
        $repo->save_with_rubbers( $fixture );
    }

    public function test_save_with_rubbers_rolls_back_and_returns_false_when_fixture_save_fails(): void {
        $rubber_repo = $this->createMock( Rubber_Repository_Interface::class );
        $repo        = new Fixture_Repository( $this->wpdb, $rubber_repo );

        $fixture = Fixture_Factory::from_object( (object) [ 'id' => 123 ] );
        $rubber  = Rubber_Factory::from_object( (object) [ 'id' => 10, 'match_id' => 123 ] );
        $this->record_dirty_rubber( $fixture, $rubber );

        $queries = [];
        $this->wpdb->method( 'query' )->willReturnCallback(
            function ( $sql ) use ( &$queries ) {
                $queries[] = $sql;
                return true;
            }
        );

        $this->wpdb->expects( $this->once() )
            ->method( 'update' )
            ->willReturn( false );

        $rubber_repo->expects( $this->never() )->method( 'save' );
        $rubber_repo->expects( $this->never() )->method( 'save_players' );

        $result = $repo->save_with_rubbers( $fixture );

        $this->assertFalse( $result );
        $this->assertSame( [ 'START TRANSACTION', 'ROLLBACK' ], $queries );
        $this->assertCount( 1, $fixture->get_dirty_rubbers() );
    }

    public function test_save_with_rubbers_rolls_back_and_returns_false_when_rubber_save_fails(): void {
        $rubber_repo = $this->createMock( Rubber_Repository_Interface::class );
        $repo        = new Fixture_Repository( $this->wpdb, $rubber_repo );

        $fixture = Fixture_Factory::from_object( (object) [ 'id' => 123 ] );
        $rubber  = Rubber_Factory::from_object( (object) [ 'id' => 10, 'match_id' => 123 ] );
        $this->record_dirty_rubber( $fixture, $rubber );

        $queries = [];
        $this->wpdb->method( 'query' )->willReturnCallback(
            function ( $sql ) use ( &$queries ) {
                $queries[] = $sql;
                return true;
            }
        );

        $this->wpdb->expects( $this->once() )
            ->method( 'update' )
            ->willReturn( 1 );

        $rubber_repo->expects( $this->once() )
            ->method( 'save' )
            ->with( $rubber )
            ->willReturn( false );

        $result = $repo->save_with_rubbers( $fixture );

        $this->assertFalse( $result );
        $this->assertSame( [ 'START TRANSACTION', 'ROLLBACK' ], $queries );
    }

    public function test_save_with_rubbers_rolls_back_and_returns_false_when_save_players_fails(): void {
        $rubber_repo = $this->createMock( Rubber_Repository_Interface::class );
        $repo        = new Fixture_Repository( $this->wpdb, $rubber_repo );

        $fixture = Fixture_Factory::from_object( (object) [ 'id' => 123 ] );
        $rubber  = Rubber_Factory::from_object( (object) [ 'id' => 10, 'match_id' => 123 ] );
        $rubber->assign_players( [ 'home' => [ 1 => 101 ] ] );
        $this->record_dirty_rubber( $fixture, $rubber );

        $queries = [];
        $this->wpdb->method( 'query' )->willReturnCallback(
            function ( $sql ) use ( &$queries ) {
                $queries[] = $sql;
                return true;
            }
        );

        $this->wpdb->expects( $this->once() )
            ->method( 'update' )
            ->willReturn( 1 );

        $rubber_repo->expects( $this->once() )
            ->method( 'save' )
            ->willReturn( true );

        $rubber_repo->expects( $this->once() )
            ->method( 'save_players' )
            ->willReturn( false );

        $result = $repo->save_with_rubbers( $fixture );

        $this->assertFalse( $result );
        $this->assertSame( [ 'START TRANSACTION', 'ROLLBACK' ], $queries );
    }

    public function test_save_with_rubbers_rolls_back_and_returns_false_when_delete_players_fails(): void {
        $rubber_repo = $this->createMock( Rubber_Repository_Interface::class );
        $repo        = new Fixture_Repository( $this->wpdb, $rubber_repo );

        $fixture = Fixture_Factory::from_object( (object) [ 'id' => 123 ] );
        $rubber  = Rubber_Factory::from_object( (object) [ 'id' => 10, 'match_id' => 123 ] );
        $rubber->assign_players( [] );
        $this->record_dirty_rubber( $fixture, $rubber );

        $queries = [];
        $this->wpdb->method( 'query' )->willReturnCallback(
            function ( $sql ) use ( &$queries ) {
                $queries[] = $sql;
                return true;
            }
        );

        $this->wpdb->expects( $this->once() )
            ->method( 'update' )
            ->willReturn( 1 );

        $rubber_repo->expects( $this->once() )
            ->method( 'save' )
            ->willReturn( true );

        $rubber_repo->expects( $this->once() )
            ->method( 'delete_players' )
            ->with( 10 )
            ->willReturn( false );

        $result = $repo->save_with_rubbers( $fixture );

        $this->assertFalse( $result );
        $this->assertSame( [ 'START TRANSACTION', 'ROLLBACK' ], $queries );
    }

    public function test_save_with_rubbers_rolls_back_and_rethrows_on_throwable(): void {
        $rubber_repo = $this->createMock( Rubber_Repository_Interface::class );
        $repo        = new Fixture_Repository( $this->wpdb, $rubber_repo );

        $fixture = Fixture_Factory::from_object( (object) [ 'id' => 123 ] );
        $rubber  = Rubber_Factory::from_object( (object) [ 'id' => 10, 'match_id' => 123 ] );
        $this->record_dirty_rubber( $fixture, $rubber );

        $queries = [];
        $this->wpdb->method( 'query' )->willReturnCallback(
            function ( $sql ) use ( &$queries ) {
                $queries[] = $sql;
                return true;
            }
        );

        $this->wpdb->expects( $this->once() )
            ->method( 'update' )
            ->willReturn( 1 );

        $rubber_repo->expects( $this->once() )
            ->method( 'save' )
            ->willThrowException( new \RuntimeException( 'DB connection lost' ) );

        $this->expectException( \RuntimeException::class );
        $this->expectExceptionMessage( 'DB connection lost' );

        try {
            $repo->save_with_rubbers( $fixture );
        } finally {
            $this->assertSame( [ 'START TRANSACTION', 'ROLLBACK' ], $queries );
        }
    }

    public function test_save_with_rubbers_succeeds_when_rubbers_array_is_empty(): void {
        $repo    = new Fixture_Repository( $this->wpdb, null );
        $fixture = Fixture_Factory::from_object( (object) [ 'id' => 123 ] );
        $fixture->set_rubbers( [] );

        $queries = [];
        $this->wpdb->method( 'query' )->willReturnCallback(
            function ( $sql ) use ( &$queries ) {
                $queries[] = $sql;
                return true;
            }
        );

        $this->wpdb->expects( $this->once() )
            ->method( 'update' )
            ->willReturn( 1 );

        $result = $repo->save_with_rubbers( $fixture );

        $this->assertTrue( $result );
        $this->assertSame( [ 'START TRANSACTION', 'COMMIT' ], $queries );
    }

    public function test_save_treats_zero_rows_updated_as_success(): void {
        $fixture = Fixture_Factory::from_object( (object) [ 'id' => 123 ] );

        $this->wpdb->expects( $this->once() )
            ->method( 'update' )
            ->willReturn( 0 );

        $this->assertTrue( $this->repository->save( $fixture ) );
    }

    public function test_save_invalidates_only_fixture_cache_entries_after_success(): void {
        $this->seed_fixture_cache_entries( 123 );
        $fixture = Fixture_Factory::from_object( (object) [ 'id' => 123 ] );

        $this->wpdb->expects( $this->once() )
            ->method( 'update' )
            ->willReturn( 1 );

        $this->assertTrue( $this->repository->save( $fixture ) );

        $this->assert_fixture_cache_entries_invalidated( 123 );
    }

    public function test_save_with_rubbers_invalidates_fixture_cache_after_commit(): void {
        $this->seed_fixture_cache_entries( 123 );
        $rubber_repo = $this->createMock( Rubber_Repository_Interface::class );
        $repo        = new Fixture_Repository( $this->wpdb, $rubber_repo );
        $fixture     = Fixture_Factory::from_object( (object) [ 'id' => 123 ] );
        $rubber      = Rubber_Factory::from_object( (object) [ 'id' => 10, 'match_id' => 123 ] );
        $rubber->assign_players( [ 'home' => [ 1 => 101 ] ] );
        $this->record_dirty_rubber( $fixture, $rubber );
        $cache_at_commit = null;

        $this->wpdb->method( 'query' )->willReturnCallback(
            function ( $sql ) use ( &$cache_at_commit ) {
                if ( 'COMMIT' === $sql ) {
                    $cache_at_commit = $GLOBALS['wp_stubs_cache'];
                }

                return true;
            }
        );
        $this->wpdb->expects( $this->once() )->method( 'update' )->willReturn( 1 );
        $rubber_repo->expects( $this->once() )->method( 'save' )->with( $rubber )->willReturn( true );
        $rubber_repo->expects( $this->once() )
            ->method( 'save_players' )
            ->with( 10, [ 'home' => [ 1 => 101 ] ] )
            ->willReturn( true );

        $this->assertTrue( $repo->save_with_rubbers( $fixture ) );

        $this->assertSame( 'cached_fixture', $cache_at_commit['fixtures']['123'] );
        $this->assertSame( 'cached_legacy_fixture', $cache_at_commit['fixtures']['123_legacy'] );
        $this->assertSame( 'cached_match', $cache_at_commit['matches']['123'] );
        $this->assertSame( 'cached_match_alias', $cache_at_commit['match']['123'] );
        $this->assert_fixture_cache_entries_invalidated( 123 );
    }

    public function test_save_with_rubbers_invalidates_fixture_cache_after_rollback(): void {
        $this->seed_fixture_cache_entries( 123 );
        $rubber_repo = $this->createMock( Rubber_Repository_Interface::class );
        $repo        = new Fixture_Repository( $this->wpdb, $rubber_repo );
        $fixture     = Fixture_Factory::from_object( (object) [ 'id' => 123 ] );
        $rubber      = Rubber_Factory::from_object( (object) [ 'id' => 10, 'match_id' => 123 ] );
        $this->record_dirty_rubber( $fixture, $rubber );
        $cache_at_rollback = null;

        $this->wpdb->method( 'query' )->willReturnCallback(
            function ( $sql ) use ( &$cache_at_rollback ) {
                if ( 'ROLLBACK' === $sql ) {
                    $cache_at_rollback = $GLOBALS['wp_stubs_cache'];
                }

                return true;
            }
        );
        $this->wpdb->expects( $this->once() )->method( 'update' )->willReturn( 1 );
        $rubber_repo->expects( $this->once() )->method( 'save' )->with( $rubber )->willReturn( false );

        $this->assertFalse( $repo->save_with_rubbers( $fixture ) );

        $this->assertSame( 'cached_fixture', $cache_at_rollback['fixtures']['123'] );
        $this->assertSame( 'cached_legacy_fixture', $cache_at_rollback['fixtures']['123_legacy'] );
        $this->assertSame( 'cached_match', $cache_at_rollback['matches']['123'] );
        $this->assertSame( 'cached_match_alias', $cache_at_rollback['match']['123'] );
        $this->assert_fixture_cache_entries_invalidated( 123, true );
    }

    public function test_save_with_rubbers_persists_dirty_rubber_when_loaded_collection_is_null(): void {
        $rubber_repo = $this->createMock( Rubber_Repository_Interface::class );
        $repo        = new Fixture_Repository( $this->wpdb, $rubber_repo );

        $fixture = Fixture_Factory::from_object( (object) [ 'id' => 123 ] );
        $rubber  = Rubber_Factory::from_object( (object) [ 'id' => 10, 'match_id' => 123 ] );
        $rubber->assign_players( [ 'home' => [ 1 => 101 ] ] );
        $this->record_dirty_rubber( $fixture, $rubber );

        $this->assertNull( $fixture->rubbers );
        $this->assertSame( [], $fixture->get_rubbers() );

        $this->wpdb->method( 'query' )->willReturn( true );
        $this->wpdb->expects( $this->once() )->method( 'update' )->willReturn( 1 );
        $rubber_repo->expects( $this->once() )->method( 'save' )->with( $rubber )->willReturn( true );
        $rubber_repo->expects( $this->once() )
            ->method( 'save_players' )
            ->with( 10, [ 'home' => [ 1 => 101 ] ] )
            ->willReturn( true );

        $this->assertTrue( $repo->save_with_rubbers( $fixture ) );
        $this->assertSame( [], $fixture->get_dirty_rubbers() );
    }

    public function test_save_with_rubbers_does_not_persist_stale_loaded_rubbers_that_are_not_dirty(): void {
        $rubber_repo = $this->createMock( Rubber_Repository_Interface::class );
        $repo        = new Fixture_Repository( $this->wpdb, $rubber_repo );

        $fixture = Fixture_Factory::from_object( (object) [ 'id' => 123 ] );
        $stale   = Rubber_Factory::from_object( (object) [ 'id' => 10, 'match_id' => 123 ] );
        $stale->record_result( 2.0, 0.0, 1, 2, 1, [] );
        $fixture->set_rubbers( [ $stale ] );

        $this->wpdb->method( 'query' )->willReturn( true );
        $this->wpdb->expects( $this->once() )->method( 'update' )->willReturn( 1 );
        $rubber_repo->expects( $this->never() )->method( 'save' );
        $rubber_repo->expects( $this->never() )->method( 'save_players' );
        $rubber_repo->expects( $this->never() )->method( 'delete_players' );

        $this->assertTrue( $repo->save_with_rubbers( $fixture ) );
    }

    public function test_save_with_rubbers_persists_dirty_rubbers_when_fixture_update_affects_zero_rows(): void {
        $rubber_repo = $this->createMock( Rubber_Repository_Interface::class );
        $repo        = new Fixture_Repository( $this->wpdb, $rubber_repo );

        $fixture = Fixture_Factory::from_object( (object) [ 'id' => 123 ] );
        $rubber  = Rubber_Factory::from_object( (object) [ 'id' => 10, 'match_id' => 123 ] );
        $this->record_dirty_rubber( $fixture, $rubber );

        $queries = [];
        $this->wpdb->method( 'query' )->willReturnCallback(
            function ( $sql ) use ( &$queries ) {
                $queries[] = $sql;
                return true;
            }
        );
        $this->wpdb->expects( $this->once() )->method( 'update' )->willReturn( 0 );
        $rubber_repo->expects( $this->once() )->method( 'save' )->with( $rubber )->willReturn( true );
        $rubber_repo->expects( $this->once() )->method( 'delete_players' )->with( 10 )->willReturn( true );

        $this->assertTrue( $repo->save_with_rubbers( $fixture ) );
        $this->assertSame( [ 'START TRANSACTION', 'COMMIT' ], $queries );
        $this->assertSame( [], $fixture->get_dirty_rubbers() );
    }

    public function test_save_with_rubbers_invalidates_rubber_cache_on_rollback(): void {
        $GLOBALS['wp_stubs_cache_enabled']          = true;
        $GLOBALS['wp_stubs_cache']['rubbers']['10'] = 'eagerly_cached_uncommitted_state';

        $rubber_repo = $this->createMock( Rubber_Repository_Interface::class );
        $repo        = new Fixture_Repository( $this->wpdb, $rubber_repo );

        $fixture = Fixture_Factory::from_object( (object) [ 'id' => 123 ] );
        $rubber  = Rubber_Factory::from_object( (object) [ 'id' => 10, 'match_id' => 123 ] );
        $this->record_dirty_rubber( $fixture, $rubber );

        $this->wpdb->method( 'query' )->willReturn( true );
        $this->wpdb->expects( $this->once() )->method( 'update' )->willReturn( 1 );
        $rubber_repo->expects( $this->once() )->method( 'save' )->with( $rubber )->willReturn( false );

        $result = $repo->save_with_rubbers( $fixture );
        $this->assertFalse( $result );
        $this->assertArrayNotHasKey( '10', $GLOBALS['wp_stubs_cache']['rubbers'] ?? [] );
    }

    public function test_save_with_rubbers_invalidates_rubber_cache_on_throwable_rollback(): void {
        $GLOBALS['wp_stubs_cache_enabled']          = true;
        $GLOBALS['wp_stubs_cache']['rubbers']['10'] = 'eagerly_cached_uncommitted_state';

        $rubber_repo = $this->createMock( Rubber_Repository_Interface::class );
        $repo        = new Fixture_Repository( $this->wpdb, $rubber_repo );

        $fixture = Fixture_Factory::from_object( (object) [ 'id' => 123 ] );
        $rubber  = Rubber_Factory::from_object( (object) [ 'id' => 10, 'match_id' => 123 ] );
        $this->record_dirty_rubber( $fixture, $rubber );

        $this->wpdb->method( 'query' )->willReturn( true );
        $this->wpdb->expects( $this->once() )->method( 'update' )->willReturn( 1 );
        $rubber_repo->expects( $this->once() )->method( 'save' )->willThrowException( new \RuntimeException( 'DB boom' ) );

        $this->expectException( \RuntimeException::class );
        try {
            $repo->save_with_rubbers( $fixture );
        } finally {
            $this->assertArrayNotHasKey( '10', $GLOBALS['wp_stubs_cache']['rubbers'] ?? [] );
        }
    }

    private function record_dirty_rubber( Fixture $fixture, $rubber ): void {
        $fixture->record_rubber_result(
            $rubber,
            $rubber->get_home_points(),
            $rubber->get_away_points(),
            $rubber->get_winner_id() ?: null,
            $rubber->get_loser_id() ?: null,
            $rubber->get_status(),
            $rubber->get_custom(),
            $rubber->get_players()
        );
    }

    private function seed_fixture_cache_entries( int $id ): void {
        $GLOBALS['wp_stubs_cache_enabled'] = true;
        $GLOBALS['wp_stubs_cache_deleted'] = [];
        $GLOBALS['wp_stubs_cache']         = [
            'fixtures' => [
                (string) $id          => 'cached_fixture',
                $id . '_legacy'       => 'cached_legacy_fixture',
                'unrelated_fixture'   => 'keep_fixture',
            ],
            'matches'  => [
                (string) $id          => 'cached_match',
                'unrelated_match'     => 'keep_match',
            ],
            'match'    => [
                (string) $id          => 'cached_match_alias',
                'unrelated_match'     => 'keep_match_alias',
            ],
            'rubbers'  => [ 'unrelated_rubber' => 'keep_rubber' ],
        ];
    }

    private function assert_fixture_cache_entries_invalidated( int $id, bool $rubber_cache_invalidated = false ): void {
        $this->assertArrayNotHasKey( (string) $id, $GLOBALS['wp_stubs_cache']['fixtures'] );
        $this->assertArrayNotHasKey( $id . '_legacy', $GLOBALS['wp_stubs_cache']['fixtures'] );
        $this->assertArrayNotHasKey( (string) $id, $GLOBALS['wp_stubs_cache']['matches'] );
        $this->assertArrayNotHasKey( (string) $id, $GLOBALS['wp_stubs_cache']['match'] );
        $this->assertSame( 'keep_fixture', $GLOBALS['wp_stubs_cache']['fixtures']['unrelated_fixture'] );
        $this->assertSame( 'keep_match', $GLOBALS['wp_stubs_cache']['matches']['unrelated_match'] );
        $this->assertSame( 'keep_match_alias', $GLOBALS['wp_stubs_cache']['match']['unrelated_match'] );
        $this->assertSame( 'keep_rubber', $GLOBALS['wp_stubs_cache']['rubbers']['unrelated_rubber'] );

        $expected_deletions = [];
        if ( $rubber_cache_invalidated ) {
            $expected_deletions[] = [ 10, 'rubbers' ];
        }

        $expected_deletions = array_merge( $expected_deletions, [
            [ $id, 'fixtures' ],
            [ $id . '_legacy', 'fixtures' ],
            [ (string) $id, 'matches' ],
            [ (string) $id, 'match' ],
        ] );

        $this->assertSame( $expected_deletions, $GLOBALS['wp_stubs_cache_deleted'] );
    }

    private function inject_dirty_rubber( Fixture $fixture, $rubber ): void {
        $property = new \ReflectionProperty( Fixture::class, 'dirty_rubbers' );
        $id       = (int) $rubber->get_id();
        $dirty    = $property->getValue( $fixture );
        $dirty[ $id > 0 ? $id : count( $dirty ) ] = $rubber;
        $property->setValue( $fixture, $dirty );
    }
}
