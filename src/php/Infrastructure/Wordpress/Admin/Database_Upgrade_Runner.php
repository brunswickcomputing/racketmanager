<?php
declare( strict_types=1 );
/**
 * Database upgrade runner adapter.
 *
 * @package RacketManager
 * @subpackage Infrastructure/Wordpress/Admin
 */

namespace Racketmanager\Infrastructure\Wordpress\Admin;

use Racketmanager\Application\Admin\Ports\Database_Upgrade_Runner_Interface;
use Racketmanager\Infrastructure\Wordpress\Options\Option_Service;
use Racketmanager\Services\Club_Service;
use Racketmanager\Services\Upgrade;
use wpdb;

/**
 * Builds the legacy upgrade lazily so construction happens inside the caller's error handling.
 */
final readonly class Database_Upgrade_Runner implements Database_Upgrade_Runner_Interface {

    /**
     * @param Option_Service $option_service Option service.
     * @param Club_Service   $club_service   Club service.
     * @param wpdb           $wpdb           Database connection.
     */
    public function __construct(
        private Option_Service $option_service,
        private Club_Service $club_service,
        private wpdb $wpdb,
    ) {
    }

    /**
     * Run the database upgrade.
     *
     * @return void
     */
    public function run(): void {
        ( new Upgrade( $this->option_service, $this->club_service, $this->wpdb ) )->run();
    }
}
