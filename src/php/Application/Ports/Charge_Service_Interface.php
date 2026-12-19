<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Ports;

use Racketmanager\Domain\DTO\Finance\Charge_Details_DTO;
use Racketmanager\Domain\Finance\Charge;
use Racketmanager\Domain\Shared\Validation_Failed_Exception;
use stdClass;

/**
 * Port interface for charges.
 */
interface Charge_Service_Interface {
    /**
     * Get charge by ID.
     *
     * @param int|string|null $charge_id Charge ID.
     *
     * @return Charge
     */
    public function get_charge( int|string|null $charge_id ): Charge;

    /**
     * Add a charge.
     *
     * @param stdClass $new_charge New charge details.
     * @return Charge|int
     * @throws Validation_Failed_Exception When the charge is invalid.
     */
    public function add_charge( stdClass $new_charge ): Charge|int;

    /**
     * Get a charge with its details.
     *
     * @param int|string|null $charge_id Charge id.
     * @return Charge_Details_DTO
     */
    public function get_charge_with_details( int|string|null $charge_id ): Charge_Details_DTO;

    /**
     * Get charges matching criteria.
     *
     * @param array $criteria Criteria.
     * @return array
     */
    public function get_charges_by_criteria( array $criteria ): array;

    /**
     * Get charges for clubs.
     *
     * @param int $charge_id Charge id.
     * @return array
     */
    public function get_charges_for_clubs( int $charge_id ): array;
}
