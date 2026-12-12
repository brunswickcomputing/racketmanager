<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Request\Tournament;

use Racketmanager\Infrastructure\Wordpress\Request\Tournament\Tournament_Request_Factory;
use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Tournament\DTO\Tournament_Request_DTO;

final class Tournament_Request_Factory_Tournament_Test extends TestCase {

    public function test_entry_events_absent_when_set_flag_not_submitted(): void {
        $dto = Tournament_Request_Factory::tournament(
            [
                'tournament_id'   => '10',
                'tournamentName'  => 'Summer Open',
            ]
        );

        $this->assertNull( $dto->entry_events );
        $update_dto = $dto->to_update_dto();
        $this->assertNull( $update_dto->entry_events );
    }

    public function test_entry_events_empty_when_set_flag_submitted_without_events(): void {
        $dto = Tournament_Request_Factory::tournament(
            [
                'tournament_id'               => '10',
                'tournamentName'              => 'Summer Open',
                'tournament_entry_events_set' => '1',
            ]
        );

        $this->assertSame( [], $dto->entry_events );
        $update_dto = $dto->to_update_dto();
        $this->assertSame( [], $update_dto->entry_events );
    }

    public function test_entry_events_parsed_as_unique_integers_when_events_submitted(): void {
        $dto = Tournament_Request_Factory::tournament(
            [
                'tournament_id'               => '10',
                'tournamentName'              => 'Summer Open',
                'tournament_entry_events_set' => '1',
                'tournament_entry_events'     => [ '101', '102', '101', 'abc', '101junk' ],
            ]
        );

        $this->assertSame( [ 101, 102, 0 ], $dto->entry_events );
        $update_dto = $dto->to_update_dto();
        $this->assertSame( [ 101, 102, 0 ], $update_dto->entry_events );
    }
}
