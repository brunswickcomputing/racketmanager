<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Services\Admin\Finance;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Finance\Commands\Action_Invoice_Command;
use Racketmanager\Application\Finance\Commands\Action_Invoice_Handler;
use Racketmanager\Application\Finance\Commands\Set_Invoice_Status_Handler;
use Racketmanager\Application\Admin\DTO\Admin_Message_Type;
use Racketmanager\Domain\Finance\Invoice;
use Racketmanager\Domain\Shared\Exceptions\Invalid_Argument_Exception;
use Racketmanager\Domain\Shared\Exceptions\Invalid_Status_Exception;
use Racketmanager\Domain\Finance\Exceptions\Invoice_Not_Found_Exception;
use Racketmanager\Domain\Finance\Exceptions\Invoice_Not_Updated_Exception;
use Racketmanager\Services\Admin\Finance\Finance_Invoice_Action_Dispatcher;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Services\Finance_Service;
use Racketmanager\Domain\Shared\Validation_Failed_Exception;
use Racketmanager\Application\Payment\Ports\Payment_Gateway_Interface;
use Racketmanager\Application\Ports\Locale_Currency_Interface;
use Racketmanager\Application\Ports\View_Renderer_Interface;
use Racketmanager\Domain\Club\Ports\Club_Repository_Interface;
use Racketmanager\Domain\Finance\Ports\Charge_Repository_Interface;
use Racketmanager\Domain\Finance\Ports\Invoice_Repository_Interface;
use Racketmanager\Domain\Tournament\Ports\Tournament_Repository_Interface;
use Racketmanager\Infrastructure\Wordpress\Messages\Finance_Message_Lookup;
use Racketmanager\Infrastructure\Wordpress\Options\Option_Service;
use Racketmanager\Services\Competition_Service;
use Racketmanager\Services\Player_Service;
use Racketmanager\Application\Mail\Mailer_Interface;
use Racketmanager\Tests\Support\Fixed_Clock;

require_once __DIR__ . '/../../../../wp-stubs.php';

#[AllowMockObjectsWithoutExpectations]
final class Finance_Invoice_Action_Dispatcher_Test extends TestCase {

    private Finance_Service $finance_service;
    private Action_Guard_Interface $guard;
    private Action_Invoice_Handler $action_invoice_handler;
    private Finance_Invoice_Action_Dispatcher $dispatcher;
    private Set_Invoice_Status_Handler $status_handler;

    protected function setUp(): void {
        parent::setUp();
        $this->finance_service        = $this->createMock( Finance_Service::class );
        $this->guard                  = $this->createMock( Action_Guard_Interface::class );
        $this->action_invoice_handler = new Action_Invoice_Handler( $this->finance_service );
        $this->status_handler         = $this->createMock( Set_Invoice_Status_Handler::class );
        $this->dispatcher             = new Finance_Invoice_Action_Dispatcher(
            $this->finance_service,
            $this->guard,
            $this->action_invoice_handler,
            $this->status_handler
        );
    }

    public function test_unhandled_action_returns_empty_dto(): void {
        $result = $this->dispatcher->handle( array(), array() );
        self::assertNull( $result->message );
    }

    public function test_bulk_invoices_guard_failure(): void {
        $this->guard->expects( self::once() )
            ->method( 'assert_allowed' )
            ->with( 'racketmanager_nonce', 'racketmanager_invoices-bulk', 'edit_leagues' )
            ->willThrowException( new Invalid_Status_Exception( 'Unauthorized' ) );

        $this->finance_service->expects( self::never() )->method( 'action_invoice' );

        $result = $this->dispatcher->handle(
            array( 'view' => 'club-invoices' ),
            array(
                'doActionInvoices' => '1',
                'action'           => 'paid',
                'invoice'          => array( 10 ),
            )
        );

        self::assertSame( 'Unauthorized', $result->message );
        self::assertSame( Admin_Message_Type::ERROR, $result->message_type );
        self::assertSame( array( 'view' => 'club-invoices' ), $result->query_params );
    }

