<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Services\Admin\Finance;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Finance\Commands\Generate_Charge_Invoices_Command;
use Racketmanager\Application\Finance\Commands\Generate_Charge_Invoices_Handler;
use Racketmanager\Domain\Finance\Charge;
use Racketmanager\Application\Admin\DTO\Admin_Message_Type;
use Racketmanager\Domain\Finance\Exceptions\Charge_Not_Found_Exception;
use Racketmanager\Domain\Finance\Exceptions\Charge_Not_Updated_Exception;
use Racketmanager\Domain\Shared\Exceptions\Invalid_Status_Exception;
use Racketmanager\Domain\Finance\Exceptions\Invoice_Not_Created_Exception;
use Racketmanager\Services\Admin\Finance\Finance_Charge_Action_Dispatcher;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Services\Finance_Service;
use ReflectionMethod;
use stdClass;
use Racketmanager\Domain\Shared\Validation_Failed_Exception;

require_once __DIR__ . '/../../../../wp-stubs.php';

#[AllowMockObjectsWithoutExpectations]
final class Finance_Charge_Action_Dispatcher_Test extends TestCase {

    private Finance_Service $finance_service;
    private Action_Guard_Interface $guard;
    private Finance_Charge_Action_Dispatcher $dispatcher;

    protected function setUp(): void {
        parent::setUp();
        $this->finance_service                  = $this->createMock( Finance_Service::class );
        $this->guard                            = $this->createMock( Action_Guard_Interface::class );
        $generate_charge_invoices_handler = new Generate_Charge_Invoices_Handler( $this->finance_service );
        $this->dispatcher                       = new Finance_Charge_Action_Dispatcher(
            $this->finance_service,
            $this->guard,
            $generate_charge_invoices_handler
        );
    }

    public function test_unhandled_action_returns_empty_dto(): void {
        $result = $this->dispatcher->handle( array(), array() );
        self::assertNull( $result->message );
    }

    public function test_delete_charges_guard_failure(): void {
        $this->guard->expects( self::once() )
            ->method( 'assert_allowed' )
            ->with( 'racketmanager_nonce', 'racketmanager_charges-bulk', 'del_teams' )
            ->willThrowException( new Invalid_Status_Exception( 'Guard rejected' ) );

        $this->finance_service->expects( self::never() )->method( 'remove_charge' );

        $result = $this->dispatcher->handle(
            array(),
            array(
                'doChargesDel' => '1',
                'action'       => 'delete',
                'charge'       => array( 5 ),
            )
        );

        self::assertSame( 'Guard rejected', $result->message );
        self::assertSame( Admin_Message_Type::ERROR, $result->message_type );
        self::assertSame( array( 'view' => 'charges' ), $result->query_params );
    }

    public function test_delete_charges_empty_charges_warning(): void {
        $this->guard->expects( self::once() )->method( 'assert_allowed' );
        $this->finance_service->expects( self::never() )->method( 'remove_charge' );

        $result = $this->dispatcher->handle(
            array(),
            array(
                'doChargesDel' => '1',
                'action'       => 'delete',
                'charge'       => array(),
            )
        );

        self::assertSame( Admin_Message_Type::WARNING, $result->message_type );
    }

    public function test_delete_charges_success(): void {
        $this->guard->expects( self::once() )->method( 'assert_allowed' );
        $this->finance_service->expects( self::once() )
            ->method( 'remove_charge' )
            ->with( 10 )
            ->willReturn( true );

        $result = $this->dispatcher->handle(
            array(),
            array(
                'doChargesDel' => '1',
                'action'       => 'delete',
                'charge'       => array( '10' ),
            )
        );

        self::assertSame( Admin_Message_Type::SUCCESS, $result->message_type );
    }

    public function test_delete_charges_return_false_gives_error(): void {
        $this->guard->expects( self::once() )->method( 'assert_allowed' );
        $this->finance_service->expects( self::once() )
            ->method( 'remove_charge' )
            ->with( 10 )
            ->willReturn( false );

        $result = $this->dispatcher->handle(
            array(),
            array(
                'doChargesDel' => '1',
                'action'       => 'delete',
                'charge'       => array( 10 ),
            )
        );

        self::assertSame( Admin_Message_Type::ERROR, $result->message_type );
    }

