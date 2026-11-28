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

use DateInterval;
use DateMalformedIntervalStringException;
use DateMalformedStringException;
use DateTime;
use DateTimeImmutable;
use DomainException;
use Exception;
use Racketmanager\Application\Mail\Mailer_Interface;
use Racketmanager\Application\Payment\Ports\Payment_Gateway_Interface;
use Racketmanager\Application\Ports\Finance_Service_Interface;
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
use Racketmanager\Exceptions\Charge_Not_Deleted_Exception;
use Racketmanager\Exceptions\Charge_Not_Found_Exception;
use Racketmanager\Exceptions\Charge_Not_Updated_Exception;
use Racketmanager\Exceptions\Club_Not_Found_Exception;
use Racketmanager\Exceptions\Invalid_Argument_Exception;
use Racketmanager\Exceptions\Invoice_Not_Created_Exception;
use Racketmanager\Exceptions\Invoice_Not_Found_Exception;
use Racketmanager\Exceptions\Invoice_Not_Updated_Exception;
use Racketmanager\Exceptions\Player_Not_Found_Exception;
use Racketmanager\Exceptions\Role_Assignment_Not_Found_Exception;
use Racketmanager\Exceptions\Tournament_Not_Found_Exception;
use Racketmanager\Infrastructure\Wordpress\Options\Option_Service;
use Racketmanager\RacketManager;
use Racketmanager\Repositories\Interfaces\Charge_Repository_Interface;
use Racketmanager\Repositories\Interfaces\Club_Repository_Interface;
use Racketmanager\Repositories\Interfaces\Invoice_Repository_Interface;
use Racketmanager\Repositories\Interfaces\Tournament_Repository_Interface;
use Racketmanager\Services\Validator\Validator_Finance;
use Racketmanager\Util\Util;
use Racketmanager\Util\Util_Messages;
use stdClass;
use WP_Error;

/**
 * Class to implement the Finance Management Service
 */
class Finance_Service implements Finance_Service_Interface {
    private RacketManager $racketmanager;
    private Charge_Repository_Interface $charge_repository;
    private Invoice_Repository_Interface $invoice_repository;
    private Club_Repository_Interface $club_repository;
    private Competition_Service $competition_service;
    private Player_Service $player_service;
    private Tournament_Repository_Interface $tournament_repository;
    private Payment_Gateway_Interface $payment_gateway;
    private Mailer_Interface $mailer;
    private Option_Service $option_service;
    private ?Domain_Event_Dispatcher_Interface $event_dispatcher;

