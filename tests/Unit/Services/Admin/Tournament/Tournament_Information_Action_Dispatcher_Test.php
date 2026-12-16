<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Services\Admin\Tournament;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Admin\DTO\Admin_Message_Type;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Domain\Tournament\Exceptions\Tournament_Not_Found_Exception;
use Racketmanager\Services\Admin\Tournament\Tournament_Information_Action_Dispatcher;
use Racketmanager\Services\Tournament_Service;

require_once __DIR__ . '/../../../../wp-stubs.php';

#[AllowMockObjectsWithoutExpectations]
final class Tournament_Information_Action_Dispatcher_Test extends TestCase {

    private const array POST = array(
        'setInformation' => '1',
        'parking'        => '',
        'catering'       => '',
        'photography'    => '',
        'spectators'     => '',
        'referee'        => '',
        'matchFormat'    => '',
    );

    private function dispatcher( Tournament_Service $service ): Tournament_Information_Action_Dispatcher {
        return new Tournament_Information_Action_Dispatcher( $service, $this->createStub( Action_Guard_Interface::class ) );
    }

    public function test_not_found_maps_to_error_with_exception_message(): void {
        $service = $this->createMock( Tournament_Service::class );
        $service->method( 'set_tournament_information' )->willThrowException( new Tournament_Not_Found_Exception( 'Tournament 5 not found' ) );

        $result = $this->dispatcher( $service )->handle( 5, self::POST );

        self::assertSame( 'Tournament 5 not found', $result->message );
        self::assertSame( Admin_Message_Type::ERROR, $result->message_type );
    }

    public function test_false_save_maps_to_no_updates_warning(): void {
        $service = $this->createMock( Tournament_Service::class );
        $service->method( 'set_tournament_information' )->willReturn( false );

        $result = $this->dispatcher( $service )->handle( 5, self::POST );

        self::assertSame( 'No updates', $result->message );
        self::assertSame( Admin_Message_Type::WARNING, $result->message_type );
    }

    public function test_true_save_maps_to_success(): void {
        $service = $this->createMock( Tournament_Service::class );
        $service->method( 'set_tournament_information' )->willReturn( true );

        $result = $this->dispatcher( $service )->handle( 5, self::POST );

        self::assertSame( 'Information updated', $result->message );
        self::assertSame( Admin_Message_Type::SUCCESS, $result->message_type );
    }
}
