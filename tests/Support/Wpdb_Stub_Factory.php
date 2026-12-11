<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Support;

use wpdb;

/**
 * Shared source of `wpdb` doubles for tests that construct repositories directly.
 *
 * Repositories require an injected connection (audit INF-3 / P1-5); tests must pass one explicitly.
 */
final class Wpdb_Stub_Factory {

    /**
     * Creates a fresh stub connection using the bootstrap `wpdb` stub class.
     *
     * @return wpdb
     */
    public static function create(): wpdb {
        $connection         = new wpdb( 'user', 'password', 'dbname', 'localhost' );
        $connection->prefix = 'wp_';
        return $connection;
    }
}
