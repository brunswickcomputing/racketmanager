<?php

declare( strict_types=1 );

namespace Racketmanager\Presentation\Presenters;

use Racketmanager\Admin\View_Models\Error_Bag;
use Racketmanager\Admin\View_Models\Finances_Charge_Item_View_Model;
use Racketmanager\Admin\View_Models\Finances_Charge_Page_View_Model;
use Racketmanager\Admin\View_Models\Finances_Charges_Page_View_Model;
use Racketmanager\Admin\View_Models\Finances_Club_Charge_Event_Item_View_Model;
use Racketmanager\Admin\View_Models\Finances_Club_Charge_Item_View_Model;
use Racketmanager\Admin\View_Models\Finances_Invoice_Item_View_Model;
use Racketmanager\Admin\View_Models\Finances_Invoice_Page_View_Model;
use Racketmanager\Admin\View_Models\Finances_Invoices_Page_View_Model;
use Racketmanager\Domain\Enums\Invoice_Status;
use Racketmanager\Domain\Value_Objects\Money;
use Racketmanager\Application\Ports\Manage_Url_Resolver_Interface;
use Racketmanager\Infrastructure\Wordpress\Presentation\Ports\Invoice_Presenter_Interface;
use Racketmanager\Presentation\View_Models\Club_Invoices_List_View_Model;
use Racketmanager\Presentation\View_Models\Invoice_Item_View_Model;
use Racketmanager\Presentation\View_Models\Invoice_Summary_View_Model;
use Racketmanager\Infrastructure\Wordpress\Messages\Event_Type_Lookup;
use Racketmanager\Presentation\Formatters\Currency_Formatter;
use Racketmanager\Presentation\View_Models\Invoice_View_Model;
use Throwable;
use function __;
use function function_exists;
use function is_iterable;
use function is_object;
use function method_exists;
use function mysql2date;
use function numfmt_format_currency;
use function str_replace;
use function strtoupper;
use function trim;
use function ucfirst;

/**
 * Builds invoice view models from invoice and billing data.
 *
 * Applies tolerant fallback rules for partially populated invoice objects, including invoice
 * number resolution, status handling, due-date messaging, currency formatting, and line-item
 * breakdown generation.
 */
class Invoice_Presenter implements Invoice_Presenter_Interface {

    /**
     * Invoice_Presenter constructor.
     *
     * @param Manage_Url_Resolver_Interface|null $url_resolver URL resolver for admin and portal routes.
     */
    public function __construct(
        private ?Manage_Url_Resolver_Interface $url_resolver = null
    ) {}

