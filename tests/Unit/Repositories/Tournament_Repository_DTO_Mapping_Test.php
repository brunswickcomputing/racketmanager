<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Repositories;

use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\DTO\Tournament\Tournament_Information_DTO;
use Racketmanager\Domain\DTO\Tournament\Tournament_Overview_DTO;
use Racketmanager\Domain\DTO\Tournament\Tournament_Player_Event_Details_DTO;
use Racketmanager\Domain\Tournament\Tournament;
use Racketmanager\Repositories\Tournament_Repository;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;
use Racketmanager\Tests\Helpers\Tournament_Test_Factory;
use wpdb;

require_once __DIR__ . '/../../wp-stubs.php';

final class Tournament_Repository_DTO_Mapping_Test extends TestCase {
    use Manages_Wordpress_Globals;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();
    }

    protected function tearDown(): void {
        $this->restore_globals();
        parent::tearDown();
    }

    public function test_find_tournament_overview_returns_dto_when_row_found(): void {
        $wpdb         = $this->createMock( wpdb::class );
        $wpdb->prefix = 'wp_';
        $wpdb->expects( $this->once() )
            ->method( 'prepare' )
            ->willReturn( 'SELECT ...' );
        $wpdb->expects( $this->once() )
            ->method( 'get_row' )
            ->willReturn(
                (object) array(
                    'id'              => 10,
                    'tournament_name' => 'Summer Open',
                    'season'          => '2026',
                )
            );

        $repository = new Tournament_Repository( db: $wpdb, clock: new \Racketmanager\Tests\Support\Fixed_Clock( '2026-06-01 12:00:00' ) );
        $result     = $repository->find_tournament_overview( 10 );

        $this->assertInstanceOf( Tournament_Overview_DTO::class, $result );
        $this->assertSame( 10, $result->id );
        $this->assertSame( 'Summer Open', $result->name );
    }

    public function test_find_tournament_overview_returns_null_when_not_found(): void {
        $wpdb         = $this->createMock( wpdb::class );
        $wpdb->prefix = 'wp_';
        $wpdb->expects( $this->once() )
            ->method( 'prepare' )
            ->willReturn( 'SELECT ...' );
        $wpdb->expects( $this->once() )
            ->method( 'get_row' )
            ->willReturn( null );

        $repository = new Tournament_Repository( db: $wpdb, clock: new \Racketmanager\Tests\Support\Fixed_Clock( '2026-06-01 12:00:00' ) );
        $this->assertNull( $repository->find_tournament_overview( 999 ) );
    }

    public function test_find_event_details_for_player_returns_dto_when_found(): void {
        $wpdb         = $this->createMock( wpdb::class );
        $wpdb->prefix = 'wp_';
        $wpdb->expects( $this->once() )
            ->method( 'prepare' )
            ->willReturn( 'SELECT ...' );
        $wpdb->expects( $this->once() )
            ->method( 'get_row' )
            ->willReturn(
                (object) array(
                    'team_id'       => 202,
                    'partner_id'    => 303,
                    'partner_name'  => 'Bob Partner',
                    'partner_email' => 'bob@example.test',
                )
            );

        $repository = new Tournament_Repository( db: $wpdb, clock: new \Racketmanager\Tests\Support\Fixed_Clock( '2026-06-01 12:00:00' ) );
        $result     = $repository->find_event_details_for_player( 10, 5, 2026 );

        $this->assertInstanceOf( Tournament_Player_Event_Details_DTO::class, $result );
        $this->assertSame( 202, $result->team_id );
        $this->assertSame( 303, $result->partner_id );
        $this->assertSame( 'Bob Partner', $result->partner_name );
    }

    public function test_find_event_details_for_player_returns_null_when_not_found(): void {
        $wpdb         = $this->createMock( wpdb::class );
        $wpdb->prefix = 'wp_';
        $wpdb->expects( $this->once() )
            ->method( 'prepare' )
            ->willReturn( 'SELECT ...' );
        $wpdb->expects( $this->once() )
            ->method( 'get_row' )
            ->willReturn( null );

        $repository = new Tournament_Repository( db: $wpdb, clock: new \Racketmanager\Tests\Support\Fixed_Clock( '2026-06-01 12:00:00' ) );
        $this->assertNull( $repository->find_event_details_for_player( 99, 5, 2026 ) );
    }

    public function test_save_persists_tournament_information_json_without_null_keys(): void {
        $wpdb         = $this->createMock( wpdb::class );
        $wpdb->prefix = 'wp_';
        $captured_data = null;

        $wpdb->expects( $this->once() )
            ->method( 'insert' )
            ->willReturnCallback(
                function ( $table, $data ) use ( &$captured_data, $wpdb ) {
                    $captured_data   = $data;
                    $wpdb->insert_id = 123;
                    return 1;
                }
            );

        $tournament = Tournament_Test_Factory::create(
            id: null,
            name: 'Test Tournament',
            overrides: array(
                'competition_id' => 1,
                'information'    => new Tournament_Information_DTO(
                    array(
                        'entry_events' => array( 1, 2 ),
                        'parking'      => 'Gate 1',
                    )
                ),
            )
        );

        $repository = new Tournament_Repository( db: $wpdb, clock: new \Racketmanager\Tests\Support\Fixed_Clock( '2026-06-01 12:00:00' ) );
        $res = $repository->save( $tournament );

        $this->assertSame( 123, $res );
        $this->assertNotNull( $captured_data );
        $this->assertArrayHasKey( 'information', $captured_data );

        $json = $captured_data['information'];
        $this->assertIsString( $json );
        $this->assertStringContainsString( '"entry_events":[1,2]', $json );
        $this->assertStringContainsString( '"parking":"Gate 1"', $json );
        $this->assertStringNotContainsString( '"catering":null', $json );
    }
}
