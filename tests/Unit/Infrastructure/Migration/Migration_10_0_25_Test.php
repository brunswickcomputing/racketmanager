<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Migration;

use LogicException;
use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Club\Ports\Club_Role_Service_Interface;
use Racketmanager\Domain\Club\Club_Role;
use Racketmanager\Domain\DTO\Club\Club_Role_Hydration_DTO;
use Racketmanager\Infrastructure\Migration\Checked_Database;
use Racketmanager\Infrastructure\Migration\Versions\Migration_10_0_25;
use wpdb;

final class Migration_10_0_25_Test extends TestCase {
    private function db( array $rows, array &$queries ): wpdb {
        $db             = $this->createStub( wpdb::class );
        $db->prefix     = 'wp_';
        $db->last_error = '';
        $db->method( 'query' )->willReturnCallback(
            static function ( string $sql ) use ( &$queries ) {
                $queries[] = $sql;
                return true;
            }
        );
        $db->method( 'get_results' )->willReturn( $rows );
        return $db;
    }

    public function test_casts_string_ids_and_handles_missing_secretary(): void {
        $with    = (object) array( 'id' => '3', 'matchsecretary' => '7' );
        $without = (object) array( 'id' => '4', 'matchsecretary' => null );
        $role    = new Club_Role( new Club_Role_Hydration_DTO( id: 9, user_id: 7, club_id: 3, role_id: 1 ) );
        $service = $this->createMock( Club_Role_Service_Interface::class );
        $service->expects( $this->once() )->method( 'set_club_role' )->with( 3, 1, 7 )->willReturn( $role );
        $queries = array();
        $calls   = 0;
        $m       = new Migration_10_0_25(
            new Checked_Database( $this->db( array( $with, $without ), $queries ) ),
            static function () use ( $service, &$calls ) {
                ++$calls;
                return $service;
            }
        );
        $m->up();
        $log = $m->drain_log();
        $this->assertSame( 'starting 10.0.25 upgrade', $log[0] );
        $this->assertSame( 'Club 3 match secretary role set to 7', $log[1] );
        $this->assertSame( 'Club 4 match secretary role not set', $log[2] );
        $this->assertStringContainsString( 'CREATE TABLE wp_racketmanager_club_roles', $queries[0] );
        $this->assertStringContainsString( 'DROP `matchsecretary`', $queries[1] );
        $this->assertSame( 1, $calls );
    }

    public function test_factory_not_invoked_without_clubs(): void {
        $queries = array();
        $calls   = 0;
        $m       = new Migration_10_0_25(
            new Checked_Database( $this->db( array(), $queries ) ),
            static function () use ( &$calls ) {
                ++$calls;
                throw new LogicException( 'unused' );
            }
        );
        $m->up();
        $this->assertSame( 0, $calls );
        $this->assertCount( 2, $queries );
    }
}
