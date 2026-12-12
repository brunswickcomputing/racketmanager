<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Ports;

use Racketmanager\Application\Competition\Ports\Competition_Season_Config_Validator_Interface;

/**
 * Port interface for creating competition config validator instances.
 */
interface Competition_Config_Validator_Factory_Interface {
    /**
     * Create a competition config validator instance.
     *
     * @return Competition_Season_Config_Validator_Interface
     */
    public function create(): Competition_Season_Config_Validator_Interface;
}
