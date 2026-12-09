<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Integration\Migration;

use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Racketmanager\Infrastructure\Migration\Serialized_Data_Migration_Service;
use stdClass;
use wpdb;

#[AllowMockObjectsWithoutExpectations]
final class Serialized_Data_Migration_Integration_Test extends TestCase {

    private Serialized_Data_Migration_Service $service;

    protected function setUp(): void {
        parent::setUp();
        $this->service = new Serialized_Data_Migration_Service();
    }

    public function test_migrate_value_converts_serialized_array_to_json(): void {
        $data = [
            'seasons' => [ 2024, 2025 ],
            'active'  => true,
            'name'    => 'Premier League',
        ];
        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
        $serialized = serialize( $data );

        $result = $this->service->migrate_value( $serialized );

        self::assertTrue( $result['migrated'] );
        self::assertNull( $result['error'] );
        self::assertNotNull( $result['value'] );

        $decoded = json_decode( $result['value'], true );
        self::assertSame( $data, $decoded );
    }

    public function test_migrate_value_converts_serialized_stdclass_to_json(): void {
        $object       = new stdClass();
        $object->key  = 'value';
        $object->nums = [ 1, 2, 3 ];
        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
        $serialized = serialize( $object );

        $result = $this->service->migrate_value( $serialized );

        self::assertTrue( $result['migrated'] );
        self::assertNull( $result['error'] );

        $decoded = json_decode( (string) $result['value'], true );
        self::assertSame( [ 'key' => 'value', 'nums' => [ 1, 2, 3 ] ], $decoded );
    }

    public function test_migrate_value_ignores_already_valid_json(): void {
        $json_array = '[{"court":"Court 1","matches":["123"]}]';
        $result1    = $this->service->migrate_value( $json_array );
        self::assertFalse( $result1['migrated'] );
        self::assertSame( $json_array, $result1['value'] );
        self::assertNull( $result1['error'] );

        $json_object = '{"settings":{"allow_draws":true}}';
        $result2     = $this->service->migrate_value( $json_object );
        self::assertFalse( $result2['migrated'] );
        self::assertSame( $json_object, $result2['value'] );
        self::assertNull( $result2['error'] );
    }

    public function test_migrate_value_ignores_plain_scalar_strings_and_nulls(): void {
        $plain_text = 'Match was abandoned due to bad lighting.';
        $result1    = $this->service->migrate_value( $plain_text );
        self::assertFalse( $result1['migrated'] );
        self::assertSame( $plain_text, $result1['value'] );
        self::assertNull( $result1['error'] );

        $result_null = $this->service->migrate_value( null );
        self::assertFalse( $result_null['migrated'] );
        self::assertNull( $result_null['value'] );

        $result_empty = $this->service->migrate_value( '' );
        self::assertFalse( $result_empty['migrated'] );
        self::assertNull( $result_empty['value'] );

        $result_spaces = $this->service->migrate_value( '   ' );
        self::assertFalse( $result_spaces['migrated'] );
        self::assertNull( $result_spaces['value'] );
    }

    public function test_migrate_value_handles_corrupt_serialized_payload(): void {
        // Declares 2 items but only contains 1 pair, causing unserialize to fail.
        $corrupt = 'a:2:{s:4:"test";i:1;}';
        $result  = $this->service->migrate_value( $corrupt );

        self::assertFalse( $result['migrated'] );
        self::assertNotNull( $result['error'] );
        self::assertSame( 'Failed to unserialize PHP payload', $result['error'] );
        self::assertSame( $corrupt, $result['value'] );
    }

    public function test_resolve_table_name_uses_prefix_and_wpdb_properties(): void {
        $db         = $this->createMock( wpdb::class );
        $db->prefix = 'custom_';
        $service    = new Serialized_Data_Migration_Service( $db );

        $comp_name = $service->resolve_table_name( Serialized_Data_Migration_Service::TARGET_TABLES['competitions'] );
        self::assertSame( 'custom_racketmanager_competitions', $comp_name );

        // With racketmanager property set on $db:
        $db->racketmanager = 'custom_racketmanager_leagues';
        $league_name       = $service->resolve_table_name( Serialized_Data_Migration_Service::TARGET_TABLES['leagues'] );
        self::assertSame( 'custom_racketmanager_leagues', $league_name );
    }

