<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Application\Admin\Commands;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Admin\Commands\Add_Competition_Season_Command;
use Racketmanager\Application\Admin\Commands\Competition_Season_Handler;
use Racketmanager\Application\Admin\Commands\Edit_Competition_Season_Command;
use Racketmanager\Application\Competition\Ports\Competition_Season_Command_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Season_Config_Validator_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Season_Service_Interface;
use Racketmanager\Application\Ports\Competition_Config_Validator_Factory_Interface;
use Racketmanager\Application\Ports\Finance_Service_Interface;
use Racketmanager\Application\Ports\Transaction_Manager_Interface;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Infrastructure\Wordpress\Wp_Scheduler;
use Racketmanager\Tests\Support\Null_Logger;
use RuntimeException;

require_once __DIR__ . '/../../../../wp-stubs.php';

#[AllowMockObjectsWithoutExpectations]
final class Competition_Season_Handler_Transaction_Test extends TestCase {
    private function recorder(): Transaction_Manager_Interface {
        return new class() implements Transaction_Manager_Interface {
            public int $runs = 0;

            public function run( callable $work ): mixed {
                ++$this->runs;
                return $work();
            }
        };
    }

    private function handler( Transaction_Manager_Interface $tx ): Competition_Season_Handler {
        $service = $this->createMock( Competition_Season_Command_Interface::class );
        $service->method( 'get_competition' )->willThrowException( new RuntimeException( 'write failed' ) );
        $validator = $this->createMock( Competition_Season_Config_Validator_Interface::class );
        $validator->method( 'competition' )->willReturnSelf();
        $validator->method( 'season' )->willReturnSelf();
        $validator->method( 'has_errors' )->willReturn( false );
        $factory = $this->createMock( Competition_Config_Validator_Factory_Interface::class );
        $factory->method( 'create' )->willReturn( $validator );
        return new Competition_Season_Handler(
            $service,
            $this->createMock( Finance_Service_Interface::class ),
            $this->createMock( Competition_Season_Service_Interface::class ),
            $this->createMock( Event_Repository_Interface::class ),
            $factory,
            new Wp_Scheduler(),
            new Null_Logger(),
            $tx,
        );
    }

    public function test_handle_add_season_runs_once_and_propagates_throw(): void {
        $tx      = $this->recorder();
        $command = new Add_Competition_Season_Command( competition_id: 1, season: '2025', season_data: array(), form_data: array() );
        try {
            $this->handler( $tx )->handle_add_season( $command );
            self::fail( 'Expected exception' );
        } catch ( RuntimeException $e ) {
            self::assertSame( 'write failed', $e->getMessage() );
        }
        self::assertSame( 1, $tx->runs );
    }

    public function test_handle_edit_season_runs_once_and_propagates_throw(): void {
        $tx      = $this->recorder();
        $command = new Edit_Competition_Season_Command( competition_id: 1, season: '2025', season_data: array(), form_data: array() );
        try {
            $this->handler( $tx )->handle_edit_season( $command );
            self::fail( 'Expected exception' );
        } catch ( RuntimeException $e ) {
            self::assertSame( 'write failed', $e->getMessage() );
        }
        self::assertSame( 1, $tx->runs );
    }
}
