<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Fixture\DTO;

/**
 * Data Transfer Object for team fixture result confirmation requests.
 *
 * Built from raw request data by Infrastructure\Wordpress\Request\Fixture\Fixture_Result_Request_Factory.
 */
readonly class Team_Result_Confirmation_Request {
    public function __construct(
        public int $match_id,
        public ?string $result_confirm = null,
        public ?string $confirm_comments = null,
        public ?bool $result_home = null,
        public ?bool $result_away = null
    ) {
    }
}
