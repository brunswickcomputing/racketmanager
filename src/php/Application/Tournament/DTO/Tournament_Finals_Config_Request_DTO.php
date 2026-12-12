<?php
declare( strict_types=1 );
/**
 * Tournament_Finals_Config_Request_DTO API: Tournament_Finals_Config_Request_DTO class
 *
 * @author Paul Moffat
 * @package RacketManager
 * @subpackage Application/Tournament/DTO
 */

namespace Racketmanager\Application\Tournament\DTO;

/**
 * Class to implement the Tournament Finals Config Request Data Transfer Object
 *
 * Built from raw request data by Infrastructure\Wordpress\Request\Tournament\Tournament_Request_Factory.
 */
readonly class Tournament_Finals_Config_Request_DTO {

    public function __construct(
        public ?int $num_courts = null,
        public ?string $start_time = null,
        public ?string $time_increment = null
    ) {
    }

}
