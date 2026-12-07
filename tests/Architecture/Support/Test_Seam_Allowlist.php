<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Architecture\Support;

/**
 * Validates the boundary allowlist of the `all.no_test_seams` rule: every allowlisted
 * `Fully\Qualified\Class::method` must still exist, be public and carry an explicit test-only
 * docblock marker. Without this a deleted, renamed or un-tagged seam would silently stay exempt.
 */
final class Test_Seam_Allowlist {
    /**
     * @param array<int,string>  $allowed Allowlist entries (`Class::method`, exact match).
     * @param array<int,Source_File> $files   Scanned production files.
     *
     * @return array<int,string> Human-readable problems; empty when the allowlist is healthy.
     */
    public static function problems( array $allowed, array $files ): array {
        if ( [] === $allowed ) {
            return [ 'the test-seam allowlist is empty; list the approved boundary seams explicitly' ];
        }

        $declared = [];
        foreach ( $files as $file ) {
            foreach ( $file->declared_methods as $method ) {
                $declared[ ( $method['class'] ?? '' ) . '::' . $method['name'] ] = $method;
            }
        }

        $problems = [];
        foreach ( $allowed as $entry ) {
            if ( ! isset( $declared[ $entry ] ) ) {
                $problems[] = sprintf( '"%s" is allowlisted but no longer declared in production code', $entry );
                continue;
            }
            if ( 'public' !== $declared[ $entry ]['visibility'] ) {
                $problems[] = sprintf( '"%s" is allowlisted but is not public', $entry );
            }
            if ( ! $declared[ $entry ]['has_test_docblock'] ) {
                $problems[] = sprintf( '"%s" is allowlisted but lacks an explicit test-only docblock marker (@internal ... for test isolation)', $entry );
            }
        }

        return $problems;
    }
}