    public function test_delete_charges_mixed_results_gives_error_message(): void {
        $this->guard->expects( self::once() )->method( 'assert_allowed' );
        $this->finance_service->expects( self::exactly( 2 ) )
            ->method( 'remove_charge' )
            ->willReturnCallback(
                function ( int $id ) {
                    if ( 1 === $id ) {
                        return true;
                    }
                    throw new Charge_Not_Found_Exception( 'Charge 2 not found' );
                }
            );

        $result = $this->dispatcher->handle(
            array(),
            array(
                'doChargesDel' => '1',
                'action'       => 'delete',
                'charge'       => array( 1, 2 ),
            )
        );

        self::assertSame( Admin_Message_Type::ERROR, $result->message_type );
        self::assertStringContainsString( 'Charge 2 not found', $result->message );
    }

    public function test_generate_invoices_guard_failure(): void {
        $this->guard->expects( self::once() )
            ->method( 'assert_allowed' )
            ->with( 'racketmanager_nonce', 'racketmanager_charges-bulk', 'edit_teams' )
            ->willThrowException( new Invalid_Status_Exception( 'Permission denied' ) );

        $this->finance_service->expects( self::never() )->method( 'send_invoices_for_charge' );

        $result = $this->dispatcher->handle(
            array(),
            array(
                'generateInvoices' => '1',
                'chargesId'        => '5',
            )
        );

        self::assertSame( 'Permission denied', $result->message );
        self::assertSame( Admin_Message_Type::ERROR, $result->message_type );
    }

    public function test_generate_invoices_missing_charge_id(): void {
        $this->guard->expects( self::once() )->method( 'assert_allowed' );
        $this->finance_service->expects( self::never() )->method( 'send_invoices_for_charge' );

        $result = $this->dispatcher->handle(
            array(),
            array(
                'generateInvoices' => '1',
            )
        );

        self::assertSame( Admin_Message_Type::ERROR, $result->message_type );
        self::assertSame( array( 'view' => 'charges' ), $result->query_params );
    }

    public function test_generate_invoices_success(): void {
        $this->guard->expects( self::once() )->method( 'assert_allowed' );
        $this->finance_service->expects( self::once() )
            ->method( 'send_invoices_for_charge' )
            ->with( 15, true )
            ->willReturn( true );

        $result = $this->dispatcher->handle(
            array(),
            array(
                'generateInvoices' => '1',
                'chargesId'        => '15',
            )
        );

        self::assertSame( Admin_Message_Type::SUCCESS, $result->message_type );
        self::assertSame( array( 'view' => 'charge', 'charges' => 15 ), $result->query_params );
    }

    public function test_generate_invoices_failure(): void {
        $this->guard->expects( self::once() )->method( 'assert_allowed' );
        $this->finance_service->expects( self::once() )
            ->method( 'send_invoices_for_charge' )
            ->with( 15, true )
            ->willReturn( false );

        $result = $this->dispatcher->handle(
            array(),
            array(
                'generateInvoices' => '1',
                'charges_id'       => '15',
            )
        );

        self::assertSame( Admin_Message_Type::ERROR, $result->message_type );
        self::assertSame( array( 'view' => 'charge', 'charges' => 15 ), $result->query_params );
    }

    public function test_generate_invoices_exception(): void {
        $this->guard->expects( self::once() )->method( 'assert_allowed' );
        $this->finance_service->expects( self::once() )
            ->method( 'send_invoices_for_charge' )
            ->willThrowException( new Invoice_Not_Created_Exception( 'Invoice creation failed' ) );

        $result = $this->dispatcher->handle(
            array(),
            array(
                'generateInvoices' => '1',
                'chargesId'        => '15',
            )
        );

        self::assertSame( 'Invoice creation failed', $result->message );
        self::assertSame( Admin_Message_Type::ERROR, $result->message_type );
    }

