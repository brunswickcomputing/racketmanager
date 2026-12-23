<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Options;

use Racketmanager\Application\Ports\Display_Settings_Interface;
use Racketmanager\Application\Settings\Display_Settings;

/**
 * Display Settings Adapter.
 */
final readonly class Display_Settings_Adapter implements Display_Settings_Interface {
    /**
     * Constructor.
     *
     * @param Racketmanager_Option_Reader $reader Value.
     */
    public function __construct( private Racketmanager_Option_Reader $reader ) {
    }

    /**
     * Display.
     *
     * @return Display_Settings
     */
    public function display(): Display_Settings {
        return new Display_Settings( $this->reader->section( 'display' ), $this->reader->section( 'colors' ) );
    }
}
