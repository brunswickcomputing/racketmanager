<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Services;

use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Club\Ports\Club_Role_Repository_Interface;
use Racketmanager\Domain\Club\Ports\Registration_Repository_Interface;
use Racketmanager\Domain\Player\Ports\Player_Error_Repository_Interface;
use Racketmanager\Domain\Ports\Rating_Gateway_Interface;
use Racketmanager\Application\Mail\Mailer_Interface;
use Racketmanager\Repositories\Club_Repository;
use Racketmanager\Repositories\League_Team_Repository;
use Racketmanager\Repositories\Player_Repository;
use Racketmanager\Services\Player_Service;
use Racketmanager\Tests\Helpers\Player_Test_Factory;
use Racketmanager\Tests\Support\Fixed_Clock;
use stdClass;

require_once __DIR__ . '/../../wp-stubs.php';

final class Player_Service_Clock_Test extends TestCase {
	private function service( Player_Repository $repository ): Player_Service {
		return new Player_Service(
			$this->createStub( \Racketmanager\Application\Ports\View_Renderer_Interface::class ),
			$this->createStub( \Racketmanager\Infrastructure\Wordpress\Options\Option_Service::class ),
			$repository,
			$this->createStub( Player_Error_Repository_Interface::class ),
			$this->createStub( Club_Role_Repository_Interface::class ),
			$this->createStub( Rating_Gateway_Interface::class ),
			$this->createStub( League_Team_Repository::class ),
			$this->createStub( Club_Repository::class ),
			$this->createStub( Registration_Repository_Interface::class ),
			$this->createStub( Mailer_Interface::class ),
			new Fixed_Clock( '2027-01-01 00:30:00', 'Europe/Paris' )
		);
	}

	public function test_add_player_sets_age_from_utc_year_of_clock(): void {
		$repository = $this->createStub( Player_Repository::class );
		$repository->method( 'find_by_email' )->willReturn( false );
		$repository->method( 'find_by_btm' )->willReturn( false );

		$input                = new stdClass();
		$input->firstname     = 'Jo';
		$input->surname       = 'Bloggs';
		$input->email         = 'jo@example.com';
		$input->btm           = '111';
		$input->gender        = 'M';
		$input->year_of_birth = '2000';

		$player = $this->service( $repository )->add_player( $input );

		$this->assertSame( 26, $player->age );
	}

	public function test_update_player_sets_age_from_utc_year_of_clock(): void {
		$player = Player_Test_Factory::create( 9, 'Jo Bloggs', '111', 'Jo', 'Bloggs', 'jo@example.com', 'M', array( 'year_of_birth' => 1990 ) );
		$repository = $this->createStub( Player_Repository::class );
		$repository->method( 'find' )->willReturn( $player );

		$update                = new stdClass();
		$update->firstname     = 'Jo';
		$update->surname       = 'Bloggs';
		$update->email         = 'jo@example.com';
		$update->gender        = 'M';
		$update->btm           = '111';
		$update->contactno     = $player->contactno;
		$update->year_of_birth = 2000;
		$update->locked        = $player->locked;

		$result = $this->service( $repository )->update_player( 9, $update );

		$this->assertSame( 26, $result->age );
	}
}
