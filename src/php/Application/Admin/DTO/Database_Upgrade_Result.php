<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Admin\DTO;

/**
 * Outcome of a successful database upgrade run.
 *
 * @package RacketManager
 * @subpackage Application/Admin/DTO
 */
final readonly class Database_Upgrade_Result {
    /**
     * @param string[] $log              Progress lines.
     * @param string[] $applied_versions Versions applied, in order.
     */
    public function __construct(
        public array $log = array(),
        public array $applied_versions = array(),
    ) {
    }
}
