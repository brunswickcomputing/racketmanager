<?php
declare( strict_types=1 );
/**
 * Dispatches_Recorded_Events trait
 *
 * @author Paul Moffat
 * @package RacketManager
 * @subpackage Repositories\Concerns
 */

namespace Racketmanager\Repositories\Concerns;

use Racketmanager\Domain\Events\Domain_Event_Dispatcher_Interface;
use Racketmanager\Domain\Events\Records_Events_Interface;

/**
 * Shared helper trait for repositories dispatching recorded domain events on persistence.
 */
trait Dispatches_Recorded_Events {

    /**
     * Domain event dispatcher.
     *
     * @var Domain_Event_Dispatcher_Interface|null
     */
    protected ?Domain_Event_Dispatcher_Interface $dispatcher = null;

    /**
     * Pull and dispatch all domain events recorded on an entity.
     *
     * @param object $entity Target entity or aggregate.
     * @return void
     */
    protected function dispatch_events( object $entity ): void {
        if ( null === $this->dispatcher || ! ( $entity instanceof Records_Events_Interface ) ) {
            return;
        }

        if ( ! $entity->has_domain_events() ) {
            return;
        }

        $events = $entity->pull_domain_events();
        if ( ! empty( $events ) ) {
            $this->dispatcher->dispatch_all( $events );
        }
    }
}
