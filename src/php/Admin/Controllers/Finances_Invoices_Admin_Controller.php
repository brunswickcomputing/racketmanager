<?php
declare( strict_types=1 );

namespace Racketmanager\Admin\Controllers;

use Racketmanager\Admin\Presenters\Admin_Message_Mapper;
use Racketmanager\Presentation\Presenters\Invoice_Presenter;
use Racketmanager\Application\Admin\Ports\Finance_Invoice_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Application\Club\Ports\Club_Query_Service_Interface;
use Racketmanager\Application\Ports\Charge_Service_Interface;
use Racketmanager\Application\Ports\Invoice_Query_Service_Interface;
use Throwable;

/**
 * Coordinates the admin invoice screen for viewing and processing finance invoices.
 *
 * Dispatches submitted invoice actions before building redirect responses, and verifies the current
 * user can edit leagues before preparing invoice list data for display.
 */
final readonly class Finances_Invoices_Admin_Controller {

    /**
     * Creates a finance invoice handler with the required services and collaborators.
     *
     * @param Charge_Service_Interface                    $charge_service Charge service.
     * @param Invoice_Query_Service_Interface             $invoice_service Invoice query service.
     * @param Club_Query_Service_Interface                $club_service Service used to access club data.
     * @param Finance_Invoice_Action_Dispatcher_Interface $finance_invoice_dispatcher Dispatcher used to run finance invoice actions.
     * @param Action_Guard_Interface                      $action_guard Guard used to authorize or validate actions.
     * @param Invoice_Presenter                           $invoice_presenter Presenter used to format invoice data.
     *
     * @return void
     */
    public function __construct(
        private Charge_Service_Interface $charge_service,
        private Invoice_Query_Service_Interface $invoice_service,
        private Club_Query_Service_Interface $club_service,
        private Finance_Invoice_Action_Dispatcher_Interface $finance_invoice_dispatcher,
        private Action_Guard_Interface $action_guard,
        private Invoice_Presenter $invoice_presenter,
    ) {
    }

    /**
     * Build invoice page response data for the selected finance tab.
     *
     * Handles posted invoice actions by dispatching them and returning redirect metadata; otherwise,
     * verifies the current user capability and prepares the invoice list view model.
     *
     * @param array<string, mixed> $query Request query parameters used for filtering and redirects.
     * @param array<string, mixed> $post Posted form data used to trigger invoice actions.
     * @param string               $tab Invoice tab identifier.
     *
     * @return array{redirect: string, message: mixed, message_type: mixed, flash_data: mixed}|array{view_model: mixed}
     *
     * @throws Throwable If an invoice action, capability check, service lookup, or presenter operation fails.
     */
    public function invoices_page( array $query, array $post, string $tab = 'club-invoices' ): array {
        if ( isset( $post['doActionInvoices'] ) && isset( $post['action'] ) ) {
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

        $this->action_guard->assert_capability( 'edit_leagues' );

        $club_id   = isset( $query['club'] ) ? intval( $query['club'] ) : null;
        $charge_id = isset( $query['charge'] ) ? intval( $query['charge'] ) : null;
        $status    = isset( $query['status'] ) ? sanitize_text_field( wp_unslash( strval( $query['status'] ) ) ) : 'open';

        $args = array(
            'type' => ( 'club-invoices' === $tab ) ? 'club' : 'player',
        );
        if ( $club_id ) {
            $args['billable'] = $club_id;
        }
        if ( $status ) {
            $args['status'] = $status;
        }
        if ( $charge_id ) {
            $args['charge'] = $charge_id;
        }

        $finance_invoices = $this->invoice_service->get_invoices_by_criteria( $args );
        $clubs            = ( 'club-invoices' === $tab ) ? (array) $this->club_service->get_clubs() : array();
        $charges          = $this->get_finance_charges_for_invoices( 'club-invoices' === $tab ? 'team' : 'player' );

        $currency_code = $this->invoice_service->get_currency()->value;
        $vm            = $this->invoice_presenter->present_admin_invoices_list(
            invoices: $finance_invoices,
            charges: $charges,
            clubs: $clubs,
            tab: $tab,
            club_id: $club_id,
            charge_id: $charge_id,
            status: $status,
            currency_code: $currency_code,
        );

        return array(
            'view_model' => $vm,
        );
    }

    /**
     * Retrieves finance charges for invoices matching the given entry type.
     *
     * @param string $type Finance charge entry type used to filter the results.
     *
     * @return array<int|string, mixed> Finance charges ordered by season descending and competition ID ascending.
     *
     * @throws Throwable If the finance service fails to retrieve the charges.
     */
    private function get_finance_charges_for_invoices( string $type ): array {
        $args = array(
            'entry'   => $type,
            'orderby' => array(
                'season'         => 'DESC',
                'competition_id' => 'ASC',
            ),
        );
        return $this->charge_service->get_charges_by_criteria( $args );
    }
}
