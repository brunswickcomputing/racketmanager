<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\DTO\Competition;

use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\DTO\Competition\Event_Config_DTO;
use Racketmanager\Tests\Helpers\Competition_Test_Factory;
use stdClass;

class Event_Config_DTO_Test extends TestCase {

    public function test_instantiation(): void {
        $dto = new Event_Config_DTO(
            name: 'Singles Open',
            type: 'singles',
            age_limit: '18+',
            age_offset: '2',
            scoring: 'standard',
            num_sets: 3,
            num_rubbers: 4,
            reverse_rubbers: 1,
            match_days_allowed: [ 'Monday' => 1, 'Tuesday' => 0 ],
            offset: 5,
            primary_league: 12
        );

        $this->assertSame( 'Singles Open', $dto->name );
        $this->assertSame( 'singles', $dto->type );
        $this->assertSame( '18+', $dto->age_limit );
        $this->assertSame( '2', $dto->age_offset );
        $this->assertSame( 'standard', $dto->scoring );
        $this->assertSame( 3, $dto->num_sets );
        $this->assertSame( 4, $dto->num_rubbers );
        $this->assertSame( 1, $dto->reverse_rubbers );
        $this->assertSame( [ 'Monday' => 1, 'Tuesday' => 0 ], $dto->match_days_allowed );
        $this->assertSame( 5, $dto->offset );
        $this->assertSame( 12, $dto->primary_league );
    }

    public function test_from_with_self_returns_same_instance(): void {
        $dto = new Event_Config_DTO( name: 'Test' );
        $this->assertSame( $dto, Event_Config_DTO::from( $dto ) );
    }

    public function test_from_with_array(): void {
        $data = [
            'name'               => 'Doubles Championship',
            'type'               => 'doubles',
            'age_limit'          => 'open',
            'num_sets'           => '5',
            'num_rubbers'        => '6',
            'reverse_rubbers'    => '0',
            'match_days_allowed' => [ 'Saturday' => 1 ],
            'offset'             => '10',
            'primary_league'     => '99',
        ];

        $dto = Event_Config_DTO::from( $data );

        $this->assertSame( 'Doubles Championship', $dto->name );
        $this->assertSame( 'doubles', $dto->type );
        $this->assertSame( 'open', $dto->age_limit );
        $this->assertSame( 5, $dto->num_sets );
        $this->assertSame( 6, $dto->num_rubbers );
        $this->assertSame( '0', $dto->reverse_rubbers );
        $this->assertSame( [ 'Saturday' => 1 ], $dto->match_days_allowed );
        $this->assertSame( '10', $dto->offset );
        $this->assertSame( 99, $dto->primary_league );
    }

    public function test_from_with_stdclass(): void {
        $data                 = new stdClass();
        $data->name           = 'Junior Trophy';
        $data->scoring        = 'fast4';
        $data->num_sets       = 2;
        $data->primary_league = 45;

        $dto = Event_Config_DTO::from( $data );

        $this->assertSame( 'Junior Trophy', $dto->name );
        $this->assertSame( 'fast4', $dto->scoring );
        $this->assertSame( 2, $dto->num_sets );
        $this->assertSame( 45, $dto->primary_league );
        $this->assertNull( $dto->type );
    }

    public function test_event_update_configuration_accepts_event_config_dto_directly(): void {
        $competition = Competition_Test_Factory::create( 1, 'Championship' );
        $event       = new Event();
        $event->set_competition( $competition );

        $dto = new Event_Config_DTO(
            name: 'Updated Event Name',
            type: 'singles',
            age_limit: 'under18',
            scoring: 'pro',
            num_sets: 3,
            primary_league: 10
        );

        $updated = $event->update_configuration( $dto );

        $this->assertTrue( $updated );
        $this->assertSame( 'Updated Event Name', $event->name );
        $this->assertSame( 'singles', $event->type );
        $this->assertSame( 'under18', $event->age_limit );
        $this->assertSame( 'pro', $event->scoring );
        $this->assertSame( 3, $event->num_sets );
        $this->assertSame( 10, $event->primary_league );
    }
}
