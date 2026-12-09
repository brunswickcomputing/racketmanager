<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Migration;

/**
 * Migration summary across all tables processed.
 */
final readonly class Migration_Summary {
    /**
     * @param bool                                  $dry_run
     * @param int                                   $total_scanned
     * @param int                                   $total_migrated_rows
     * @param int                                   $total_migrated_fields
     * @param array<string>                         $errors
     * @param array<string, Migration_Table_Result> $table_results
     */
    public function __construct(
        public bool $dry_run,
        public int $total_scanned,
        public int $total_migrated_rows,
        public int $total_migrated_fields,
        public array $errors = [],
        public array $table_results = [],
    ) {}
}
