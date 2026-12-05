<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\Entities;

use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Player\Player;
use Racketmanager\Domain\Team\Team;
use Racketmanager\Domain\Value_Objects\Player_Id;
use Racketmanager\Domain\Value_Objects\Team_Id;

final class Entity_Value_Object_Accessors_Test extends TestCase {
    public function test_player_returns_typed_player_id_value_object(): void {
        $player = new Player();
        $this->assertNull( $player->player_id() );

        $reflection = new \ReflectionClass( $player );
        $property   = $reflection->getProperty( 'id' );
        $property->setValue( $player, 42 );

        $playerId = $player->player_id();
        $this->assertInstanceOf( Player_Id::class, $playerId );
        $this->assertSame( 42, $playerId->value() );
    }

    public function test_team_returns_typed_team_id_value_object(): void {
        $team = new Team();
        $this->assertNull( $team->team_id() );

        $reflection = new \ReflectionClass( $team );
        $property   = $reflection->getProperty( 'id' );
        $property->setValue( $team, 108 );

        $teamId = $team->team_id();
        $this->assertInstanceOf( Team_Id::class, $teamId );
        $this->assertSame( 108, $teamId->value() );
    }
}
