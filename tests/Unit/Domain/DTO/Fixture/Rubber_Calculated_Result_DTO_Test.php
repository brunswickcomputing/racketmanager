<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\DTO\Fixture;

use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\DTO\Club\Club_Role_Object_DTO;
use Racketmanager\Domain\DTO\Fixture\Rubber_Calculated_Result_DTO;
use Racketmanager\Domain\Enums\Club_Role;
use Racketmanager\Domain\Fixture\Rubber;

class Rubber_Calculated_Result_DTO_Test extends TestCase {

    public function test_rubber_calculated_result_dto_properties(): void {
        $dto = new Rubber_Calculated_Result_DTO(
            home: 3.0,
            away: 1.0,
            winner: 101,
            loser: 102
        );

        $this->assertSame( 3.0, $dto->home );
        $this->assertSame( 1.0, $dto->away );
        $this->assertSame( 101, $dto->winner );
        $this->assertSame( 102, $dto->loser );
    }

    public function test_rubber_calculate_result_returns_typed_dto(): void {
        $rubber = new Rubber();

        $points_home_win = array(
            'home'   => array( 'team' => 10, 'sets' => 2 ),
            'away'   => array( 'team' => 20, 'sets' => 0 ),
            'shared' => array( 'sets' => 0 ),
        );
        $point_rule = array(
            'forwin'             => 1,
            'forwin_split'       => 0,
            'forshare'           => 0,
            'forwalkover_rubber' => 0,
        );

        $result_home = $rubber->calculate_result( $points_home_win, $point_rule, 2 );
        $this->assertInstanceOf( Rubber_Calculated_Result_DTO::class, $result_home );
        $this->assertSame( 3.0, $result_home->home );
        $this->assertSame( 0.0, $result_home->away );
        $this->assertSame( 10, $result_home->winner );
        $this->assertSame( 20, $result_home->loser );

        $points_away_win = array(
            'home'   => array( 'team' => 10, 'sets' => 1 ),
            'away'   => array( 'team' => 20, 'sets' => 2 ),
            'shared' => array( 'sets' => 0 ),
        );
        $result_away = $rubber->calculate_result( $points_away_win, $point_rule, 3 );
        $this->assertInstanceOf( Rubber_Calculated_Result_DTO::class, $result_away );
        $this->assertSame( 1.0, $result_away->home );
        $this->assertSame( 2.0, $result_away->away );
        $this->assertSame( 20, $result_away->winner );
        $this->assertSame( 10, $result_away->loser );

        $points_tie = array(
            'home'   => array( 'team' => 10, 'sets' => 1 ),
            'away'   => array( 'team' => 20, 'sets' => 1 ),
            'shared' => array( 'sets' => 0 ),
        );
        $result_tie = $rubber->calculate_result( $points_tie, $point_rule, 2 );
        $this->assertInstanceOf( Rubber_Calculated_Result_DTO::class, $result_tie );
        $this->assertSame( 1.0, $result_tie->home );
        $this->assertSame( 1.0, $result_tie->away );
        $this->assertSame( -1, $result_tie->winner );
        $this->assertSame( -1, $result_tie->loser );
    }

    public function test_club_role_role_object_returns_typed_dto(): void {
        $sec_obj = Club_Role::MATCH_SECRETARY->role_object();
        $this->assertInstanceOf( Club_Role_Object_DTO::class, $sec_obj );
        $this->assertSame( 'Match secretary', $sec_obj->desc );
        $this->assertSame( 1, $sec_obj->limit );

        $coach_obj = Club_Role::COACH->role_object();
        $this->assertInstanceOf( Club_Role_Object_DTO::class, $coach_obj );
        $this->assertSame( 'Coach', $coach_obj->desc );
        $this->assertNull( $coach_obj->limit );

        $treasurer_obj = Club_Role::TREASURER->role_object();
        $this->assertInstanceOf( Club_Role_Object_DTO::class, $treasurer_obj );
        $this->assertSame( 'Treasurer', $treasurer_obj->desc );
        $this->assertSame( 1, $treasurer_obj->limit );
    }
}
