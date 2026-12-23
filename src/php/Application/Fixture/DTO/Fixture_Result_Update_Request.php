<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Fixture\DTO;

use Racketmanager\Domain\Fixture\Fixture_Result_Status;

/**
 * Data Transfer Object for single fixture result update requests.
 *
 * Built from raw request data by Infrastructure\Wordpress\Request\Fixture\Fixture_Result_Request_Factory.
 */
readonly class Fixture_Result_Update_Request {
    /**
     * Constructor.
     *
     * @param int                        $fixture_id Fixture id.
     * @param array|null                 $sets Sets.
     * @param string|null                $match_status Raw match status.
     * @param string|null                $confirmed Confirmed flag.
     * @param Fixture_Result_Status|null $match_result_status Typed match status.
     */
    public function __construct(
        public int $fixture_id,
        public ?array $sets = null,
        public ?string $match_status = null,
        public ?string $confirmed = null,
        public ?Fixture_Result_Status $match_result_status = null
    ) {
    }
}
