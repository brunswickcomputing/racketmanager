<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Component;

use Racketmanager\Infrastructure\Wordpress\Shortcodes\Shortcode_Registrar;
use Racketmanager\Infrastructure\Wordpress\Widgets\Club_Widget;

/**
 * Hooks for widgets, components, shortcodes and the privacy exporter.
 */
final readonly class Component_Hook_Adapter {
    /**
     * Constructor.
     *
     * @param Component_Coordinator_Interface $coordinator Component coordinator.
     * @param Shortcode_Registrar             $shortcode_registrar Shortcode registrar.
     */
    public function __construct(
        private Component_Coordinator_Interface $coordinator,
        private Shortcode_Registrar $shortcode_registrar
    ) {}

    /**
     * Register the widget.
     */
    public function register_widget(): void {
        register_widget( Club_Widget::class );
    }

    /**
     * Initialise components.
     */
    public function init_components(): void {
        $this->coordinator->init_components();
    }

    /**
     * Load shortcodes.
     */
    public function load_shortcodes(): void {
        $this->shortcode_registrar->register();
    }

    /**
     * Register the personal data exporter.
     *
     * @param array $exporters_array exporters.
     */
    public function racketmanager_register_exporter( array $exporters_array ): array {
        $exporters_array['racketmanager_exporter'] = [
            'exporter_friendly_name' => 'Racketmanager exporter',
            'callback'               => [ 'Racketmanager\Services\Privacy_Exporters', 'user_data_exporter' ],
        ];
        return $exporters_array;
    }
}
