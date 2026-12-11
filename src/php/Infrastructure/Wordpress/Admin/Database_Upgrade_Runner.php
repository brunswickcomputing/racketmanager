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
use Racketmanager\RacketManager;
use Racketmanager\Services\Upgrade;
use wpdb;

/**
 * Builds the legacy upgrade lazily so construction happens inside the caller's error handling.
 */
final readonly class Database_Upgrade_Runner implements Database_Upgrade_Runner_Interface {

    /**
     * @param RacketManager $racketmanager Main plugin instance.
     * @param wpdb          $wpdb          Database connection.
     */
    public function __construct(
        private RacketManager $racketmanager,
        private wpdb $wpdb,
    ) {
    }

    /**
     * Run the database upgrade.
     *
     * @return void
     */
    public function run(): void {
        ( new Upgrade( $this->racketmanager, $this->wpdb ) )->run();
    }
}
