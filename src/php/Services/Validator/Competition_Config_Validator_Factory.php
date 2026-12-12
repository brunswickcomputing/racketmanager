<?php
declare( strict_types=1 );

namespace Racketmanager\Services\Validator;

use Racketmanager\Application\Competition\Ports\Competition_Season_Config_Validator_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Lookup_Interface;
use Racketmanager\Application\Competition\Validators\Competition_Config_Input_Validator;
use Racketmanager\Application\Ports\Competition_Config_Validator_Factory_Interface;

/**
 * Factory for creating competition config validator instances.
 */
readonly class Competition_Config_Validator_Factory implements Competition_Config_Validator_Factory_Interface {
    /**
     * Constructor.
     *
     * @param Competition_Lookup_Interface|null $competition_service Competition service.
     */
    public function __construct(
        private ?Competition_Lookup_Interface $competition_service = null
    ) {
    }

    /**
     * Create a competition config validator instance.
     *
     * @return Competition_Season_Config_Validator_Interface
     */
    public function create(): Competition_Season_Config_Validator_Interface {
        return new Competition_Config_Input_Validator( $this->competition_service );
    }
}
