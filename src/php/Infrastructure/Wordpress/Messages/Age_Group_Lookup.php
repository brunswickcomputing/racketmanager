<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Messages;

use Racketmanager\Domain\Competition\Age_Group;
use function __;

/**
 * Localised age group labels (outer-layer lookup; keys from Domain Age_Group).
 *
 * @package RacketManager
 * @subpackage Infrastructure\Wordpress\Messages
 */
class Age_Group_Lookup {

    /**
     * Get all age groups with localised labels.
     *
     * @return array<string, string>
     */
    public static function all(): array {
        $labels = [];
        foreach ( Age_Group::cases() as $group ) {
            $labels[ $group->value ] = match ( $group ) {
                Age_Group::OPEN   => __( 'Open', 'racketmanager' ),
                Age_Group::JUNIOR => __( 'Junior', 'racketmanager' ),
                Age_Group::SENIOR => __( 'Senior', 'racketmanager' ),
            };
        }
        return $labels;
    }

    /**
     * Get localised age group label.
     *
     * @param string|null $age_group Age group key.
     * @return string|false Localised age group label or false if not found.
     */
    public static function label( ?string $age_group ): string|false {
        $groups = self::all();
        return empty( $groups[ $age_group ] ) ? false : $groups[ $age_group ];
    }
}