    public function test_bulk_invoices_empty_selection_warning(): void {
        $this->guard->expects( self::once() )->method( 'assert_allowed' );
        $this->finance_service->expects( self::never() )->method( 'action_invoice' );

        $result = $this->dispatcher->handle(
            array( 'view' => 'player-invoices' ),
            array(
                'doActionInvoices' => '1',
                'action'           => 'paid',
                'invoice'          => array(),
            )
        );

        self::assertSame( Admin_Message_Type::WARNING, $result->message_type );
        self::assertSame( 'No invoices selected', $result->message );
        self::assertSame( array( 'view' => 'player-invoices' ), $result->query_params );
    }

    public function test_bulk_invoices_delete_success(): void {
        $this->guard->expects( self::once() )->method( 'assert_allowed' );
        $this->finance_service->expects( self::once() )
            ->method( 'action_invoice' )
            ->with( 25, 'delete' )
            ->willReturn( 'Invoice 25 deleted' );

        $result = $this->dispatcher->handle(
            array( 'view' => 'club-invoices' ),
            array(
                'doActionInvoices' => '1',
                'action'           => 'delete',
                'invoice'          => array( '25' ),
            )
        );

        self::assertSame( Admin_Message_Type::SUCCESS, $result->message_type );
        self::assertSame( 'Invoice 25 deleted', $result->message );
    }

    public function test_bulk_invoices_invalid_argument_exception_gives_error(): void {
        $this->guard->expects( self::once() )->method( 'assert_allowed' );
        $this->finance_service->expects( self::once() )
            ->method( 'action_invoice' )
            ->willThrowException( new Invalid_Argument_Exception( 'Missing action parameter' ) );

        $result = $this->dispatcher->handle(
            array( 'view' => 'club-invoices' ),
            array(
                'doActionInvoices' => '1',
                'action'           => 'invalid_action',
                'invoice'          => array( 25 ),
            )
        );

        self::assertSame( Admin_Message_Type::ERROR, $result->message_type );
        self::assertSame( 'Missing action parameter', $result->message );
    }

    public function test_bulk_invoices_not_found_exception_gives_error(): void {
        $this->guard->expects( self::once() )->method( 'assert_allowed' );
        $this->finance_service->expects( self::once() )
            ->method( 'action_invoice' )
            ->willThrowException( new Invoice_Not_Found_Exception( 'Invoice not found' ) );

        $result = $this->dispatcher->handle(
            array(),
            array(
                'doActionInvoices' => '1',
                'action'           => 'delete',
                'invoice'          => array( 99 ),
            )
        );

        self::assertSame( Admin_Message_Type::ERROR, $result->message_type );
        self::assertSame( 'Invoice not found', $result->message );
    }

    public function test_bulk_invoices_executes_injected_handler_with_command(): void {
        $this->guard->expects( self::once() )->method( 'assert_allowed' );

        $handler = $this->createMock( Action_Invoice_Handler::class );
        $handler->expects( self::once() )
            ->method( 'handle' )
            ->with(
                self::callback(
                    function ( Action_Invoice_Command $cmd ): bool {
                        return 42 === $cmd->invoice_id && 'delete' === $cmd->action;
                    }
                )
            )
            ->willReturn( 'Invoice #42 deleted' );

        $dispatcher = new Finance_Invoice_Action_Dispatcher(
            $this->finance_service,
            $this->guard,
            action_invoice_handler: $handler,
            set_invoice_status_handler: $this->createMock( Set_Invoice_Status_Handler::class )
        );

        $result = $dispatcher->handle(
            array( 'view' => 'club-invoices' ),
            array(
                'doActionInvoices' => '1',
                'action'           => 'delete',
                'invoice'          => array( 42 ),
            )
        );

        self::assertSame( Admin_Message_Type::SUCCESS, $result->message_type );
        self::assertSame( 'Invoice #42 deleted', $result->message );
    }

