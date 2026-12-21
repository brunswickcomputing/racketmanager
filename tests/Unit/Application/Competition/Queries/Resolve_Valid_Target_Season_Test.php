<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Application\Competition\Queries;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Competition\Queries\Resolve_Valid_Target_Season;
use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Domain\Competition\Competition_Factory;
use Racketmanager\Domain\Competition\Competition_Type;
use Racketmanager\Domain\DTO\Competition\Competition_Hydration_DTO;
use Racketmanager\Domain\Ports\Clock_Interface;
use Racketmanager\Domain\Tournament\Tournament;

final class Resolve_Valid_Target_Season_Test extends TestCase {

    private function query(): Resolve_Valid_Target_Season {
        $clock = new class() implements Clock_Interface {
            public function now(): DateTimeImmutable {
                return new DateTimeImmutable( '2025-06-01' );
            }
        };
        return new Resolve_Valid_Target_Season( $clock );
    }

    private function competition( array $seasons ): Competition {
        return Competition_Factory::create_from_dto(
            new Competition_Hydration_DTO(
                id: 1,
                name: 'Test Cup',
                type: Competition_Type::CUP,
                age_group: 'Adults',
                seasons: $seasons,
                settings: array()
            )
        );
    }

    private function seasons(): array {
        return array(
            '2023' => array( 'name' => '2023', 'date_closing' => '2023-03-01' ),
            '2024' => array( 'name' => '2024', 'date_closing' => '2024-03-01' ),
            '2026' => array( 'name' => '2026', 'date_closing' => '2026-03-01' ),
        );
    }

    public function test_returns_requested_season_when_valid(): void {
        $this->assertSame( '2023', $this->query()->resolve( $this->competition( $this->seasons() ), '2023' ) );
    }

    public function test_falls_back_to_domain_current_season_when_invalid(): void {
        $competition = $this->competition( $this->seasons() );
        $expected    = $competition->resolve_season_data( new DateTimeImmutable( '2025-06-01' ) )['name'];
        $this->assertSame( '2024', $expected );
        $this->assertSame( $expected, $this->query()->resolve( $competition, '1999' ) );
        $this->assertSame( $expected, $this->query()->resolve( $competition, null ) );
        $this->assertSame( $expected, $this->query()->resolve( $competition, '' ) );
    }

    public function test_falls_back_to_latest_when_no_season_closed(): void {
        $competition = $this->competition( array( '2027' => array( 'name' => '2027' ), '2028' => array( 'name' => '2028' ) ) );
        $this->assertSame( '2028', $this->query()->resolve( $competition, 'x' ) );
    }

    public function test_competition_without_seasons_returns_null(): void {
        $this->assertNull( $this->query()->resolve( $this->competition( array() ), '2024' ) );
    }

    public function test_tournament_always_resolves_to_its_own_season(): void {
        $tournament = new Tournament();
        $tournament->set_season( '2026' );
        $this->assertSame( '2026', $this->query()->resolve( $tournament, '2026' ) );
        $this->assertSame( '2026', $this->query()->resolve( $tournament, '1999' ) );
        $this->assertSame( '2026', $this->query()->resolve( $tournament, null ) );
    }

    public function test_tournament_without_season(): void {
        $tournament = new Tournament();
        $this->assertNull( $this->query()->resolve( $tournament, null ) );
        $this->assertSame( '2026', $this->query()->resolve( $tournament, '2026' ) );
    }
}
