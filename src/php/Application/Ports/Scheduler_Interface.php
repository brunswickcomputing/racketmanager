<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Ports;

/**
 * Port for scheduling one-off background events.
 */
interface Scheduler_Interface {
    /**
     * Clear a scheduled event if one exists.
     *
     * @param string $name Event name.
     * @param array  $args Event arguments.
     */
    public function clear_event( string $name, array $args ): void;

    /**
     * Schedule a single event, replacing nothing.
     *
     * @param int    $timestamp Unix timestamp.
     * @param string $name      Event name.
     * @param array  $args      Event arguments.
     *
     * @return bool True when scheduled.
     */
    public function schedule_single_event( int $timestamp, string $name, array $args ): bool;
}
