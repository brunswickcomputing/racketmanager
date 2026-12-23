<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Fixture\DTO;

use Racketmanager\Domain\Fixture\Fixture_Result_Status;

/**
 * Data Transfer Object for team fixture result update requests.
 *
 * Built from raw request data by Infrastructure\Wordpress\Request\Fixture\Fixture_Result_Request_Factory.
 */
readonly class Team_Result_Update_Request {
    /**
     * Constructor.
     *
     * @param int                        $match_id Match id.
     * @param string|null                $match_status Raw match status (form text or numeric code).
     * @param array|null                 $rubber_statuses Raw rubber statuses.
     * @param array|null                 $match_comments Comments.
     * @param array|null                 $rubber_ids Rubber ids.
     * @param array|null                 $rubber_types Rubber types.
     * @param array|null                 $players Players.
     * @param array|null                 $sets Sets.
     * @param Fixture_Result_Status|null $match_result_status Typed match status.
     */
    public function __construct(
        public int $match_id,
        public ?string $match_status = null,
        public ?array $rubber_statuses = null,
        public ?array $match_comments = null,
        public ?array $rubber_ids = null,
        public ?array $rubber_types = null,
        public ?array $players = null,
        public ?array $sets = null,
        public ?Fixture_Result_Status $match_result_status = null
    ) {
    }
}
