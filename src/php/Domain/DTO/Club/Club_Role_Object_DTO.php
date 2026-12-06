<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\DTO\Club;

/**
 * Data Transfer Object representing club role description and assignment limit.
 */
readonly class Club_Role_Object_DTO {

    /**
     * Creates a new instance with a description and optional limit.
     *
     * @param string   $desc The description.
     * @param int|null $limit The optional limit.
     *
     * @return void
     */
    public function __construct(
        public string $desc,
        public ?int $limit
    ) {
    }
}
