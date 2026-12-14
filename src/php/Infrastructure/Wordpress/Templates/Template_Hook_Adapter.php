<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Templates;

/**
 * Registers the plugin page templates once WordPress has loaded.
 */
final readonly class Template_Hook_Adapter {
    /**
     * Constructor.
     *
     * @param Template_Loader $template_loader Template loader.
     */
    public function __construct( private Template_Loader $template_loader ) {}

    /**
     * Adds our templates.
     */
    public function add_racketmanager_templates(): void {
        $this->template_loader->register_hooks();
    }
}
