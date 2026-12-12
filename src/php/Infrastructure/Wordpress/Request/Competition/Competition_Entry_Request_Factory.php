<?php
declare( strict_types=1 );
/**
 * Competition_Entry_Request_Factory API: builds competition entry request DTOs from raw request data
 *
 * @author Paul Moffat
 * @package RacketManager
 * @subpackage Infrastructure/Wordpress/Request
 */

namespace Racketmanager\Infrastructure\Wordpress\Request\Competition;

use Racketmanager\Application\Competition\DTO\Cup_Entry_Request_DTO;
use Racketmanager\Application\Competition\DTO\League_Entry_Request_DTO;
use stdClass;

/**
 * Parses and sanitises raw cup/league entry submissions into Application DTOs.
 *
 * Signatures mirror the former DTO constructors: submitted data takes precedence over the explicit fallbacks.
 */
final class Competition_Entry_Request_Factory {

    /**
     * Build a cup entry request.
     *
     * @param array<string, mixed> $data Submitted entry data keyed by form field name.
     * @param array<int, mixed>    $events_entered Pre-parsed entered events used when submitted event data is absent.
     */
    public static function cup(
        array $data = [],
        ?int $competition_id = null,
        ?string $season = null,
        ?int $club_id = null,
        bool $acceptance = false,
        ?string $comments = null,
        array $events_entered = [],
        ?int $user_id = null,
        bool $is_admin = false
    ): Cup_Entry_Request_DTO {
        if ( ! empty( $data ) ) {
            $competition_id = isset( $data['competitionId'] ) ? absint( $data['competitionId'] ) : ( isset( $data['competition_id'] ) ? absint( $data['competition_id'] ) : $competition_id );
            $season         = isset( $data['season'] ) ? sanitize_text_field( wp_unslash( $data['season'] ) ) : $season;
            $club_id        = isset( $data['clubId'] ) ? absint( $data['clubId'] ) : ( isset( $data['club_id'] ) ? absint( $data['club_id'] ) : $club_id );
            $comments       = isset( $data['commentDetails'] ) ? sanitize_textarea_field( wp_unslash( $data['commentDetails'] ) ) : ( isset( $data['comments'] ) ? sanitize_textarea_field( wp_unslash( $data['comments'] ) ) : $comments );
            $acceptance     = isset( $data['acceptance'] ) ? (bool) $data['acceptance'] : $acceptance;

            $raw_events     = (array) ( $data['event'] ?? [] );
            $events_entered = ! empty( $raw_events ) ? self::parse_cup_data( $data, $raw_events ) : $events_entered;
        }

        return new Cup_Entry_Request_DTO(
            competition_id: $competition_id,
            season: $season,
            club_id: $club_id,
            acceptance: $acceptance,
            comments: $comments,
            events_entered: $events_entered,
            user_id: $user_id,
            is_admin: $is_admin
        );
    }

    /**
     * Build a league entry request.
     *
     * @param array<string, mixed> $data Submitted form data used to populate and derive entry state.
     */
    public static function league(
        array $data = [],
        ?int $competition_id = null,
        ?string $season = null,
        ?int $club_id = null,
        ?string $comments = null,
        bool $acceptance = false,
        ?int $num_courts_available = null,
        array $events_entered = [],
        array $missed_event_ids = [],
        array $missed_team_ids = [],
        array $empty_event_ids = [],
        ?int $user_id = null,
        bool $is_admin = false
    ): League_Entry_Request_DTO {
        if ( ! empty( $data ) ) {
            $competition_id       = isset( $data['competitionId'] ) ? intval( $data['competitionId'] ) : ( isset( $data['competition_id'] ) ? intval( $data['competition_id'] ) : $competition_id );
            $season               = isset( $data['season'] ) ? sanitize_text_field( wp_unslash( $data['season'] ) ) : $season;
            $club_id              = isset( $data['clubId'] ) ? intval( $data['clubId'] ) : ( isset( $data['club_id'] ) ? intval( $data['club_id'] ) : $club_id );
            $comments             = isset( $data['commentDetails'] ) ? sanitize_text_field( wp_unslash( $data['commentDetails'] ) ) : ( isset( $data['comments'] ) ? sanitize_text_field( wp_unslash( $data['comments'] ) ) : $comments );
            $num_courts_available = isset( $data['numCourtsAvailable'] ) ? intval( $data['numCourtsAvailable'] ) : ( isset( $data['num_courts_available'] ) ? intval( $data['num_courts_available'] ) : $num_courts_available );
            $acceptance           = isset( $data['acceptance'] ) ? (bool) $data['acceptance'] : $acceptance;
            $events_entered       = ! empty( $data['event'] ) ? self::parse_submissions( $data ) : $events_entered;
            // Events offered but not entered.
            $all_possible_events = array_filter( array_map( 'absint', explode( ',', (string) ( $data['competition_events'] ?? '' ) ) ) );
            $selected_event_ids  = array_map( 'absint', (array) ( $data['event'] ?? [] ) );
            $missed_event_ids    = ! empty( $all_possible_events ) ? array_diff( $all_possible_events, $selected_event_ids ) : $missed_event_ids;
            // Missed teams within selected events.
            $missed_team_ids = ! empty( $selected_event_ids ) ? self::identify_missed_teams( $data, $selected_event_ids ) : $missed_team_ids;
            // Events selected but without team data.
            $events_with_teams = array_keys( $events_entered );
            $empty_event_ids   = ! empty( $selected_event_ids ) ? array_values( array_diff( $selected_event_ids, $events_with_teams ) ) : $empty_event_ids;
        }

        return new League_Entry_Request_DTO(
            competition_id: $competition_id,
            season: $season,
            club_id: $club_id,
            comments: $comments,
            acceptance: $acceptance,
            num_courts_available: $num_courts_available,
            events_entered: $events_entered,
            missed_event_ids: $missed_event_ids,
            missed_team_ids: $missed_team_ids,
            empty_event_ids: $empty_event_ids,
            user_id: $user_id,
            is_admin: $is_admin
        );
    }