    /**
     * Build an invoice view model from invoice, billing, and presentation context.
     *
     * Applies invoice-number, status, date, billing, currency, fee-breakdown, and payment fallbacks from the invoice object and billing settings.
     *
     * @param object|null $invoice Invoice.
     * @param array       $billing Billing details.
     * @param string      $organisation_name Organisation name.
     * @param string      $site_url Site URL.
     * @param string      $date_format Date format.
     * @param string|null $return_url Return URL.
     * @param string      $details Invoice details.
     * @param bool        $is_user_logged_in Whether the user is logged in.
     * @param string      $login_url Login URL.
     *
     * @return Invoice_View_Model
     * @throws Throwable If an invoked invoice helper, formatter, lookup, or view-model constructor throws.
     */
    public function present_invoice(
        ?object $invoice = null,
        array $billing = [],
        string $organisation_name = '',
        string $site_url = '',
        string $date_format = 'd-m-Y',
        ?string $return_url = null,
        string $details = '',
        bool $is_user_logged_in = false,
        string $login_url = '/wp-login.php'
    ): Invoice_View_Model {
        $invoice_number = '';
        if ( is_object( $invoice ) ) {
            if ( isset( $invoice->invoice ) && is_object( $invoice->invoice ) && method_exists( $invoice->invoice, 'get_invoice_number' ) ) {
                $invoice_number = (string) $invoice->invoice->get_invoice_number();
            } elseif ( isset( $invoice->invoice_number ) ) {
                $invoice_number = (string) $invoice->invoice_number;
            }
        }
        if ( '' === $invoice_number && isset( $billing['invoiceNumber'] ) ) {
            $invoice_number = (string) $billing['invoiceNumber'];
        }

        $id     = is_object( $invoice ) && isset( $invoice->id )
            ? (int) $invoice->id
            : ( isset( $invoice->invoice->id ) && is_object( $invoice ) ? (int) $invoice->invoice->id : null );
        $status = is_object( $invoice ) && isset( $invoice->status ) ? (string) $invoice->status : '';

        $status_enum    = ( is_object( $invoice ) && method_exists( $invoice, 'get_status_enum' ) )
            ? $invoice->get_status_enum()
            : ( is_object( $invoice ) && isset( $invoice->invoice ) && method_exists( $invoice->invoice, 'get_status_enum' )
                ? $invoice->invoice->get_status_enum()
                : Invoice_Status::try_from_value( '' !== $status ? $status : null ) );
        $is_paid        = $status_enum ? $status_enum->is_paid() : ( 'paid' === strtolower( $status ) );
        $status_display = $is_paid ? strtoupper( $status ) : null;
        $title          = '' !== $invoice_number
            ? ( __( 'Invoice', 'racketmanager' ) . ' ' . $invoice_number . ( '' !== $status ? ' (' . $status . ')' : '' ) )
            : '';

        $raw_date       = is_object( $invoice ) && isset( $invoice->date ) ? (string) $invoice->date : null;
        $date_formatted = ! empty( $raw_date ) && function_exists( 'mysql2date' )
            ? (string) mysql2date( $date_format, $raw_date )
            : $raw_date ?? '';

        $raw_date_due       = is_object( $invoice ) && isset( $invoice->date_due ) ? (string) $invoice->date_due : null;
        $date_due_formatted = ! empty( $raw_date_due ) && function_exists( 'mysql2date' )
            ? (string) mysql2date( $date_format, $raw_date_due )
            : $raw_date_due ?? '';

        if ( ! empty( $raw_date_due ) && $raw_date_due === $raw_date ) {
            $due_text = __( 'Payment due on receipt', 'racketmanager' );
        } elseif ( ! empty( $date_due_formatted ) ) {
            $due_text = __( 'Payment Due', 'racketmanager' ) . ': ' . $date_due_formatted;
        } else {
            $due_text = '';
        }

        $purchase_order         = is_object( $invoice ) && ! empty( $invoice->purchase_order )
            ? (string) $invoice->purchase_order
            : null;
        $purchase_order_display = null !== $purchase_order
            ? ( __( 'Purchase Order', 'racketmanager' ) . ': ' . strtoupper( $purchase_order ) )
            : null;

        $billable_name              = is_object( $invoice ) && isset( $invoice->billable_name ) ? (string) $invoice->billable_name : '';
        $billable_address           = is_object( $invoice ) && ! empty( $invoice->billable_address )
            ? (string) $invoice->billable_address
            : null;
        $billable_address_formatted = null !== $billable_address
            ? str_replace( ',', '<br />', $billable_address )
            : null;

        $charge_name_raw = is_object( $invoice ) && isset( $invoice->charge_name ) ? (string) $invoice->charge_name : '';
        $charge_name     = '' !== $charge_name_raw ? ucfirst( $charge_name_raw ) : '';

        $raw_billing_address = isset( $billing['billingAddress'] ) ? (string) $billing['billingAddress'] : '';
        $billing_address     = '' !== $raw_billing_address ? str_replace( ',', '<br />', $raw_billing_address ) : '';
        $billing_email       = isset( $billing['billingEmail'] ) ? (string) $billing['billingEmail'] : '';
        $billing_telephone   = isset( $billing['billingTelephone'] ) ? (string) $billing['billingTelephone'] : '';
        $billing_url         = trim( str_replace( [ 'https://', 'http://' ], '', $site_url ), '/' );

        $currency_code = isset( $billing['billingCurrency'] ) && '' !== trim( (string) $billing['billingCurrency'] )
            ? (string) $billing['billingCurrency']
            : Currency_Formatter::get_currency_code();

        $details_obj   = is_object( $invoice ) && isset( $invoice->details ) && is_object( $invoice->details ) ? $invoice->details : null;
        $has_breakdown = null !== $details_obj && ( isset( $details_obj->events ) || isset( $details_obj->fee_competition ) );

        $fee_competition_formatted = ( null !== $details_obj && ! empty( $details_obj->fee_competition ) )
            ? $this->format_currency( $details_obj->fee_competition, $currency_code )
            : null;
        $fee_events_unit_formatted = ( null !== $details_obj && isset( $details_obj->fee_events ) )
            ? $this->format_currency( $details_obj->fee_events, $currency_code )
            : null;

        $items = [];
        if ( null !== $details_obj && ! empty( $details_obj->events ) && is_iterable( $details_obj->events ) ) {
            foreach ( $details_obj->events as $event ) {
                if ( isset( $event->name ) ) {
                    $desc = (string) $event->name;
                } elseif ( isset( $event->type ) ) {
                    $desc = Event_Type_Lookup::label( (string) $event->type ) ?: '';
                } else {
                    $desc = '';
                }
                $quantity   = $event->count ?? 1;
                $unit_price = $fee_events_unit_formatted ?? '';
                $net_price  = isset( $event->fee ) ? $this->format_currency( $event->fee, $currency_code ) : '';

                $items[] = new Invoice_Item_View_Model(
                    description: $desc,
                    quantity: $quantity,
                    unit_price_formatted: $unit_price,
                    net_price_formatted: $net_price,
                );
            }
        }

        $fee_total_raw       = null !== $details_obj && isset( $details_obj->fee )
            ? $details_obj->fee
            : ( is_object( $invoice ) && isset( $invoice->amount ) ? $invoice->amount : 0 );
        $fee_total_formatted = $this->format_currency( $fee_total_raw, $currency_code );

        $has_paid             = null !== $details_obj && ! empty( $details_obj->paid );
        $paid_formatted       = null;
        $amount_due_formatted = null;
        if ( $has_paid ) {
            $paid_formatted = $this->format_currency( $details_obj->paid, $currency_code );
            if ( empty( $details_obj->total ) ) {
                $amount_due = (float) ( $details_obj->fee ?? 0 ) - (float) ( $details_obj->paid ?? 0 );
            } else {
                $amount_due = (float) $details_obj->total;
            }
            $amount_due_formatted = $this->format_currency( $amount_due, $currency_code );
        }

        $bank_name         = isset( $billing['bankName'] ) ? (string) $billing['bankName'] : null;
        $sort_code         = isset( $billing['sortCode'] ) ? (string) $billing['sortCode'] : null;
        $account_number    = isset( $billing['accountNumber'] ) ? (string) $billing['accountNumber'] : null;
        $payment_reference = $invoice_number;

        return new Invoice_View_Model(
            id: $id,
            invoice_number: $invoice_number,
            title: $title,
            status: $status,
            status_display: $status_display,
            is_paid: $is_paid,
            date: $raw_date,
            date_formatted: $date_formatted,
            date_due: $raw_date_due,
            date_due_formatted: $date_due_formatted,
            due_text: $due_text,
            purchase_order: $purchase_order,
            purchase_order_display: $purchase_order_display,
            billable_name: $billable_name,
            billable_address: $billable_address,
            billable_address_formatted: $billable_address_formatted,
            charge_name: $charge_name,
            organisation_name: $organisation_name,
            billing_address: $billing_address,
            billing_email: $billing_email,
            billing_url: $billing_url,
            billing_telephone: $billing_telephone,
            has_breakdown: $has_breakdown,
            fee_competition_formatted: $fee_competition_formatted,
            fee_events_unit_formatted: $fee_events_unit_formatted,
            items: $items,
            fee_total_formatted: $fee_total_formatted,
            has_paid: $has_paid,
            paid_formatted: $paid_formatted,
            amount_due_formatted: $amount_due_formatted,
            bank_name: $bank_name,
            sort_code: $sort_code,
            account_number: $account_number,
            payment_reference: $payment_reference,
            is_user_logged_in: $is_user_logged_in,
            login_url: $login_url,
            return_url: $return_url,
            details: $details,
        );
    }