    public function test_bulk_invoices_multiple_mixed_outcomes_aggregates_messages_and_errors(): void {
        $this->guard->expects( self::once() )->method( 'assert_allowed' );

        $handler = $this->createMock( Action_Invoice_Handler::class );
        $handler->expects( self::exactly( 2 ) )
            ->method( 'handle' )
            ->willReturnCallback(
                function ( Action_Invoice_Command $cmd ): string {
                    if ( 10 === $cmd->invoice_id ) {
                          return 'Invoice 10 deleted';
                    }
                    throw new Invoice_Not_Found_Exception( 'Invoice 20 missing' );
                }
            );

        $dispatcher = new Finance_Invoice_Action_Dispatcher(
            $this->finance_service,
            $this->guard,
            action_invoice_handler: $handler,
            set_invoice_status_handler: $this->createMock( Set_Invoice_Status_Handler::class )
        );

        $result = $dispatcher->handle(
            array( 'view' => 'club-invoices' ),
            array(
                'doActionInvoices' => '1',
                'action'           => 'delete',
                'invoice'          => array( 10, 20 ),
            )
        );

        self::assertSame( Admin_Message_Type::ERROR, $result->message_type );
        self::assertSame( 'Invoice 10 deleted<br>Invoice 20 missing', $result->message );
    }

    public function test_bulk_cancelled_is_rejected_by_real_action_handler_without_saving(): void {
        $invoice = new Invoice();
        $invoice->set_id( 25 );
        $invoice->set_status( 'draft' );
        $repository = $this->createMock( Invoice_Repository_Interface::class );
        $repository->method( 'find_by_id' )->willReturn( $invoice );
        $repository->expects( self::never() )->method( 'save' );
        $service = new Finance_Service(
            $this->createStub( Charge_Repository_Interface::class ),
            $repository,
            $this->createStub( Club_Repository_Interface::class ),
            $this->createStub( Tournament_Repository_Interface::class ),
            $this->createStub( Competition_Service::class ),
            $this->createStub( Player_Service::class ),
            $this->createStub( Payment_Gateway_Interface::class ),
            $this->createStub( Mailer_Interface::class ),
            $this->createStub( Option_Service::class ),
            $this->createStub( Locale_Currency_Interface::class ),
            $this->createStub( View_Renderer_Interface::class ),
            new Fixed_Clock( '2026-06-01 12:00:00' )
        );
        $this->status_handler->expects( self::never() )->method( 'handle' );
        $dispatcher = new Finance_Invoice_Action_Dispatcher( $service, $this->guard, new Action_Invoice_Handler( $service ), $this->status_handler );

        $result = $dispatcher->handle( array(), array( 'doActionInvoices' => '1', 'action' => 'cancelled', 'invoice' => array( 25 ) ) );

        self::assertSame( Finance_Message_Lookup::invalid_parameter( 'cancelled' ), $result->message );
        self::assertSame( Admin_Message_Type::ERROR, $result->message_type );
        self::assertSame( 'draft', $invoice->get_status() );
    }

    public function test_save_invoice_guard_failure(): void {
        $this->guard->expects( self::once() )
            ->method( 'assert_allowed' )
            ->with( 'racketmanager_nonce', 'racketmanager_manage-invoice', 'edit_leagues' )
            ->willThrowException( new Invalid_Status_Exception( 'Invalid nonce' ) );

        $result = $this->dispatcher->handle(
            array( 'invoice' => '10' ),
            array(
                'saveInvoice' => '1',
                'invoice_id'  => '10',
            )
        );

        self::assertSame( 'Invalid nonce', $result->message );
        self::assertSame( Admin_Message_Type::ERROR, $result->message_type );
        self::assertSame( array( 'view' => 'invoice', 'invoice' => 10 ), $result->query_params );
    }

    public function test_save_invoice_empty_id_error(): void {
        $this->guard->expects( self::once() )->method( 'assert_allowed' );

        $result = $this->dispatcher->handle(
            array(),
            array(
                'saveInvoice' => '1',
                'invoice_id'  => '',
            )
        );

        self::assertSame( Admin_Message_Type::ERROR, $result->message_type );
        self::assertSame( array( 'view' => 'club-invoices' ), $result->query_params );
    }

