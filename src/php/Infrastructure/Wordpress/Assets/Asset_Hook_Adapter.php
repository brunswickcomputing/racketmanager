<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Assets;

use Racketmanager\Infrastructure\Wordpress\Locale\Locale_Adapter;

/**
 * Enqueues frontend styles and scripts.
 */
final readonly class Asset_Hook_Adapter {
    /**
     * Constructor.
     *
     * @param Asset_Manager  $asset_manager Asset manager.
     * @param Locale_Adapter $locale        Locale adapter.
     */
    public function __construct(
        private Asset_Manager $asset_manager,
        private Locale_Adapter $locale
    ) {}

    /**
     * Load CSS styles.
     */
    public function load_styles(): void {
        $this->asset_manager->load_frontend_styles();
    }

    /**
     * Load JavaScript.
     */
    public function load_scripts(): void {
        $this->asset_manager->load_frontend_scripts( $this->locale->currency_code() );
    }
}
