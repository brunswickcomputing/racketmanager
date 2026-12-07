<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Application\Admin\Commands;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Racketmanager\Admin\DTO\Admin_Message_Type;
use Racketmanager\Application\Admin\Commands\Add_Competition_Season_Command;
use Racketmanager\Application\Admin\Commands\Competition_Season_Handler;
use Racketmanager\Application\Admin\Commands\Edit_Competition_Season_Command;
use Racketmanager\Application\Competition\Ports\Competition_Config_Validator_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Season_Service_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Service_Interface;
use Racketmanager\Application\Ports\Competition_Config_Validator_Factory_Interface;
use Racketmanager\Application\Ports\Finance_Service_Interface;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Exceptions\Competition_Not_Found_Exception;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;

require_once __DIR__ . '/../../../../wp-stubs.php';

#[AllowMockObjectsWithoutExpectations]
final class Competition_Season_Handler_Test extends TestCase {
    use Manages_Wordpress_Globals;

    private Competition_Service_Interface $competition_service;
    private Finance_Service_Interface $finance_service;
    private Competition_Season_Service_Interface $season_service;
    private Event_Repository_Interface $event_repository;
    private Competition_Config_Validator_Factory_Interface $validator_factory;
    private Competition_Config_Validator_Interface $validator;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();

        $this->competition_service = $this->createMock( Competition_Service_Interface::class );
        $this->finance_service     = $this->createMock( Finance_Service_Interface::class );
        $this->season_service      = $this->createMock( Competition_Season_Service_Interface::class );
        $this->event_repository    = $this->createMock( Event_Repository_Interface::class );
        $this->validator_factory   = $this->createMock( Competition_Config_Validator_Factory_Interface::class );
        $this->validator           = $this->createMock( Competition_Config_Validator_Interface::class );

        $this->validator_factory->method( 'create' )->willReturn( $this->validator );
    }

    protected function tearDown(): void {
        $this->restore_globals();
        parent::tearDown();
    }

    private function create_handler(): Competition_Season_Handler {
        return new Competition_Season_Handler(
            $this->competition_service,
            $this->finance_service,
            $this->season_service,
            $this->event_repository,
            $this->validator_factory,
        );
    }

    public function test_handle_add_season_validation_failure_returns_flash_data_with_errors_and_form_data(): void {
        $this->validator->expects( self::once() )
            ->method( 'competition' )
            ->with( 1 )
            ->willReturnSelf();
        $this->validator->expects( self::exactly( 2 ) )
            ->method( 'has_errors' )
            ->willReturn( true );
        $this->validator->expects( self::once() )
            ->method( 'get_error_fields' )
            ->willReturn( array( 'competition' ) );
        $this->validator->expects( self::once() )
            ->method( 'get_error_messages' )
            ->willReturn( array( 'Competition not found' ) );
        $this->validator->expects( self::once() )
            ->method( 'get_first_error_message' )
            ->willReturn( 'Competition not found' );

        $formData = array(
            'competition_id' => '1',
            'season'         => '2025',
            'venue'          => '5',
        );
        $command  = new Add_Competition_Season_Command(
            competition_id: 1,
            season: '2025',
            season_data: array(),
            form_data: $formData,
        );

        $handler = $this->create_handler();
        $result  = $handler->handle_add_season( $command );

        self::assertSame( Admin_Message_Type::ERROR, $result->message_type );
        self::assertSame( 'Competition not found', $result->message );
        self::assertIsArray( $result->flash_data );
        self::assertSame( array( 'competition' => 'Competition not found' ), $result->flash_data['errors'] );
        self::assertSame( $formData, $result->flash_data['form_data'] );
    }

    public function test_handle_add_season_competition_not_found_returns_flash_data(): void {
        $this->validator->expects( self::once() )
            ->method( 'competition' )
            ->with( 1 )
            ->willReturnSelf();
        $this->validator->expects( self::once() )
            ->method( 'season' )
            ->with( '2025' )
            ->willReturnSelf();
        $this->validator->expects( self::exactly( 2 ) )
            ->method( 'has_errors' )
            ->willReturn( false );

        $this->competition_service->expects( self::once() )
            ->method( 'get_competition' )
            ->with( 1 )
            ->willThrowException( new Competition_Not_Found_Exception( 'Competition not found' ) );

        $formData = array( 'competition_id' => '1', 'season' => '2025' );
        $command  = new Add_Competition_Season_Command(
            competition_id: 1,
            season: '2025',
            season_data: array(),
            form_data: $formData,
        );

        $handler = $this->create_handler();
        $result  = $handler->handle_add_season( $command );

        self::assertSame( Admin_Message_Type::ERROR, $result->message_type );
        self::assertSame( 'Competition not found', $result->message );
        self::assertIsArray( $result->flash_data );
        self::assertSame( array( 'competition' => 'Competition not found' ), $result->flash_data['errors'] );
        self::assertSame( $formData, $result->flash_data['form_data'] );
    }

    public function test_handle_edit_season_validation_failure_returns_flash_data_with_errors_and_form_data(): void {
        $this->validator->expects( self::once() )
            ->method( 'competition' )
            ->with( 1 )
            ->willReturnSelf();
        $this->validator->expects( self::exactly( 2 ) )
            ->method( 'has_errors' )
            ->willReturn( true );
        $this->validator->expects( self::once() )
            ->method( 'get_error_fields' )
            ->willReturn( array( 'season' ) );
        $this->validator->expects( self::once() )
            ->method( 'get_error_messages' )
            ->willReturn( array( 'Season is required' ) );
        $this->validator->expects( self::once() )
            ->method( 'get_first_error_message' )
            ->willReturn( 'Season is required' );

        $formData = array( 'competition_id' => '1', 'season' => '' );
        $command  = new Edit_Competition_Season_Command(
            competition_id: 1,
            season: '',
            season_data: array(),
            form_data: $formData,
        );

        $handler = $this->create_handler();
        $result  = $handler->handle_edit_season( $command );

        self::assertSame( Admin_Message_Type::ERROR, $result->message_type );
        self::assertSame( 'Season is required', $result->message );
        self::assertIsArray( $result->flash_data );
        self::assertSame( array( 'season' => 'Season is required' ), $result->flash_data['errors'] );
        self::assertSame( $formData, $result->flash_data['form_data'] );
    }

    public function test_handle_edit_season_competition_not_found_returns_flash_data(): void {
        $this->validator->expects( self::once() )
            ->method( 'competition' )
            ->with( 1 )
            ->willReturnSelf();
        $this->validator->expects( self::once() )
            ->method( 'season' )
            ->with( '2025' )
            ->willReturnSelf();
        $this->validator->expects( self::exactly( 2 ) )
            ->method( 'has_errors' )
            ->willReturn( false );

        $this->competition_service->expects( self::once() )
            ->method( 'get_competition' )
            ->with( 1 )
            ->willThrowException( new Competition_Not_Found_Exception( 'Competition not found' ) );

        $formData = array( 'competition_id' => '1', 'season' => '2025' );
        $command  = new Edit_Competition_Season_Command(
            competition_id: 1,
            season: '2025',
            season_data: array(),
            form_data: $formData,
        );

        $handler = $this->create_handler();
        $result  = $handler->handle_edit_season( $command );

        self::assertSame( Admin_Message_Type::ERROR, $result->message_type );
        self::assertSame( 'Competition not found', $result->message );
        self::assertIsArray( $result->flash_data );
        self::assertSame( array( 'competition' => 'Competition not found' ), $result->flash_data['errors'] );
        self::assertSame( $formData, $result->flash_data['form_data'] );
    }
}