    public function test_generate_invoices_executes_injected_handler_with_command(): void {
        $this->guard->expects( self::once() )->method( 'assert_allowed' );

        $handler = $this->createMock( Generate_Charge_Invoices_Handler::class );
        $handler->expects( self::once() )
            ->method( 'handle' )
            ->with(
                self::callback(
                    function ( Generate_Charge_Invoices_Command $cmd ): bool {
                        return 42 === $cmd->charge_id && true === $cmd->send_email;
                    }
                )
            )
            ->willReturn( true );

        $dispatcher = new Finance_Charge_Action_Dispatcher(
            $this->finance_service,
            $this->guard,
            generate_charge_invoices_handler: $handler
        );

        $result = $dispatcher->handle(
            array(),
            array(
                'generateInvoices' => '1',
                'chargesId'        => '42',
            )
        );

        self::assertSame( Admin_Message_Type::SUCCESS, $result->message_type );
        self::assertSame( array( 'view' => 'charge', 'charges' => 42 ), $result->query_params );
    }

    public function test_generate_invoices_with_send_flag_false_delegates_to_handler(): void {
        $this->guard->expects( self::once() )->method( 'assert_allowed' );

        $handler = $this->createMock( Generate_Charge_Invoices_Handler::class );
        $handler->expects( self::once() )
            ->method( 'handle' )
            ->with(
                self::callback(
                    function ( Generate_Charge_Invoices_Command $cmd ): bool {
                        return 42 === $cmd->charge_id && false === $cmd->send_email;
                    }
                )
            )
            ->willReturn( true );

        $dispatcher = new Finance_Charge_Action_Dispatcher(
            $this->finance_service,
            $this->guard,
            generate_charge_invoices_handler: $handler
        );

        $result = $dispatcher->handle(
            array(),
            array(
                'generateInvoices' => '1',
                'chargesId'        => '42',
                'send'             => '0',
            )
        );

        self::assertSame( Admin_Message_Type::SUCCESS, $result->message_type );
        self::assertSame( array( 'view' => 'charge', 'charges' => 42 ), $result->query_params );
    }

    public function test_save_charge_guard_failure(): void {
        $this->guard->expects( self::once() )
            ->method( 'assert_allowed' )
            ->with( 'racketmanager_nonce', 'racketmanager_manage-charges', 'edit_teams' )
            ->willThrowException( new Invalid_Status_Exception( 'Invalid nonce' ) );

        $this->finance_service->expects( self::never() )->method( 'add_charge' );
        $this->finance_service->expects( self::never() )->method( 'amend_charge' );

        $result = $this->dispatcher->handle(
            array(),
            array(
                'saveCharge' => '1',
                'addCharge'  => '1',
            )
        );

        self::assertSame( 'Invalid nonce', $result->message );
        self::assertSame( Admin_Message_Type::ERROR, $result->message_type );
    }

    public function test_add_charge_success_redirects_to_new_id(): void {
        $this->guard->expects( self::once() )->method( 'assert_allowed' );

        $charge = new Charge();
        $charge->set_id( 99 );

        $this->finance_service->expects( self::once() )
            ->method( 'add_charge' )
            ->willReturn( $charge );

        $result = $this->dispatcher->handle(
            array(),
            array(
                'saveCharge'     => '1',
                'addCharge'      => '1',
                'competition_id' => '2',
                'season'         => '2026',
                'status'         => 'draft',
                'date'           => '2026-05-01',
                'feeClub'        => '25.50',
                'feeTeam'        => '10.00',
            )
        );

        self::assertSame( Admin_Message_Type::SUCCESS, $result->message_type );
        self::assertSame( array( 'view' => 'charge', 'charges' => 99 ), $result->query_params );
    }

    public function test_add_charge_success_numeric_id_redirects_to_new_id(): void {
        $this->guard->expects( self::once() )->method( 'assert_allowed' );

        $this->finance_service->expects( self::once() )
            ->method( 'add_charge' )
            ->willReturn( 42 );

        $result = $this->dispatcher->handle(
            array(),
            array(
                'saveCharge'     => '1',
                'addCharge'      => '1',
                'competition_id' => '2',
                'season'         => '2026',
                'status'         => 'draft',
            )
        );

        self::assertSame( Admin_Message_Type::SUCCESS, $result->message_type );
        self::assertSame( array( 'view' => 'charge', 'charges' => 42 ), $result->query_params );
    }

