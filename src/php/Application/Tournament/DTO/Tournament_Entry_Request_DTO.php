<?php
declare( strict_types=1 );
/**
 * Tournament_Entry_Request_DTO API: Tournament_Entry_Request_DTO class
 *
 * @author Paul Moffat
 * @package RacketManager
 * @subpackage Application/Tournament/DTO
 */

namespace Racketmanager\Application\Tournament\DTO;

/**
 * Class to implement the Tournament Entry Request Data Transfer Object
 *
 * Built from raw request data by Infrastructure\Wordpress\Request\Tournament\Tournament_Request_Factory.
 */
class Tournament_Entry_Request_DTO {
    /**
     * @param array<int, \stdClass> $entries          Map of [event_id] => event_details.
     * @param int[]                 $missed_event_ids Events available but not selected.
     */
    public function __construct(
        public int $tournament_id = 0,
        public int $player_id = 0,
        public int $club_id = 0,
        public string $season = '',
        public string $email = '',
        public string $phone = '',
        public string $lta_number = '',
        public float $competition_fee = 0.0,
        public float $paid_amt = 0.0,
        public float $total_cost = 0.0,
        public string $comments = '',
        public bool $acceptance = false,
        public array $entries = [],
        public array $missed_event_ids = []
    ) {
    }
}
