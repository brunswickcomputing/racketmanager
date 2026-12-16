<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Services\Admin\Tournament;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Admin\DTO\Admin_Message_Type;
use Racketmanager\Application\Admin\DTO\Tournament_Action_Result_DTO;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Domain\Shared\Validation_Failed_Exception;
use Racketmanager\Domain\Tournament\Exceptions\Tournament_Not_Found_Exception;
use Racketmanager\Domain\Tournament\Exceptions\Tournament_Not_Updated_Exception;
use Racketmanager\Domain\Tournament\Tournament;
use Racketmanager\Services\Admin\Tournament\Tournament_Action_Dispatcher;
use Racketmanager\Services\Tournament_Service;

require_once __DIR__ . '/../../../../wp-stubs.php';

#[AllowMockObjectsWithoutExpectations]
final class Tournament_Action_Dispatcher_Test extends TestCase {

    private function dispatcher( Tournament_Service $service ): Tournament_Action_Dispatcher {
        return new Tournament_Action_Dispatcher( $service, $this->createStub( Action_Guard_Interface::class ) );
    }

    public function test_no_action_returns_empty_result(): void {
        $result = $this->dispatcher( $this->createMock( Tournament_Service::class ) )->handle( null, array() );

        self::assertSame( Tournament_Action_Result_DTO::INTENT_NONE, $result->intent );
        self::assertNull( $result->message );
    }

    public function test_add_validation_failure_maps_to_error_result_keeping_exception(): void {
        $error   = new Validation_Failed_Exception( array( 'tournamentName' => 'Name must be specified' ) );
        $service = $this->createMock( Tournament_Service::class );
        $service->method( 'add_tournament' )->willThrowException( $error );

        $result = $this->dispatcher( $service )->handle( null, array( 'addTournament' => '1' ) );

        self::assertSame( Tournament_Action_Result_DTO::INTENT_ADD, $result->intent );
        self::assertSame( 'Unable to add tournament', $result->message );
        self::assertSame( Admin_Message_Type::ERROR, $result->message_type );
        self::assertSame( $error, $result->raw_error );
    }

    public function test_add_success_returns_success_result(): void {
        $service = $this->createMock( Tournament_Service::class );
        $service->method( 'add_tournament' )->willReturn( 7 );

        $result = $this->dispatcher( $service )->handle( null, array( 'addTournament' => '1' ) );

        self::assertSame( Tournament_Action_Result_DTO::INTENT_ADD, $result->intent );
        self::assertSame( Admin_Message_Type::SUCCESS, $result->message_type );
        self::assertNull( $result->raw_error );
    }

    public function test_edit_validation_failure_uses_first_message_and_keeps_exception(): void {
        $error   = new Validation_Failed_Exception(
            array( 'venue' => 'Venue is required', 'grade' => 'Grade must be specified' )
        );
        $service = $this->createMock( Tournament_Service::class );
        $service->method( 'update_tournament' )->willThrowException( $error );

        $result = $this->dispatcher( $service )->handle( 12, array( 'editTournament' => '1' ) );

        self::assertSame( Tournament_Action_Result_DTO::INTENT_EDIT, $result->intent );
        self::assertSame( 12, $result->tournament_id );
        self::assertSame( 'Venue is required', $result->message );
        self::assertSame( Admin_Message_Type::ERROR, $result->message_type );
        self::assertSame( $error, $result->raw_error );
    }

    public function test_edit_success_returns_success_result(): void {
        $service = $this->createMock( Tournament_Service::class );
        $service->method( 'update_tournament' )->willReturn( new Tournament() );

        $result = $this->dispatcher( $service )->handle( 12, array( 'editTournament' => '1' ) );

        self::assertSame( 12, $result->tournament_id );
        self::assertSame( Admin_Message_Type::SUCCESS, $result->message_type );
    }

    public function test_edit_not_found_propagates(): void {
        $service = $this->createMock( Tournament_Service::class );
        $service->method( 'update_tournament' )->willThrowException( new Tournament_Not_Found_Exception( 'Gone' ) );

        $this->expectException( Tournament_Not_Found_Exception::class );
        $this->dispatcher( $service )->handle( 12, array( 'editTournament' => '1' ) );
    }

    public function test_edit_not_updated_maps_to_warning(): void {
        $error   = new Tournament_Not_Updated_Exception( 'Nothing changed' );
        $service = $this->createMock( Tournament_Service::class );
        $service->method( 'update_tournament' )->willThrowException( $error );

        $result = $this->dispatcher( $service )->handle( 12, array( 'editTournament' => '1' ) );

        self::assertSame( Admin_Message_Type::WARNING, $result->message_type );
        self::assertSame( 'Nothing changed', $result->message );
        self::assertSame( $error, $result->raw_error );
    }
}
