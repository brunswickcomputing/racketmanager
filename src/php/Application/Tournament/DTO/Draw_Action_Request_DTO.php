<?php
declare( strict_types=1 );
/**
 * Draw page action request DTO
 *
 * NOTE: Controller is responsible for capability and nonce validation.
 *
 * @package RacketManager
 * @subpackage Application/Tournament/DTO
 */

namespace Racketmanager\Application\Tournament\DTO;

/**
 * Carries draw action request data for a tournament.
 */
readonly class Draw_Action_Request_DTO {
    /**
     * Initialises the tournament request data.
     *
     * @param int                  $tournament_id Tournament ID.
     * @param int                  $league_id League ID.
     * @param string|null          $season Season.
     * @param array<string, mixed> $post Sanitised/unslashed POST payload (controller-owned).
     *
     * @return void
     */
    public function __construct(
        public int $tournament_id,
        public int $league_id,
        public ?string $season,
        public array $post,
    ) {
    }
}