    private function save( array $extra ): \Racketmanager\Application\Admin\DTO\Action_Result_DTO {
        return $this->dispatcher->handle( array(), array_merge( array( 'saveInvoice' => '1', 'invoice_id' => '10' ), $extra ) );
    }

    public function test_save_invoice_status_change_with_reason_uses_handler_and_skips_unchanged_po(): void {
        $this->guard->expects( self::once() )->method( 'assert_allowed' );
        $this->finance_service->method( 'get_invoice' )->willReturn( new Invoice() );
        $this->finance_service->expects( self::never() )->method( 'set_purchase_order_for_invoice' );
        $this->status_handler->expects( self::once() )->method( 'handle' )->with(
            self::callback( static fn( $c ): bool => 10 === $c->invoice_id && 'cancelled' === $c->status && 'Duplicate' === $c->reason )
        );

        $result = $this->save( array( 'status' => 'cancelled', 'statusReason' => 'Duplicate', 'purchaseOrder' => '' ) );

        self::assertSame( Admin_Message_Type::SUCCESS, $result->message_type );
        self::assertSame( array( 'view' => 'invoice', 'invoice' => 10 ), $result->query_params );
    }

    public function test_save_invoice_status_change_without_reason_is_rejected(): void {
        $this->guard->expects( self::once() )->method( 'assert_allowed' );
        $this->finance_service->method( 'get_invoice' )->willReturn( new Invoice() );
        $this->status_handler->expects( self::never() )->method( 'handle' );

        $result = $this->save( array( 'status' => 'paid', 'purchaseOrder' => '' ) );

        self::assertSame( Admin_Message_Type::ERROR, $result->message_type );
        self::assertArrayHasKey( 'statusReason', $result->flash_data['errors'] );
    }

    public function test_save_invoice_purchase_order_only_edit_needs_no_reason(): void {
        $this->guard->expects( self::once() )->method( 'assert_allowed' );
        $this->finance_service->method( 'get_invoice' )->willReturn( new Invoice() );
        $this->status_handler->expects( self::never() )->method( 'handle' );
        $this->finance_service->expects( self::once() )->method( 'set_purchase_order_for_invoice' )->with( 10, 'PO-1' )->willReturn( true );

        $result = $this->save( array( 'status' => 'draft', 'purchaseOrder' => 'PO-1' ) );

        self::assertSame( Admin_Message_Type::SUCCESS, $result->message_type );
    }

    public function test_save_invoice_purchase_order_failed_save_returns_warning(): void {
        $this->finance_service->method( 'get_invoice' )->willReturn( new Invoice() );
        $this->finance_service->expects( self::once() )->method( 'set_purchase_order_for_invoice' )->with( 10, 'PO-1' )->willReturn( false );
        $this->status_handler->expects( self::never() )->method( 'handle' );

        $result = $this->save( array( 'status' => 'draft', 'purchaseOrder' => 'PO-1' ) );

        self::assertSame( Admin_Message_Type::WARNING, $result->message_type );
        self::assertSame( 'Purchase order not saved', $result->message );
    }

    public function test_save_invoice_purchase_order_invalid_argument_does_not_report_success(): void {
        $this->finance_service->method( 'get_invoice' )->willReturn( new Invoice() );
        $this->finance_service->expects( self::once() )->method( 'set_purchase_order_for_invoice' )
            ->willThrowException( new Invalid_Argument_Exception( 'Invalid purchase order' ) );

        $result = $this->save( array( 'status' => 'draft', 'purchaseOrder' => 'PO-1' ) );

        self::assertSame( Admin_Message_Type::WARNING, $result->message_type );
        self::assertSame( 'Invalid purchase order', $result->message );
    }

    public function test_save_invoice_resend_sends_without_status_change(): void {
        $this->guard->expects( self::once() )->method( 'assert_allowed' );
        $this->finance_service->method( 'get_invoice' )->willReturn( new Invoice() );
        $this->finance_service->expects( self::once() )->method( 'send_invoice' )->with( 10, true )->willReturn( true );
        $this->status_handler->expects( self::never() )->method( 'handle' );

        $result = $this->save( array( 'status' => 'resend', 'purchaseOrder' => '' ) );

        self::assertSame( Admin_Message_Type::SUCCESS, $result->message_type );
    }

