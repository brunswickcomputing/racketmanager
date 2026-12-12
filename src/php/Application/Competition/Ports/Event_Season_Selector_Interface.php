<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Competition\Ports;

use Racketmanager\Domain\Competition\Event;

/**
 * Selects the season used by event queries.
 */
interface Event_Season_Selector_Interface {
    /**
     * Set season on event entity.
     *
     * @param Event       $event           Event entity.
     * @param string|null $season          Season name.
     * @param bool        $force_overwrite Whether to force overwrite.
     * @return void
     */
    public function set_season( Event $event, ?string $season = null, bool $force_overwrite = false ): void;

    /**
     * Resolve requested season name for an event.
     *
     * @param Event $event Event entity.
     * @return string|null
     */
    public function resolve_requested_season( Event $event ): ?string;
}
