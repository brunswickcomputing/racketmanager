<?php
/**
 * Admin entry link presenter
 *
 * @package RacketManager
 * @subpackage Admin/Presenters
 */

declare( strict_types=1 );

namespace Racketmanager\Admin\Presenters;

use Generator;
use Racketmanager\Domain\Shared\Seo_Slug;

/**
 * Builds entry URL mappings for admin competition season pages.
 */
final readonly class Admin_Entry_Link_Presenter {

    private const string ENTRY_FORM_PATH = '/tournament/entry-form/';
    private const string PLAYER_PATH     = '/player/';
    private const string EMPTY_FIELD     = '';

    /**
     * Build entry URLs map for competition club entries.
     *
     * @param object|array             $competition Competition entity or array.
     * @param string                   $season      Season identifier/name.
     * @param array<int|string, mixed> $entries     List of club entries.
     * @return array<string, string> Map of shortcode and ID to entry URL.
     */
    public function club_entry_urls( object|array $competition, string $season, array $entries ): array {
        $entry_urls = array();
        if ( empty( $entries ) ) {
            return $entry_urls;
        }

        $comp_name = is_object( $competition ) ? (string) ( $competition->name ?? '' ) : (string) ( $competition['name'] ?? '' );
        if ( '' === $comp_name ) {
            return $entry_urls;
        }

        $comp_slug = Seo_Slug::encode( $comp_name );
        foreach ( $entries as $club ) {
            $club_shortcode = is_object( $club ) ? $club->shortcode ?? '' : (string) ( $club['shortcode'] ?? '' );
            $club_id        = is_object( $club ) ? ( $club->id ?? null ) : ( $club['id'] ?? null );
            $club_slug      = Seo_Slug::encode( $club_shortcode );
            $url            = '/entry-form/' . $comp_slug . '/' . $season . '/' . $club_slug . '/';

            if ( '' !== $club_shortcode ) {
                $entry_urls[ $club_shortcode ] = $url;
            }
            if ( null !== $club_id && '' !== (string) $club_id ) {
                $entry_urls[ (string) $club_id ] = $url;
            }
        }

        return $entry_urls;
    }

    /**
     * Build player entry URLs map for tournament overview categorised entries.
     *
     * @param object|array             $tournament          Tournament entity or array.
     * @param array<int|string, mixed> $categorized_entries Categorized player entries.
     * @return array<string, string> Map of player name and ID to entry URL.
     */
    public function player_entry_urls( object|array $tournament, array $categorized_entries ): array {
        $tournament_name = $this->read_field( $tournament, 'name' );
        if ( '' === $tournament_name ) {
            return array();
        }

        $tournament_slug   = Seo_Slug::encode( $tournament_name );
        $player_entry_urls = array();

        foreach ( $this->players_from( $categorized_entries ) as $player ) {
            $player_name = $this->read_field( $player, 'display_name' );
            $player_id   = $this->read_field( $player, 'id', 'ID' );

            if ( '' === $player_name && '' === $player_id ) {
                continue;
            }

            $url = $this->player_entry_url( $tournament_slug, $player_name );

            if ( '' !== $player_name ) {
                $player_entry_urls[ $player_name ] = $url;
            }
            if ( '' !== $player_id ) {
                $player_entry_urls[ $player_id ] = $url;
            }
        }

        return $player_entry_urls;
    }

    /**
     * Yield players from categorised entry groups.
     *
     * @param array<int|string, mixed> $categorized_entries Categorized entry groups containing player collections.
     *
     * @return Generator<int|string, mixed> Player values yielded from nested groups.
     */
    private function players_from( array $categorized_entries ): Generator {
        foreach ( $categorized_entries as $groups ) {
            if ( ! is_array( $groups ) ) {
                continue;
            }
            foreach ( $groups as $players ) {
                if ( ! is_array( $players ) ) {
                    continue;
                }
                yield from $players;
            }
        }
    }

    /**
     * Build the player entry URL for a tournament and player.
     *
     * @param string $tournament_slug URL-safe tournament slug.
     * @param string $player_name Player display name to encode for the URL path.
     *
     * @return string Player entry URL path.
     */
    private function player_entry_url( string $tournament_slug, string $player_name ): string {
        return self::ENTRY_FORM_PATH . $tournament_slug . self::PLAYER_PATH . Seo_Slug::encode( $player_name ) . '/';
    }

    /**
     * Read the first available field value from a source using candidate keys.
     *
     * @param mixed  $source Source value to inspect.
     * @param string ...$candidate_keys Candidate field keys to try in order.
     *
     * @return string First non-null field value cast to string, or the empty field value when none exist.
     */
    private function read_field( mixed $source, string ...$candidate_keys ): string {
        foreach ( $candidate_keys as $candidate_key ) {
            $value = $this->read_raw_value( $source, $candidate_key );
            if ( null !== $value ) {
                return (string) $value;
            }
        }

        return self::EMPTY_FIELD;
    }

    /**
     * Reads a raw value from an object property or array element by key.
     *
     * @param mixed  $source Source object or array to read from.
     * @param string $key Property or array key to retrieve.
     *
     * @return mixed The retrieved value, or null when the key is missing or the source is unsupported.
     */
    private function read_raw_value( mixed $source, string $key ): mixed {
        return match ( true ) {
            is_object( $source ) => $source->$key ?? null,
            is_array( $source )  => $source[ $key ] ?? null,
            default              => null,
        };
    }
}
