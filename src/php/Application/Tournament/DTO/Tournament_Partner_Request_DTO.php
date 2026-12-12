<?php
declare( strict_types=1 );
/**
 * Tournament_Partner_Request_DTO API: Tournament_Partner_Request_DTO class
 *
 * @author Paul Moffat
 * @package RacketManager
 * @subpackage Application/Tournament/DTO
 */

namespace Racketmanager\Application\Tournament\DTO;

/**
 * Class to implement the Tournament Partner Request Data Transfer Object
 *
 * Built from raw request data by Infrastructure\Wordpress\Request\Tournament\Tournament_Request_Factory.
 */
readonly class Tournament_Partner_Request_DTO {

    public function __construct(
        public ?int $player_id = null,
        public ?int $partner_id = null,
        public ?int $tournament_id = null,
        public ?int $event_id = null,
        public ?string $modal = null,
        public ?string $partner_name = null
    ) {
    }

}
