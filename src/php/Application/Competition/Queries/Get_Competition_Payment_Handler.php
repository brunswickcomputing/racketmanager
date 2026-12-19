<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Competition\Queries;

use Racketmanager\Application\Common\Query_Error;
use Racketmanager\Application\Competition\DTOs\Competition_Payment_Result;
use Racketmanager\Application\Competition\Ports\Competition_Entry_Service_Interface;
use Racketmanager\Application\Finance\DTOs\Stripe_Settings;
use Racketmanager\Application\Player\Ports\Player_Reader_Interface;
use Racketmanager\Application\Ports\Charge_Service_Interface;
use Racketmanager\Application\Ports\Invoice_Query_Service_Interface;
use Racketmanager\Application\Tournament\Ports\Tournament_Lookup_Interface;
use Racketmanager\Domain\Finance\Exceptions\Charge_Not_Found_Exception;
use Racketmanager\Domain\Player\Exceptions\Player_Not_Found_Exception;
use Racketmanager\Domain\Tournament\Exceptions\Tournament_Not_Found_Exception;

/**
 * Get competition payment handler.
 */
readonly class Get_Competition_Payment_Handler {
    /**
     * Constructor.
     *
     * @param Tournament_Lookup_Interface         $tournament_lookup Tournament lookup port.
     * @param Player_Reader_Interface             $player_service Player service.
     * @param Charge_Service_Interface            $charge_service Charge service.
     * @param Invoice_Query_Service_Interface     $invoice_service Invoice query service.
     * @param Competition_Entry_Service_Interface $entry_service Competition entry service.
     */
    public function __construct(
        private Tournament_Lookup_Interface $tournament_lookup,
        private Player_Reader_Interface $player_service,
        private Charge_Service_Interface $charge_service,
        private Invoice_Query_Service_Interface $invoice_service,
        private Competition_Entry_Service_Interface $entry_service
    ) {}

    /**
     * Handle query.
     *
     * @param Get_Competition_Payment_Query $query Query.
     *
     * @return Competition_Payment_Result
     */
    public function handle( Get_Competition_Payment_Query $query ): Competition_Payment_Result {
        if ( 'tournament' !== $query->competition_type || '' === $query->tournament_name ) {
            return Competition_Payment_Result::error( Query_Error::TOURNAMENT_NOT_FOUND->value );
        }

        try {
            $tournament = $this->tournament_lookup->get_tournament_by_name( $query->tournament_name );
            $player     = $this->player_service->get_player( $query->player_id );
            $entry      = $this->entry_service->get_tournament_entry_by_tournament_and_player( (int) $tournament->id, (int) $player->id );

            if ( $query->complete ) {
                return new Competition_Payment_Result(
                    tournament: $tournament,
                    player: $player,
                    tournament_entry: $entry,
                    total_due: null,
                    invoice_id: null,
                    stripe: new Stripe_Settings( $query->billing_options ),
                    complete: true,
                    template: 'tournament-payment-complete'
                );
            }

            $charge   = $this->charge_service->get_charge( $tournament->competition_id . '_' . $tournament->season );
            $invoices = $this->invoice_service->get_invoices_by_criteria(
                [
                    'charge' => $charge->id,
                    'player' => $query->player_id,
                    'status' => 'open',
                ]
            );
        } catch ( Tournament_Not_Found_Exception | Player_Not_Found_Exception | Charge_Not_Found_Exception $e ) {
            return Competition_Payment_Result::error( $e->getMessage() );
        }

        $total_due  = 0.0;
        $invoice_id = null;
        foreach ( $invoices as $invoice ) {
            $total_due += (float) $invoice->amount;
            $invoice_id = (int) $invoice->id;
        }

        $template = '' !== $query->template ? 'tournament-payment-' . $query->template : 'tournament-payment';

        return new Competition_Payment_Result(
            tournament: $tournament,
            player: $player,
            tournament_entry: $entry,
            total_due: $total_due,
            invoice_id: $invoice_id,
            stripe: new Stripe_Settings( $query->billing_options ),
            complete: false,
            template: $template
        );
    }
}