    /**
     * Organises submitted cup data by selected event ID; non-scalar IDs are grouped under `invalid_event`.
     */
    private static function parse_cup_data( array $data, array $selected_events ): array {
        $organized = [];

        foreach ( $selected_events as $raw_event_id ) {
            if ( ! is_scalar( $raw_event_id ) ) {
                $organized['invalid_event'] = new stdClass();
                continue;
            }
            $raw_event_str = trim( (string) $raw_event_id );
            $is_valid_id   = '' !== $raw_event_str && ctype_digit( $raw_event_str ) && (int) $raw_event_str > 0;
            $event_id      = $is_valid_id ? (int) $raw_event_str : $raw_event_str;

            $organized[ $event_id ] = self::map_cup_row( $data, (int) $event_id );
        }

        return $organized;
    }

    private static function map_cup_row( array $data, int $e_id ): stdClass {
        $row = new stdClass();

        $fetch = function ( $key, $is_int = false ) use ( $data, $e_id ) {
            $val = $data[ $key ][ $e_id ] ?? '';
            $val = wp_unslash( $val );

            return $is_int ? absint( $val ) : sanitize_text_field( $val );
        };

        $row->team_id    = $fetch( 'team', true );
        $row->captain    = $fetch( 'captain' );
        $row->captain_id = self::captain_id( $data['captainId'][ $e_id ] ?? null );
        $row->phone      = $fetch( 'contactno' );
        $row->email      = sanitize_email( $data['contactemail'][ $e_id ] ?? '' );
        $row->match_day  = $fetch( 'matchday', true );
        $row->match_time = $fetch( 'matchtime' );

        return $row;
    }

    /**
     * Parses submitted league event and team selections into mapped entry rows.
     */
    private static function parse_submissions( array $data ): array {
        $result     = [];
        $raw_events = (array) ( $data['event'] ?? [] );
        foreach ( $raw_events as $raw_event_id ) {
            if ( ! is_scalar( $raw_event_id ) ) {
                $result['invalid_event'] = [];
                continue;
            }
            $raw_event_str = trim( (string) $raw_event_id );
            $is_valid_id   = '' !== $raw_event_str && ctype_digit( $raw_event_str ) && (int) $raw_event_str > 0;
            $event_id      = $is_valid_id ? (int) $raw_event_str : $raw_event_str;

            // 'teamEvent' contains ONLY the team IDs checked for this event.
            $selected_teams = (array) ( $data['teamEvent'][ $raw_event_str ] ?? $data['teamEvent'][ (string) $event_id ] ?? [] );
            if ( empty( $selected_teams ) && ! $is_valid_id ) {
                $result[ $event_id ] = [];
                continue;
            }
            foreach ( $selected_teams as $team_id ) {
                $team_id                         = absint( $team_id );
                $result[ $event_id ][ $team_id ] = self::map_row( $data, (int) $event_id, $team_id );
            }
        }
        return $result;
    }

    private static function map_row( array $data, int $e_id, int $t_id ): stdClass {
        $row               = new stdClass();
        $fetch             = function ( $key, $is_int = false ) use ( $data, $e_id, $t_id ) {
            $val = $data[ $key ][ $e_id ][ $t_id ] ?? '';
            $val = wp_unslash( $val );
            return $is_int ? absint( $val ) : sanitize_text_field( $val );
        };
        $row->team_name    = $fetch( 'teamEventTitle' );
        $row->league_id    = $fetch( 'teamEventLeague', true );
        $row->captain_name = $fetch( 'captain' );
        $row->captain_id   = self::captain_id( $data['captainId'][ $e_id ][ $t_id ] ?? null );
        $row->phone        = $fetch( 'contactno' );
        $row->email        = sanitize_email( $data['contactemail'][ $e_id ][ $t_id ] ?? '' );
        $row->match_day    = $fetch( 'matchday', true );
        $row->match_time   = $fetch( 'matchtime' );
        return $row;
    }

    /**
     * Captain ID: int for non-negative digit strings, trimmed string otherwise, null when absent, 'invalid' when non-scalar.
     */
    private static function captain_id( mixed $raw_captain_id ): int|string|null {
        if ( null === $raw_captain_id || '' === $raw_captain_id ) {
            return null;
        }
        if ( ! is_scalar( $raw_captain_id ) ) {
            return 'invalid';
        }
        $raw_captain_str = trim( (string) wp_unslash( $raw_captain_id ) );

        return ( ctype_digit( $raw_captain_str ) && (int) $raw_captain_str >= 0 ) ? (int) $raw_captain_str : $raw_captain_str;
    }

    private static function identify_missed_teams( array $data, array $selected_events ): array {
        $missed = [];
        foreach ( $selected_events as $event_id ) {
            $all_teams_for_event      = array_filter( array_map( 'absint', explode( ',', (string) ( $data['event_teams'][ $event_id ] ?? '' ) ) ) );
            $selected_teams_for_event = array_map( 'absint', (array) ( $data['teamEvent'][ $event_id ] ?? [] ) );
            $diff                     = array_diff( $all_teams_for_event, $selected_teams_for_event );
            if ( ! empty( $diff ) ) {
                $missed[ $event_id ] = array_values( $diff );
            }
        }
        return $missed;
    }
}
