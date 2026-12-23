<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Options;

use Racketmanager\Application\Ports\Competition_Rules_Settings_Interface;
use Racketmanager\Application\Settings\Competition_Rules_Settings;

/**
 * Competition Rules Settings Adapter.
 */
final readonly class Competition_Rules_Settings_Adapter implements Competition_Rules_Settings_Interface {
    /**
     * Constructor.
     *
     * @param Racketmanager_Option_Reader $reader Value.
     */
    public function __construct( private Racketmanager_Option_Reader $reader ) {
    }

    /**
     * For section.
     *
     * @param string $section Value.
     * @return Competition_Rules_Settings
     */
    public function for_section( string $section ): Competition_Rules_Settings {
        return new Competition_Rules_Settings( $this->reader->section( $section ) );
    }
}
