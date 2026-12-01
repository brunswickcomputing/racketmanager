<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Services\Fixture;

use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Club\Club;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\DTO\Team\Team_Details_DTO;
use Racketmanager\Domain\Fixture\Fixture_Factory;
use Racketmanager\Domain\Fixture\Fixture_Team_Resolver_Interface;
use Racketmanager\Domain\Ports\Fixture_Lookup_Interface;
use Racketmanager\Domain\Team\Team;
use Racketmanager\Repositories\Interfaces\Fixture_Repository_Interface;
use Racketmanager\Repositories\Interfaces\League_Repository_Interface;
use Racketmanager\Services\Fixture\Fixture_Relation_Loader;
use Racketmanager\Services\Fixture\Fixture_Relation_Lookup;

final class Fixture_Relation_Lookup_Test extends TestCase {

	private function details( string $name ): Team_Details_DTO {
		$team = $this->createStub( Team::class );
		$team->method( 'get_name' )->willReturn( $name );
		$team->method( 'get_team_type' )->willReturn( 'T' );

		return new Team_Details_DTO( $team, $this->createStub( Club::class ) );
	}

	public function test_lookup_is_a_domain_fixture_lookup(): void {
		$lookup = new Fixture_Relation_Lookup( $this->createStub( Fixture_Repository_Interface::class ), new Fixture_Relation_Loader() );

		$this->assertInstanceOf( Fixture_Lookup_Interface::class, $lookup );
		$this->assertFalse( is_a( Fixture_Repository_Interface::class, Fixture_Lookup_Interface::class, true ) );
	}

	public function test_returns_null_when_fixture_is_missing_and_never_loads_relations(): void {
		$repository = $this->createMock( Fixture_Repository_Interface::class );
		$repository->expects( $this->once() )->method( 'find_by_id' )->with( 5 )->willReturn( null );
		$league_repo = $this->createMock( League_Repository_Interface::class );
		$league_repo->expects( $this->never() )->method( 'find_by_id' );

		$lookup = new Fixture_Relation_Lookup( $repository, new Fixture_Relation_Loader( $league_repo ) );

		$this->assertNull( $lookup->find_by_id_with_relations( 5 ) );
	}

	public function test_attaches_league_and_team_relations_above_the_repository(): void {
		$fixture = Fixture_Factory::from_array(
			array(
				'id'        => 5,
				'league_id' => 7,
				'home_team' => '11',
				'away_team' => '22',
			)
		);
		$repository = $this->createMock( Fixture_Repository_Interface::class );
		$repository->expects( $this->once() )->method( 'find_by_id' )->with( 5 )->willReturn( $fixture );
		$repository->expects( $this->never() )->method( 'find_by_id_with_relations' );

		$league      = $this->createStub( League::class );
		$league_repo = $this->createMock( League_Repository_Interface::class );
		$league_repo->expects( $this->once() )->method( 'find_by_id' )->with( 7 )->willReturn( $league );

		$resolver = $this->createStub( Fixture_Team_Resolver_Interface::class );
		$resolver->method( 'get_team_details' )->willReturnMap(
			array(
				array( 11, $this->details( 'Home Team' ) ),
				array( 22, $this->details( 'Away Team' ) ),
			)
		);

		$result = ( new Fixture_Relation_Lookup( $repository, new Fixture_Relation_Loader( $league_repo, $resolver ) ) )->find_by_id_with_relations( 5 );

		$this->assertSame( $fixture, $result );
		$this->assertSame( $league, $result->get_league() );
		$this->assertSame( 'Home Team', $result->get_teams()['home']->title );
		$this->assertSame( 'Away Team', $result->get_teams()['away']->title );
	}
}
