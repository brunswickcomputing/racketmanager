<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\Player;

use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\DTO\Player\Player_Hydration_DTO;
use Racketmanager\Domain\Player\Player;
use Racketmanager\Domain\Player\Player_Index_Util;
use stdClass;

final class Player_Index_Util_Test extends TestCase {

    public function test_group_by_initial_returns_empty_array_for_empty_input(): void {
        $this->assertSame( [], Player_Index_Util::group_by_initial( [] ) );
    }

    public function test_group_by_initial_sorts_and_groups_player_entities(): void {
        $player_b2 = new Player( new Player_Hydration_DTO( id: 1, firstname: 'Boris', surname: 'Becker' ) );
        $player_b1 = new Player( new Player_Hydration_DTO( id: 2, firstname: 'Alexander', surname: 'Becker' ) );
        $player_a  = new Player( new Player_Hydration_DTO( id: 3, firstname: 'Carlos', surname: 'Alcaraz' ) );
        $player_f  = new Player( new Player_Hydration_DTO( id: 4, firstname: 'Roger', surname: 'Federer' ) );

        $players = [ $player_f, $player_b2, $player_a, $player_b1 ];
        $grouped = Player_Index_Util::group_by_initial( $players );

        $this->assertSame( [ 'A', 'B', 'F' ], array_keys( $grouped ) );

        // Group A
        $this->assertCount( 1, $grouped['A'] );
        $this->assertSame( $player_a, $grouped['A'][0] );
        $this->assertSame( 'Alcaraz, Carlos', $grouped['A'][0]->index );

        // Group B - sorted Alexander before Boris
        $this->assertCount( 2, $grouped['B'] );
        $this->assertSame( $player_b1, $grouped['B'][0] );
        $this->assertSame( 'Becker, Alexander', $grouped['B'][0]->index );
        $this->assertSame( $player_b2, $grouped['B'][1] );
        $this->assertSame( 'Becker, Boris', $grouped['B'][1]->index );

        // Group F
        $this->assertCount( 1, $grouped['F'] );
        $this->assertSame( $player_f, $grouped['F'][0] );
        $this->assertSame( 'Federer, Roger', $grouped['F'][0]->index );
    }

    public function test_group_by_initial_handles_stdclass_records(): void {
        $row1            = new stdClass();
        $row1->firstname = 'Novak';
        $row1->surname   = 'Djokovic';

        $row2            = new stdClass();
        $row2->firstname = 'Rafael';
        $row2->surname   = 'Nadal';

        $grouped = Player_Index_Util::group_by_initial( [ $row2, $row1 ] );

        $this->assertSame( [ 'D', 'N' ], array_keys( $grouped ) );
        $this->assertSame( 'Djokovic, Novak', $grouped['D'][0]->index );
        $this->assertSame( 'Nadal, Rafael', $grouped['N'][0]->index );
    }

    public function test_group_by_initial_normalizes_lowercase_surname_initial(): void {
        $row            = new stdClass();
        $row->firstname = 'Andy';
        $row->surname   = 'murray';

        $grouped = Player_Index_Util::group_by_initial( [ $row ] );

        $this->assertArrayHasKey( 'M', $grouped );
        $this->assertSame( 'murray, Andy', $grouped['M'][0]->index );
    }
}
