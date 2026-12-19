<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Messages;

use Racketmanager\Domain\Match\Set_Type_Rules;
use function __;

/**
 * Application lookup for scoring types.
 *
 * @package RacketManager
 * @subpackage Application\Common
 */
class Scoring_Type_Lookup {

    /**
     * Get all supported scoring rules with localized labels.
     *
     * @return array<string, string>
     */
    public static function all(): array {
        $translated = [
            'F4'  => __( 'Fast 4', 'racketmanager' ),
            'FM'  => __( 'Fast 4 with match tie break', 'racketmanager' ),
            'MTB' => __( 'Match tie break', 'racketmanager' ),
            'PR'  => __( 'Pro', 'racketmanager' ),
            'TB'  => __( 'Tie break', 'racketmanager' ),
            'TBM' => __( 'Tie break with match tie break in final', 'racketmanager' ),
            'TM'  => __( 'Tie break with match tie break', 'racketmanager' ),
            'TP'  => __( 'Tie break with tie break playoff', 'racketmanager' ),
            'MP'  => __( 'Tie break with match tie break playoff', 'racketmanager' ),
            'MPL' => __( 'Tie break with match tie break playoff in 2nd Leg', 'racketmanager' ),
        ];

        $types = [];
        foreach ( Set_Type_Rules::rules() as $key => $default_label ) {
            $types[ $key ] = $translated[ $key ] ?? $default_label;
        }

        return $types;
    }

    /**
     * Get localized scoring type label.
     *
     * @param string|null $type Scoring type key.
     * @return string
     */
    public static function label( ?string $type ): string {
        $types = self::all();

        return empty( $types[ $type ] ) ? __( 'Unknown', 'racketmanager' ) : $types[ $type ];
    }
}