    /**
     * Present the invoice detail view model for a club invoice.
     *
     * @param object      $invoice Invoice object.
     * @param object      $club Club object.
     * @param string|null $return_url URL to return to after view.
     * @param string      $details Invoice details.
     * @param bool        $is_user_logged_in Is user logged in.
     * @param string      $login_url Login URL.
     *
     * @return Invoice_View_Model
     * @throws Throwable If invoice presentation fails while delegating to the invoice presenter.
     */
    public function present_club_invoice_detail(
        object $invoice,
        object $club,
        ?string $return_url = null,
        string $details = '',
        bool $is_user_logged_in = true,
        string $login_url = '/wp-login.php'
    ): Invoice_View_Model {
        return $this->present_invoice(
            invoice: $invoice,
            return_url: $return_url,
            details: $details,
            is_user_logged_in: $is_user_logged_in,
            login_url: $login_url
        );
    }

    /**
     * Present invoices list for club/invoices.php template.
     *
     * @param array<int, object> $invoices Invoices.
     * @param string|null        $currency_code Currency code.
     * @param string             $date_format Date format.
     *
     * @return Club_Invoices_List_View_Model
     */
    public function present_club_invoices_list(
        array $invoices,
        ?string $currency_code = null,
        string $date_format = 'd-m-Y'
    ): Club_Invoices_List_View_Model {
        $currency     = ! empty( $currency_code ) ? $currency_code : Currency_Formatter::get_currency_code();
        $items        = [];
        $total_amount = 0.0;

        foreach ( $invoices as $inv ) {
            $amt = isset( $inv->amount ) && '' !== $inv->amount ? (float) $inv->amount : null;
            if ( null !== $amt ) {
                $total_amount += $amt;
            }

            $raw_due  = isset( $inv->date_due ) ? (string) $inv->date_due : '';
            $due_fmt  = ! empty( $raw_due ) && function_exists( 'mysql2date' ) ? (string) mysql2date( $date_format, $raw_due ) : $raw_due;
            $raw_name = isset( $inv->charge_name ) ? (string) $inv->charge_name : '';

            $items[] = new Invoice_Summary_View_Model(
                id: (int) ( $inv->id ?? 0 ),
                invoice_number: $inv->invoice_number ?? '',
                charge_name: '' !== $raw_name ? ucfirst( $raw_name ) : '',
                amount: $amt,
                amount_formatted: $this->format_currency( $amt, $currency ),
                status: (string) ( $inv->status ?? '' ),
                date_due: $raw_due,
                date_due_formatted: $due_fmt,
                link: isset( $inv->id ) ? ( $inv->id . '/' ) : null
            );
        }

        $total_formatted = $this->format_currency( $total_amount, $currency );

        return new Club_Invoices_List_View_Model(
            items: $items,
            total_amount_formatted: $total_formatted,
            total_amount: $total_amount
        );
    }

