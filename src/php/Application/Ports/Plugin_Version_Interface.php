<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Ports;

/**
 * Plugin Version Interface.
 */
interface Plugin_Version_Interface {
    /**
     * Version.
     *
     * @return string
     */
    public function version(): string;

    /**
     * Db version.
     *
     * @return string
     */
    public function db_version(): string;
}
