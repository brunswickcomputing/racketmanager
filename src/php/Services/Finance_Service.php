<?php
declare( strict_types=1 );
/**
 * Finance_Service class
 *
 * @author Paul Moffat
 * @package RacketManager
 * @subpackage Services
 */

namespace Racketmanager\Services;

use Racketmanager\Domain\Shared\Validation_Failed_Exception;
use DateInterval;
use DateMalformedIntervalStringException;
use DateMalformedStringException;
use DateTime;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use Exception;
use Racketmanager\Infrastructure\Wordpress\Messages\Finance_Message_Lookup;
use Racketmanager\Application\Mail\Mailer_Interface;
use Racketmanager\Application\Payment\Ports\Payment_Gateway_Interface;
use Racketmanager\Application\Finance\Exceptions\Stripe_API_Exception;
use Racketmanager\Domain\Tournament\Exceptions\Tournament_Withdrawal_Failed_Exception;
use Racketmanager\Application\Ports\Charge_Service_Interface;

use Racketmanager\Application\Ports\Invoice_Command_Service_Interface;
use Racketmanager\Application\Ports\Invoice_Query_Service_Interface;
use Racketmanager\Application\Ports\Payment_Service_Interface;
use Racketmanager\Domain\Ports\Clock_Interface;
use Racketmanager\Application\Ports\Locale_Currency_Interface;
use Racketmanager\Application\Tournament\Notifications\Send_Tournament_Payment_Receipt_Email_Handler;
use Racketmanager\Infrastructure\Wordpress\Messages\Tournament_Message_Lookup;
use Racketmanager\Domain\Club\Club;
use Racketmanager\Domain\DTO\Finance\Charge_Details_DTO;
use Racketmanager\Domain\DTO\Finance\Invoice_Full_Details_DTO;
use Racketmanager\Domain\DTO\Tournament\Tournament_Invoice_Details_DTO;
use Racketmanager\Domain\Enums\Charge_Status;
use Racketmanager\Domain\Enums\Invoice_Status;
use Racketmanager\Domain\Events\Domain_Event_Dispatcher_Interface;
use Racketmanager\Domain\Finance\Charge;
use Racketmanager\Domain\Finance\Charge_Factory;
use Racketmanager\Domain\Finance\Invoice;
use Racketmanager\Domain\Finance\Invoice_Factory;
use Racketmanager\Domain\Tournament\Currency;
use Racketmanager\Domain\Tournament\Tournament;
use Racketmanager\Domain\Value_Objects\Money;
use Racketmanager\Domain\Finance\Exceptions\Charge_Not_Deleted_Exception;
use Racketmanager\Domain\Finance\Exceptions\Charge_Not_Found_Exception;
use Racketmanager\Domain\Finance\Exceptions\Charge_Not_Updated_Exception;
use Racketmanager\Domain\Club\Exceptions\Club_Not_Found_Exception;
use Racketmanager\Domain\Shared\Exceptions\Invalid_Argument_Exception;
use Racketmanager\Domain\Finance\Exceptions\Invoice_Not_Created_Exception;
use Racketmanager\Domain\Finance\Exceptions\Invoice_Not_Found_Exception;
use Racketmanager\Domain\Finance\Exceptions\Invoice_Not_Updated_Exception;
use Racketmanager\Domain\Player\Exceptions\Player_Not_Found_Exception;
use Racketmanager\Domain\Club\Exceptions\Role_Assignment_Not_Found_Exception;
use Racketmanager\Domain\Tournament\Exceptions\Tournament_Not_Found_Exception;
use Racketmanager\Infrastructure\Wordpress\Options\Option_Service;
use Racketmanager\Infrastructure\Wordpress\Wp_Scheduler;
use Racketmanager\Application\Ports\View_Renderer_Interface;
use Racketmanager\Domain\Finance\Ports\Charge_Repository_Interface;
use Racketmanager\Domain\Club\Ports\Club_Repository_Interface;
use Racketmanager\Domain\Finance\Ports\Invoice_Repository_Interface;
use Racketmanager\Domain\Tournament\Ports\Tournament_Repository_Interface;
use Racketmanager\Application\Finance\Finance_Error;
use Racketmanager\Application\Finance\Validators\Finance_Input_Validator;
use stdClass;

/**
 * Class to implement the Finance Management Service
 */
class Finance_Service implements Invoice_Query_Service_Interface, Invoice_Command_Service_Interface, Charge_Service_Interface, Payment_Service_Interface {
    private Charge_Repository_Interface $charge_repository;
    private Invoice_Repository_Interface $invoice_repository;
    private Club_Repository_Interface $club_repository;
    private Competition_Service $competition_service;
    private Player_Service $player_service;
    private Tournament_Repository_Interface $tournament_repository;
    private Payment_Gateway_Interface $payment_gateway;
    private Mailer_Interface $mailer;
    private Option_Service $option_service;
    private Locale_Currency_Interface $locale_currency;
    private View_Renderer_Interface $view_renderer;
    private Clock_Interface $clock;
    private ?Domain_Event_Dispatcher_Interface $event_dispatcher;
    private ?Send_Tournament_Payment_Receipt_Email_Handler $payment_receipt_handler;

