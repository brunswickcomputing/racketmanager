<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Request\Club;

use Racketmanager\Application\Club\Commands\Club_Player_Request_Command;
use Racketmanager\Application\Club\Commands\Club_Players_Remove_Command;
use Racketmanager\Application\Club\Commands\Set_Club_Role_Command;
use Racketmanager\Application\Club\Commands\Update_Club_Command;
use Racketmanager\Application\Club\Queries\Get_Club_Query;

use function intval;
use function is_array;
use function sanitize_text_field;
use function str_replace;
use function wp_unslash;

/**
 * Parses HTTP and shortcode inputs into Club domain and application DTOs.
 */
final class Club_Request_Parser {
    /**
     * Parse update club command from POST data.
     *
     * @param array<string, mixed> $post
     * @return Update_Club_Command
     */
    public static function update_club( array $post ): Update_Club_Command {
        return new Update_Club_Command(
            club_id: isset( $post['club_id'] ) ? intval( $post['club_id'] ) : null,
            contact_no: isset( $post['clubContactNo'] ) ? sanitize_text_field( wp_unslash( (string) $post['clubContactNo'] ) ) : null,
            facilities: isset( $post['facilities'] ) ? sanitize_text_field( wp_unslash( (string) $post['facilities'] ) ) : null,
            founded: isset( $post['founded'] ) ? intval( $post['founded'] ) : null,
            website: isset( $post['website'] ) ? sanitize_text_field( wp_unslash( (string) $post['website'] ) ) : null,
            address: isset( $post['address'] ) ? sanitize_text_field( wp_unslash( (string) $post['address'] ) ) : null,
            match_secretary_id: isset( $post['matchSecretaryId'] ) ? intval( $post['matchSecretaryId'] ) : null,
            match_secretary_contact_no: isset( $post['matchSecretaryContactNo'] ) ? sanitize_text_field( wp_unslash( (string) $post['matchSecretaryContactNo'] ) ) : null,
            match_secretary_email: isset( $post['matchSecretaryEmail'] ) ? sanitize_text_field( wp_unslash( (string) $post['matchSecretaryEmail'] ) ) : null
        );
    }

    /**
     * Parse club player request command from POST data and user ID.
     *
     * @param array<string, mixed> $post
     * @param int                  $user_id
     * @return Club_Player_Request_Command
     */
    public static function club_player_request( array $post, int $user_id ): Club_Player_Request_Command {
        return new Club_Player_Request_Command(
            club_id: isset( $post['club'] ) ? intval( $post['club'] ) : null,
            user_id: $user_id
        );
    }

    /**
     * Parse club players remove command from POST data and user ID.
     *
     * @param array<string, mixed> $post
     * @param int                  $user_id
     * @return Club_Players_Remove_Command
     */
    public static function club_players_remove( array $post, int $user_id ): Club_Players_Remove_Command {
        $fallback = empty( $post['clubPlayer'] ) ? [] : $post['clubPlayer'];
        $raw      = empty( $post['club_player'] ) ? $fallback : $post['club_player'];
        $ids      = [];
        foreach ( (array) $raw as $club_player_id ) {
            $ids[] = (int) $club_player_id;
        }

        return new Club_Players_Remove_Command( $ids, $user_id );
    }

    /**
     * Parse set club role command from POST data.
     *
     * @param array<string, mixed> $post
     * @return Set_Club_Role_Command
     */
    public static function set_club_role( array $post ): Set_Club_Role_Command {
        return new Set_Club_Role_Command(
            club_id: isset( $post['clubId'] ) ? intval( $post['clubId'] ) : null,
            user_id: isset( $post['userId'] ) ? intval( $post['userId'] ) : null,
            club_role_id: isset( $post['clubRoleId'] ) ? intval( $post['clubRoleId'] ) : null,
            contact_no: isset( $post['contactno'] ) ? sanitize_text_field( wp_unslash( (string) $post['contactno'] ) ) : null,
            email: isset( $post['contactemail'] ) ? sanitize_text_field( wp_unslash( (string) $post['contactemail'] ) ) : null
        );
    }

    /**
     * Parse get club query from shortcode attributes and query variables.
     *
     * @param array<string, mixed>|string $atts
     * @param array<string, mixed>        $query_vars
     * @return Get_Club_Query
     */
    public static function get_club( array|string $atts, array $query_vars = [] ): Get_Club_Query {
        $atts_array = is_array( $atts ) ? $atts : [];
        $club_name  = $query_vars['club_name'] ?? null;
        if ( ! empty( $club_name ) ) {
            $club_name = str_replace( '-', ' ', (string) $club_name );
        }

        $template = $atts_array['template'] ?? '';

        return new Get_Club_Query(
            club_name: $club_name ? (string) $club_name : null,
            template: (string) $template
        );
    }
}
