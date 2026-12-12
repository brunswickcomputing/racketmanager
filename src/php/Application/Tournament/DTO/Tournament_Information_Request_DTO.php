<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Tournament\DTO;

/**
 * Class to implement the Tournament Information Request Data Transfer Object
 *
 * Built from raw request data by Infrastructure\Wordpress\Request\Tournament\Tournament_Request_Factory.
 */
class Tournament_Information_Request_DTO {
    public function __construct(
        public string $parking = '',
        public string $catering = '',
        public string $photography = '',
        public string $spectators = '',
        public string $referee = '',
        public string $match_format = ''
    ) {
    }
}
