<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Migration\Versions;

use Racketmanager\Infrastructure\Migration\Abstract_Database_Migration;
use Racketmanager\Domain\Shared\Exceptions\Plugin_Exception;
use Racketmanager\Infrastructure\Migration\Serialized_Data_Migration_Service;

/**
 * Upgrade to 10.0.23.
 *
 * Migrate all remaining serialized columns across custom tables to strict JSON.
 *
 * @package RacketManager
 * @subpackage Infrastructure/Migration
 */
final class Migration_10_0_23 extends Abstract_Database_Migration {
    /**
     * Version this migration upgrades to.
     *
     * @return string
     */
    public function version(): string {
        return '10.0.23';
    }

    /**
     * Apply the migration.
     *
     * @return void
     * @throws Plugin_Exception When the data migration reports errors.
     */
    public function up(): void {
        $this->show_upgrade_step( $this->version() );
        $migration_service = new Serialized_Data_Migration_Service( $this->wpdb );
        $summary           = $migration_service->migrate_all( 500, false );

        if ( ! empty( $summary->errors ) ) {
            $error_count  = count( $summary->errors );
            $sample_count = min( 3, $error_count );
            $sample_msgs  = array_slice( $summary->errors, 0, $sample_count );
            $sample_text  = implode( '; ', $sample_msgs );

            throw new Plugin_Exception(
                sprintf(
                    'Migration to JSON encountered %d error(s) (sample: %s). Please inspect and repair using "wp racketmanager migrate-serialized-data".',
                    esc_html( $error_count ),
                    esc_html( $sample_text )
                )
            );
        }
    }
}
