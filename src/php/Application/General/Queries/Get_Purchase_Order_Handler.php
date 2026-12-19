<?php
declare( strict_types=1 );

namespace Racketmanager\Application\General\Queries;

use Racketmanager\Application\Common\Query_Error;
use Racketmanager\Application\General\DTOs\Purchase_Order_Result;
use Racketmanager\Application\Ports\Invoice_Query_Service_Interface;
use Racketmanager\Domain\Finance\Exceptions\Invoice_Not_Found_Exception;

/**
 * Handles requests for retrieving purchase order data.
 */
readonly class Get_Purchase_Order_Handler {
    /**
     * Constructor.
     *
     * @param Invoice_Query_Service_Interface|null $finance_service finance service.
     */
    public function __construct(
        private ?Invoice_Query_Service_Interface $finance_service = null
    ) {}

    /**
     * Handle get purchase order query.
     *
     * @param Get_Purchase_Order_Query $query query.
     *
     * @return Purchase_Order_Result
     */
    public function handle( Get_Purchase_Order_Query $query ): Purchase_Order_Result {
        if ( ! $query->id || ! $this->finance_service ) {
            return Purchase_Order_Result::error( Query_Error::INVOICE_NOT_FOUND->value );
        }

        try {
            $invoice = $this->finance_service->get_invoice( $query->id );
        } catch ( Invoice_Not_Found_Exception $e ) {
            return Purchase_Order_Result::error( $e->getMessage() );
        }

        return new Purchase_Order_Result(
            invoice: $invoice,
            modal: $query->modal,
            template: $query->template
        );
    }
}