    /**
     * Constructor.
     *
     * @param Charge_Repository_Interface                        $charge_repository       Charge repository.
     * @param Invoice_Repository_Interface                       $invoice_repository      Invoice repository.
     * @param Club_Repository_Interface                          $club_repository         Club repository.
     * @param Tournament_Repository_Interface                    $tournament_repository   Tournament repository.
     * @param Competition_Service                                $competition_service     Competition service.
     * @param Player_Service                                     $player_service          Player service.
     * @param Payment_Gateway_Interface                          $payment_gateway         Payment gateway.
     * @param Mailer_Interface                                   $mailer                  Mailer instance.
     * @param Option_Service                                     $option_service          Option service.
     * @param Locale_Currency_Interface                          $locale_currency         Locale currency port.
     * @param View_Renderer_Interface                            $view_renderer           View renderer.
     * @param Clock_Interface                                    $clock                   Clock.
     * @param Domain_Event_Dispatcher_Interface|null             $event_dispatcher        Domain event dispatcher.
     * @param Send_Tournament_Payment_Receipt_Email_Handler|null $payment_receipt_handler Tournament payment receipt email handler.
     */
    public function __construct(
        Charge_Repository_Interface $charge_repository,
        Invoice_Repository_Interface $invoice_repository,
        Club_Repository_Interface $club_repository,
        Tournament_Repository_Interface $tournament_repository,
        Competition_Service $competition_service,
        Player_Service $player_service,
        Payment_Gateway_Interface $payment_gateway,
        Mailer_Interface $mailer,
        Option_Service $option_service,
        Locale_Currency_Interface $locale_currency,
        View_Renderer_Interface $view_renderer,
        Clock_Interface $clock,
        ?Domain_Event_Dispatcher_Interface $event_dispatcher = null,
        ?Send_Tournament_Payment_Receipt_Email_Handler $payment_receipt_handler = null
    ) {
        $this->charge_repository       = $charge_repository;
        $this->invoice_repository      = $invoice_repository;
        $this->club_repository         = $club_repository;
        $this->tournament_repository   = $tournament_repository;
        $this->competition_service     = $competition_service;
        $this->player_service          = $player_service;
        $this->payment_gateway         = $payment_gateway;
        $this->mailer                  = $mailer;
        $this->option_service          = $option_service;
        $this->locale_currency         = $locale_currency;
        $this->view_renderer           = $view_renderer;
        $this->clock                   = $clock;
        $this->event_dispatcher        = $event_dispatcher;
        $this->payment_receipt_handler = $payment_receipt_handler;
    }

    /**
     * Get charge by ID.
     *
     * @param int|string|null $charge_id Charge ID.
     * @return Charge
     * @throws Charge_Not_Found_Exception If charge is not found.
     */
    public function get_charge( int|string|null $charge_id ): Charge {
        $charge = $this->charge_repository->find_by_id( $charge_id );
        if ( ! $charge ) {
            throw new Charge_Not_Found_Exception( esc_html( Finance_Message_Lookup::charge_not_found( $charge_id ) ) );
        }

        return $charge;
    }

    /**
     * Get charge with details by ID.
     *
     * @param int|string|null $charge_id Charge ID.
     *
     * @return Charge_Details_DTO
     * @throws Charge_Not_Found_Exception If charge is not found.
     */
    public function get_charge_with_details( int|string|null $charge_id ): Charge_Details_DTO {
        $charge = $this->charge_repository->find_by_id_with_details( $charge_id );
        if ( ! $charge ) {
            throw new Charge_Not_Found_Exception( esc_html( Finance_Message_Lookup::charge_not_found( $charge_id ) ) );
        }

        return $charge;
    }

    /**
     * Get charges matching criteria.
     *
     * @param array<string, mixed> $criteria Search criteria.
     * @return array
     */
    public function get_charges_by_criteria( array $criteria ): array {
        return $this->charge_repository->find_by( $criteria );
    }

    /**
     * Remove charge by ID.
     *
     * @param int|string $charge_id Charge ID.
     *
     * @return bool
     * @throws Charge_Not_Found_Exception If charge is not found.
     * @throws Charge_Not_Deleted_Exception If charge cannot be deleted.
     */
    public function remove_charge( int|string $charge_id ): bool {
        $charge = $this->charge_repository->find_by_id( $charge_id );
        if ( ! $charge ) {
            throw new Charge_Not_Found_Exception( esc_html( Finance_Message_Lookup::charge_not_found( $charge_id ) ) );
        }
        if ( $this->invoice_repository->has_invoices( $charge_id ) ) {
            throw new Charge_Not_Deleted_Exception( esc_html( Finance_Message_Lookup::charge_has_invoices( $charge_id ) ) );
        }

        return $this->charge_repository->delete( $charge_id );
    }

    /**
     * Add a charge.
     *
     * @param stdClass $new_charge New charge details.
     * @return Charge|int
     * @throws Validation_Failed_Exception When the charge is invalid.
     */
    public function add_charge( stdClass $new_charge ): Charge|int {
        $this->validate_charge( $new_charge );
        $charge  = Charge_Factory::from_object( $new_charge );
        $updates = $this->charge_repository->save( $charge );
        if ( $updates ) {
            return $charge;
        } else {
            return $updates;
        }
    }

