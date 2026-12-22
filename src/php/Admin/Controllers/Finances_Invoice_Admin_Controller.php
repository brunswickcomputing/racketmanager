<?php
declare( strict_types=1 );

namespace Racketmanager\Admin\Controllers;

use Racketmanager\Admin\Presenters\Admin_Message_Mapper;
use Racketmanager\Admin\View_Models\Error_Bag;
use Racketmanager\Infrastructure\Wordpress\Messages\Finance_Message_Lookup;
use Racketmanager\Domain\DTO\Finance\Invoice_Full_Details_DTO;
use Racketmanager\Domain\Finance\Exceptions\Invoice_Not_Found_Exception;
use Racketmanager\Presentation\Presenters\Invoice_Presenter;
use Racketmanager\Application\Admin\Ports\Finance_Invoice_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Infrastructure\Wordpress\Templates\Template_Tag_Dispatcher;
use Racketmanager\Application\Ports\Invoice_Query_Service_Interface;
use Throwable;

/**
 * Controller for the admin invoice detail page.
 *
 * Coordinates invoice lookup, action handling, permission checks, form-state recovery,
 * presentation, and redirect responses for finance invoice administration.
 *
 * @package RacketManager
 * @subpackage Admin/Controllers
 */
final readonly class Finances_Invoice_Admin_Controller {

    /**
     * Initialises the service with required finance, dispatching, guard, and presentation dependencies.
     *
     * @param Invoice_Query_Service_Interface             $finance_service Finance service used for invoice-related operations.
     * @param Finance_Invoice_Action_Dispatcher_Interface $finance_invoice_dispatcher Dispatcher for finance invoice actions.
     * @param Action_Guard_Interface                      $action_guard Guard used to validate or authorize actions.
     * @param Invoice_Presenter                           $invoice_presenter Presenter used to format invoice data.
     *
     * @return void
     */
    public function __construct(
        private Invoice_Query_Service_Interface $finance_service,
        private Finance_Invoice_Action_Dispatcher_Interface $finance_invoice_dispatcher,
        private Action_Guard_Interface $action_guard,
        private Invoice_Presenter $invoice_presenter,
    ) {
    }

    /**
     * Handles the admin invoice page request, processing invoice saves or preparing invoice data for display.
     *
     * @param array $query Query parameters used to identify the invoice, charge, club, and target tab.
     * @param array $post Posted form data used to dispatch invoice save actions.
     * @param array $flash_data Optional flash data containing validation errors or previously submitted form data.
     *
     * @return array Response data containing either redirect and flash message details after saving, or a view model for rendering the invoice page.
     * @throws Invoice_Not_Found_Exception | Throwable When the invoice cannot be found.
     */
    /**
     * Handles the admin invoice page request, processing invoice saves or preparing invoice data for display.
     *
     * @param array $query Query parameters used to identify the invoice, charge, club, and target tab.
     * @param array $post Posted form data used to dispatch invoice save actions.
     * @param array $flash_data Optional flash data containing validation errors or previously submitted form data.
     *
     * @return array Response data containing either redirect and flash message details after saving, or a view model for rendering the invoice page.
     * @throws Invoice_Not_Found_Exception | Throwable When the invoice cannot be found.
     */
    public function invoice_page( array $query, array $post, array $flash_data = array() ): array {
        if ( isset( $post['saveInvoice'] ) ) {
            return $this->handle_save_invoice( $query, $post );
        }

        $this->action_guard->assert_capability( 'edit_leagues' );

        $invoice = $this->resolve_invoice( $query );

        $this->apply_flash_form_data( $invoice, $flash_data );

        $errors       = is_array( $flash_data['errors'] ?? null ) ? new Error_Bag( $flash_data['errors'] ) : new Error_Bag();
        $invoice_view = Template_Tag_Dispatcher::render( 'invoice', [ 'id' => $invoice->invoice->get_id() ] );

        $view_model = $this->invoice_presenter->present_admin_invoice_page(
            invoice: $invoice,
            invoice_view: $invoice_view,
            errors: $errors,
            status_reason_input: isset( $flash_data['form_data']['statusReason'] ) && is_string( $flash_data['form_data']['statusReason'] )
                ? sanitize_text_field( $flash_data['form_data']['statusReason'] )
                : '',
        );

        return array(
            'view_model' => $view_model,
        );
    }

    /**
     * Resolves the full invoice details from the query parameters.
     *
     * @param array $query Query parameters containing charge, club, or invoice ID.
     *
     * @return Invoice_Full_Details_DTO
     * @throws Invoice_Not_Found_Exception When neither a valid charge/club pair nor invoice ID is supplied.
     */
    private function resolve_invoice( array $query ): Invoice_Full_Details_DTO {
        $charge_id  = isset( $query['charge'] ) ? intval( $query['charge'] ) : null;
        $club_id    = isset( $query['club'] ) ? intval( $query['club'] ) : null;
        $invoice_id = isset( $query['invoice'] ) ? intval( $query['invoice'] ) : null;

        if ( $charge_id && $club_id ) {
            $found = $this->finance_service->get_invoice_by_charge_and_club( $charge_id, $club_id );

            return $this->finance_service->get_full_invoice_details( $found->get_id() );
        }

        if ( $invoice_id ) {
            return $this->finance_service->get_full_invoice_details( $invoice_id );
        }

        throw new Invoice_Not_Found_Exception( esc_html( Finance_Message_Lookup::invoice_not_found( $invoice_id ) ) );
    }

    /**
     * Rehydrates previously submitted form data onto the invoice entity if present in flash data.
     *
     * @param Invoice_Full_Details_DTO $invoice Invoice details DTO whose underlying invoice entity will be updated.
     * @param array                    $flash_data Flash data holding form data.
     *
     * @return void
     */
    private function apply_flash_form_data( Invoice_Full_Details_DTO $invoice, array $flash_data ): void {
        $form_data = $flash_data['form_data'] ?? array();
        if ( empty( $form_data ) || ! isset( $invoice->invoice ) ) {
            return;
        }

        if ( isset( $form_data['purchaseOrder'] ) && method_exists( $invoice->invoice, 'set_purchase_order' ) ) {
            $invoice->invoice->set_purchase_order( sanitize_text_field( strval( $form_data['purchaseOrder'] ) ) );
        }

        if ( isset( $form_data['status'] ) && method_exists( $invoice->invoice, 'set_status' ) ) {
            $invoice->invoice->set_status( sanitize_text_field( strval( $form_data['status'] ) ) );
        }
    }

    /**
     * Handles invoice save input and returns redirect, message, and flash response data.
     *
     * Delegates the invoice action to the finance invoice dispatcher, applies any tab override
     * or additional query parameters returned by the dispatcher, and builds the finance screen redirect URL.
     *
     * @param array $query Query parameters for the current finance request.
     * @param array $post Posted form data used to save the invoice.
     *
     * @return array Response data for the admin redirect and user-facing message.
     *
     * @throws Throwable If invoice dispatching, redirect URL building, or message mapping fails.
     */
    private function handle_save_invoice( array $query, array $post ): array {
        $result = $this->finance_invoice_dispatcher->handle( $query, $post );

        $extra_args = array();
        if ( null !== $result->tab_override && '' !== $result->tab_override ) {
            $extra_args['tab'] = $result->tab_override;
        }
        $extra_args = array_merge( $extra_args, $result->query_params );

        $redirect = Admin_Redirect_Url_Builder::finances_screen( $query, $extra_args );

        return array(
            'redirect'     => $redirect,
            'message'      => $result->message,
            'message_type' => Admin_Message_Mapper::to_legacy( $result->message_type ),
            'flash_data'   => $result->flash_data,
        );
    }
}
