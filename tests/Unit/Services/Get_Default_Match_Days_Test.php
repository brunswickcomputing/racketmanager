<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Services;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Racketmanager\Infrastructure\Wordpress\Options\Option_Service;
use Racketmanager\Repositories\Interfaces\Club_Repository_Interface;
use Racketmanager\Services\Club_Service;
use Racketmanager\Services\Competition_Service;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;

#[AllowMockObjectsWithoutExpectations]
final class Get_Default_Match_Days_Test extends TestCase {
	use Manages_Wordpress_Globals;

	protected function setUp(): void {
		parent::setUp();
		$this->backup_globals();
	}

	protected function tearDown(): void {
		$this->restore_globals();
		parent::tearDown();
	}

	public function test_cup_with_injected_club_repository_calculates_log2(): void {
		$club_repository = $this->createMock( Club_Repository_Interface::class );
		$club_repository->expects( $this->once() )
			->method( 'find_all' )
			->with( array( 'count' => true, 'type' => 'affiliated' ) )
			->willReturn( 8 );

		$option_service = $this->createStub( Option_Service::class );

		$this->assertSame( 3, Competition_Service::get_default_match_days( 'cup', $option_service, $club_repository ) );
	}

	public function test_cup_with_injected_club_service_calculates_log2(): void {
		$club_service = $this->createMock( Club_Service::class );
		$club_service->expects( $this->once() )
			->method( 'get_clubs' )
			->with( array( 'count' => true, 'type' => 'affiliated' ) )
			->willReturn( 16 );

		$option_service = $this->createStub( Option_Service::class );

		$this->assertSame( 4, Competition_Service::get_default_match_days( 'cup', $option_service, $club_service ) );
	}

	public function test_cup_with_zero_clubs_falls_back_to_option_rounds(): void {
		$club_repository = $this->createMock( Club_Repository_Interface::class );
		$club_repository->expects( $this->once() )
			->method( 'find_all' )
			->with( array( 'count' => true, 'type' => 'affiliated' ) )
			->willReturn( 0 );

		$option_service = $this->createMock( Option_Service::class );
		$option_service->expects( $this->once() )
			->method( 'get_options' )
			->willReturn( array( 'championship' => array( 'numRounds' => 5 ) ) );

		$this->assertSame( 5, Competition_Service::get_default_match_days( 'cup', $option_service, $club_repository ) );
	}

	public function test_tournament_uses_configured_num_rounds(): void {
		$option_service = $this->createMock( Option_Service::class );
		$option_service->expects( $this->once() )
			->method( 'get_options' )
			->willReturn( array( 'championship' => array( 'numRounds' => 6 ) ) );

		$club_repository = $this->createStub( Club_Repository_Interface::class );

		$this->assertSame( 6, Competition_Service::get_default_match_days( 'tournament', $option_service, $club_repository ) );
	}

	public function test_tournament_defaults_to_one_when_not_configured(): void {
		$option_service = $this->createMock( Option_Service::class );
		$option_service->expects( $this->once() )
			->method( 'get_options' )
			->willReturn( array() );

		$club_repository = $this->createStub( Club_Repository_Interface::class );

		$this->assertSame( 1, Competition_Service::get_default_match_days( 'tournament', $option_service, $club_repository ) );
	}

	public function test_default_type_returns_zero(): void {
		$option_service  = $this->createStub( Option_Service::class );
		$club_repository = $this->createStub( Club_Repository_Interface::class );

		$this->assertSame( 0, Competition_Service::get_default_match_days( 'league', $option_service, $club_repository ) );
		$this->assertSame( 0, Competition_Service::get_default_match_days( 'other', $option_service, $club_repository ) );
	}
}
