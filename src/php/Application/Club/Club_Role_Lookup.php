<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Club;

use Racketmanager\Domain\Enums\Club_Role;
use function __;

/**
 * Application lookup for localised club roles with descriptor and limit.
 *
 * @package RacketManager
 * @subpackage Application\Club
 */
class Club_Role_Lookup {

    /**
     * Get all club roles mapped by role ID string to an object containing desc and limit.
     *
     * @return array<string, object>
     */
    public static function roles(): array {
        return [
            (string) Club_Role::MATCH_SECRETARY->value => (object) [
                'desc'  => __( 'Match secretary', 'racketmanager' ),
                'limit' => Club_Role::MATCH_SECRETARY->limit(),
            ],
            (string) Club_Role::COACH->value           => (object) [
                'desc'  => __( 'Coach', 'racketmanager' ),
                'limit' => Club_Role::COACH->limit(),
            ],
            (string) Club_Role::TREASURER->value       => (object) [
                'desc'  => __( 'Treasurer', 'racketmanager' ),
                'limit' => Club_Role::TREASURER->limit(),
            ],
        ];
    }

    /**
     * Get club role by key.
     *
     * @param string|null $role Role key.
     * @return object|false
     */
    public static function role( ?string $role ): object|false {
        $roles = self::roles();

        return empty( $roles[ $role ] ) ? false : $roles[ $role ];
    }

    /**
     * Get club role reference ID from description.
     *
     * @param string $desc Club role description.
     * @return int Club role ID, or the last role ID when no description matches.
     */
    public static function ref( string $desc ): int {
        $roles   = self::roles();
        $role_id = 0;
        foreach ( $roles as $id => $details ) {
            $role_id = $id;
            if ( $desc === $details->desc ) {
                break;
            }
        }

        return (int) $role_id;
    }
}
