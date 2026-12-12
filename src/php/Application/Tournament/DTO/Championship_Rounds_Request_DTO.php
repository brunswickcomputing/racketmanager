<?php
declare( strict_types=1 );
/**
 * Championship_Rounds_Request_DTO API: Championship_Rounds_Request_DTO class
 *
 * @author Paul Moffat
 * @package RacketManager
 * @subpackage Application/Tournament/DTO
 */

namespace Racketmanager\Application\Tournament\DTO;

use Racketmanager\Domain\DTO\Competition\Round_Definition_DTO;

/**
 * Class to implement the Championship Rounds Request Data Transfer Object
 *
 * Built from raw request data by Infrastructure\Wordpress\Request\Tournament\Tournament_Request_Factory.
 */
readonly class Championship_Rounds_Request_DTO {
    /**
     * @param int                              $season
     * @param array<int, Round_Definition_DTO> $rounds Keyed by index.
     */
    public function __construct(
        public int $season = 0,
        public array $rounds = []
    ) {
    }
}
