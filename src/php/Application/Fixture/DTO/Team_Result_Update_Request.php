<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Fixture\DTO;

/**
 * Data Transfer Object for team fixture result update requests.
 *
 * Built from raw request data by Infrastructure\Wordpress\Request\Fixture\Fixture_Result_Request_Factory.
 */
readonly class Team_Result_Update_Request {
    public function __construct(
        public int $match_id,
        public ?string $match_status = null,
        public ?array $rubber_statuses = null,
        public ?array $match_comments = null,
        public ?array $rubber_ids = null,
        public ?array $rubber_types = null,
        public ?array $players = null,
        public ?array $sets = null
    ) {
    }
}