    public function test_add_charge_success_without_id_redirects_to_charges(): void {
        $this->guard->expects( self::once() )->method( 'assert_allowed' );

        $this->finance_service->expects( self::once() )
            ->method( 'add_charge' )
            ->willReturn( 0 );

        $result = $this->dispatcher->handle(
            array(),
            array(
                'saveCharge'     => '1',
                'addCharge'      => '1',
                'competition_id' => '2',
                'season'         => '2026',
                'status'         => 'draft',
            )
        );

        self::assertSame( Admin_Message_Type::SUCCESS, $result->message_type );
        self::assertSame( array( 'view' => 'charges' ), $result->query_params );
    }

    public function test_add_charge_wp_error_flashes_errors_and_sanitized_form_data(): void {
        $this->guard->expects( self::once() )->method( 'assert_allowed' );

        $wp_error = new Validation_Failed_Exception( array( 'competition' => 'Competition is required' ) );

        $this->finance_service->expects( self::once() )
            ->method( 'add_charge' )
            ->willThrowException( $wp_error );

        $result = $this->dispatcher->handle(
            array(),
            array(
                'saveCharge'     => '1',
                'addCharge'      => '1',
                'competition_id' => '',
                'season'         => '2026',
                'status'         => 'draft',
                'feeClub'        => '25.00',
                'unwanted'       => 'ignored',
            )
        );

        self::assertSame( Admin_Message_Type::ERROR, $result->message_type );
        self::assertSame( array( 'view' => 'charge' ), $result->query_params );
        self::assertArrayHasKey( 'competition', $result->flash_data['errors'] );
        self::assertSame( '2026', $result->flash_data['form_data']['season'] );
        self::assertArrayNotHasKey( 'unwanted', $result->flash_data['form_data'] );
    }

    public function test_edit_charge_success(): void {
        $this->guard->expects( self::once() )->method( 'assert_allowed' );

        $charge = new Charge();
        $charge->set_id( 12 );

        $this->finance_service->expects( self::once() )
            ->method( 'amend_charge' )
            ->with( self::isInstanceOf( stdClass::class ), 12 )
            ->willReturn( $charge );

        $result = $this->dispatcher->handle(
            array( 'charges' => '12' ),
            array(
                'saveCharge' => '1',
                'editCharge' => '1',
                'charges_id' => '12',
                'feeClub'    => '30.00',
                'feeTeam'    => '15.00',
            )
        );

        self::assertSame( Admin_Message_Type::SUCCESS, $result->message_type );
        self::assertSame( array( 'view' => 'charge', 'charges' => 12 ), $result->query_params );
    }

    public function test_edit_charge_wp_error_flashes_errors(): void {
        $this->guard->expects( self::once() )->method( 'assert_allowed' );

        $wp_error = new Validation_Failed_Exception( array( 'date' => 'Invalid date format' ) );

        $this->finance_service->expects( self::once() )
            ->method( 'amend_charge' )
            ->willThrowException( $wp_error );

        $result = $this->dispatcher->handle(
            array( 'charges' => '12' ),
            array(
                'saveCharge' => '1',
                'editCharge' => '1',
                'charges_id' => '12',
                'date'       => 'invalid',
            )
        );

        self::assertSame( Admin_Message_Type::ERROR, $result->message_type );
        self::assertArrayHasKey( 'date', $result->flash_data['errors'] );
    }

    public function test_edit_charge_not_updated_warning(): void {
        $this->guard->expects( self::once() )->method( 'assert_allowed' );

        $this->finance_service->expects( self::once() )
            ->method( 'amend_charge' )
            ->willThrowException( new Charge_Not_Updated_Exception( 'No changes made' ) );

        $result = $this->dispatcher->handle(
            array( 'charges' => '12' ),
            array(
                'saveCharge' => '1',
                'editCharge' => '1',
                'charges_id' => '12',
            )
        );

        self::assertSame( 'No changes made', $result->message );
        self::assertSame( Admin_Message_Type::WARNING, $result->message_type );
    }

