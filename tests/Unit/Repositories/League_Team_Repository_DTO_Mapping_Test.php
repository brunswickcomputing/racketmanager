<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Repositories;

use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\DTO\League\League_Player_Entry_DTO;
use Racketmanager\Repositories\League_Team_Repository;
use stdClass;
use wpdb;

class League_Team_Repository_DTO_Mapping_Test extends TestCase {

    public function test_player_already_entered_league_returns_null_when_no_row(): void {
        $wpdb = $this->createStub( wpdb::class );
        $wpdb->prefix = 'wp_';
        $wpdb->method( 'prepare' )->willReturn( 'SELECT query' );
        $wpdb->method( 'get_row' )->willReturn( null );

        $repo = new League_Team_Repository( $wpdb );

        $result = $repo->player_already_entered_league( 1, 2, 2026 );
        $this->assertNull( $result );
    }

    public function test_player_already_entered_league_returns_typed_dto(): void {
        $row                 = new stdClass();
        $row->team_id        = 100;
        $row->league_team_id = 500;

        $wpdb = $this->createStub( wpdb::class );
        $wpdb->prefix = 'wp_';
        $wpdb->method( 'prepare' )->willReturn( 'SELECT query' );
        $wpdb->method( 'get_row' )->willReturn( $row );

        $repo = new League_Team_Repository( $wpdb );

        $result = $repo->player_already_entered_league( 1, 2, 2026 );
        $this->assertInstanceOf( League_Player_Entry_DTO::class, $result );
        $this->assertSame( 100, $result->team_id );
        $this->assertSame( 500, $result->league_team_id );
    }
}