    /**
     * Constructor.
     *
     * @param RacketManager                          $plugin_instance       Plugin instance.
     * @param Charge_Repository_Interface            $charge_repository     Charge repository.
     * @param Invoice_Repository_Interface           $invoice_repository    Invoice repository.
     * @param Club_Repository_Interface              $club_repository       Club repository.
     * @param Tournament_Repository_Interface        $tournament_repository Tournament repository.
     * @param Competition_Service                    $competition_service   Competition service.
     * @param Player_Service                         $player_service        Player service.
     * @param Payment_Gateway_Interface              $payment_gateway       Payment gateway.
     * @param Mailer_Interface                       $mailer                Mailer instance.
     * @param Option_Service                         $option_service        Option service.
     * @param Domain_Event_Dispatcher_Interface|null $event_dispatcher      Domain event dispatcher.
     */
    public function __construct(
        RacketManager $plugin_instance,
        Charge_Repository_Interface $charge_repository,
        Invoice_Repository_Interface $invoice_repository,
        Club_Repository_Interface $club_repository,
        Tournament_Repository_Interface $tournament_repository,
        Competition_Service $competition_service,
        Player_Service $player_service,
        Payment_Gateway_Interface $payment_gateway,
        Mailer_Interface $mailer,
        Option_Service $option_service,
        ?Domain_Event_Dispatcher_Interface $event_dispatcher = null
    ) {
        $this->racketmanager         = $plugin_instance;
        $this->charge_repository     = $charge_repository;
        $this->invoice_repository    = $invoice_repository;
        $this->club_repository       = $club_repository;
        $this->tournament_repository = $tournament_repository;
        $this->competition_service   = $competition_service;
        $this->player_service        = $player_service;
        $this->payment_gateway       = $payment_gateway;
        $this->mailer                = $mailer;
        $this->option_service        = $option_service;
        $this->event_dispatcher      = $event_dispatcher;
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
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            throw new Charge_Not_Found_Exception( Util_Messages::charge_not_found( $charge_id ) );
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
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            throw new Charge_Not_Found_Exception( Util_Messages::charge_not_found( $charge_id ) );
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
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            throw new Charge_Not_Found_Exception( Util_Messages::charge_not_found( $charge_id ) );
        }
        if ( $this->invoice_repository->has_invoices( $charge_id ) ) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            throw new Charge_Not_Deleted_Exception( Util_Messages::charge_has_invoices( $charge_id ) );
        }

        return $this->charge_repository->delete( $charge_id );
    }

    /**
     * Add a charge.
     *
     * @param stdClass $new_charge New charge details.
     * @return Charge|int|WP_Error
     */
    public function add_charge( stdClass $new_charge ): Charge|int|WP_Error {
        $validator = $this->validate_charge( $new_charge );
        if ( is_wp_error( $validator ) ) {
            return $validator;
        }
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
     * @return bool|WP_Error
     */
    private function validate_charge( stdClass $charge, ?int $charge_id = null ): bool|WP_Error {
        $validator = new Validator_Finance( competition_service: $this->competition_service );
        if ( $charge_id ) {
            $validator = $validator->compare( $charge->id, $charge_id, 'competition' );
        }
        $validator = $validator->competition( $charge->competition_id );
        $validator = $validator->season( $charge->season );
        $validator = $validator->status( $charge->status );
        $validator = $validator->date( $charge->date );
        if ( ! $validator->error ) {
            $key             = $charge->competition_id . '_' . $charge->season;
            $existing_charge = $this->charge_repository->find_by_id( $key );
            if ( $existing_charge && ( empty( $charge->id ) || $charge->id !== $existing_charge->id ) ) {
                $error_field   = 'competition';
                $error_message = __( 'Charge already exists', 'racketmanager' );
                $status        = 400;
                $validator->set_errors( $error_field, $error_message, $status );
            }
        }
        if ( $validator->error ) {
            return $validator->err;
        }

        return true;
    }

    /**
     * Amend an existing charge.
     *
     * @param stdClass $updated_charge Updated charge details.
     * @param int      $charge_id      Charge ID.
     * @return Charge|int|WP_Error
     * @throws Charge_Not_Found_Exception If charge is not found.
     * @throws Charge_Not_Updated_Exception If charge cannot be updated.
     */
    public function amend_charge( stdClass $updated_charge, int $charge_id ): Charge|int|WP_Error {
        $charge = $this->charge_repository->find_by_id( $updated_charge->id );
        if ( ! $charge ) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            throw new Charge_Not_Found_Exception( Util_Messages::charge_not_found( $updated_charge->id ) );
        }
        $validator = $this->validate_charge( $updated_charge, $charge_id );
        if ( is_wp_error( $validator ) ) {
            return $validator;
        }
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
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            throw new Charge_Not_Updated_Exception( Util_Messages::no_updates() );
        }
    }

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
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            throw new Charge_Not_Found_Exception( Util_Messages::charge_not_found( $charge_id ) );
        }
        if ( $clear ) {
            $schedule_name   = 'rm_send_invoices';
            $schedule_args[] = $charge_id;
            Util::clear_scheduled_event( $schedule_name, $schedule_args );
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
     * Generate invoices for a charge.
     *
     * Note: The underlying billing system associates invoices with clubs/charges rather than user accounts;
     * the optional $user_id parameter is retained for interface contract compatibility.
     *
     * @param int         $charge_id Charge ID.
     * @param string|null $user_id   Optional user ID (unused by underlying invoice creation).
     * @return int Number of invoices created.
     * @throws Charge_Not_Found_Exception If the charge does not exist.
     */
    public function generate_invoices( int $charge_id, ?string $user_id = null ): int {
        $charge = $this->charge_repository->find_by_id( $charge_id );
        if ( ! $charge ) {
            throw new Charge_Not_Found_Exception( esc_html( Util_Messages::charge_not_found( $charge_id ) ) );
        }
        $count        = 0;
        $club_charges = $this->get_charges_for_clubs( $charge_id );
        foreach ( $club_charges as $entry ) {
            $invoice = $this->add_club_invoice( $charge, $entry );
            if ( $invoice instanceof Invoice ) {
                ++$count;
            }
        }

        return $count;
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
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            throw new Charge_Not_Found_Exception( Util_Messages::charge_not_found( $charge_id ) );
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
        $billing = $this->racketmanager->get_options( 'billing' );
        if ( ! $billing ) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            throw new Invoice_Not_Created_Exception( Util_Messages::no_billing_details() );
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
            $this->racketmanager->set_options( 'billing', $billing );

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
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            throw new Invoice_Not_Found_Exception( Util_Messages::invoice_not_found( $invoice_id ) );
        }
        $email_to              = $invoice->contact->display_name . ' <' . $invoice->contact->email . '>';
        $competition_type      = $invoice->competition_type;
        $billing               = $this->racketmanager->get_options( 'billing' );
        $headers               = array();
        $from_email            = $this->option_service->get_confirmation_email( $competition_type );
        $competition_secretary = ucfirst( $competition_type ) . __( 'Secretary', 'racketmanager' ) . ' <' . $from_email . '>';
        if ( $from_email ) {
            $headers[]         = 'From: ' . $competition_secretary;
            $headers[]         = 'cc: ' . $competition_secretary;
            $organisation_name = $this->racketmanager->site_name;
            $headers[]         = 'cc: ' . __( 'Treasurer', 'racketmanager' ) . ' <' . $billing['billingEmail'] . '>';
            $action_url        = $this->racketmanager->site_url . '/invoice/' . $invoice->invoice->get_id() . '/';
            $email_subject     = $this->racketmanager->site_name . ' - ' . ucfirst( $invoice->charge_name ) . ' ' . __( 'Entry Fees Invoice', 'racketmanager' ) . ' - ' . $invoice->billable_name;
            $email_message     = $this->racketmanager->shortcodes->load_template(
                'send-invoice',
                array(
                    'email_subject' => $email_subject,
                    'action_url'    => $action_url,
                    'organisation'  => $organisation_name,
                    'invoice'       => $invoice,
                    'resend'        => $resend,
                    'from_email'    => $from_email,
                    'addressee'     => $invoice->contact->display_name,
                ),
                'email'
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
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            throw new Invoice_Not_Found_Exception( Util_Messages::invoice_not_found( $invoice_id ) );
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
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            throw new Invoice_Not_Found_Exception( Util_Messages::invoice_not_found( $invoice_id ) );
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
                error_log( sprintf( 'Failed to issue invoice %s: %s', (string) $invoice->get_id(), $e->getMessage() ) );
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
     * @return DateTimeImmutable|null
     */
    private function get_invoice_issue_date( Invoice $invoice ): ?DateTimeImmutable {
        $date = $invoice->get_date();
        if ( empty( $date ) ) {
            return null;
        }
        try {
            return new DateTimeImmutable( $date );
        } catch ( Exception ) {
            return null;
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
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            throw new Invoice_Not_Found_Exception( Util_Messages::invoice_not_found() );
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
     * @return Invoice|WP_Error
     * @throws Invoice_Not_Found_Exception If invoice is not found.
     * @throws Invoice_Not_Updated_Exception If invoice cannot be updated.
     */
    public function amend_invoice( ?int $invoice_id, ?string $status, ?string $purchase_order ): Invoice|WP_Error {
        $invoice = $this->invoice_repository->find_by_id( $invoice_id );
        if ( ! $invoice ) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            throw new Invoice_Not_Found_Exception( Util_Messages::invoice_not_found( $invoice_id ) );
        }
        $validator = $this->validate_invoice( $invoice_id, $status );
        if ( is_wp_error( $validator ) ) {
            return $validator;
        }
        $status_enum = Invoice_Status::try_from_value( $status );
        if ( ! $status_enum ) {
            $invalid = new Validator_Finance();
            $message = Util_Messages::invalid_parameter( (string) $status );
            $invalid->set_errors( 'status', $message, 400 );
            $invalid->err->add( 'status', $message );
            return $invalid->err;
        }
        $invoice->set_status_enum( $status_enum );
        $invoice->set_purchase_order( (string) $purchase_order );
        $updates = $this->invoice_repository->save( $invoice );
        if ( $updates ) {
            return $invoice;
        } else {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            throw new Invoice_Not_Updated_Exception( Util_Messages::no_updates() );
        }
    }

    /**
     * Validate invoice for amendment.
     *
     * @param int         $invoice_id Invoice ID.
     * @param string|null $status     Target status.
     * @return bool|WP_Error
     */
    private function validate_invoice( int $invoice_id, ?string $status ): bool|WP_Error {
        $validator = new Validator_Finance();
        if ( 'resend' === $status ) {
            $sent = $this->send_invoice( $invoice_id );
            if ( ! $sent ) {
                $error_field   = 'status';
                $error_message = __( 'Error on invoice resend', 'racketmanager' );
                $status        = 400;
                $validator->set_errors( $error_field, $error_message, $status );
            }
        }
        if ( $validator->error ) {
            return $validator->err;
        }

        return true;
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
            throw new Invoice_Not_Found_Exception( Util_Messages::invoice_not_found( $invoice_id ) );
        }
        if ( ! $action ) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            throw new Invalid_Argument_Exception( Util_Messages::missing_action_parameter() );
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
     * Action multiple invoices.
     *
     * Note: Underlying invoice actions operate on domain entities and do not take a user ID parameter;
     * $user_id is documented as reserved for audit context.
     *
     * @param string      $action   Action name.
     * @param array       $invoices Array of invoice IDs.
     * @param string|null $user_id  Optional user ID (reserved for audit context).
     * @return array Map of invoice ID to outcome message or error message.
     */
    public function action_invoices( string $action, array $invoices, ?string $user_id = null ): array {
        $results = array();
        foreach ( $invoices as $invoice_id ) {
            try {
                $results[ $invoice_id ] = $this->action_invoice( (int) $invoice_id, $action );
            } catch ( Invoice_Not_Found_Exception | Invalid_Argument_Exception $e ) {
                $results[ $invoice_id ] = $e->getMessage();
            }
        }

        return $results;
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
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            throw new Invoice_Not_Found_Exception( Util_Messages::invoice_not_found( $invoice_id ) );
        }

        return $this->invoice_repository->delete( $invoice_id );
    }

    /**
     * Get current currency.
     *
     * @return Currency
     */
    public function get_currency(): Currency {
        $billing = $this->racketmanager->get_options( 'billing' );
        $code    = is_array( $billing ) ? ( $billing['billingCurrency'] ?? null ) : null;
        if ( ! is_string( $code ) || '' === trim( $code ) ) {
            $code = $this->racketmanager->currency_code ?? 'GBP';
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
            return Util_Messages::invalid_parameter( is_scalar( $status ) ? (string) $status : '' );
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
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            throw new Charge_Not_Found_Exception( Util_Messages::charge_not_found( is_numeric( $key ) ? (int) $key : null ) );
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
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            throw new Invoice_Not_Found_Exception( Util_Messages::invoice_not_found( $invoice_id ) );
        }
        if ( $purchase_order === $invoice->get_purchase_order() ) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            throw new Invalid_Argument_Exception( Util_Messages::purchase_order_unchanged() );
        }
        $invoice->set_purchase_order( $purchase_order );
        return $this->invoice_repository->save( $invoice );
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
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            throw new Invoice_Not_Found_Exception( Util_Messages::invoice_not_found( $invoice_id ) );
        }
        $tournament = $this->tournament_repository->find_by_id( $tournament_id );
        if ( ! $tournament ) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            throw new Tournament_Not_Found_Exception( Util_Messages::tournament_not_found( $tournament_id ) );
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
        $args['currency']                    = $this->racketmanager->currency_code ?? 'GBP';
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
     * @return void
     */
    public function cancel_player_invoices_by_tournament( ?int $player_id, Tournament $tournament ): void {
        $competition_id = $tournament->get_competition_id();
        $season         = $tournament->get_season();
        $invoices       = $this->invoice_repository->find_by(
            array(
                'billable_type' => 'player',
                'billable_id'   => $player_id,
                'status'        => 'open',
                'competition'   => $competition_id,
                'season'        => $season,
            )
        );
        foreach ( $invoices as $invoice ) {
            $this->invoice_repository->delete( $invoice->id );
        }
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
        $this->invoice_repository->save( $invoice );
    }
}