    /**
     * Builds the admin charges list view model.
     *
     * Converts charge-like objects into item view models, formats non-zero totals in the selected or default currency, and aggregates the total amount for display.
     *
     * @param array<int, object{id?: int|string, name?: string, status?: string, total?: int|float|string|null}> $charges Charge records to display.
     * @param array<int, mixed>                                                                                  $competitions Available competition filter options.
     * @param array<int, mixed>                                                                                  $seasons Available season filter options.
     * @param int|string|null                                                                                    $competition_id Selected competition identifier, or null when no competition is selected.
     * @param string|null                                                                                        $season Selected season value, or null when no season is selected.
     * @param string                                                                                             $tab Active admin tab identifier.
     * @param string|null                                                                                        $currency_code Currency code to use for formatting, or null to use the default currency.
     * @param Error_Bag                                                                                          $errors Validation or presentation errors to expose in the view model.
     *
     * @return Finances_Charges_Page_View_Model View model for rendering the admin charges list page.
     */
    public function present_admin_charges_list(
        array $charges,
        array $competitions,
        array $seasons,
        int|string|null $competition_id = null,
        ?string $season = null,
        string $tab = 'charges',
        ?string $currency_code = null,
        Error_Bag $errors = new Error_Bag()
    ): Finances_Charges_Page_View_Model {
        $currency     = ! empty( $currency_code ) ? $currency_code : Currency_Formatter::get_currency_code();
        $items        = [];
        $total_amount = 0.0;

        foreach ( $charges as $charge ) {
            $id        = is_object( $charge ) && isset( $charge->id ) ? (int) $charge->id : 0;
            $name      = is_object( $charge ) && isset( $charge->name ) ? (string) $charge->name : '';
            $status    = is_object( $charge ) && isset( $charge->status ) ? (string) $charge->status : '';
            $raw_total = is_object( $charge ) && isset( $charge->total ) ? $charge->total : null;
            $total_val = null !== $raw_total && '' !== $raw_total ? (float) $raw_total : null;

            if ( null !== $total_val && 0.0 !== $total_val ) {
                $total_amount   += $total_val;
                $formatted_total = $this->format_currency( $total_val, $currency );
            } else {
                $formatted_total = '-';
            }

            $items[] = new Finances_Charge_Item_View_Model(
                id: $id,
                name: $name,
                status: $status,
                total: $total_val,
                total_formatted: $formatted_total,
                edit_url: '/wp-admin/admin.php?page=racketmanager-finances&view=charge&charges=' . $id
            );
        }

        $total_formatted = $this->format_currency( $total_amount, $currency );

        return new Finances_Charges_Page_View_Model(
            charges: $items,
            competitions: $competitions,
            seasons: $seasons,
            total_amount_formatted: $total_formatted,
            competition_id: $competition_id,
            season: $season,
            racketmanager_tab: $tab,
            errors: $errors,
            tab_title: __( 'Charges', 'racketmanager' ),
        );
    }

