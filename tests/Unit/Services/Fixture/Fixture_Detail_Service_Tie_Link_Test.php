<?php
/**
 * Tests the tie link produced by Fixture_Detail_Service.
 *
 * @package Racketmanager\Tests
 */

declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Services\Fixture;

use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Domain\Fixture\Ports\Rubber_Repository_Interface;
use Racketmanager\Domain\Team\Ports\Team_Repository_Interface;
use Racketmanager\Services\Competition_Service;
use Racketmanager\Services\Fixture\Fixture_Detail_Service;
use Racketmanager\Services\Fixture\Fixture_Link_Service;
use Racketmanager\Services\Fixture\Fixture_Permission_Service;
use Racketmanager\Services\Team_Service;

/**
 * Fixture_Detail_Service tie link tests.
 */
final class Fixture_Detail_Service_Tie_Link_Test extends TestCase {

	private Fixture_Link_Service&Stub $link_service;
	private Fixture_Detail_Service $service;

	protected function setUp(): void {
		$fixture = new Fixture();
		$fixture->set_id( 42 );
		$fixture->set_league_id( 10 );
		$fixture->set_season( '2026' );
		$this->fixture = $fixture;

		$fixture_repository = $this->createStub( Fixture_Repository_Interface::class );
		$fixture_repository->method( 'find_by_id' )->willReturn( $fixture );

		$league = $this->createStub( League::class );
		$league->method( 'get_id' )->willReturn( 10 );
		$league->method( 'get_event_id' )->willReturn( 20 );
		$league_repository = $this->createStub( League_Repository_Interface::class );
		$league_repository->method( 'find_by_id' )->willReturn( $league );

		$event = $this->createStub( Event::class );
		$event->method( 'get_id' )->willReturn( 20 );
		$event->method( 'get_competition_id' )->willReturn( 30 );
		$event->method( 'get_num_rubbers' )->willReturn( 0 );
		$competition_service = $this->createStub( Competition_Service::class );
		$competition_service->method( 'get_event_by_id' )->willReturn( $event );
		$competition_service->method( 'get_by_id' )->willReturn( $this->createStub( Competition::class ) );

		$this->link_service = $this->createStub( Fixture_Link_Service::class );
		$this->link_service->method( 'get_fixture_link' )->willReturn( '/match/x/leg-2/' );
		$this->link_service->method( 'get_tie_link' )->willReturn( '/match/x/' );

		$this->service = new Fixture_Detail_Service(
			$fixture_repository,
			$league_repository,
			$this->createStub( Team_Repository_Interface::class ),
			$this->createStub( Rubber_Repository_Interface::class ),
			$competition_service,
			$this->createStub( Team_Service::class ),
			$this->createStub( Fixture_Permission_Service::class ),
			$this->link_service
		);
	}

	private Fixture $fixture;

	public function test_leg_fixture_gets_tie_link_and_keeps_leg_link(): void {
		$this->fixture->set_leg( 2 );

		$dto = $this->service->get_fixture_with_details( 42 );

		$this->assertSame( '/match/x/leg-2/', $dto->link );
		$this->assertSame( '/match/x/', $dto->tie_link );
	}

	public function test_fixture_without_leg_has_no_tie_link(): void {
		$dto = $this->service->get_fixture_with_details( 42 );

		$this->assertNull( $dto->tie_link );
	}
}