    public function test_find_target_table_matches_various_formats(): void {
        $db         = $this->createMock( wpdb::class );
        $db->prefix = 'wp_';
        $db->racketmanager = 'wp_racketmanager_leagues';
        $service    = new Serialized_Data_Migration_Service( $db );

        // By key
        $by_key = $service->find_target_table( 'tournaments' );
        self::assertNotNull( $by_key );
        self::assertSame( 'tournaments', $by_key['key'] );
        self::assertSame( 'wp_racketmanager_tournaments', $by_key['table_name'] );

        // By suffix
        $by_suffix = $service->find_target_table( 'racketmanager_competitions' );
        self::assertNotNull( $by_suffix );
        self::assertSame( 'competitions', $by_suffix['key'] );

        // By full table name with prefix
        $by_full = $service->find_target_table( 'wp_racketmanager_events' );
        self::assertNotNull( $by_full );
        self::assertSame( 'events', $by_full['key'] );

        // By wpdb property name
        $by_prop = $service->find_target_table( 'racketmanager' );
        self::assertNotNull( $by_prop );
        self::assertSame( 'leagues', $by_prop['key'] );

        // Unknown table returns null
        self::assertNull( $service->find_target_table( 'non_existent_table' ) );
    }

    public function test_migrate_table_skips_nonexistent_table(): void {
        $db         = $this->createMock( wpdb::class );
        $db->prefix = 'wp_';
        $db->method( 'prepare' )->willReturnCallback( static fn( $sql, ...$args ) => vsprintf( str_replace( '%s', "'%s'", (string) $sql ), $args ) );
        $db->expects( self::once() )
            ->method( 'get_var' )
            ->with( "SHOW TABLES LIKE 'wp_racketmanager_unknown'" )
            ->willReturn( null );

        $service = new Serialized_Data_Migration_Service( $db );
        $result  = $service->migrate_table( 'wp_racketmanager_unknown', [ 'settings' ] );

        self::assertTrue( $result->skipped );
        self::assertSame( 'Table does not exist', $result->message );
        self::assertSame( 0, $result->migrated_rows );
    }

    public function test_migrate_table_skips_table_without_columns(): void {
        $db         = $this->createMock( wpdb::class );
        $db->prefix = 'wp_';
        $db->method( 'prepare' )->willReturnCallback( static fn( $sql, ...$args ) => vsprintf( str_replace( '%s', "'%s'", (string) $sql ), $args ) );
        $db->expects( self::atLeastOnce() )
            ->method( 'get_var' )
            ->willReturnCallback(
                static function ( $sql ) {
                    if ( str_contains( (string) $sql, 'SHOW TABLES LIKE' ) ) {
                        return 'wp_racketmanager_test';
                    }
                    return null;
                }
            );

        $service = new Serialized_Data_Migration_Service( $db );
        $result  = $service->migrate_table( 'wp_racketmanager_test', [ 'non_existent_col' ] );

        self::assertTrue( $result->skipped );
        self::assertSame( 'No candidate columns found in table', $result->message );
    }

    public function test_migrate_table_processes_batches_and_updates_rows(): void {
        $db         = $this->createMock( wpdb::class );
        $db->prefix = 'wp_';
        $db->method( 'prepare' )->willReturnCallback( static fn( $sql, ...$args ) => vsprintf( str_replace( [ '%s', '%d' ], [ "'%s'", '%d' ], (string) $sql ), $args ) );

        $db->expects( self::atLeastOnce() )
            ->method( 'get_var' )
            ->willReturnCallback(
                static function ( $sql ) {
                    if ( str_contains( (string) $sql, 'SHOW TABLES LIKE' ) ) {
                        return 'wp_racketmanager_competitions';
                    }
                    if ( str_contains( (string) $sql, 'LIKE \'settings\'' ) ) {
                        return 'settings';
                    }
                    if ( str_contains( (string) $sql, 'LIKE \'seasons\'' ) ) {
                        return 'seasons';
                    }
                    if ( str_contains( (string) $sql, 'LIKE \'id\'' ) ) {
                        return 'id';
                    }
                    if ( str_contains( (string) $sql, 'COUNT(*)' ) ) {
                        return '2';
                    }
                    return null;
                }
            );

        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
        $serialized_settings = serialize( [ 'stage' => 'group' ] );
        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
        $serialized_seasons  = serialize( [ 2024, 2025 ] );

        $db->expects( self::once() )
            ->method( 'get_results' )
            ->willReturn(
                [
                    (object) [
                        'id'       => 1,
                        'settings' => $serialized_settings,
                        'seasons'  => $serialized_seasons,
                    ],
                ]
            );

        $db->expects( self::once() )
            ->method( 'update' )
            ->with(
                'wp_racketmanager_competitions',
                [
                    'settings' => '{"stage":"group"}',
                    'seasons'  => '[2024,2025]',
                ],
                [ 'id' => 1 ]
            )
            ->willReturn( 1 );

        $service = new Serialized_Data_Migration_Service( $db );
        $progress_calls = [];
        $result = $service->migrate_table(
            'wp_racketmanager_competitions',
            [ 'settings', 'seasons' ],
            batch_size: 10,
            dry_run: false,
            progress_callback: function ( $tbl, $scanned, $total, $migrated ) use ( &$progress_calls ) {
                $progress_calls[] = [ $tbl, $scanned, $total, $migrated ];
            }
        );

        self::assertFalse( $result->skipped );
        self::assertSame( 1, $result->scanned_rows );
        self::assertSame( 1, $result->migrated_rows );
        self::assertSame( 2, $result->migrated_fields );
        self::assertEmpty( $result->errors );
        self::assertNotEmpty( $progress_calls );
    }

