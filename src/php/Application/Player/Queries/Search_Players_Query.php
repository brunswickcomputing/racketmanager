<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Player\Queries;

/**
 * Query DTO for searching players by text string.
 */
readonly class Search_Players_Query {
    public function __construct(
        public ?string $search_string = null
    ) {
    }

}
