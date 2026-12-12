<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Admin\DTO\Overview;

/**
 * Carries a read-only request payload for tournament overview actions.
 */
readonly class Tournament_Overview_Action_Request_DTO {
    /**
     * Initialises the instance with the tournament identifier and post data.
     *
     * @param int|null $tournament_id The tournament identifier, or null when none is set.
     * @param array    $post The post data.
     *
     * @return void
     */
    public function __construct(
        public ?int $tournament_id,
        public array $post,
    ) {
    }
}
