<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\DTO\League;

use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\DTO\League\League_Player_Entry_DTO;
use stdClass;

class League_Player_Entry_DTO_Test extends TestCase {

    public function test_instantiation(): void {
        $dto = new League_Player_Entry_DTO( team_id: 10, league_team_id: 25 );

        $this->assertSame( 10, $dto->team_id );
        $this->assertSame( 25, $dto->league_team_id );
    }

    public function test_from_object_with_stdclass(): void {
        $data                 = new stdClass();
        $data->team_id        = 42;
        $data->league_team_id = 99;

        $dto = League_Player_Entry_DTO::from_object( $data );

        $this->assertSame( 42, $dto->team_id );
        $this->assertSame( 99, $dto->league_team_id );
    }

    public function test_from_object_with_strings(): void {
        $data                 = (object) [
            'team_id'        => '101',
            'league_team_id' => '202',
        ];

        $dto = League_Player_Entry_DTO::from_object( $data );

        $this->assertSame( 101, $dto->team_id );
        $this->assertSame( 202, $dto->league_team_id );
    }

    public function test_from_object_with_missing_fields_defaults_to_zero(): void {
        $data = new stdClass();

        $dto = League_Player_Entry_DTO::from_object( $data );

        $this->assertSame( 0, $dto->team_id );
        $this->assertSame( 0, $dto->league_team_id );
    }
}
