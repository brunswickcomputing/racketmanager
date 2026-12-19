<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Messages;

use Racketmanager\Domain\Enums\Fixture_Status;
use function __;

/**
 * Application lookup for match statuses.
 *
 * @package RacketManager
 * @subpackage Application\Common
 */
class Match_Status_Lookup {

    /**
     * Get match statuses with localised labels.
     *
     * @return array<string, string>
     */
    public static function all(): array {
        return [
            (string) Fixture_Status::COMPLETE->value    => __( 'Complete', 'racketmanager' ),
            (string) Fixture_Status::WALKOVER->value    => __( 'Not played', 'racketmanager' ),
            (string) Fixture_Status::RETIRED->value     => __( 'Retired', 'racketmanager' ),
            (string) Fixture_Status::SHARED->value      => __( 'Not played', 'racketmanager' ),
            (string) Fixture_Status::RESCHEDULED->value => __( 'Rescheduled', 'racketmanager' ),
            (string) Fixture_Status::ABANDONED->value   => __( 'Abandoned', 'racketmanager' ),
            (string) Fixture_Status::WITHDRAWN->value   => __( 'Withdrawn', 'racketmanager' ),
            (string) Fixture_Status::CANCELLED->value   => __( 'Cancelled', 'racketmanager' ),
            (string) Fixture_Status::INVALID->value     => __( 'Invalid', 'racketmanager' ),
        ];
    }

    /**
     * Get localised match status label.
     *
     * @param int|string|null $status Status code.
     * @return string
     */
    public static function label( int|string|null $status ): string {
        $match_statuses = self::all();
        $key            = (string) $status;

        return empty( $match_statuses[ $key ] ) ? __( 'Unknown', 'racketmanager' ) : $match_statuses[ $key ];
    }

    /**
     * Get match status code from status description.
     *
     * @param mixed $status_value Status description.
     * @return int Status code or 0 if not found.
     */
    public static function code( mixed $status_value ): int {
        $match_statuses = self::all();
        $formatted      = is_scalar( $status_value ) ? ucwords( (string) $status_value ) : '';
        $status         = array_search( $formatted, $match_statuses, true );

        return false === $status ? 0 : (int) $status;
    }
}
