<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress;

use function get_users;

/**
 * WordPress lookup for users having favourited competitions, leagues, teams, or clubs.
 *
 * @package RacketManager
 * @subpackage Infrastructure\Wordpress
 */
class User_Favourite_Lookup {

    /**
     * Find user IDs who favourited a given item.
     *
     * @param string $type Type of favourite (e.g. 'league', 'competition', 'team', 'club').
     * @param string $key  Key or identifier of favourite.
     * @return array List of user IDs.
     */
    public static function find_user_ids( string $type, string $key ): array {
        return get_users(
            [
                'meta_key'   => 'favourite-' . $type, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
                'meta_value' => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
                'fields'     => 'ids',
            ]
        );
    }
}