    /**
     * Validate charge details.
     *
     * @param stdClass $charge    Charge data.
     * @param int|null $charge_id Optional charge ID for comparison.
     * @return void
     * @throws Validation_Failed_Exception When the charge is invalid.
     */
    private function validate_charge( stdClass $charge, ?int $charge_id = null ): void {
        $validator = new Finance_Input_Validator( competition_service: $this->competition_service );
        if ( $charge_id ) {
            $validator->compare( $charge->id, $charge_id, 'competition' );
        }
        $validator->competition( $charge->competition_id );
        $validator->season( $charge->season );
        $validator->status( $charge->status );
        $validator->date( $charge->date );
        if ( $validator->has_errors() ) {
            $errors         = array();
            $error_contexts = array();
            $all            = array();
            $contexts       = $validator->get_error_context();
            foreach ( $validator->get_error_fields() as $i => $field ) {
                $message = $validator->get_error_messages()[ $i ] ?? '';
                $all[]   = $message;
                if ( ! array_key_exists( $field, $errors ) ) {
                    $errors[ $field ]         = $message;
                    $error_contexts[ $field ] = $contexts[ $i ] ?? array();
                }
            }
            throw new Validation_Failed_Exception( $errors, null, 400, $all, $errors, $contexts[0] ?? array(), $error_contexts ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Codes only.
        }

        $key             = $charge->competition_id . '_' . $charge->season;
        $existing_charge = $this->charge_repository->find_by_id( $key );
        if ( $existing_charge && ( empty( $charge->id ) || $charge->id !== $existing_charge->id ) ) {
            throw Validation_Failed_Exception::coded( 'competition', Finance_Error::CHARGE_ALREADY_EXISTS ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Code only.
        }
    }

    // phpcs:disable Squiz.Commenting.FunctionCommentThrowTag.WrongNumber
    /**
     * Amend an existing charge.
     *
     * @param stdClass $updated_charge Updated charge details.
     * @param int      $charge_id      Charge ID.
     * @return Charge|int
     * @throws Charge_Not_Found_Exception If charge is not found.
     * @throws Charge_Not_Updated_Exception If charge cannot be updated.
     * @throws Validation_Failed_Exception When the charge is invalid.
     */
    public function amend_charge( stdClass $updated_charge, int $charge_id ): Charge|int {
        $charge = $this->charge_repository->find_by_id( $updated_charge->id );
        if ( ! $charge ) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            throw new Charge_Not_Found_Exception( Finance_Message_Lookup::charge_not_found( $updated_charge->id ) );
        }
        $this->validate_charge( $updated_charge, $charge_id );
        $charge->set_competition_id( $updated_charge->competition_id );
        $charge->set_season( $updated_charge->season );
        $charge->set_date( $updated_charge->date );
        $charge->set_status( $updated_charge->status );
        $charge->set_fee_competition( $updated_charge->fee_competition );
        $charge->set_fee_event( $updated_charge->fee_event );
        $updates = $this->charge_repository->save( $charge );
        if ( $updates ) {
            return $charge;
        } else {
            throw new Charge_Not_Updated_Exception( esc_html( Finance_Message_Lookup::no_updates() ) );
        }
    }
    // phpcs:enable Squiz.Commenting.FunctionCommentThrowTag.WrongNumber

    /**
     * Send invoices for a charge.
     *
     * @param int|null $charge_id Charge ID.
     * @param bool     $clear     Whether to clear scheduled events.
     * @return bool
     * @throws Charge_Not_Found_Exception If charge is not found.
     * @throws Invoice_Not_Created_Exception If invoice cannot be created.
     */
    public function send_invoices_for_charge( ?int $charge_id, bool $clear = false ): bool {
        $charge = $this->charge_repository->find_by_id( $charge_id );
        if ( ! $charge ) {
            throw new Charge_Not_Found_Exception( esc_html( Finance_Message_Lookup::charge_not_found( $charge_id ) ) );
        }
        if ( $clear ) {
            $schedule_name   = 'rm_send_invoices';
            $schedule_args[] = $charge_id;
            Wp_Scheduler::clear_scheduled_event( $schedule_name, $schedule_args );
        }
        $sent         = false;
        $club_charges = $this->get_charges_for_clubs( $charge_id );
        foreach ( $club_charges as $entry ) {
            try {
                $invoice = $this->add_club_invoice( $charge, $entry );
            } catch ( Invoice_Not_Created_Exception $e ) {
                // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
                throw new Invoice_Not_Created_Exception( $e->getMessage() );
            }
            try {
                $result = $this->send_invoice( $invoice->get_id() );
                $sent   = $result;
            } catch ( Invoice_Not_Found_Exception ) {
                continue;
            }
            if ( $sent ) {
                $this->mark_invoice_sent( $invoice );
            }
        }

        return $sent;
    }


    /**
     * Get charges for clubs by charge ID.
     *
     * @param int $charge_id Charge ID.
     * @return array
     * @throws Charge_Not_Found_Exception If charge is not found.
     */
    public function get_charges_for_clubs( int $charge_id ): array {
        $charge = $this->charge_repository->find_by_id( $charge_id );
        if ( ! $charge ) {
            throw new Charge_Not_Found_Exception( esc_html( Finance_Message_Lookup::charge_not_found( $charge_id ) ) );
        }
        $club_entries = array();
        $clubs        = $this->club_repository->find_all();
        foreach ( $clubs as $club ) {
            $club_entry = $this->get_club_entry( $charge, $club );
            if ( $club_entry ) {
                $club_entries[] = $club_entry;
            }
        }

        return $club_entries;
    }

    /**
     * Get club entries for charges.
     *
     * @param Charge $charge Charge entity.
     * @param Club   $club   Club entity.
     *
     * @return false|object
     */
    public function get_club_entry( Charge $charge, Club $club ): false|object {
        $club_teams  = 0;
        $club_events = array();
        $events      = $this->competition_service->get_events_for_competition( $charge->get_competition_id() );
        foreach ( $events as $event ) {
            $teams     = $this->competition_service->get_teams_for_event( $event->get_id(), null === $charge->get_season() ? null : (int) $charge->get_season(), $club->id );
            $num_teams = count( $teams );
            if ( $num_teams > 0 ) {
                $currency          = $this->get_currency();
                $event_fee_money   = $charge->get_event_fee_money( $currency );
                $club_event        = new stdClass();
                $club_event->type  = $event->type;
                $club_event->count = $num_teams;
                $club_event->fee   = $event_fee_money ? $event_fee_money->multiply( $num_teams )->get_amount() : (float) ( $charge->get_fee_event() * $num_teams );
                $club_events[]     = $club_event;
            }
            $club_teams += $num_teams;
        }
        if ( $club_teams > 0 ) {
            $currency           = $this->get_currency();
            $comp_fee_money     = $charge->get_competition_fee_money( $currency );
            $event_fee_money    = $charge->get_event_fee_money( $currency );
            $events_total_money = $event_fee_money ? $event_fee_money->multiply( $club_teams ) : Money::zero( $currency );
            $comp_total_money   = $comp_fee_money ?? Money::zero( $currency );
            $total_money        = $comp_total_money->add( $events_total_money );

            $club_entry                  = new stdClass();
            $club_entry->id              = $club->id;
            $club_entry->name            = $club->name;
            $club_entry->num_teams       = $club_teams;
            $club_entry->fee_competition = $charge->get_fee_competition();
            $club_entry->fee_events      = $events_total_money->get_amount();
            $club_entry->fee             = $total_money->get_amount();
            $club_entry->events          = $club_events;

            return $club_entry;
        } else {
            return false;
        }
    }

    /**
     * Add an invoice.
     *
     * @param string                                  $type         Billable type ('club' or 'player').
     * @param int                                     $charge_id    Charge ID.
     * @param string                                  $invoice_date Invoice date string.
     * @param stdClass|Tournament_Invoice_Details_DTO $entry        Entry details.
     * @param string|Invoice_Status                   $status       Invoice status.
     * @return Invoice|bool
     * @throws Invoice_Not_Created_Exception If billing details are missing.
     */
    public function add_invoice( string $type, int $charge_id, string $invoice_date, stdClass|Tournament_Invoice_Details_DTO $entry, string|Invoice_Status $status = Invoice_Status::DRAFT ): Invoice|bool {
        $billing = $this->option_service->get_options( 'billing' );
        if ( ! $billing ) {
            throw new Invoice_Not_Created_Exception( esc_html__( 'No billing details', 'racketmanager' ) );
        }
        try {
            $date_due = new DateTime( $invoice_date );
        } catch ( DateMalformedStringException ) {
            $date_due = null;
        }
        if ( ! empty( $billing['paymentTerms'] ) && 'club' === $type ) {
            $date_interval = intval( $billing['paymentTerms'] );
            $date_interval = 'P' . $date_interval . 'D';
            try {
                $date_due->add( new DateInterval( $date_interval ) );
            } catch ( DateMalformedIntervalStringException ) {
                $date_due = null;
            }
        }
        $invoice = Invoice_Factory::from_array(
            array(
                'charge_id'      => $charge_id,
                'billable_id'    => $entry->id,
                'billable_type'  => $type,
                'date'           => $invoice_date,
                'status'         => $status instanceof Invoice_Status ? $status->value : $status,
                'details'        => $entry,
                'date_due'       => $date_due ? $date_due->format( 'Y-m-d' ) : $invoice_date,
                'invoice_number' => $billing['invoiceNumber'],
            )
        );
        // Amount may be a Money value object, which only the entity setter can split into amount and currency.
        $invoice->set_amount( $entry->total );
        $updates = $this->invoice_repository->save( $invoice );
        if ( $updates ) {
            $billing['invoiceNumber'] += 1;
            $this->option_service->set_options( 'billing', $billing );

            return $invoice;
        } else {
            return $updates;
        }
    }

    /**
     * Add player invoice for tournament.
     *
     * @param Tournament                     $tournament Tournament entity.
     * @param Tournament_Invoice_Details_DTO $entry      Tournament invoice details.
     * @return Invoice|bool
     */
    public function add_player_invoice_for_tournament( Tournament $tournament, Tournament_Invoice_Details_DTO $entry ): Invoice|bool {
        $date      = gmdate( 'Y-m-d' );
        $charge_id = $tournament->get_competition_id() . '_' . $tournament->get_season();
        try {
            $charge = $this->charge_repository->find_by_id( $charge_id );
        } catch ( Charge_Not_Found_Exception ) {
            return false;
        }
        return $this->add_invoice( 'player', $charge->get_id(), $date, $entry, Invoice_Status::FINAL );
    }

    /**
     * Add club invoice.
     *
     * @param Charge   $charge Charge entity.
     * @param stdClass $entry  Club entry details.
     * @return Invoice|bool
     */
    public function add_club_invoice( Charge $charge, stdClass $entry ): Invoice|bool {
        $charge_id = $charge->get_id();
        $date      = $charge->get_date();
        return $this->add_invoice( 'club', $charge_id, $date, $entry );
    }

    /**
     * Send an invoice email.
     *
     * @param int  $invoice_id Invoice ID.
     * @param bool $resend     Whether this is a resend.
     *
     * @return bool
     * @throws Invoice_Not_Found_Exception If invoice is not found.
     */
    public function send_invoice( int $invoice_id, bool $resend = false ): bool {
        $invoice = $this->get_full_invoice_details( $invoice_id );
        if ( ! $invoice ) {
            throw new Invoice_Not_Found_Exception( esc_html( Finance_Message_Lookup::invoice_not_found( $invoice_id ) ) );
        }
        $email_to              = $invoice->contact->display_name . ' <' . $invoice->contact->email . '>';
        $competition_type      = $invoice->competition_type;
        $billing               = $this->option_service->get_options( 'billing' );
        $headers               = array();
        $from_email            = $this->option_service->get_confirmation_email( $competition_type );
        $competition_secretary = ucfirst( $competition_type ) . __( 'Secretary', 'racketmanager' ) . ' <' . $from_email . '>';
        if ( $from_email ) {
            $headers[]         = 'From: ' . $competition_secretary;
            $headers[]         = 'cc: ' . $competition_secretary;
            $organisation_name = $this->option_service->get_site_name();
            $headers[]         = 'cc: ' . __( 'Treasurer', 'racketmanager' ) . ' <' . $billing['billingEmail'] . '>';
            $action_url        = $this->option_service->get_site_url() . '/invoice/' . $invoice->invoice->get_id() . '/';
            $email_subject     = $this->option_service->get_site_name() . ' - ' . ucfirst( $invoice->charge_name ) . ' ' . __( 'Entry Fees Invoice', 'racketmanager' ) . ' - ' . $invoice->billable_name;
            $email_message     = $this->view_renderer->render_to_string(
                'email/send-invoice',
                array(
                    'email_subject' => $email_subject,
                    'action_url'    => $action_url,
                    'organisation'  => $organisation_name,
                    'invoice'       => $invoice,
                    'resend'        => $resend,
                    'from_email'    => $from_email,
                    'addressee'     => $invoice->contact->display_name,
                )
            );
            $this->mailer->send( $email_to, $email_subject, $email_message, $headers );

            return true;
        } else {
            return false;
        }
    }

    /**
     * Get full invoice details DTO.
     *
     * @param int|null $invoice_id Invoice ID.
     * @return Invoice_Full_Details_DTO|null
     * @throws Invoice_Not_Found_Exception If invoice is not found.
     */
    public function get_full_invoice_details( ?int $invoice_id ): ?Invoice_Full_Details_DTO {
        $invoice = $this->invoice_repository->find_by_id( $invoice_id );
        if ( ! $invoice ) {
            throw new Invoice_Not_Found_Exception( esc_html( Finance_Message_Lookup::invoice_not_found( $invoice_id ) ) );
        }
        $billable_name    = '';
        $billable_address = '';
        $contact          = '';
        if ( 'club' === $invoice->get_billable_type() ) {
            try {
                $contact = $this->player_service->get_match_secretary_details( $invoice->get_billable_id() );
            } catch ( Role_Assignment_Not_Found_Exception ) {
                $contact = null;
            }
            try {
                $club             = $this->club_repository->find_by_id( $invoice->get_billable_id() );
                $billable_name    = $club->get_shortcode();
                $billable_address = $club->get_address();
            } catch ( Club_Not_Found_Exception ) {
                $billable_name    = null;
                $billable_address = null;
            }
        } elseif ( 'player' === $invoice->get_billable_type() ) {
            $billable_address = null;
            try {
                $player        = $this->player_service->get_player( $invoice->get_billable_id() );
                $billable_name = $player->get_fullname();
                $contact       = $player;
            } catch ( Player_Not_Found_Exception ) {
                $billable_name = null;
                $contact       = null;
            }
        }
        $charge = $this->charge_repository->find_by_id_with_details( $invoice->get_charge_id() );

        return new Invoice_Full_Details_DTO( $invoice, $billable_name, $billable_address, $contact, $charge );
    }

    /**
     * Get an invoice by ID.
     *
     * @param int|string|null $invoice_id Invoice ID.
     * @return Invoice|null
     * @throws Invoice_Not_Found_Exception If invoice is not found.
     */
    public function get_invoice( int|string|null $invoice_id ): ?Invoice {
        $invoice = $this->invoice_repository->find_by_id( $invoice_id );
        if ( ! $invoice ) {
            throw new Invoice_Not_Found_Exception( esc_html( Finance_Message_Lookup::invoice_not_found( $invoice_id ) ) );
        }

        return $invoice;
    }

    /**
     * Mark an invoice as sent after its email has been delivered.
     *
     * Draft and new invoices are issued through the aggregate so that an Invoice_Issued_Event is recorded;
     * the persisted status remains the legacy SENT status. Events are only dispatched once the invoice is saved.
     *
     * @param Invoice $invoice Invoice entity.
     * @return void
     */
    private function mark_invoice_sent( Invoice $invoice ): void {
        $status = $invoice->get_status_enum();
        if ( null !== $status && ( $status->is_draft() || $status->is_new() ) ) {
            try {
                $invoice->issue( $this->get_invoice_issue_date( $invoice ) );
            } catch ( DomainException $e ) {
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                error_log( sprintf( 'Failed to issue invoice %s: %s', $invoice->get_id(), $e->getMessage() ) );
            }
        }
        $invoice->set_status_enum( Invoice_Status::SENT );

        $saved = $this->invoice_repository->save( $invoice );
        if ( false !== $saved ) {
            $this->dispatch_events_for_invoice( $invoice );
        }
    }

    /**
     * Resolve the issue date for an invoice, preserving its own invoice date where available.
     *
     * @param Invoice $invoice Invoice entity.
     * @return DateTimeImmutable
     */
    private function get_invoice_issue_date( Invoice $invoice ): DateTimeImmutable {
        $date = $invoice->get_date();
        $utc  = new DateTimeZone( 'UTC' );
        if ( empty( $date ) ) {
            return $this->clock->now()->setTimezone( $utc );
        }
        try {
            return new DateTimeImmutable( $date );
        } catch ( Exception ) {
            return $this->clock->now()->setTimezone( $utc );
        }
    }

    /**
     * Dispatch buffered domain events for an invoice.
     *
     * @param Invoice $invoice Invoice aggregate.
     * @return void
     */
    private function dispatch_events_for_invoice( Invoice $invoice ): void {
        if ( null === $this->event_dispatcher || ! $invoice->has_domain_events() ) {
            return;
        }

        foreach ( $invoice->pull_domain_events() as $event ) {
            $this->event_dispatcher->dispatch( $event );
        }
    }

    /**
     * Get invoice by charge ID and club ID.
     *
     * @param int|null $charge_id Charge ID.
     * @param int|null $club_id   Club ID.
     * @return Invoice|null
     * @throws Invoice_Not_Found_Exception If invoice is not found.
     */
    public function get_invoice_by_charge_and_club( ?int $charge_id, ?int $club_id ): ?Invoice {
        $invoice = $this->invoice_repository->find_by_charge_and_billable( $charge_id, $club_id );
        if ( ! $invoice ) {
            throw new Invoice_Not_Found_Exception( esc_html( Finance_Message_Lookup::invoice_not_found() ) );
        }

        return $invoice;
    }

    /**
     * Get invoices matching criteria.
     *
     * @param array<string, mixed> $criteria Search criteria.
     * @return array
     */
    public function get_invoices_by_criteria( array $criteria ): array {
        return $this->invoice_repository->find_by( $criteria );
    }

    /**
     * Amend invoice status and purchase order.
     *
     * @param int|null    $invoice_id     Invoice ID.
     * @param string|null $status         Invoice status.
     * @param string|null $purchase_order Purchase order reference.
     * @return Invoice
     * @throws Invoice_Not_Found_Exception If invoice is not found.
     * @throws Invoice_Not_Updated_Exception If invoice cannot be updated.
     * @throws Validation_Failed_Exception When the status is invalid or the invoice cannot be resent.
     */
    public function amend_invoice( ?int $invoice_id, ?string $status, ?string $purchase_order ): Invoice {
        $invoice = $this->invoice_repository->find_by_id( $invoice_id );
        if ( ! $invoice ) {
            throw new Invoice_Not_Found_Exception( esc_html( Finance_Message_Lookup::invoice_not_found( $invoice_id ) ) );
        }
        $this->validate_invoice( $invoice_id, $status );
        $status_enum = Invoice_Status::try_from_value( $status );
        if ( ! $status_enum ) {
            $message = Finance_Message_Lookup::invalid_parameter( (string) $status );
            throw new Validation_Failed_Exception( array( 'status' => $message ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }
        $invoice->set_status_enum( $status_enum );
        $invoice->set_purchase_order( (string) $purchase_order );
        $updates = $this->invoice_repository->save( $invoice );
        if ( $updates ) {
            return $invoice;
        } else {
            throw new Invoice_Not_Updated_Exception( esc_html( Finance_Message_Lookup::no_updates() ) );
        }
    }

    /**
     * Validate invoice for amendment.
     *
     * @param int         $invoice_id Invoice ID.
     * @param string|null $status     Target status.
     * @return void
     * @throws Validation_Failed_Exception When the invoice cannot be resent.
     */
    private function validate_invoice( int $invoice_id, ?string $status ): void {
        if ( 'resend' === $status ) {
            $sent = $this->send_invoice( $invoice_id );
            if ( ! $sent ) {
                throw new Validation_Failed_Exception( array( 'status' => __( 'Error on invoice resend', 'racketmanager' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            }
        }
    }

    /**
     * Perform an action on an invoice.
     *
     * @param int|null    $invoice_id Invoice ID.
     * @param string|null $action     Action name ('resend', 'delete', or status change).
     * @return string
     * @throws Invoice_Not_Found_Exception If invoice is not found.
     * @throws Invalid_Argument_Exception If action parameter is missing.
     */
    public function action_invoice( ?int $invoice_id, ?string $action ): string {
        $invoice = $this->invoice_repository->find_by_id( $invoice_id );
        if ( ! $invoice ) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            throw new Invoice_Not_Found_Exception( Finance_Message_Lookup::invoice_not_found( $invoice_id ) );
        }
        if ( ! $action ) {
            throw new Invalid_Argument_Exception( esc_html__( 'Action parameter missing', 'racketmanager' ) );
        }
        $result = match ( $action ) {
            'resend' => $this->send_invoice( $invoice_id, true ),
            'delete' => $this->remove_invoice( $invoice_id ),
            default => $this->invoice_status_change( $invoice, $action ),
        };
        if ( true === $result ) {
            if ( 'resend' === $action ) {
                /* translators: %d: Invoice ID. */
                $msg = sprintf( __( 'Invoice %d resent', 'racketmanager' ), $invoice->get_id() );
            } else {
                /* translators: %d: Invoice ID. */
                $msg = sprintf( __( 'Invoice %d deleted', 'racketmanager' ), $invoice->get_id() );
            }
        } elseif ( false === $result ) {
            if ( 'resend' === $action ) {
                /* translators: %d: Invoice ID. */
                $msg = sprintf( __( 'Invoice %d resend failed', 'racketmanager' ), $invoice->get_id() );
            } else {
                /* translators: %d: Invoice ID. */
                $msg = sprintf( __( 'Invoice %d not deleted', 'racketmanager' ), $invoice->get_id() );
            }
        } else {
            $msg = $result;
        }

        return $msg;
    }


    /**
     * Remove an invoice by ID.
     *
     * @param int|string $invoice_id Invoice ID.
     *
     * @return bool
     * @throws Invoice_Not_Found_Exception If invoice is not found.
     */
    public function remove_invoice( int|string $invoice_id ): bool {
        $invoice = $this->invoice_repository->find_by_id( $invoice_id );
        if ( ! $invoice ) {
            throw new Invoice_Not_Found_Exception( esc_html( Finance_Message_Lookup::invoice_not_found( $invoice_id ) ) );
        }

        return $this->invoice_repository->delete( $invoice_id );
    }

    /**
     * Get current currency.
     *
     * @return Currency
     */
    public function get_currency(): Currency {
        $billing = $this->option_service->get_options( 'billing' );
        $code    = is_array( $billing ) ? ( $billing['billingCurrency'] ?? null ) : null;
        if ( ! is_string( $code ) || '' === trim( $code ) ) {
            $code = $this->locale_currency->currency_code();
        }
        return Currency::try_from_symbol_or_code( $code ) ?? Currency::GBP;
    }

    /**
     * Change invoice status.
     *
     * @param Invoice               $invoice Invoice entity.
     * @param Invoice_Status|string $status  Target status.
     * @return string
     */
    private function invoice_status_change( Invoice $invoice, Invoice_Status|string $status ): string {
        $status_enum    = Invoice_Status::try_from_value( $status );
        $valid_statuses = [ Invoice_Status::DRAFT, Invoice_Status::FINAL, Invoice_Status::PAID, Invoice_Status::CANCELLED ];
        if ( ! $status_enum || ! in_array( $status_enum, $valid_statuses, true ) ) {
            return Finance_Message_Lookup::invalid_parameter( is_scalar( $status ) ? (string) $status : '' );
        }
        $invoice->set_status_enum( $status_enum );
        $result = $this->invoice_repository->save( $invoice );
        if ( $result ) {
            /* translators: %d: Invoice ID. */
            $msg = sprintf( __( 'Invoice %d status updated', 'racketmanager' ), $invoice->get_id() );
        } else {
            /* translators: %d: Invoice ID. */
            $msg = sprintf( __( 'Invoice %d not updated', 'racketmanager' ), $invoice->get_id() );
        }

        return $msg;
    }

    /**
     * Mark a charge as final.
     *
     * @param string $key Charge ID or key.
     * @return bool
     * @throws Charge_Not_Found_Exception If charge is not found.
     */
    public function set_charge_used( string $key ): bool {
        $charge = $this->charge_repository->find_by_id( $key );
        if ( ! $charge ) {
            throw new Charge_Not_Found_Exception( esc_html( Finance_Message_Lookup::charge_not_found( is_numeric( $key ) ? (int) $key : null ) ) );
        }
        if ( $charge->is_final() ) {
            return false;
        }
        $charge->set_status_enum( Charge_Status::FINAL );

        return $this->charge_repository->save( $charge );
    }

    /**
     * Set purchase order for an invoice.
     *
     * @param int|null    $invoice_id     Invoice ID.
     * @param string|null $purchase_order Purchase order reference.
     * @return bool
     * @throws Invoice_Not_Found_Exception If invoice is not found.
     * @throws Invalid_Argument_Exception If purchase order is unchanged.
     */
    public function set_purchase_order_for_invoice( ?int $invoice_id, ?string $purchase_order ): bool {
        $invoice = $this->invoice_repository->find_by_id( $invoice_id );
        if ( ! $invoice ) {
            throw new Invoice_Not_Found_Exception( esc_html( Finance_Message_Lookup::invoice_not_found( $invoice_id ) ) );
        }
        if ( $purchase_order === $invoice->get_purchase_order() ) {
            throw new Invalid_Argument_Exception( esc_html( Finance_Message_Lookup::purchase_order_unchanged() ) );
        }
        $invoice->set_purchase_order( $purchase_order );
        return (bool) $this->invoice_repository->save( $invoice );
    }

    /**
     * Set purchase order for an invoice (alias).
     *
     * @param int    $invoice_id     Invoice ID.
     * @param string $purchase_order Purchase order reference.
     * @return bool
     */
    public function set_purchase_order( int $invoice_id, string $purchase_order ): bool {
        return $this->set_purchase_order_for_invoice( $invoice_id, $purchase_order );
    }

    /**
     * Create tournament payment request.
     *
     * @param int|null $tournament_id Tournament ID.
     * @param int|null $player_id     Player ID.
     * @param int|null $invoice_id    Invoice ID.
     * @return string
     * @throws Invoice_Not_Found_Exception If invoice is not found.
     * @throws Tournament_Not_Found_Exception If tournament is not found.
     * @throws Player_Not_Found_Exception If player is not found.
     */
    public function create_tournament_payment_request( ?int $tournament_id, ?int $player_id, ?int $invoice_id ): string {
        $invoice = $this->invoice_repository->find_by_id( $invoice_id );
        if ( ! $invoice ) {
            throw new Invoice_Not_Found_Exception( esc_html( Finance_Message_Lookup::invoice_not_found( $invoice_id ) ) );
        }
        $tournament = $this->tournament_repository->find_by_id( $tournament_id );
        if ( ! $tournament ) {
            throw new Tournament_Not_Found_Exception( esc_html( Tournament_Message_Lookup::tournament_not_found( $tournament_id ) ) );
        }
        $tournament_name = $tournament->get_name();
        try {
            $player = $this->player_service->get_player( $player_id );
        } catch ( Player_Not_Found_Exception $e ) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            throw new Player_Not_Found_Exception( $e->getMessage() );
        }
        $currency                            = $this->get_currency();
        $money                               = $invoice->get_money( $currency );
        $args['description']                 = $player->get_fullname() . ' - ' . $tournament_name;
        $args['amount']                      = $money ? $money->get_cents() : intval( round( floatval( $invoice->get_amount() ) * 100 ) );
        $args['currency']                    = $this->locale_currency->currency_code();
        $args['payment_method_types']        = array( 'card' );
        $args['statement_descriptor_suffix'] = $tournament_name;
        $args['receipt_email']               = $player->get_email();

        $payment_intent = $this->payment_gateway->create_payment_intent( $args );

        if ( ! empty( $payment_intent->id ) ) {
            $reference = $payment_intent->id;
            $invoice->set_payment_reference( $reference );
            $this->invoice_repository->save( $invoice );
        }
        return $payment_intent->client_secret ?? '';
    }

    /**
     * Cancel open player invoices for a tournament.
     *
     * @param int|null   $player_id   Player ID.
     * @param Tournament $tournament Tournament entity.
     * @param int|null   $except_invoice_id Newly created replacement invoice to retain.
     * @return void
     */
    public function cancel_player_invoices_by_tournament( ?int $player_id, Tournament $tournament, ?int $except_invoice_id = null ): void {
        if ( null === $player_id ) {
            return;
        }
        $competition_id = $tournament->get_competition_id();
        $season         = $tournament->get_season();
        $invoices       = $this->invoice_repository->find_by(
            array(
                'billable'    => $player_id,
                'type'        => 'player',
                'status'      => 'open',
                'competition' => $competition_id,
                'season'      => $season,
            )
        );
        foreach ( $invoices as $invoice ) {
            if ( (int) $invoice->billable_id === $player_id && 'player' === $invoice->billable_type && $invoice->id !== $except_invoice_id ) {
                $this->invoice_repository->delete( $invoice->id );
            }
        }
    }

    /**
     * Cancel open player invoices after cancelling any in-flight payment intent.
     *
     * Used when replacing invoices on withdrawal or entry re-submission so a live
     * Stripe intent is not deleted out from under a completing checkout.
     *
     * @param int|null   $player_id         Player ID.
     * @param Tournament $tournament        Tournament entity.
     * @param int|null   $except_invoice_id Replacement invoice to retain.
     * @return void
     * @throws Tournament_Withdrawal_Failed_Exception If an intent is paid/processing or cannot be cancelled.
     */
    public function cancel_player_invoices_after_cancelling_intents( ?int $player_id, Tournament $tournament, ?int $except_invoice_id = null ): void {
        if ( null === $player_id ) {
            return;
        }
        $invoices = $this->invoice_repository->find_by(
            array(
                'billable'    => $player_id,
                'type'        => 'player',
                'status'      => 'open',
                'competition' => $tournament->get_competition_id(),
                'season'      => $tournament->get_season(),
            )
        );
        foreach ( $invoices as $invoice ) {
            if ( empty( $invoice->payment_reference ) || $invoice->id === $except_invoice_id ) {
                continue;
            }
            try {
                $result = $this->payment_gateway->cancel_payment_intent( (string) $invoice->payment_reference );
            } catch ( Stripe_API_Exception ) {
                throw new Tournament_Withdrawal_Failed_Exception( esc_html__( 'Pending payment could not be cancelled', 'racketmanager' ) );
            }
            if ( 'canceled' !== $result->status ) {
                throw new Tournament_Withdrawal_Failed_Exception( esc_html__( 'A payment is being processed. Please try again shortly', 'racketmanager' ) );
            }
        }
        $this->cancel_player_invoices_by_tournament( $player_id, $tournament, $except_invoice_id );
    }

    /**
     * Get tournament paid total for a player.
     *
     * @param int|null $player_id     Player ID.
     * @param int|null $tournament_id Tournament ID.
     * @return float
     */
    public function get_tournament_paid_total_for_player( ?int $player_id, ?int $tournament_id ): float {
        if ( null === $player_id || null === $tournament_id ) {
            return 0.0;
        }
        return $this->invoice_repository->find_tournament_paid_total_by_player( $player_id, $tournament_id );
    }

    /**
     * Update payment status.
     *
     * Handles webhook payment status updates for the single invoice matching the payment reference.
     * The matching invoice summary is resolved from the repository and the invoice entity is
     * reloaded, updated and persisted. Does nothing if there is not exactly one matching invoice
     * or the invoice already has the target status.
     *
     * @param string $payment_intent_id Payment intent ID.
     * @param string $status            Payment status (e.g. paid, pending, failed).
     * @return void
     */
    public function update_payment( string $payment_intent_id, string $status = 'paid' ): void {
        $invoices = $this->get_invoices_by_criteria( array( 'reference' => $payment_intent_id ) );
        if ( 1 !== count( $invoices ) ) {
            return;
        }
        $invoice_details = reset( $invoices );
        if ( $status === (string) $invoice_details->status ) {
            return;
        }
        $invoice = $this->invoice_repository->find_by_id( $invoice_details->id );
        if ( ! $invoice || $status === $invoice->get_status() ) {
            return;
        }
        $invoice->set_status( $status );
        $saved = $this->invoice_repository->save( $invoice );
        if ( false !== $saved && 'paid' === $status && null !== $this->payment_receipt_handler ) {
            $this->payment_receipt_handler->handle( $invoice );
        }
    }
}