    public function test_migrate_table_dry_run_does_not_call_update(): void {
        $db         = $this->createMock( wpdb::class );
        $db->prefix = 'wp_';
        $db->method( 'prepare' )->willReturnCallback( static fn( $sql, ...$args ) => vsprintf( str_replace( [ '%s', '%d' ], [ "'%s'", '%d' ], (string) $sql ), $args ) );

        $db->expects( self::atLeastOnce() )
            ->method( 'get_var' )
            ->willReturnCallback(
                static function ( $sql ) {
                    if ( str_contains( (string) $sql, 'SHOW TABLES LIKE' ) ) {
                        return 'wp_racketmanager_tournaments';
                    }
                    if ( str_contains( (string) $sql, 'LIKE \'orderofplay\'' ) ) {
                        return 'orderofplay';
                    }
                    if ( str_contains( (string) $sql, 'LIKE \'id\'' ) ) {
                        return 'id';
                    }
                    if ( str_contains( (string) $sql, 'COUNT(*)' ) ) {
                        return '1';
                    }
                    return null;
                }
            );

        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
        $serialized_order = serialize( [ [ 'court' => 'Court 1' ] ] );

        $db->expects( self::once() )
            ->method( 'get_results' )
            ->willReturn(
                [
                    (object) [
                        'id'          => 15,
                        'orderofplay' => $serialized_order,
                    ],
                ]
            );

        $db->expects( self::never() )->method( 'update' );

        $service = new Serialized_Data_Migration_Service( $db );
        $result  = $service->migrate_table(
            'wp_racketmanager_tournaments',
            [ 'orderofplay' ],
            batch_size: 10,
            dry_run: true
        );

        self::assertSame( 1, $result->scanned_rows );
        self::assertSame( 1, $result->migrated_rows );
        self::assertSame( 1, $result->migrated_fields );
        self::assertEmpty( $result->errors );
    }

    public function test_idempotency_second_run_migrates_zero_rows(): void {
        $db         = $this->createMock( wpdb::class );
        $db->prefix = 'wp_';
        $db->method( 'prepare' )->willReturnCallback( static fn( $sql, ...$args ) => vsprintf( str_replace( [ '%s', '%d' ], [ "'%s'", '%d' ], (string) $sql ), $args ) );

        $db->expects( self::atLeastOnce() )
            ->method( 'get_var' )
            ->willReturnCallback(
                static function ( $sql ) {
                    if ( str_contains( (string) $sql, 'SHOW TABLES LIKE' ) ) {
                        return 'wp_racketmanager_teams';
                    }
                    if ( str_contains( (string) $sql, 'LIKE \'roster\'' ) ) {
                        return 'roster';
                    }
                    if ( str_contains( (string) $sql, 'LIKE \'id\'' ) ) {
                        return 'id';
                    }
                    if ( str_contains( (string) $sql, 'COUNT(*)' ) ) {
                        return '1';
                    }
                    return null;
                }
            );

        // Value is ALREADY JSON (from previous migration)
        $existing_json_roster = '[{"player_id":101,"status":"active"}]';

        $db->expects( self::once() )
            ->method( 'get_results' )
            ->willReturn(
                [
                    (object) [
                        'id'     => 1,
                        'roster' => $existing_json_roster,
                    ],
                ]
            );

        $db->expects( self::never() )->method( 'update' );

        $service = new Serialized_Data_Migration_Service( $db );
        $result  = $service->migrate_table(
            'wp_racketmanager_teams',
            [ 'roster' ]
        );

        self::assertSame( 1, $result->scanned_rows );
        self::assertSame( 0, $result->migrated_rows );
        self::assertSame( 0, $result->migrated_fields );
        self::assertEmpty( $result->errors );
    }

