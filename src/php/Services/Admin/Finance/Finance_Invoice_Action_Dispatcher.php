<?php

declare( strict_types=1 );

namespace Racketmanager\Services\Admin\Finance;

use Racketmanager\Domain\Shared\Validation_Failed_Exception;
use Racketmanager\Application\Admin\Ports\Finance_Invoice_Action_Dispatcher_Interface;
use Racketmanager\Application\Finance\Commands\Action_Invoice_Handler;
use Racketmanager\Application\Finance\Commands\Set_Invoice_Status_Command;
use Racketmanager\Application\Finance\Commands\Set_Invoice_Status_Handler;
use Racketmanager\Infrastructure\Wordpress\Request\Finance\Finance_Request_Parser;
use Racketmanager\Application\Admin\DTO\Action_Result_DTO;
use Racketmanager\Application\Admin\DTO\Admin_Message_Type;
use Racketmanager\Domain\Shared\Exceptions\Invalid_Argument_Exception;
use Racketmanager\Domain\Shared\Exceptions\Invalid_Status_Exception;
use Racketmanager\Domain\Finance\Exceptions\Invoice_Not_Found_Exception;
use Racketmanager\Domain\Finance\Exceptions\Invoice_Not_Updated_Exception;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Services\Finance_Service;
use Throwable;

/**
 * Dispatches invoice administration requests to the appropriate bulk-action or save handler.
 *
 * The dispatcher validates nonce and capability requirements, sanitises request data, updates invoice state through the finance service or invoice action handler, and returns an action result containing admin messages, redirect query parameters, and optional flash form data.
 */
