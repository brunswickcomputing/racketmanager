<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Services;

use Racketmanager\Services\Competition\Event_Query_Service;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\DTO\Team\Team_Details_DTO;
use Racketmanager\Repositories\Club_Repository;
use Racketmanager\Repositories\Event_Repository;
use Racketmanager\Repositories\Interfaces\Fixture_Repository_Interface;
use Racketmanager\Repositories\Team_Repository;
use Racketmanager\Services\Player_Service;
use Racketmanager\Services\Team_Service;

require_once __DIR__ . '/../../wp-stubs.php';

#[AllowMockObjectsWithoutExpectations]
final class Team_Service_Derive_Team_Details_Test extends TestCase {

    private function service(): Team_Service {
        return new Team_Service(
            $this->createMock( Team_Repository::class ),
            $this->createMock( Club_Repository::class ),
            $this->createMock( Event_Repository::class ),
            $this->createMock( Player_Service::class ),
            $this->createMock( Fixture_Repository_Interface::class ),
            $this->createStub( Event_Query_Service::class )
        );
    }

    public function test_rank_reference_derives_team_named_by_rank(): void {
        $details = $this->service()->derive_team_details( '3_rank' );

        self::assertInstanceOf( Team_Details_DTO::class, $details );
        self::assertSame( 'Team rank 3', $details->team->get_name() );
        self::assertNull( $details->team->get_id() );
    }

    public function test_winner_reference_derives_winner_of_round_and_match_number(): void {
        $details = $this->service()->derive_team_details( '1_semi_2' );

        self::assertInstanceOf( Team_Details_DTO::class, $details );
        self::assertSame( 'Winner Semi Final 2', $details->team->get_name() );
    }

    public function test_loser_reference_derives_loser_of_round_and_match_number(): void {
        $details = $this->service()->derive_team_details( '2_final_1' );

        self::assertInstanceOf( Team_Details_DTO::class, $details );
        self::assertSame( 'Loser Final 1', $details->team->get_name() );
    }

    public function test_winner_reference_does_not_lookup_fixture_even_if_id_matches_match_number(): void {
        $fixture_repo = $this->createMock( Fixture_Repository_Interface::class );
        $fixture_repo->expects( $this->never() )
            ->method( 'find_by_id_with_relations' );

        $service = new Team_Service(
            $this->createMock( Team_Repository::class ),
            $this->createMock( Club_Repository::class ),
            $this->createMock( Event_Repository::class ),
            $this->createMock( Player_Service::class ),
            $fixture_repo,
            $this->createStub( Event_Query_Service::class )
        );

        $details = $service->derive_team_details( '1_semi_2' );

        self::assertInstanceOf( Team_Details_DTO::class, $details );
        self::assertSame( 'Winner Semi Final 2', $details->team->get_name() );
    }

    #[DataProvider( 'placeholder_title_provider' )]
    public function test_placeholder_title_derived_from_final_round_lookup( string $team_ref, string $expected_title ): void {
        $details = $this->service()->derive_team_details( $team_ref );

        self::assertInstanceOf( Team_Details_DTO::class, $details );
        self::assertSame( $expected_title, $details->team->get_name() );
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function placeholder_title_provider(): array {
        return [
            'winner of semi 3'       => [ '1_semi_3', 'Winner Semi Final 3' ],
            'loser of semi 1'        => [ '2_semi_1', 'Loser Semi Final 1' ],
            'winner of quarter 4'    => [ '1_quarter_4', 'Winner Quarter Final 4' ],
            'loser of quarter 2'     => [ '2_quarter_2', 'Loser Quarter Final 2' ],
            'winner of final 1'      => [ '1_final_1', 'Winner Final 1' ],
            'loser of final 1'       => [ '2_final_1', 'Loser Final 1' ],
            'winner of third place'  => [ '1_third_1', 'Winner Third Place 1' ],
            'winner of round of 16'  => [ '1_last-16_2', 'Winner Round of 16 2' ],
            'loser of round of 32'   => [ '2_last-32_5', 'Loser Round of 32 5' ],
        ];
    }

    public function test_derive_team_details_returns_null_when_final_round_is_empty(): void {
        self::assertNull( $this->service()->derive_team_details( '1__2' ) );
    }
}
