<?php
declare( strict_types=1 );

namespace Racketmanager\Application\General\Queries;

use Racketmanager\Application\Common\Query_Error;
use Racketmanager\Application\General\DTOs\Invoice_Result;
use Racketmanager\Application\Ports\Current_User_Interface;
use Racketmanager\Application\Ports\Invoice_Query_Service_Interface;
use Racketmanager\Application\Ports\Option_Gateway_Interface;
use Racketmanager\Application\Ports\Redirect_Gateway_Interface;
use Racketmanager\Application\Ports\Settings_Service_Interface;
use Racketmanager\Application\Ports\Site_Info_Interface;
use Racketmanager\Domain\Finance\Exceptions\Invoice_Not_Found_Exception;

/**
 * Handles invoice queries.
 */
readonly class Get_Invoice_Handler {
    /**
     * Initialises the handler.
     *
     * @param Invoice_Query_Service_Interface $finance_service  Finance service port.
     * @param Settings_Service_Interface      $settings_service Settings service port.
     * @param Option_Gateway_Interface        $option_gateway   Option gateway port.
     * @param Current_User_Interface          $current_user     Current user port.
     * @param Redirect_Gateway_Interface      $redirects        Redirect gateway port.
     * @param Site_Info_Interface             $site_info        Site info port.
     */
    public function __construct(
        private Invoice_Query_Service_Interface $finance_service,
        private Settings_Service_Interface $settings_service,
        private Option_Gateway_Interface $option_gateway,
        private Current_User_Interface $current_user,
        private Redirect_Gateway_Interface $redirects,
        private Site_Info_Interface $site_info
    ) {}

    /**
     * Builds the invoice result.
     *
     * @param Get_Invoice_Query $query Query.
     *
     * @return Invoice_Result
     */
    public function handle( Get_Invoice_Query $query ): Invoice_Result {
        if ( empty( $query->id ) ) {
            return Invoice_Result::error( Query_Error::INVOICE_NOT_FOUND->value );
        }

        try {
            $invoice = $this->finance_service->get_full_invoice_details( $query->id );
        } catch ( Invoice_Not_Found_Exception $e ) {
            return Invoice_Result::error( $e->getMessage() );
        }

        $billing                    = $this->settings_service->get_category( 'billing' ) ?: [];
        $currency_code              = isset( $billing['billingCurrency'] ) && '' !== trim( (string) $billing['billingCurrency'] )
            ? (string) $billing['billingCurrency']
            : $this->finance_service->get_currency()->value;
        $billing['billingCurrency'] = $currency_code;
        $organisation_name          = $this->site_info->get_site_name();

        $invoice_number = '';
        if ( is_object( $invoice ) ) {
            if ( isset( $invoice->invoice ) && method_exists( $invoice->invoice, 'get_invoice_number' ) ) {
                $invoice_number = (string) $invoice->invoice->get_invoice_number();
            } elseif ( isset( $invoice->invoice_number ) ) {
                $invoice_number = (string) $invoice->invoice_number;
            }
        }

        $site_url          = (string) ( $this->option_gateway->get_option( 'siteurl', '' ) ?: $this->option_gateway->get_option( 'home', '' ) );
        $date_format       = (string) $this->option_gateway->get_option( 'date_format', 'd-m-Y' );
        $is_user_logged_in = $this->current_user->id() > 0;
        $login_url         = $this->redirects->login_url();

        return new Invoice_Result(
            invoice: $invoice,
            billing: $billing,
            organisation_name: $organisation_name,
            invoice_number: $invoice_number,
            site_url: $site_url,
            date_format: $date_format,
            is_user_logged_in: $is_user_logged_in,
            login_url: $login_url,
            template: $query->template
        );
    }
}