    /**
     * Builds the admin invoices list view model.
     *
     * Converts invoice-like objects into item view models, formats amounts and due dates, localises the billable labels, and aggregates the total invoice amount.
     *
     * @param array<int, object{id?: int|string, invoice_number?: int|string, charge_name?: string, billable_name?: string, amount?: int|float|string|null, status?: string, date_due?: string}> $invoices Invoice records to display.
     * @param array<int, mixed>                                                                                                                                                                  $charges Available charge filter options.
     * @param array<int, mixed>                                                                                                                                                                  $clubs Available club filter options.
     * @param string                                                                                                                                                                             $tab Active invoice tab identifier, used to determine club or player invoice labels.
     * @param int|string|null                                                                                                                                                                    $club_id Selected club identifier, or null when no club is selected.
     * @param int|string|null                                                                                                                                                                    $charge_id Selected charge identifier, or null when no charge is selected.
     * @param string                                                                                                                                                                             $status Selected invoice status filter.
     * @param string|null                                                                                                                                                                        $currency_code Currency code to use for formatting, or null to use the default currency.
     * @param string                                                                                                                                                                             $date_format Date format used when formatting invoice due dates.
     * @param Error_Bag                                                                                                                                                                          $errors Validation or presentation errors to expose in the view model.
     *
     * @return Finances_Invoices_Page_View_Model View model for rendering the admin invoices list page.
     *
     * @throws Throwable If currency resolution, formatting, localization, or view-model construction fails.
     */
    public function present_admin_invoices_list(
        array $invoices,
        array $charges,
        array $clubs = [],
        string $tab = 'club-invoices',
        int|string|null $club_id = null,
        int|string|null $charge_id = null,
        string $status = 'open',
        ?string $currency_code = null,
        string $date_format = 'Y-m-d',
        Error_Bag $errors = new Error_Bag()
    ): Finances_Invoices_Page_View_Model {
        $currency      = ! empty( $currency_code ) ? $currency_code : Currency_Formatter::get_currency_code();
        $items         = [];
        $total_amount  = 0.0;
        $billable_type = 'club-invoices' === $tab ? __( 'Club', 'racketmanager' ) : __( 'Player', 'racketmanager' );

        foreach ( $invoices as $inv ) {
            $id            = is_object( $inv ) && isset( $inv->id ) ? (int) $inv->id : 0;
            $inv_number    = is_object( $inv ) && isset( $inv->invoice_number ) ? $inv->invoice_number : '';
            $raw_name      = is_object( $inv ) && isset( $inv->charge_name ) ? (string) $inv->charge_name : '';
            $charge_name   = '' !== $raw_name ? ucfirst( $raw_name ) : '';
            $billable_name = is_object( $inv ) && isset( $inv->billable_name ) ? (string) $inv->billable_name : '';
            $raw_amt       = is_object( $inv ) && isset( $inv->amount ) ? $inv->amount : null;
            $amt_val       = null !== $raw_amt && '' !== $raw_amt ? (float) $raw_amt : null;
            $inv_status    = is_object( $inv ) && isset( $inv->status ) ? (string) $inv->status : '';
            $date_due      = is_object( $inv ) && isset( $inv->date_due ) ? (string) $inv->date_due : '';
            $due_formatted = ! empty( $date_due ) && function_exists( 'mysql2date' ) ? (string) mysql2date( $date_format, $date_due ) : $date_due;

            if ( null !== $amt_val ) {
                $total_amount += $amt_val;
            }

            $edit_url = null !== $this->url_resolver
                ? $this->url_resolver->get_url(
                    'finances',
                    'invoice',
                    [
                        'invoice' => (string) $id,
                        'tab'     => $tab,
                    ]
                )
                : '/wp-admin/admin.php?page=racketmanager-finances&view=invoice&invoice=' . $id;

            $items[] = new Finances_Invoice_Item_View_Model(
                id: $id,
                invoice_number: $inv_number,
                charge_name: $charge_name,
                billable_name: $billable_name,
                amount: $amt_val,
                amount_formatted: $this->format_currency( $amt_val, $currency ),
                status: $inv_status,
                date_due: $date_due,
                date_due_formatted: $due_formatted,
                edit_url: $edit_url
            );
        }

        $total_formatted = $this->format_currency( $total_amount, $currency );

        $tab_title = 'club-invoices' === $tab
            ? __( 'Club Invoices', 'racketmanager' )
            : __( 'Player Invoices', 'racketmanager' );

        return new Finances_Invoices_Page_View_Model(
            invoices: $items,
            charges: $charges,
            billable_type: $billable_type,
            total_amount_formatted: $total_formatted,
            clubs: $clubs,
            racketmanager_tab: $tab,
            club_id: $club_id,
            charge_id: $charge_id,
            status: $status,
            errors: $errors,
            tab_title: $tab_title,
        );
    }

