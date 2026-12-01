<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Request\Player;

use Racketmanager\Application\Player\Commands\Create_Player_Command;
use Racketmanager\Application\Player\Commands\Update_Player_Command;
use Racketmanager\Application\Player\Queries\Get_Player_Details_Query;
use Racketmanager\Application\Player\Queries\Search_Players_Query;

use function intval;
use function sanitize_text_field;
use function strval;
use function trim;
use function wp_unslash;

/**
 * Parses HTTP and form inputs into Player application commands and queries.
 */
final class Player_Request_Parser {
    /**
     * Build Create_Player_Command from POST request array.
     *
     * @param array<string, mixed> $post
     * @return Create_Player_Command
     */
    public static function create_player( array $post ): Create_Player_Command {
        return new Create_Player_Command(
            first_name: self::parse_string( $post, 'firstname', 'first_name' ),
            last_name: self::parse_string( $post, 'surname', 'last_name' ),
            gender: self::parse_string( $post, 'gender' ),
            email: self::parse_string( $post, 'email' ),
            telephone: self::parse_string( $post, 'contactno', 'telephone' ),
            btm: self::parse_string( $post, 'btm' ),
            year_of_birth: self::parse_positive_int( $post, 'year_of_birth', 'dob' ),
            locked: self::parse_bool( $post, 'locked' ),
            club_id: self::parse_positive_int( $post, 'club_Id', 'club_id', 'club' ),
            page_referrer: self::parse_string( $post, 'page_referrer' )
        );
    }

    /**
     * Build Update_Player_Command from POST request array.
     *
     * @param array<string, mixed> $post
     * @return Update_Player_Command
     */
    public static function update_player( array $post ): Update_Player_Command {
        return new Update_Player_Command(
            player_id: self::parse_positive_int( $post, 'playerId', 'id' ),
            first_name: self::parse_string( $post, 'firstname', 'first_name' ),
            last_name: self::parse_string( $post, 'surname', 'last_name' ),
            gender: self::parse_string( $post, 'gender' ),
            email: self::parse_string( $post, 'email' ),
            telephone: self::parse_string( $post, 'contactno', 'telephone' ),
            btm: self::parse_string( $post, 'btm' ),
            year_of_birth: self::parse_positive_int( $post, 'year_of_birth', 'dob' ),
            locked: self::parse_bool( $post, 'locked' ),
            club_id: self::parse_positive_int( $post, 'club_Id', 'club_id', 'club' ),
            page_referrer: self::parse_string( $post, 'page_referrer' )
        );
    }

    /**
     * Build Get_Player_Details_Query from request array.
     *
     * @param array<string, mixed> $request
     * @return Get_Player_Details_Query
     */
    public static function player_details( array $request ): Get_Player_Details_Query {
        $type    = isset( $request['type'] ) ? sanitize_text_field( wp_unslash( (string) $request['type'] ) ) : null;
        $name    = isset( $request['name'] ) ? sanitize_text_field( wp_unslash( (string) $request['name'] ) ) : null;
        $gender  = ! empty( $request['partnerGender'] ) ? sanitize_text_field( wp_unslash( (string) $request['partnerGender'] ) ) : ( ! empty( $request['gender'] ) ? sanitize_text_field( wp_unslash( (string) $request['gender'] ) ) : null );
        $club_id = empty( $request['club'] ) ? ( ! empty( $request['club_id'] ) ? (int) $request['club_id'] : null ) : (int) $request['club'];

        return new Get_Player_Details_Query(
            type: $type ?: null,
            name: $name ?: null,
            gender: $gender ?: null,
            club_id: $club_id > 0 ? $club_id : null
        );
    }

    /**
     * Build Search_Players_Query from request array.
     *
     * @param array<string, mixed> $request
     * @return Search_Players_Query
     */
    public static function search_players( array $request ): Search_Players_Query {
        $search = isset( $request['search_string'] ) ? sanitize_text_field( wp_unslash( (string) $request['search_string'] ) ) : null;
        if ( ! $search && isset( $request['name'] ) ) {
            $search = sanitize_text_field( wp_unslash( (string) $request['name'] ) );
        }

        return new Search_Players_Query(
            search_string: $search ?: null
        );
    }

    /**
     * Extract, sanitize, and trim the first non-empty string value for the given keys.
     *
     * @param array<string, mixed> $post
     * @param string               ...$keys
     * @return string|null
     */
    private static function parse_string( array $post, string ...$keys ): ?string {
        foreach ( $keys as $key ) {
            if ( isset( $post[ $key ] ) && '' !== strval( $post[ $key ] ) ) {
                $value = trim( sanitize_text_field( wp_unslash( (string) $post[ $key ] ) ) );
                if ( '' !== $value ) {
                    return $value;
                }
            }
        }

        return null;
    }

    /**
     * Extract the first positive integer value (> 0) for the given keys.
     *
     * @param array<string, mixed> $post
     * @param string               ...$keys
     * @return int|null
     */
    private static function parse_positive_int( array $post, string ...$keys ): ?int {
        foreach ( $keys as $key ) {
            if ( isset( $post[ $key ] ) && '' !== strval( $post[ $key ] ) ) {
                $value = intval( $post[ $key ] );
                if ( $value > 0 ) {
                    return $value;
                }
            }
        }

        return null;
    }

    /**
     * Extract a boolean value indicating whether the key is present and not empty.
     *
     * @param array<string, mixed> $post
     * @param string               $key
     * @return bool|null
     */
    private static function parse_bool( array $post, string $key = 'locked' ): ?bool {
        return isset( $post[ $key ] ) ? ! empty( $post[ $key ] ) : null;
    }
}
