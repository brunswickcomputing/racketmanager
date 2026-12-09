<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Migration;

/**
 * Migration result for a single database table.
 */
final readonly class Migration_Table_Result {
    /**
     * @param string        $table           Full table name.
     * @param int           $scanned_rows    Total rows scanned in table.
     * @param int           $migrated_rows   Rows that had at least one field converted.
     * @param int           $migrated_fields Total number of fields converted.
     * @param array<string> $errors          Errors encountered during table migration.
     * @param bool          $skipped         Whether the table was skipped (e.g. does not exist).
     * @param string        $message         Optional informational message (e.g. reason for skipping).
     */
    public function __construct(
        public string $table,
        public int $scanned_rows = 0,
        public int $migrated_rows = 0,
        public int $migrated_fields = 0,
        public array $errors = [],
        public bool $skipped = false,
        public string $message = '',
    ) {}
}