    public function test_edit_charge_not_found_error(): void {
        $this->guard->expects( self::once() )->method( 'assert_allowed' );

        $this->finance_service->expects( self::once() )
            ->method( 'amend_charge' )
            ->willThrowException( new Charge_Not_Found_Exception( 'Charge not found' ) );

        $result = $this->dispatcher->handle(
            array( 'charges' => '12' ),
            array(
                'saveCharge' => '1',
                'editCharge' => '1',
                'charges_id' => '12',
            )
        );

        self::assertSame( 'Charge not found', $result->message );
        self::assertSame( Admin_Message_Type::ERROR, $result->message_type );
    }

    public function test_save_charge_without_add_or_edit_flag_returns_invalid_action(): void {
        $this->guard->expects( self::once() )->method( 'assert_allowed' );

        $result = $this->dispatcher->handle(
            array(),
            array(
                'saveCharge' => '1',
            )
        );

        self::assertSame( Admin_Message_Type::ERROR, $result->message_type );
        self::assertSame( array( 'view' => 'charges' ), $result->query_params );
    }

    public function test_constructor_requires_generate_charge_invoices_handler(): void {
        $ctor = new ReflectionMethod( Finance_Charge_Action_Dispatcher::class, '__construct' );
        $params = [];
        foreach ( $ctor->getParameters() as $param ) {
            $params[ $param->getName() ] = $param;
        }

        $this->assertArrayHasKey( 'generate_charge_invoices_handler', $params );
        $this->assertFalse( $params['generate_charge_invoices_handler']->isOptional(), 'generate_charge_invoices_handler must be required.' );
        $this->assertFalse( $params['generate_charge_invoices_handler']->allowsNull(), 'generate_charge_invoices_handler must not allow null.' );
        $this->assertSame( Generate_Charge_Invoices_Handler::class, (string) $params['generate_charge_invoices_handler']->getType() );
    }

    private function deliver_flash( Validation_Failed_Exception $exception, bool $edit ): array {
        $this->guard->method( 'assert_allowed' );
        $method = $edit ? 'amend_charge' : 'add_charge';
        $this->finance_service->method( $method )->willThrowException( $exception );
        $post   = array(
            'saveCharge'     => '1',
            $edit ? 'editCharge' : 'addCharge' => '1',
            'charge_id'      => '5',
            'competition_id' => '1',
            'season'         => '',
            'status'         => 'draft',
        );
        $result = $this->dispatcher->handle( array(), $post );
        $store  = new \Racketmanager\Tests\Helpers\In_Memory_Admin_Flash_Message_Store();
        $adapter = new \Racketmanager\Infrastructure\Wordpress\Admin\Admin_Action_Adapter(
            new \Racketmanager\Services\Admin\Admin_Message_Service( $store ),
            $this->createStub( \Racketmanager\Application\Admin\Ports\Admin_Redirector_Interface::class ),
            new \Racketmanager\Infrastructure\Wordpress\Request\Wp_Http_Request(),
            new \Racketmanager\Infrastructure\Wordpress\Admin\Admin_Flash_Error_Mapper()
        );
        $adapter->deliver_redirect(
            array(
                'redirect'     => 'https://example.test/x',
                'message'      => $result->message,
                'message_type' => 'error',
                'flash_data'   => $result->flash_data,
            )
        );

        return $store->pop();
    }

    public function test_add_charge_coded_errors_reach_flash_as_text(): void {
        $flash = $this->deliver_flash( Validation_Failed_Exception::coded( 'season', \Racketmanager\Application\Finance\Finance_Error::SEASON_REQUIRED ), false );
        self::assertSame( 'Season is required', $this->find_errors( $flash )['season'] );
    }

    public function test_edit_charge_duplicate_reaches_flash_as_text(): void {
        $flash = $this->deliver_flash( Validation_Failed_Exception::coded( 'competition', \Racketmanager\Application\Finance\Finance_Error::CHARGE_ALREADY_EXISTS ), true );
        self::assertSame( 'Charge already exists', $this->find_errors( $flash )['competition'] );
    }

    private function find_errors( array $flash ): array {
        return $flash['flash_data']['errors'] ?? $flash['errors'] ?? array();
    }
}