final readonly class Finance_Invoice_Action_Dispatcher implements Finance_Invoice_Action_Dispatcher_Interface {
    /**
     * Initialise the invoice action handler dependencies.
     *
     * @param Finance_Service            $finance_service Service for finance-related operations.
     * @param Action_Guard_Interface     $action_guard Guard that authorizes or validates actions.
     * @param Action_Invoice_Handler     $action_invoice_handler Handler for invoice-specific actions.
     * @param Set_Invoice_Status_Handler $set_invoice_status_handler Handler for status changes and cancellation with a reason.
     *
     * @return void
     */
    public function __construct(
        private Finance_Service $finance_service,
        private Action_Guard_Interface $action_guard,
        private Action_Invoice_Handler $action_invoice_handler,
        private Set_Invoice_Status_Handler $set_invoice_status_handler,
    ) {
    }

    /**
     * Handles the requested invoice action.
     *
     * Bulk invoice actions take precedence over single invoice saves when both request flags are present.
     *
     * @param array<string, mixed> $query Query parameters for the action request.
     * @param array<string, mixed> $post Posted form data for the action request.
     *
     * @return Action_Result_DTO Result of the handled action, or an empty result when no supported action is requested.
     *
     * @throws Throwable If a delegated action handler fails.
     */
    public function handle( array $query, array $post ): Action_Result_DTO {
        if ( isset( $post['doActionInvoices'] ) && isset( $post['action'] ) ) {
            return $this->handle_bulk_action_invoices( $query, $post );
        }

        if ( isset( $post['saveInvoice'] ) ) {
            return $this->handle_save_invoice( $query, $post );
        }

        return new Action_Result_DTO();
    }

    /**
     * Handles bulk invoice actions and returns an admin action result.
     *
     * Validates the bulk action nonce and capability before dispatching each selected invoice action; individual invoice failures are collected into the returned message instead of aborting the batch.
     *
     * @param array<string, mixed> $query Request query parameters used to resolve the current admin view.
     * @param array<string, mixed> $post Submitted form data containing selected invoice IDs and the bulk action.
     *
     * @return Action_Result_DTO Result message, message type, and redirect query parameters for the admin response.
     */
    private function handle_bulk_action_invoices( array $query, array $post ): Action_Result_DTO {
        $view = isset( $query['view'] ) ? sanitize_text_field( wp_unslash( strval( $query['view'] ) ) ) : 'club-invoices';

        try {
            $this->action_guard->assert_allowed( 'racketmanager_nonce', 'racketmanager_invoices-bulk', 'edit_leagues' );
        } catch ( Invalid_Status_Exception $e ) {
            return new Action_Result_DTO(
                message: $e->getMessage(),
                message_type: Admin_Message_Type::ERROR,
                query_params: array( 'view' => $view ),
            );
        }

        $invoices = isset( $post['invoice'] ) ? array_map( 'intval', (array) $post['invoice'] ) : array();
        $action   = isset( $post['action'] ) ? sanitize_text_field( wp_unslash( strval( $post['action'] ) ) ) : '';

        if ( empty( $invoices ) || '' === $action ) {
            return new Action_Result_DTO(
                message: __( 'No invoices selected', 'racketmanager' ),
                message_type: Admin_Message_Type::WARNING,
                query_params: array( 'view' => $view ),
            );
        }

        $messages      = array();
        $message_error = ! in_array( $action, array( 'resend', 'delete' ), true );

        foreach ( $invoices as $invoice_id ) {
            try {
                $command    = Finance_Request_Parser::action_invoice( $invoice_id, $action );
                $msg        = $this->action_invoice_handler->handle( $command );
                $messages[] = $msg;
            } catch ( Invoice_Not_Found_Exception | Invalid_Argument_Exception $e ) {
                $messages[]    = $e->getMessage();
                $message_error = true;
            }
        }

        $message = implode( '<br>', $messages );

        return new Action_Result_DTO(
            message: $message,
            message_type: $message_error ? Admin_Message_Type::ERROR : Admin_Message_Type::SUCCESS,
            query_params: array( 'view' => $view ),
        );
    }

    /**
     * Handles an invoice save request and returns the admin action result.
     *
     * Validates permissions, resolves the invoice ID from request data, sanitises submitted fields, and attempts to update the invoice status and purchase order.
     *
     * @param array<string, mixed> $query Query parameters used to resolve the invoice context.
     * @param array<string, mixed> $post Submitted form data containing invoice fields.
     *
     * @return Action_Result_DTO Result message, redirect query parameters, and optional flash validation data.
     *
     * @throws Invoice_Not_Found_Exception When the invoice ID is invalid.
     */
    private function handle_save_invoice( array $query, array $post ): Action_Result_DTO {
        $invoice_id   = $this->resolve_invoice_id( $query, $post );
        $query_params = $this->invoice_query_params( $invoice_id );
        $form_data    = $this->sanitize_form_data( $post );

        try {
            $this->action_guard->assert_allowed( 'racketmanager_nonce', 'racketmanager_manage-invoice', 'edit_leagues' );
            if ( empty( $invoice_id ) ) {
                $query_params = array( 'view' => 'club-invoices' );
                throw new Invoice_Not_Found_Exception( esc_html__( 'Invalid invoice', 'racketmanager' ) );
            }
            $status         = $this->sanitized_post_field( $post, 'status' );
            $purchase_order = $this->sanitized_post_field( $post, 'purchaseOrder' );
            $status_reason  = $this->sanitized_post_field( $post, 'statusReason' );

            $this->validate_save_request( $status );
            $invoice = $this->load_invoice( $invoice_id );
            $this->apply_status_change( $invoice_id, $invoice, $status, $status_reason );
            $this->apply_purchase_order( $invoice_id, $invoice, $purchase_order );

            return new Action_Result_DTO(
                message: __( 'Invoice updated', 'racketmanager' ),
                message_type: Admin_Message_Type::SUCCESS,
                query_params: $query_params,
            );
        } catch ( Validation_Failed_Exception $e ) {
            return $this->field_error_result( $query_params, $e->errors, $e->getMessage(), $form_data );
        } catch ( Invalid_Status_Exception | Invoice_Not_Found_Exception | Invoice_Not_Updated_Exception $e ) {
            return $this->error_result(
                $e->getMessage(),
                $query_params,
                $e instanceof Invoice_Not_Updated_Exception ? Admin_Message_Type::WARNING : Admin_Message_Type::ERROR,
            );
        }
    }

    /**
     * Validates the submitted invoice status.
     *
     * @param string $status Submitted status.
     *
     * @return void
     * @throws Validation_Failed_Exception When no status is selected.
     */
    private function validate_save_request( string $status ): void {
        if ( '' === $status ) {
            $message = __( 'Please select an invoice status', 'racketmanager' );
            throw new Validation_Failed_Exception( array( 'status' => $message ), $message ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }
    }

    /**
     * Loads an invoice by ID.
     *
     * @param int $invoice_id Invoice ID.
     *
     * @return object Invoice.
     * @throws Invoice_Not_Found_Exception When the invoice does not exist.
     */
    private function load_invoice( int $invoice_id ): object {
        $invoice = $this->finance_service->get_invoice( $invoice_id );
        if ( ! $invoice ) {
            throw new Invoice_Not_Found_Exception( esc_html( sprintf( 'Invoice %d not found', $invoice_id ) ) );
        }
        return $invoice;
    }

    /**
     * Resends the invoice or changes its status when requested.
     *
     * @param int    $invoice_id Invoice ID.
     * @param object $invoice Invoice.
     * @param string $status Requested status.
     * @param string $status_reason Reason for the status change.
     *
     * @return void
     * @throws Validation_Failed_Exception When the resend fails or a status change lacks a reason.
     */
    private function apply_status_change( int $invoice_id, object $invoice, string $status, string $status_reason ): void {
        if ( 'resend' === $status ) {
            if ( ! $this->finance_service->send_invoice( $invoice_id, true ) ) {
                throw new Validation_Failed_Exception( array( 'status' => __( 'Error on invoice resend', 'racketmanager' ) ), __( 'Error updating invoice', 'racketmanager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            }
        } elseif ( $status !== $invoice->get_status() ) {
            if ( '' === $status_reason ) {
                $message = __( 'A reason is required to change an invoice status', 'racketmanager' );
                throw new Validation_Failed_Exception( array( 'statusReason' => $message ), $message ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            }
            $this->set_invoice_status_handler->handle( new Set_Invoice_Status_Command( $invoice_id, $status, $status_reason ) );
        }
    }

    /**
     * Saves the purchase order when it has changed.
     *
     * @param int    $invoice_id Invoice ID.
     * @param object $invoice Invoice.
     * @param string $purchase_order Submitted purchase order.
     *
     * @return void
     * @throws Invoice_Not_Updated_Exception When the purchase order cannot be saved.
     */
    private function apply_purchase_order( int $invoice_id, object $invoice, string $purchase_order ): void {
        if ( $purchase_order !== (string) $invoice->get_purchase_order() ) {
            try {
                $saved = $this->finance_service->set_purchase_order_for_invoice( $invoice_id, $purchase_order );
            } catch ( Invalid_Argument_Exception $e ) {
                throw new Invoice_Not_Updated_Exception( esc_html( $e->getMessage() ), previous: $e ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            }
            if ( ! $saved ) {
                throw new Invoice_Not_Updated_Exception( esc_html__( 'Purchase order not saved', 'racketmanager' ) );
            }
        }
    }

    /**
     * Resolves the invoice ID from posted data, falling back to the query string.
     *
     * @param array<string, mixed> $query Query parameters.
     * @param array<string, mixed> $post Posted form data.
     *
     * @return int Invoice ID, or 0 when none supplied.
     */
    private function resolve_invoice_id( array $query, array $post ): int {
        if ( isset( $post['invoice_id'] ) && '' !== strval( $post['invoice_id'] ) ) {
            return intval( $post['invoice_id'] );
        }
        return isset( $query['invoice'] ) ? intval( $query['invoice'] ) : 0;
    }

    /**
     * Reads and sanitises a single posted text field.
     *
     * @param array<string, mixed> $post Posted form data.
     * @param string               $key Field name.
     *
     * @return string Sanitised value, or an empty string when absent.
     */
    private function sanitized_post_field( array $post, string $key ): string {
        return isset( $post[ $key ] ) ? sanitize_text_field( wp_unslash( strval( $post[ $key ] ) ) ) : '';
    }

    /**
     * Builds the redirect query parameters for a single invoice view.
     *
     * @param int $invoice_id Invoice ID.
     *
     * @return array{view: string, invoice: int}
     */
    private function invoice_query_params( int $invoice_id ): array {
        return array(
            'view'    => 'invoice',
            'invoice' => $invoice_id,
        );
    }

    /**
     * Builds an error result carrying a field error and the submitted form data.
     *
     * @param array<string, mixed>  $query_params Redirect query parameters.
     * @param array<string, string> $errors Field-keyed error messages.
     * @param string                $message Top-level message.
     * @param array<string, mixed>  $form_data Sanitised form data.
     *
     * @return Action_Result_DTO
     */
    private function field_error_result( array $query_params, array $errors, string $message, array $form_data ): Action_Result_DTO {
        return new Action_Result_DTO(
            message: $message,
            message_type: Admin_Message_Type::ERROR,
            query_params: $query_params,
            flash_data: array(
                'errors'    => $errors,
                'form_data' => $form_data,
            ),
        );
    }

    /**
     * Builds a plain result without flash data.
     *
     * @param string               $message Message to display.
     * @param array<string, mixed> $query_params Redirect query parameters.
     * @param Admin_Message_Type   $message_type Message type.
     *
     * @return Action_Result_DTO
     */
    private function error_result( string $message, array $query_params, Admin_Message_Type $message_type = Admin_Message_Type::ERROR ): Action_Result_DTO {
        return new Action_Result_DTO(
            message: $message,
            message_type: $message_type,
            query_params: $query_params,
        );
    }

    /**
     * Sanitises scalar values and array contents recursively.
     *
     * Converts array keys and scalar values to sanitised strings, and replaces non-scalar, non-array values with null.
     *
     * @param mixed $value Value to sanitize.
     *
     * @return array<array-key, mixed>|string|null Sanitized array, sanitized scalar string, or null for unsupported values.
     */
    private function sanitize_recursive( mixed $value ): mixed {
        if ( is_array( $value ) ) {
            $cleaned = array();
            foreach ( $value as $k => $v ) {
                $clean_key             = is_scalar( $k ) ? sanitize_text_field( wp_unslash( strval( $k ) ) ) : $k;
                $cleaned[ $clean_key ] = $this->sanitize_recursive( $v );
            }
            return $cleaned;
        }
        if ( is_scalar( $value ) ) {
            return sanitize_text_field( wp_unslash( strval( $value ) ) );
        }
        return null;
    }

    /**
     * Filters and sanitises whitelisted form fields.
     *
     * @param array<string, mixed> $post Submitted form data keyed by field name.
     *
     * @return array{invoice_id?: mixed, status?: mixed, purchaseOrder?: mixed, statusReason?: mixed} Sanitized whitelisted form data.
     */
    private function sanitize_form_data( array $post ): array {
        $whitelist = array( 'invoice_id', 'status', 'purchaseOrder', 'statusReason' );
        $sanitized = array();

        foreach ( $whitelist as $field ) {
            if ( ! isset( $post[ $field ] ) ) {
                continue;
            }
            $sanitized[ $field ] = $this->sanitize_recursive( $post[ $field ] );
        }

        return $sanitized;
    }
}