    /**
     * Builds the admin charge detail view model.
     *
     * Converts club charge and event records into presentation view models, formats fees in the selected or default currency, and resolves event type labels for display.
     *
     * @param object|null                                                                                                                                                                            $charge Charge record being viewed or edited, or null when creating a new charge.
     * @param array<int, mixed>                                                                                                                                                                      $competitions Available competition options.
     * @param array<int, mixed>                                                                                                                                                                      $seasons Available season options.
     * @param array<int, object{name?: string, num_teams?: int|string, fee?: int|float|string|null, events?: iterable<int, object{type?: string, count?: int|string, fee?: int|float|string|null}>}> $club_charges Club charge records to present.
     * @param bool                                                                                                                                                                                   $edit Whether the detail page is in edit mode.
     * @param string                                                                                                                                                                                 $form_title Title to display above the charge form.
     * @param string                                                                                                                                                                                 $form_action Form submission URL or action value.
     * @param Error_Bag                                                                                                                                                                              $errors Validation or presentation errors to expose in the view model.
     * @param string|null                                                                                                                                                                            $currency_code Currency code to use for formatting, or null to use the default currency.
     *
     * @return Finances_Charge_Page_View_Model View model for rendering the admin charge detail page.
     */
    public function present_admin_charge_detail(
        ?object $charge,
        array $competitions,
        array $seasons,
        array $club_charges = [],
        bool $edit = false,
        string $form_title = '',
        string $form_action = '',
        Error_Bag $errors = new Error_Bag(),
        ?string $currency_code = null
    ): Finances_Charge_Page_View_Model {
        $currency        = ! empty( $currency_code ) ? $currency_code : Currency_Formatter::get_currency_code();
        $presented_clubs = [];

        foreach ( $club_charges as $club_charge ) {
            $name      = is_object( $club_charge ) && isset( $club_charge->name ) ? (string) $club_charge->name : '';
            $num_teams = is_object( $club_charge ) && isset( $club_charge->num_teams ) ? $club_charge->num_teams : 0;
            $raw_fee   = is_object( $club_charge ) && isset( $club_charge->fee ) ? $club_charge->fee : null;
            $fee_val   = null !== $raw_fee && '' !== $raw_fee ? (float) $raw_fee : null;
            $fee_fmt   = $this->format_currency( $fee_val, $currency );

            $presented_events = [];
            if ( is_object( $club_charge ) && isset( $club_charge->events ) && is_iterable( $club_charge->events ) ) {
                foreach ( $club_charge->events as $event ) {
                    $ev_type    = is_object( $event ) && isset( $event->type ) ? $event->type : '';
                    $ev_type_nm = Event_Type_Lookup::label( (string) $ev_type ) ?: (string) $ev_type;
                    $ev_count   = is_object( $event ) && isset( $event->count ) ? $event->count : 0;
                    $ev_fee     = is_object( $event ) && isset( $event->fee ) ? $event->fee : null;
                    $ev_fee_val = null !== $ev_fee && '' !== $ev_fee ? (float) $ev_fee : null;
                    $ev_fee_fmt = $this->format_currency( $ev_fee_val, $currency );

                    $presented_events[] = new Finances_Club_Charge_Event_Item_View_Model(
                        type: $ev_type,
                        type_name: $ev_type_nm,
                        count: $ev_count,
                        fee: $ev_fee_val,
                        fee_formatted: $ev_fee_fmt
                    );
                }
            }

            $presented_clubs[] = new Finances_Club_Charge_Item_View_Model(
                name: $name,
                num_teams: $num_teams,
                fee: $fee_val,
                fee_formatted: $fee_fmt,
                events: $presented_events
            );
        }

        return new Finances_Charge_Page_View_Model(
            charge: $charge,
            competitions: $competitions,
            seasons: $seasons,
            club_charges: $presented_clubs,
            edit: $edit,
            form_title: $form_title,
            form_action: $form_action,
            errors: $errors
        );
    }

