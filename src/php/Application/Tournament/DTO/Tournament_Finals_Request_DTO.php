<?php
declare( strict_types=1 );
/**
 * Tournament_Finals_Request_DTO API: Tournament_Finals_Request_DTO class
 *
 * @author Paul Moffat
 * @package RacketManager
 * @subpackage Application/Tournament/DTO
 */

namespace Racketmanager\Application\Tournament\DTO;

use Racketmanager\Domain\DTO\Tournament\Court_Schedule_DTO;

/**
 * Class to implement the Tournament Finals Request Data Transfer Object
 *
 * Built from raw request data by Infrastructure\Wordpress\Request\Tournament\Tournament_Request_Factory.
 */
readonly class Tournament_Finals_Request_DTO {

    /**
     * @param int                            $tournament_id
     * @param string                         $start_time
     * @param array<int, Court_Schedule_DTO> $court_schedules Keyed by Court Index.
     */
    public function __construct(
        public int $tournament_id = 0,
        public string $start_time = '10:00:00',
        public array $court_schedules = []
    ) {
    }

}
