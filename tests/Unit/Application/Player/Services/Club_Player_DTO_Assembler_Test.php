<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Application\Player\Services;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Player\Services\Club_Player_DTO_Assembler;
use Racketmanager\Domain\Club\Club;
use Racketmanager\Domain\Club\Club_Player;
use Racketmanager\Domain\DTO\Club\Club_Hydration_DTO;
use Racketmanager\Domain\DTO\Club\Club_Player_DTO;
use Racketmanager\Domain\DTO\Club\Club_Player_Hydration_DTO;
use Racketmanager\Domain\DTO\Player\Player_Hydration_DTO;
use Racketmanager\Domain\Player\Player;
use Racketmanager\Repositories\Interfaces\Club_Repository_Interface;
use Racketmanager\Repositories\Interfaces\Player_Repository_Interface;

#[AllowMockObjectsWithoutExpectations]
final class Club_Player_DTO_Assembler_Test extends TestCase {
    private $player_repository;
    private $club_repository;
    private Club_Player_DTO_Assembler $assembler;

    protected function setUp(): void {
        parent::setUp();
        $this->player_repository = $this->createMock( Player_Repository_Interface::class );
        $this->club_repository   = $this->createMock( Club_Repository_Interface::class );
        $this->assembler         = new Club_Player_DTO_Assembler( $this->player_repository, $this->club_repository );
    }

    public function test_assemble_maps_requester_approver_and_remover_to_their_own_fields(): void {
        $registration = $this->registration( requested_user: 401, created_user: 403, removed_user: 402 );
        $players      = [
            301 => $this->player( 301, 'John Doe' ),
            401 => $this->player( 401, 'Requester User' ),
            402 => $this->player( 402, 'Remover User' ),
            403 => $this->player( 403, 'Approver User' ),
        ];
        $this->player_repository->method( 'find' )->willReturnCallback( fn ( $id ) => $players[ $id ] ?? null );
        $this->club_repository->method( 'find_by_id' )->willReturn( $this->club( 201 ) );

        $dto = $this->assembler->assemble( $registration );

        $this->assertInstanceOf( Club_Player_DTO::class, $dto );
        $this->assertSame( 301, $dto->user_id );
        $this->assertSame( 201, $dto->club_id );
        $this->assertSame( 501, $dto->registration_id );
        $this->assertSame( 401, $dto->registered_by_user_id );
        $this->assertSame( 403, $dto->approved_by_user_id );
        $this->assertSame( 402, $dto->removed_by_user_id );
        $this->assertSame( 'Requester User', $dto->registered_by_user );
        $this->assertSame( 'Approver User', $dto->approved_by_user );
        $this->assertSame( 'Remover User', $dto->removed_by_user );
    }

    public function test_assemble_leaves_user_names_null_when_no_users_recorded(): void {
        $registration = $this->registration();
        $this->player_repository->expects( $this->once() )
            ->method( 'find' )
            ->with( 301 )
            ->willReturn( $this->player( 301, 'John Doe' ) );
        $this->club_repository->method( 'find_by_id' )->willReturn( $this->club( 201 ) );

        $dto = $this->assembler->assemble( $registration );

        $this->assertInstanceOf( Club_Player_DTO::class, $dto );
        $this->assertNull( $dto->registered_by_user );
        $this->assertNull( $dto->approved_by_user );
        $this->assertNull( $dto->removed_by_user );
    }

    public function test_assemble_returns_null_when_player_missing(): void {
        $this->player_repository->method( 'find' )->willReturn( null );
        $this->club_repository->method( 'find_by_id' )->willReturn( $this->club( 201 ) );

        $this->assertNull( $this->assembler->assemble( $this->registration() ) );
    }

    public function test_assemble_returns_null_when_club_missing(): void {
        $this->player_repository->method( 'find' )->willReturn( $this->player( 301, 'John Doe' ) );
        $this->club_repository->method( 'find_by_id' )->willReturn( null );

        $this->assertNull( $this->assembler->assemble( $this->registration() ) );
    }

    private function registration( ?int $requested_user = null, ?int $created_user = null, ?int $removed_user = null ): Club_Player {
        return new Club_Player( new Club_Player_Hydration_DTO(
            id: 501,
            player_id: 301,
            club_id: 201,
            requested_user: $requested_user,
            created_user: $created_user,
            removed_user: $removed_user,
        ) );
    }

    private function player( int $id, string $display_name ): Player {
        return new Player( new Player_Hydration_DTO( id: $id, display_name: $display_name ) );
    }

    private function club( int $id ): Club {
        return new Club( new Club_Hydration_DTO( id: $id, name: 'Westcliff Lawn', shortcode: 'WLT' ) );
    }
}