    /**
     * Present an invoice page view model for the admin finances invoice template.
     *
     * @param object    $invoice Invoice data or wrapper containing invoice details.
     * @param string    $invoice_view Selected invoice view identifier.
     * @param Error_Bag $errors Validation or presentation errors to expose to the template.
     * @param string    $status_reason_input Previously submitted reason after a validation failure.
     *
     * @return Finances_Invoice_Page_View_Model
     */
    public function present_admin_invoice_page(
        object $invoice,
        string $invoice_view = '',
        Error_Bag $errors = new Error_Bag(),
        string $status_reason_input = ''
    ): Finances_Invoice_Page_View_Model {
        $billable_type = '';
        if ( isset( $invoice->invoice->billable_type ) && is_object( $invoice->invoice ) ) {
            $billable_type = (string) $invoice->invoice->billable_type;
        } elseif ( isset( $invoice->billable_type ) ) {
            $billable_type = (string) $invoice->billable_type;
        }

        if ( 'club' === $billable_type ) {
            $view       = 'club-invoices';
            $breadcrumb = __( 'Club invoices', 'racketmanager' );
        } else {
            $view       = 'player-invoices';
            $breadcrumb = __( 'Player invoices', 'racketmanager' );
        }

        $inv_status = '';
        if ( isset( $invoice->invoice ) && is_object( $invoice->invoice ) && method_exists( $invoice->invoice, 'get_status' ) ) {
            $inv_status = (string) $invoice->invoice->get_status();
        } elseif ( isset( $invoice->status ) ) {
            $inv_status = (string) $invoice->status;
        }

        $inv_number = '';
        if ( isset( $invoice->invoice ) && is_object( $invoice->invoice ) && method_exists( $invoice->invoice, 'get_invoice_number' ) ) {
            $inv_number = (string) $invoice->invoice->get_invoice_number();
        } elseif ( isset( $invoice->invoice_number ) ) {
            $inv_number = (string) $invoice->invoice_number;
        }

        $purchase_order = '';
        if ( isset( $invoice->invoice ) && is_object( $invoice->invoice ) && method_exists( $invoice->invoice, 'get_purchase_order' ) ) {
            $purchase_order = (string) $invoice->invoice->get_purchase_order();
        } elseif ( isset( $invoice->purchase_order ) ) {
            $purchase_order = (string) $invoice->purchase_order;
        }

        $invoice_id = null;
        if ( isset( $invoice->invoice ) && is_object( $invoice->invoice ) && method_exists( $invoice->invoice, 'get_id' ) ) {
            $invoice_id = (int) $invoice->invoice->get_id();
        } elseif ( isset( $invoice->id ) ) {
            $invoice_id = (int) $invoice->id;
        }

        $charge_name   = isset( $invoice->charge_name ) ? (string) $invoice->charge_name : '';
        $billable_name = isset( $invoice->billable_name ) ? (string) $invoice->billable_name : '';

        $status_reason = null;
        if ( isset( $invoice->invoice ) && is_object( $invoice->invoice ) && method_exists( $invoice->invoice, 'get_status_reason' ) ) {
            $status_reason = $invoice->invoice->get_status_reason();
        } elseif ( isset( $invoice->status_reason ) ) {
            $status_reason = (string) $invoice->status_reason;
        }

        $title    = __( 'Invoice', 'racketmanager' ) . ' ' . $inv_number . ' (' . $inv_status . ')';
        $subtitle = ucfirst( $charge_name ) . ' - ' . $billable_name;

        return new Finances_Invoice_Page_View_Model(
            invoice: $invoice,
            invoice_view: $invoice_view,
            errors: $errors,
            view: $view,
            breadcrumb: $breadcrumb,
            title: $title,
            subtitle: $subtitle,
            invoice_status: $inv_status,
            purchase_order: $purchase_order,
            invoice_id: $invoice_id,
            status_reason_input: $status_reason_input,
            status_reason: $status_reason
        );
    }

    /**
     * Format a monetary amount using the requested currency code.
     *
     * @param float|int|string|Money|null $amount Amount to format, or a Money value whose amount and currency can be used.
     * @param string|null                 $currency_code ISO currency code to use, or null to use the amount currency/default currency.
     *
     * @return string Formatted currency amount.
     */
    public function format_currency( float|int|string|Money|null $amount, ?string $currency_code = null ): string {
        if ( $amount instanceof Money ) {
            $currency_code = $currency_code ?? $amount->get_currency()->value;
            $amount        = $amount->get_amount();
        }
        if ( null === $amount || '' === $amount ) {
            $amount = 0.0;
        }
        $amount_float = (float) $amount;
        $code         = ! empty( $currency_code ) ? $currency_code : Currency_Formatter::get_currency_code();

        $currency_fmt = Currency_Formatter::get_currency_format();
        if ( $currency_fmt ) {
            $formatted = numfmt_format_currency( $currency_fmt, $amount_float, $code );
            if ( false !== $formatted ) {
                return $formatted;
            }
        }

        $symbol = match ( $code ) {
            'EUR' => '€',
            'USD' => '$',
            default => '£',
        };

        return $symbol . number_format( $amount_float, 2 );
    }
}
