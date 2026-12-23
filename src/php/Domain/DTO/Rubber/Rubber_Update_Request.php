<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\DTO\Rubber;

use Racketmanager\Domain\Fixture\Fixture_Result_Status;

/**
 * Data Transfer Object for a single rubber update request.
 */
readonly class Rubber_Update_Request {
    /**
     * Constructor.
     *
     * @param int                        $rubber_id Rubber id.
     * @param string|null                $rubber_type Rubber type.
     * @param int                        $rubber_number Rubber number.
     * @param array                      $players Players.
     * @param array                      $sets Sets.
     * @param string|null                $rubber_status Raw status (form text or numeric code).
     * @param bool                       $is_playoff Is playoff.
     * @param bool                       $is_withdrawn Is withdrawn.
     * @param bool                       $is_cancelled Is cancelled.
     * @param Fixture_Result_Status|null $result_status Typed status.
     */
    public function __construct(
        public int $rubber_id,
        public ?string $rubber_type,
        public int $rubber_number,
        public array $players,
        public array $sets,
        public ?string $rubber_status,
        public bool $is_playoff = false,
        public bool $is_withdrawn = false,
        public bool $is_cancelled = false,
        public ?Fixture_Result_Status $result_status = null
    ) {
    }
}