    public function test_save_invoice_resend_failure_flashes_errors_and_form_data(): void {
        $this->guard->expects( self::once() )->method( 'assert_allowed' );
        $this->finance_service->method( 'get_invoice' )->willReturn( new Invoice() );
        $this->finance_service->method( 'send_invoice' )->willReturn( false );

        $result = $this->save( array( 'status' => 'resend', 'purchaseOrder' => 'PO-1234', 'unwanted' => 'x' ) );

        self::assertSame( Admin_Message_Type::ERROR, $result->message_type );
        self::assertArrayHasKey( 'status', $result->flash_data['errors'] );
        self::assertSame( 'PO-1234', $result->flash_data['form_data']['purchaseOrder'] );
        self::assertArrayNotHasKey( 'unwanted', $result->flash_data['form_data'] );
    }

    public function test_save_invoice_not_found_error(): void {
        $this->guard->expects( self::once() )->method( 'assert_allowed' );
        $this->finance_service->method( 'get_invoice' )->willReturn( null );

        $result = $this->save( array( 'status' => 'draft' ) );

        self::assertSame( Admin_Message_Type::ERROR, $result->message_type );
    }

    public function test_save_invoice_handler_not_found_is_mapped(): void {
        $this->guard->method( 'assert_allowed' );
        $this->finance_service->method( 'get_invoice' )->willReturn( new Invoice() );
        $this->status_handler->method( 'handle' )->willThrowException( new Invoice_Not_Found_Exception( 'Invoice not found' ) );

        $result = $this->save( array( 'status' => 'sent', 'statusReason' => 'r' ) );

        self::assertSame( 'Invoice not found', $result->message );
        self::assertSame( Admin_Message_Type::ERROR, $result->message_type );
    }

    public function test_save_invoice_not_updated_warning(): void {
        $this->guard->method( 'assert_allowed' );
        $this->finance_service->method( 'get_invoice' )->willReturn( new Invoice() );
        $this->status_handler->method( 'handle' )->willThrowException( new Invoice_Not_Updated_Exception( 'Paid invoice' ) );

        $result = $this->save( array( 'status' => 'sent', 'statusReason' => 'r' ) );

        self::assertSame( 'Paid invoice', $result->message );
        self::assertSame( Admin_Message_Type::WARNING, $result->message_type );
    }

    public function test_save_invoice_without_status_returns_field_error_without_mutating_invoice(): void {
        $this->guard->expects( self::once() )->method( 'assert_allowed' );

        $result = $this->dispatcher->handle(
            array(),
            array(
                'saveInvoice'   => '1',
                'invoice_id'    => '10',
                'purchaseOrder' => '',
            )
        );

        self::assertSame( Admin_Message_Type::ERROR, $result->message_type );
        self::assertSame( array( 'view' => 'invoice', 'invoice' => 10 ), $result->query_params );
        self::assertSame( 'Please select an invoice status', $result->flash_data['errors']['status'] );
        self::assertSame( array( 'invoice_id' => '10', 'purchaseOrder' => '' ), $result->flash_data['form_data'] );
    }

    public function test_constructor_requires_action_invoice_handler(): void {
        $ctor = new \ReflectionMethod( Finance_Invoice_Action_Dispatcher::class, '__construct' );
        $params = [];
        foreach ( $ctor->getParameters() as $param ) {
            $params[ $param->getName() ] = $param;
        }

        $this->assertArrayHasKey( 'action_invoice_handler', $params );
        $this->assertFalse( $params['action_invoice_handler']->isOptional(), 'action_invoice_handler must be required.' );
        $this->assertFalse( $params['action_invoice_handler']->allowsNull(), 'action_invoice_handler must not allow null.' );
        $this->assertSame( Action_Invoice_Handler::class, (string) $params['action_invoice_handler']->getType() );
    }
}
