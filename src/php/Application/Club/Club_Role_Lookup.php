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
}
