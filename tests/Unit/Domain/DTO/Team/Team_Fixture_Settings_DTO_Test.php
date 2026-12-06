<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\DTO\Team;

use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\DTO\Team\Team_Fixture_Settings_DTO;
use stdClass;

class Team_Fixture_Settings_DTO_Test extends TestCase {

    public function test_construct_with_object(): void {
        $obj                     = new stdClass();
        $obj->captain_id         = 12;
        $obj->captain_name       = 'John Doe';
        $obj->captain_email      = 'john@example.com';
        $obj->captain_contact_no = '0123456789';
        $obj->match_day          = 'Monday';
        $obj->match_time         = '19:30';

        $dto = new Team_Fixture_Settings_DTO( $obj );

        $this->assertSame( 12, $dto->captain_id );
        $this->assertSame( 'John Doe', $dto->captain_name );
        $this->assertSame( 'john@example.com', $dto->captain_email );
        $this->assertSame( '0123456789', $dto->captain_contact_no );
        $this->assertSame( 'Monday', $dto->match_day );
        $this->assertSame( 0, $dto->match_day_num );
        $this->assertSame( '19:30', $dto->match_time );
    }

    public function test_construct_with_array(): void {
        $arr = [
            'captain_id'         => 15,
            'captain_name'       => 'Jane Doe',
            'captain_email'      => 'jane@example.com',
            'captain_contact_no' => '0987654321',
            'match_day'          => 'Saturday',
            'match_time'         => '14:00',
        ];

        $dto = new Team_Fixture_Settings_DTO( $arr );

        $this->assertSame( 15, $dto->captain_id );
        $this->assertSame( 'Jane Doe', $dto->captain_name );
        $this->assertSame( 'Saturday', $dto->match_day );
        $this->assertSame( 5, $dto->match_day_num );
        $this->assertSame( '14:00', $dto->match_time );
    }
}
