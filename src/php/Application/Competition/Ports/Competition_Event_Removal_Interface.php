<?php
/**
 * Competition Event Removal Interface.
 *
 * @package Racketmanager\Ports
 */

declare(strict_types=1);

namespace Racketmanager\Application\Competition\Ports;

use Racketmanager\Domain\Competition\Event;

/**
 * Competition Event Removal Interface.
 */
interface Competition_Event_Removal_Interface {
    /**
     * Delete an event and its leagues.
     *
     * @param Event $event Event entity.
     * @return void
     */
    public function delete_event( Event $event ): void;
}