    public function test_all_target_tables_definitions_are_registered_and_have_columns(): void {
        $expected_keys = [
            'competitions',
            'events',
            'leagues',
            'tournaments',
            'teams',
            'league_teams',
            'matches',
            'rubbers',
            'results_report',
            'invoices',
        ];

        foreach ( $expected_keys as $key ) {
            self::assertArrayHasKey( $key, Serialized_Data_Migration_Service::TARGET_TABLES );
            self::assertNotEmpty( Serialized_Data_Migration_Service::TARGET_TABLES[ $key ]['columns'] );
            self::assertNotEmpty( Serialized_Data_Migration_Service::TARGET_TABLES[ $key ]['suffix'] );
        }
    }

    public function test_migrate_all_with_filter_migrates_only_targeted_table(): void {
        $db         = $this->createMock( wpdb::class );
        $db->prefix = 'wp_';
        $db->method( 'prepare' )->willReturnCallback( static fn( $sql, ...$args ) => vsprintf( str_replace( '%s', "'%s'", (string) $sql ), $args ) );

        $db->expects( self::atLeastOnce() )
            ->method( 'get_var' )
            ->willReturnCallback(
                static function ( $sql ) {
                    if ( str_contains( (string) $sql, 'SHOW TABLES LIKE' ) ) {
                        return 'wp_racketmanager_invoices';
                    }
                    if ( str_contains( (string) $sql, 'LIKE \'details\'' ) ) {
                        return 'details';
                    }
                    if ( str_contains( (string) $sql, 'LIKE \'id\'' ) ) {
                        return 'id';
                    }
                    if ( str_contains( (string) $sql, 'COUNT(*)' ) ) {
                        return '0';
                    }
                    return null;
                }
            );

        $service = new Serialized_Data_Migration_Service( $db );
        $summary = $service->migrate_all( table_filter: 'invoices' );

        self::assertCount( 1, $summary->table_results );
        self::assertArrayHasKey( 'wp_racketmanager_invoices', $summary->table_results );
        self::assertSame( 0, $summary->total_scanned );
    }

    public function test_migrate_all_with_invalid_filter_throws_invalid_argument_exception(): void {
        $db         = $this->createMock( wpdb::class );
        $db->prefix = 'wp_';
        $service    = new Serialized_Data_Migration_Service( $db );

        $this->expectException( InvalidArgumentException::class );
        $this->expectExceptionMessage( 'Unknown target table: non_existent' );

        $service->migrate_all( table_filter: 'non_existent' );
    }

    public function test_require_wpdb_throws_logic_exception_when_no_database(): void {
        $service = new Serialized_Data_Migration_Service();
        $ref     = new \ReflectionProperty( $service, 'wpdb' );
        $ref->setValue( $service, null );

        $this->expectException( LogicException::class );
        $this->expectExceptionMessage( 'Serialized_Data_Migration_Service requires an active database connection.' );

        $service->migrate_table( 'wp_test', [ 'col' ] );
    }

    public function test_migrate_value_losslessly_extracts_private_and_protected_properties_from_serialized_objects(): void {
        // Serialized representation of an object with private and protected properties from a non-stdClass class
        $serialized_object = 'O:38:"Racketmanager\Domain\Scoring\Set_Score":4:{'
            . 's:50:"' . "\0" . 'Racketmanager\Domain\Scoring\Set_Score' . "\0" . 'home_games";i:6;'
            . 's:50:"' . "\0" . 'Racketmanager\Domain\Scoring\Set_Score' . "\0" . 'away_games";i:4;'
            . 's:53:"' . "\0" . 'Racketmanager\Domain\Scoring\Set_Score' . "\0" . 'home_tiebreak";N;'
            . 's:53:"' . "\0" . 'Racketmanager\Domain\Scoring\Set_Score' . "\0" . 'away_tiebreak";N;'
            . '}';

        // Test raw serialized object directly:
        $result = $this->service->migrate_value( $serialized_object );

        self::assertTrue( $result['migrated'] );
        self::assertNull( $result['error'] );
        self::assertNotNull( $result['value'] );

        $decoded = json_decode( $result['value'], true );
        self::assertIsArray( $decoded );
        self::assertSame( 6, $decoded['home_games'] );
        self::assertSame( 4, $decoded['away_games'] );
        self::assertNull( $decoded['home_tiebreak'] );
        self::assertNull( $decoded['away_tiebreak'] );
        self::assertArrayNotHasKey( '__PHP_Incomplete_Class_Name', $decoded );

        // Ensure Json_Column can decode the migrated JSON output identically:
        $hydrated = \Racketmanager\Domain\Shared\Json_Column::decode( $result['value'] );
        self::assertSame( $decoded, $hydrated );
    }

