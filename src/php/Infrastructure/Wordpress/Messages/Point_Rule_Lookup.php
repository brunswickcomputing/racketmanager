<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Messages;

use function __;

/**
 * Application lookup for point rules.
 *
 * @package RacketManager
 * @subpackage Application\Common
 */
class Point_Rule_Lookup {

    /**
     * Get an array of supported point rules.
     *
     * @return array<string, string>
     */
    public static function all(): array {
        $rules = [
            'manual'                => __( 'Update Standings Manually', 'racketmanager' ),
            'one'                   => __( 'One-Point-Rule', 'racketmanager' ),
            'two'                   => __( 'Two-Point-Rule', 'racketmanager' ),
            'three'                 => __( 'Three-Point-Rule', 'racketmanager' ),
            'score'                 => __( 'Score', 'racketmanager' ),
            'user'                  => __( 'User defined', 'racketmanager' ),
            'tennis'                => __( 'Tennis', 'racketmanager' ),
            'tennisNoPenalty'       => __( 'Tennis No Penalty', 'racketmanager' ),
            'tennisSummer'          => __( 'Tennis Summer', 'racketmanager' ),
            'tennisSummerNoPenalty' => __( 'Tennis Summer No Penalty', 'racketmanager' ),
            'tennisRubber'          => __( 'Tennis Rubber', 'racketmanager' ),
        ];
        asort( $rules );

        return $rules;
    }

    /**
     * Get localized point rule label.
     *
     * @param string|null $rule Rule key.
     * @return string|false
     */
    public static function label( ?string $rule ): string|false {
        $rules = self::all();

        return empty( $rules[ $rule ] ) ? false : $rules[ $rule ];
    }
}
