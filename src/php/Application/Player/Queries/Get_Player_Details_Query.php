<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Player\Queries;

/**
 * Query DTO for retrieving player lists based on lookup criteria.
 */
readonly class Get_Player_Details_Query {
    public function __construct(
        public ?string $type = null,
        public ?string $name = null,
        public ?string $gender = null,
        public ?int $club_id = null
    ) {
    }
}