    public function test_migrate_value_repairs_malformed_string_lengths_from_emoji_and_charset_issues(): void {
        // Broken byte length: s:63: declares 63 bytes, but string has only 60 bytes because of charset conversion
        $malformed = 'a:3:{s:4:"away";s:0:"";s:4:"home";s:63:"Some excellent tennis played today. Thank you David Lloyd. ?";s:6:"result";s:0:"";}';

        $result = $this->service->migrate_value( $malformed );

        self::assertTrue( $result['migrated'] );
        self::assertNull( $result['error'] );
        self::assertNotNull( $result['value'] );

        $decoded = json_decode( $result['value'], true );
        self::assertIsArray( $decoded );
        self::assertSame( 'Some excellent tennis played today. Thank you David Lloyd. ?', $decoded['home'] );
        self::assertSame( '', $decoded['away'] );
        self::assertSame( '', $decoded['result'] );
    }

    public function test_migrate_value_preserves_unicode_and_accented_characters(): void {
        $data = [
            'club_name' => 'St. Jérôme Lawn Tennis & Padel Club',
            'player'    => 'René François Müller',
            'notes'     => 'Match played at 20°C with 🎾 and é, è, ê, î, ô, ü.',
        ];
        $serialized = serialize( $data );

        $result = $this->service->migrate_value( $serialized );
        self::assertTrue( $result['migrated'] );
        self::assertNull( $result['error'] );

        $decoded = json_decode( (string) $result['value'], true );
        self::assertSame( $data, $decoded );
    }

    public function test_migrate_table_tracks_update_failures_correctly_without_counting_them_as_migrated(): void {
        $db         = $this->createMock( wpdb::class );
        $db->prefix = 'wp_';
        $db->method( 'prepare' )->willReturnCallback( static fn( $sql, ...$args ) => vsprintf( str_replace( [ '%s', '%d' ], [ "'%s'", '%d' ], (string) $sql ), $args ) );

        $db->expects( self::atLeastOnce() )
            ->method( 'get_var' )
            ->willReturnCallback(
                static function ( $sql ) {
                    if ( str_contains( (string) $sql, 'SHOW TABLES LIKE' ) ) {
                        return 'wp_racketmanager_matches';
                    }
                    if ( str_contains( (string) $sql, 'LIKE \'comments\'' ) ) {
                        return 'comments';
                    }
                    if ( str_contains( (string) $sql, 'LIKE \'id\'' ) ) {
                        return 'id';
                    }
                    if ( str_contains( (string) $sql, 'COUNT(*)' ) ) {
                        return '1';
                    }
                    return null;
                }
            );

        $serialized = serialize( [ 'home' => 'Good game' ] );
        $db->expects( self::once() )
            ->method( 'get_results' )
            ->willReturn(
                [
                    (object) [
                        'id'       => 100,
                        'comments' => $serialized,
                    ],
                ]
            );

        $db->last_error = 'Deadlock found when trying to get lock';
        $db->expects( self::once() )
            ->method( 'update' )
            ->willReturn( false ); // Update fails

        $service = new Serialized_Data_Migration_Service( $db );
        $result  = $service->migrate_table(
            'wp_racketmanager_matches',
            [ 'comments' ],
            dry_run: false
        );

        self::assertSame( 1, $result->scanned_rows );
        self::assertSame( 0, $result->migrated_rows, 'Failed updates must not increment migrated_rows' );
        self::assertSame( 0, $result->migrated_fields, 'Failed updates must not increment migrated_fields' );
        self::assertCount( 1, $result->errors );
        self::assertStringContainsString( 'Deadlock found', $result->errors[0] );
    }

