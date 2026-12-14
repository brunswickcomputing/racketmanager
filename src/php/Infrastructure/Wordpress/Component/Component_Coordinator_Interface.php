<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Component;

/**
 * Interface for coordinating frontend component initialization and registrations.
 */
interface Component_Coordinator_Interface {

    /**
     * Initialize all components, AJAX actions, REST routes, and shortcode adapters.
     */
    public function init_components(): void;

    /**
     * Handle export requests if present in the current request.
     */
    public function handle_exports(): void;
}
