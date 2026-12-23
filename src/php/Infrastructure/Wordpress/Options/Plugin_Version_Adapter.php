<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Options;

use Racketmanager\Application\Ports\Plugin_Version_Interface;

/**
 * Plugin Version Adapter.
 */
final readonly class Plugin_Version_Adapter implements Plugin_Version_Interface {
    /**
     * Constructor.
     *
     * @param Racketmanager_Option_Reader $reader Value.
     */
    public function __construct( private Racketmanager_Option_Reader $reader ) {
    }

    /**
     * Version.
     *
     * @return string
     */
    public function version(): string {
        return $this->reader->root_string( 'version' );
    }

    /**
     * Db version.
     *
     * @return string
     */
    public function db_version(): string {
        return $this->reader->root_string( 'dbversion' );
    }
}