    public function test_migrate_table_multi_batch_pagination_advances_last_id(): void {
        $db         = $this->createMock( wpdb::class );
        $db->prefix = 'wp_';
        $db->method( 'prepare' )->willReturnCallback( static fn( $sql, ...$args ) => vsprintf( str_replace( [ '%s', '%d' ], [ "'%s'", '%d' ], (string) $sql ), $args ) );

        $db->expects( self::atLeastOnce() )
            ->method( 'get_var' )
            ->willReturnCallback(
                static function ( $sql ) {
                    if ( str_contains( (string) $sql, 'SHOW TABLES LIKE' ) ) {
                        return 'wp_racketmanager_rubbers';
                    }
                    if ( str_contains( (string) $sql, 'LIKE \'custom\'' ) ) {
                        return 'custom';
                    }
                    if ( str_contains( (string) $sql, 'LIKE \'id\'' ) ) {
                        return 'id';
                    }
                    if ( str_contains( (string) $sql, 'COUNT(*)' ) ) {
                        return '4';
                    }
                    return null;
                }
            );

        $captured_queries = [];
        $db->expects( self::exactly( 3 ) )
            ->method( 'get_results' )
            ->willReturnCallback(
                static function ( $sql ) use ( &$captured_queries ) {
                    $captured_queries[] = $sql;
                    if ( str_contains( (string) $sql, 'WHERE `id` > 0' ) ) {
                        return [
                            (object) [ 'id' => 10, 'custom' => serialize( [ 'stat' => 1 ] ) ],
                            (object) [ 'id' => 20, 'custom' => serialize( [ 'stat' => 2 ] ) ],
                        ];
                    }
                    if ( str_contains( (string) $sql, 'WHERE `id` > 20' ) ) {
                        return [
                            (object) [ 'id' => 30, 'custom' => serialize( [ 'stat' => 3 ] ) ],
                            (object) [ 'id' => 40, 'custom' => serialize( [ 'stat' => 4 ] ) ],
                        ];
                    }
                    return [];
                }
            );

        $db->expects( self::exactly( 4 ) )
            ->method( 'update' )
            ->willReturn( 1 );

        $service = new Serialized_Data_Migration_Service( $db );
        $result  = $service->migrate_table(
            'wp_racketmanager_rubbers',
            [ 'custom' ],
            batch_size: 2
        );

        self::assertSame( 4, $result->scanned_rows );
        self::assertSame( 4, $result->migrated_rows );
        self::assertSame( 4, $result->migrated_fields );
        self::assertEmpty( $result->errors );
        self::assertCount( 3, $captured_queries );
        self::assertStringContainsString( 'WHERE `id` > 0', $captured_queries[0] );
        self::assertStringContainsString( 'WHERE `id` > 20', $captured_queries[1] );
        self::assertStringContainsString( 'WHERE `id` > 40', $captured_queries[2] );
    }

    public function test_table_driven_migration_across_all_target_tables(): void {
        foreach ( Serialized_Data_Migration_Service::TARGET_TABLES as $key => $table_def ) {
            $db         = $this->createMock( wpdb::class );
            $db->prefix = 'wp_';
            $db->racketmanager = 'wp_racketmanager_leagues';
            $db->method( 'prepare' )->willReturnCallback( static fn( $sql, ...$args ) => vsprintf( str_replace( [ '%s', '%d' ], [ "'%s'", '%d' ], (string) $sql ), $args ) );

            $service    = new Serialized_Data_Migration_Service( $db );
            $table_name = $service->resolve_table_name( $table_def );
            $cols       = $table_def['columns'];

            $db->expects( self::atLeastOnce() )
                ->method( 'get_var' )
                ->willReturnCallback(
                    static function ( $sql ) use ( $table_name, $cols ) {
                        if ( str_contains( (string) $sql, 'SHOW TABLES LIKE' ) ) {
                            return $table_name;
                        }
                        foreach ( $cols as $col ) {
                            if ( str_contains( (string) $sql, "LIKE '$col'" ) ) {
                                return $col;
                            }
                        }
                        if ( str_contains( (string) $sql, 'LIKE \'id\'' ) ) {
                            return 'id';
                        }
                        if ( str_contains( (string) $sql, 'COUNT(*)' ) ) {
                            return '1';
                        }
                        return null;
                    }
                );

            $row_data = [ 'id' => 1 ];
            $expected_update = [];
            foreach ( $cols as $col ) {
                $row_data[ $col ]        = serialize( [ 'table_key' => $key, 'col' => $col ] );
                $expected_update[ $col ] = wp_json_encode( [ 'table_key' => $key, 'col' => $col ] );
            }

            $db->expects( self::once() )
                ->method( 'get_results' )
                ->willReturn( [ (object) $row_data ] );

            $db->expects( self::once() )
                ->method( 'update' )
                ->with( $table_name, $expected_update, [ 'id' => 1 ] )
                ->willReturn( 1 );

            $result = $service->migrate_table( $table_name, $cols, batch_size: 10 );

            self::assertFalse( $result->skipped, "Table {$table_name} should not be skipped" );
            self::assertSame( 1, $result->scanned_rows );
            self::assertSame( 1, $result->migrated_rows );
            self::assertSame( count( $cols ), $result->migrated_fields );
            self::assertEmpty( $result->errors );
        }
    }

