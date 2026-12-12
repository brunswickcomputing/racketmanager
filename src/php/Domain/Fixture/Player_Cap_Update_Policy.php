<?php
/**
 * Player capability update mode policy.
 *
 * @package RacketManager
 * @subpackage Domain
 */

declare( strict_types=1 );

namespace Racketmanager\Domain\Fixture;

/**
 * Player capability update mode policy.
 */
final class Player_Cap_Update_Policy {
    /**
     * Determine update mode: 'approval' when the other team has approved and this team has not, else ''.
     *
     * @param string          $user_team     'home' or 'away'.
     * @param int|string|null $home_approver home approver.
     * @param int|string|null $away_approver away approver.
     */
    public static function mode( string $user_team, int|string|null $home_approver, int|string|null $away_approver ): string {
        return match ( $user_team ) {
            'home'  => ( ! empty( $away_approver ) && empty( $home_approver ) ) ? 'approval' : '',
            'away'  => ( ! empty( $home_approver ) && empty( $away_approver ) ) ? 'approval' : '',
            default => '',
        };
    }
}
