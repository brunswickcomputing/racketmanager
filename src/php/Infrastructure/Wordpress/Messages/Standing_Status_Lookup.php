<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Messages;

use Racketmanager\Domain\Competition\Standing_Status;
use function __;

/**
 * Application lookup for localized league standing statuses.
 *
 * @package RacketManager
 * @subpackage Application\Common
 */
class Standing_Status_Lookup {

    /**
     * Get all standing statuses with localized labels.
     *
     * @return array<string, string>
     */
    public static function all(): array {
        $translated = [
            'C'  => __( 'Champions', 'racketmanager' ),
            'P1' => __( 'Promoted in first place', 'racketmanager' ),
            'P2' => __( 'Promoted in second place', 'racketmanager' ),
            'P3' => __( 'Promoted in third place', 'racketmanager' ),
            'P4' => __( 'Promoted in fourth place', 'racketmanager' ),
            'W1' => __( 'League winners but league locked', 'racketmanager' ),
            'W2' => __( 'Second place but league locked', 'racketmanager' ),
            'W3' => __( 'Third place but league locked', 'racketmanager' ),
            'RB' => __( 'Relegated in bottom place', 'racketmanager' ),
            'R2' => __( 'Relegated in second bottom place', 'racketmanager' ),
            'RQ' => __( 'Relegated by request', 'racketmanager' ),
            'RT' => __( 'Relegated as team in division above', 'racketmanager' ),
            'BT' => __( 'Finished bottom but not relegated', 'racketmanager' ),
            'NT' => __( 'New team', 'racketmanager' ),
            'W'  => __( 'Withdrawn', 'racketmanager' ),
            '+'  => __( 'Move up', 'racketmanager' ),
            '-'  => __( 'Move down', 'racketmanager' ),
            '='  => __( 'No movement', 'racketmanager' ),
        ];

        $statuses = [];
        foreach ( Standing_Status::all() as $key => $default_label ) {
            $statuses[ $key ] = $translated[ $key ] ?? $default_label;
        }

        return $statuses;
    }

    /**
     * Get localized label for a standing status.
     *
     * @param string|null $status Status key.
     * @return string
     */
    public static function label( ?string $status = null ): string {
        $statuses = self::all();

        return empty( $statuses[ $status ] ) ? __( 'Unknown', 'racketmanager' ) : $statuses[ $status ];
    }
}