    public function test_migrate_value_handles_recursive_object_references_safely_without_oom(): void {
        // Self-referential stdClass object: O:8:"stdClass":1:{s:1:"a";r:1;}
        $recursive_object = 'O:8:"stdClass":1:{s:1:"a";r:1;}';

        $result = $this->service->migrate_value( $recursive_object );

        self::assertFalse( $result['migrated'] );
        self::assertNotNull( $result['error'] );
        self::assertSame( 'Recursive object reference detected', $result['error'] );
        self::assertSame( $recursive_object, $result['value'] );
    }

    public function test_migrate_value_handles_recursive_array_references_safely(): void {
        // Self-referential array: a:1:{s:4:"self";a:1:{s:4:"self";R:2;}}
        $recursive_array = 'a:1:{s:4:"self";a:1:{s:4:"self";R:2;}}';

        $result = $this->service->migrate_value( $recursive_array );

        self::assertFalse( $result['migrated'] );
        self::assertNotNull( $result['error'] );
        self::assertSame( 'Recursive array reference detected', $result['error'] );
        self::assertSame( $recursive_array, $result['value'] );
    }

    public function test_migrate_value_rejects_property_name_collisions_losslessly(): void {
        // Class hierarchy where private property in parent and protected/public property in child have identical name 'x':
        // \0B\0x and \0*\0x both clean to 'x'
        $colliding_object = 'O:1:"B":2:{s:4:"' . "\0" . 'B' . "\0" . 'x";i:1;s:4:"' . "\0" . '*' . "\0" . 'x";i:2;}';

        $result = $this->service->migrate_value( $colliding_object );

        self::assertFalse( $result['migrated'] );
        self::assertNotNull( $result['error'] );
        self::assertSame( 'Property name collision detected for key: x', $result['error'] );
        self::assertSame( $colliding_object, $result['value'] );
    }

    public function test_migrate_value_preserves_cycle_guard_named_array_keys_without_data_loss(): void {
        $data = [
            '__rm_cycle_guard__' => 'keep_this_value',
            'nested'             => [
                '__rm_cycle_guard__' => 42,
                'title'              => 'Spring Tournament',
            ],
            'status'             => 'active',
        ];
        $serialized = serialize( $data );

        $result = $this->service->migrate_value( $serialized );

        self::assertTrue( $result['migrated'] );
        self::assertNull( $result['error'] );
        self::assertSame( wp_json_encode( $data ), $result['value'] );

        $decoded_json = json_decode( $result['value'], true );
        self::assertIsArray( $decoded_json );
        self::assertSame( 'keep_this_value', $decoded_json['__rm_cycle_guard__'] );
        self::assertSame( 42, $decoded_json['nested']['__rm_cycle_guard__'] );
        self::assertSame( 'Spring Tournament', $decoded_json['nested']['title'] );
        self::assertSame( 'active', $decoded_json['status'] );
    }

    public function test_normalize_decoded_data_handles_guard_key_collision_safely(): void {
        $custom_guard_key = '__rm_cycle_guard_custom_test__';
        $data             = [
            $custom_guard_key => 'existing_user_value',
            'item'            => 'val',
        ];

        $this->expectException( \RuntimeException::class );
        $this->expectExceptionMessage( 'Guard key collision detected for key: ' . $custom_guard_key );

        Serialized_Data_Migration_Service::normalize_decoded_data(
            $data,
            null,
            0,
            $custom_guard_key,
            new \stdClass()
        );
    }

    public function test_migrate_value_handles_object_containing_recursive_array_safely(): void {
        // Serialized object containing a recursive array
        // O:8:"stdClass":1:{s:3:"sub";a:1:{s:4:"self";R:2;}}
        $obj_with_rec_arr = 'O:8:"stdClass":1:{s:3:"sub";a:1:{s:4:"self";R:2;}}';

        $result = $this->service->migrate_value( $obj_with_rec_arr );

        self::assertFalse( $result['migrated'] );
        self::assertNotNull( $result['error'] );
        self::assertSame( 'Recursive array reference detected', $result['error'] );
        self::assertSame( $obj_with_rec_arr, $result['value'] );
    }

