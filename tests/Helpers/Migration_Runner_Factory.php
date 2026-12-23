<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Helpers;

use Racketmanager\Application\Club\Ports\Club_Query_Service_Interface;
use Racketmanager\Infrastructure\Migration\Abstract_Migration;
use Racketmanager\Infrastructure\Migration\Checked_Database;
use Racketmanager\Infrastructure\Migration\Migration_Runner;
use Racketmanager\Infrastructure\Migration\Versions\Migration_10_0_25;
use Racketmanager\Infrastructure\Wordpress\Admin\Database_Upgrade_Runner;
use Racketmanager\Infrastructure\Wordpress\Options\Option_Service;
use wpdb;

/**
 * Builds the production migration chain for tests.
 */
final class Migration_Runner_Factory {
    /**
     * @return Abstract_Migration[] All migrations in version order.
     */
    public static function migrations( wpdb $wpdb, Club_Query_Service_Interface $club_service ): array {
        $db    = new Checked_Database( $wpdb );
        $found = array();
        foreach ( glob( dirname( __DIR__, 2 ) . '/src/php/Infrastructure/Migration/Versions/Migration_*.php' ) as $file ) {
            $class = 'Racketmanager\\Infrastructure\\Migration\\Versions\\' . basename( $file, '.php' );
            $found[] = Migration_10_0_25::class === $class ? new $class( $db, static fn(): Club_Query_Service_Interface => $club_service ) : new $class( $db );
        }
        usort( $found, static fn( Abstract_Migration $a, Abstract_Migration $b ): int => version_compare( $a->version(), $b->version() ) );
        return $found;
    }

    public static function runner( Option_Service $options, wpdb $wpdb, Club_Query_Service_Interface $club_service ): Migration_Runner {
        return new Migration_Runner( $options, $wpdb, self::migrations( $wpdb, $club_service ), (string) constant( 'RACKETMANAGER_DBVERSION' ) );
    }

    public static function admin_runner( Option_Service $options, wpdb $wpdb, Club_Query_Service_Interface $club_service ): Database_Upgrade_Runner {
        return new Database_Upgrade_Runner( self::runner( $options, $wpdb, $club_service ) );
    }
}
