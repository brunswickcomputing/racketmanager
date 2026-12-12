<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Fixture\DTO;

/**
 * Data Transfer Object for single fixture result update requests.
 *
 * Built from raw request data by Infrastructure\Wordpress\Request\Fixture\Fixture_Result_Request_Factory.
 */
readonly class Fixture_Result_Update_Request {
    public function __construct(
        public int $fixture_id,
        public ?array $sets = null,
        public ?string $match_status = null,
        public ?string $confirmed = null
    ) {
    }
}