    public function test_migrate_value_reports_unsupported_serialized_formats_as_errors(): void {
        // C: custom serialization format
        $custom_serialized = 'C:9:"CustomSer":5:{hello}';
        $result_c          = $this->service->migrate_value( $custom_serialized );

        self::assertFalse( $result_c['migrated'] );
        self::assertNotNull( $result_c['error'] );
        self::assertSame( 'Unsupported serialized format: C:', $result_c['error'] );
        self::assertSame( $custom_serialized, $result_c['value'] );

        // E: PHP enum serialization format
        $enum_serialized = 'E:11:"Suit:Hearts";';
        $result_e        = $this->service->migrate_value( $enum_serialized );

        self::assertFalse( $result_e['migrated'] );
        self::assertNotNull( $result_e['error'] );
        self::assertSame( 'Unsupported serialized format: E:', $result_e['error'] );
        self::assertSame( $enum_serialized, $result_e['value'] );
    }

    public function test_is_serialized_string_handles_valid_and_invalid_inputs(): void {
        // Null sentinel
        self::assertTrue( Serialized_Data_Migration_Service::is_serialized_string( 'N;' ) );

        // Short length / invalid delimiter
        self::assertFalse( Serialized_Data_Migration_Service::is_serialized_string( 'N' ) );
        self::assertFalse( Serialized_Data_Migration_Service::is_serialized_string( 'N;x' ) );
        self::assertFalse( Serialized_Data_Migration_Service::is_serialized_string( 'foo;' ) );
        self::assertFalse( Serialized_Data_Migration_Service::is_serialized_string( 'a-1:{};' ) );

        // Invalid trailing characters (neither ; nor })
        self::assertFalse( Serialized_Data_Migration_Service::is_serialized_string( 's:4:"test":' ) );
        self::assertFalse( Serialized_Data_Migration_Service::is_serialized_string( 'a:0:{}x' ) );

        // String token type.
        self::assertTrue( Serialized_Data_Migration_Service::is_serialized_string( 's:4:"test";' ) );
        self::assertFalse( Serialized_Data_Migration_Service::is_serialized_string( 's:4:test;' ) );
        self::assertFalse( Serialized_Data_Migration_Service::is_serialized_string( 's:abc:"test";' ) );

        // Structure token types: array, object, enum, custom.
        self::assertTrue( Serialized_Data_Migration_Service::is_serialized_string( 'a:1:{i:0;s:1:"a";}' ) );
        self::assertTrue( Serialized_Data_Migration_Service::is_serialized_string( 'O:8:"stdClass":0:{}' ) );
        self::assertTrue( Serialized_Data_Migration_Service::is_serialized_string( 'E:11:"Suit:Hearts";' ) );
        self::assertTrue( Serialized_Data_Migration_Service::is_serialized_string( 'C:9:"CustomSer":5:{hello}' ) );
        self::assertFalse( Serialized_Data_Migration_Service::is_serialized_string( 'a:abc:{}' ) );

        // Scalar token types: boolean, integer, double.
        self::assertTrue( Serialized_Data_Migration_Service::is_serialized_string( 'b:1;' ) );
        self::assertTrue( Serialized_Data_Migration_Service::is_serialized_string( 'b:0;' ) );
        self::assertTrue( Serialized_Data_Migration_Service::is_serialized_string( 'i:123;' ) );
        self::assertTrue( Serialized_Data_Migration_Service::is_serialized_string( 'i:-456;' ) );
        self::assertTrue( Serialized_Data_Migration_Service::is_serialized_string( 'd:3.14;' ) );
        self::assertTrue( Serialized_Data_Migration_Service::is_serialized_string( 'd:1.2E+3;' ) );
        self::assertFalse( Serialized_Data_Migration_Service::is_serialized_string( 'b:invalid;' ) );
        self::assertFalse( Serialized_Data_Migration_Service::is_serialized_string( 'i:abc;' ) );
        self::assertFalse( Serialized_Data_Migration_Service::is_serialized_string( 'd:abc;' ) );

        // Unsupported tokens
        self::assertFalse( Serialized_Data_Migration_Service::is_serialized_string( 'x:1;' ) );
        self::assertFalse( Serialized_Data_Migration_Service::is_serialized_string( 'z:123;' ) );
    }
}
