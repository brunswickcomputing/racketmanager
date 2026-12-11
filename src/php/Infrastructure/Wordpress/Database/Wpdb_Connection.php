<?php
declare( strict_types=1 );
/**
 * Wpdb_Connection class
 *
 * @author Paul Moffat
 * @package RacketManager
 * @subpackage Infrastructure
 */

namespace Racketmanager\Infrastructure\Wordpress\Database;

use wpdb;

/**
 * Single boundary that reads the WordPress database connection from global state.
 *
 * The container injects the connection into repositories; this class is the only fallback
 * for code that constructs a repository directly (audit 2026-12 P1-5, INF-3).
 */
final class Wpdb_Connection {

    /**
     * Returns the current WordPress database connection, if one is available.
     *
     * @return wpdb|null
     */
    public static function current(): ?object {
        $db = $GLOBALS['wpdb'] ?? null;

        return is_object( $db ) ? $db : null;
    }
}
