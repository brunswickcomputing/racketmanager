<?php
declare( strict_types=1 );
/**
 * Tournament_Request_Factory API: builds tournament request DTOs from raw request data
 *
 * @author Paul Moffat
 * @package RacketManager
 * @subpackage Infrastructure/Wordpress/Request
 */

namespace Racketmanager\Infrastructure\Wordpress\Request\Tournament;

use Racketmanager\Application\Tournament\DTO\Championship_Rounds_Request_DTO;
use Racketmanager\Application\Tournament\DTO\Tournament_Entry_Request_DTO;
use Racketmanager\Application\Tournament\DTO\Tournament_Finals_Config_Request_DTO;
use Racketmanager\Application\Tournament\DTO\Tournament_Finals_Request_DTO;
use Racketmanager\Application\Tournament\DTO\Tournament_Information_Request_DTO;
use Racketmanager\Application\Tournament\DTO\Tournament_Partner_Request_DTO;
use Racketmanager\Application\Tournament\DTO\Tournament_Request_DTO;
use Racketmanager\Domain\DTO\Competition\Round_Definition_DTO;
use Racketmanager\Domain\DTO\Fixture\Scheduled_Fixture_DTO;
use Racketmanager\Domain\DTO\Tournament\Court_Schedule_DTO;
use stdClass;

/**
 * Parses and sanitises raw tournament request data into Application DTOs.
 */
final class Tournament_Request_Factory {

    /**
     * Build a championship rounds request.
     *
     * @param array $data Raw request data.
     */
    public static function championship_rounds( array $data ): Championship_Rounds_Request_DTO {
        $rounds = [];

        foreach ( $data['rounds'] ?? [] as $idx => $round ) {
            $rounds[ (int) $idx ] = new Round_Definition_DTO(
                key: sanitize_text_field( $round['key'] ?? '' ),
                num_matches: (int) ( $round['num_matches'] ?? 0 ),
                level: (int) ( $round['round'] ?? 0 ),
                date: sanitize_text_field( $round['match_date'] ?? '' )
            );
        }

        return new Championship_Rounds_Request_DTO(
            season: (int) ( $data['season'] ?? 0 ),
            rounds: $rounds
        );
    }

    /**
     * Build a finals config request.
     *
     * @param array $data Raw request data.
     */
    public static function finals_config( array $data ): Tournament_Finals_Config_Request_DTO {
        return new Tournament_Finals_Config_Request_DTO(
            num_courts: isset( $data['numCourtsAvailable'] ) ? intval( $data['numCourtsAvailable'] ) : null,
            start_time: isset( $data['startTime'] ) ? sanitize_text_field( wp_unslash( $data['startTime'] ) ) : null,
            time_increment: isset( $data['timeIncrement'] ) ? sanitize_text_field( wp_unslash( $data['timeIncrement'] ) ) : null
        );
    }

    /**
     * Build a finals schedule request.
     *
     * @param array $data Raw request data.
     */
    public static function finals( array $data ): Tournament_Finals_Request_DTO {
        return new Tournament_Finals_Request_DTO(
            tournament_id: (int) ( $data['tournamentId'] ?? 0 ),
            start_time: sanitize_text_field( $data['courtStartTime'] ?? '10:00:00' ),
            court_schedules: self::map_courts( $data )
        );
    }

    /**
     * Build a tournament information request.
     *
     * @param array $data Raw request data.
     */
    public static function information( array $data ): Tournament_Information_Request_DTO {
        return new Tournament_Information_Request_DTO(
            parking: sanitize_text_field( wp_unslash( $data['parking'] ?? null ) ),
            catering: sanitize_text_field( wp_unslash( $data['catering'] ?? null ) ),
            photography: sanitize_text_field( wp_unslash( $data['photography'] ?? null ) ),
            spectators: sanitize_text_field( wp_unslash( $data['spectators'] ?? null ) ),
            referee: sanitize_text_field( wp_unslash( $data['referee'] ?? null ) ),
            match_format: sanitize_text_field( wp_unslash( $data['matchFormat'] ?? null ) )
        );
    }

    /**
     * Build a tournament partner request. Empty data yields an all-null request.
     *
     * @param array $data Raw request data.
     */
    public static function partner( array $data ): Tournament_Partner_Request_DTO {
        if ( empty( $data ) ) {
            return new Tournament_Partner_Request_DTO();
        }

        $partner_name = null;
        if ( isset( $data['partner'] ) ) {
            $partner_name = sanitize_text_field( wp_unslash( $data['partner'] ) );
        } elseif ( isset( $data['partner_name'] ) ) {
            $partner_name = sanitize_text_field( wp_unslash( $data['partner_name'] ) );
        }

        return new Tournament_Partner_Request_DTO(
            player_id: self::parse_int_fallback( $data['playerId'] ?? null, $data['player_id'] ?? null ),
            partner_id: self::parse_int_fallback( $data['partnerId'] ?? null, $data['partner_id'] ?? null ),
            tournament_id: self::parse_int_fallback( $data['tournamentId'] ?? null, $data['tournament_id'] ?? null, $data['tournament'] ?? null ),
            event_id: self::parse_int_fallback( $data['eventId'] ?? null, $data['event_id'] ?? null ),
            modal: isset( $data['modal'] ) ? sanitize_text_field( wp_unslash( $data['modal'] ) ) : null,
            partner_name: $partner_name
        );
    }

    /**
     * Build a tournament entry request. Empty data yields a default request.
     *
     * Snake-first precedence (tournament_id before tournamentId) is deliberately preserved
     * because existing adapter tests specifically test conflicting tournament_id and tournamentId.
     * Non-empty checks ensure blank aliases do not shadow valid values.
     *
     * @param array $data Raw request data.
     */
    public static function entry( array $data ): Tournament_Entry_Request_DTO {
        if ( empty( $data ) ) {
            return new Tournament_Entry_Request_DTO();
        }

        $all_possible       = self::explode_to_ints( $data['tournamentEvents'] ?? '' );
        $selected_event_ids = array_map( 'absint', (array) ( $data['event'] ?? [] ) );

        return new Tournament_Entry_Request_DTO(
            tournament_id: absint( self::parse_int_fallback( $data['tournament_id'] ?? null, $data['tournamentId'] ?? null, $data['tournament'] ?? null ) ?? 0 ),
            player_id: absint( self::parse_int_fallback( $data['playerId'] ?? null, $data['player_id'] ?? null ) ?? 0 ),
            club_id: absint( self::parse_int_fallback( $data['clubId'] ?? null, $data['club_id'] ?? null ) ?? 0 ),
            season: sanitize_text_field( $data['season'] ?? '' ),
            email: sanitize_email( $data['contactemail'] ?? ( $data['email'] ?? '' ) ),
            phone: sanitize_text_field( $data['contactno'] ?? ( $data['phone'] ?? '' ) ),
            lta_number: sanitize_text_field( $data['btm'] ?? ( $data['lta_number'] ?? '' ) ),
            competition_fee: (float) ( $data['competitionFee'] ?? ( $data['competition_fee'] ?? 0.0 ) ),
            paid_amt: (float) ( $data['pricePaidTotal'] ?? ( $data['paid_amt'] ?? ( $data['paidAmt'] ?? 0.0 ) ) ),
            total_cost: (float) ( $data['priceCostTotal'] ?? ( $data['total_cost'] ?? ( $data['totalCost'] ?? 0.0 ) ) ),
            comments: sanitize_textarea_field( $data['commentDetails'] ?? ( $data['comments'] ?? '' ) ),
            acceptance: isset( $data['acceptance'] ) && (bool) $data['acceptance'],
            entries: ! empty( $selected_event_ids ) ? self::parse_entries( $data, $selected_event_ids ) : [],
            missed_event_ids: ! empty( $all_possible ) ? array_values( array_diff( $all_possible, $selected_event_ids ) ) : []
        );
    }

    /**
     * Build a tournament create/update request.
     *
     * @param array $data Raw request data.
     */
    public static function tournament( array $data ): Tournament_Request_DTO {
        $fees              = new stdClass();
        $fees->competition = isset( $data['feeCompetition'] ) ? floatval( $data['feeCompetition'] ) : null;
        $fees->event       = isset( $data['feeEvent'] ) ? floatval( $data['feeEvent'] ) : null;
        $fees->id          = isset( $data['feeId'] ) ? intval( $data['feeId'] ) : null;

        return new Tournament_Request_DTO(
            id: isset( $data['tournament_id'] ) ? absint( $data['tournament_id'] ) : null,
            competition_id: isset( $data['competition_id'] ) ? absint( $data['competition_id'] ) : null,
            season: self::text_or_null( $data, 'season' ),
            name: self::text_or_null( $data, 'tournamentName' ),
            venue: isset( $data['venue'] ) ? absint( $data['venue'] ) : null,
            date_open: self::text_or_null( $data, 'dateOpen' ),
            date_closing: self::text_or_null( $data, 'dateClose' ),
            date_withdrawal: self::text_or_null( $data, 'dateWithdraw' ),
            date_start: self::text_or_null( $data, 'dateStart' ),
            date_end: self::text_or_null( $data, 'dateEnd' ),
            start_time: self::text_or_null( $data, 'start_time' ),
            competition_code: self::text_or_null( $data, 'competition_code' ),
            grade: self::text_or_null( $data, 'grade' ),
            num_entries: isset( $data['num_entries'] ) ? intval( $data['num_entries'] ) : null,
            entry_events: self::entry_events( $data ),
            fees: $fees
        );
    }

    private static function text_or_null( array $data, string $key ): ?string {
        return isset( $data[ $key ] ) ? sanitize_text_field( wp_unslash( $data[ $key ] ) ) : null;
    }

    /**
     * Parse submitted entry event allowlist.
     *
     * Returns null when the fieldset was not submitted (absent), or an array of unique integer IDs
     * (empty array if the fieldset was submitted with no events selected).
     */
    private static function entry_events( array $data ): ?array {
        if ( ! isset( $data['tournament_entry_events_set'] ) ) {
            return null;
        }

        if ( isset( $data['tournament_entry_events'] ) && is_array( $data['tournament_entry_events'] ) ) {
            $raw_events = wp_unslash( $data['tournament_entry_events'] );

            return array_values(
                array_unique(
                    array_map(
                        static function ( mixed $event_id ): int {
                            if ( is_int( $event_id ) && $event_id >= 0 ) {
                                return $event_id;
                            }

                            if ( is_string( $event_id ) && ctype_digit( $event_id ) ) {
                                return (int) $event_id;
                            }

                            return 0;
                        },
                        $raw_events
                    )
                )
            );
        }

        if ( array_key_exists( 'tournament_entry_events', $data ) ) {
            return array( 0 );
        }

        return array();
    }

    /**
     * Explode a CSV string into positive integer IDs. Strictly typed: a non-string throws TypeError.
     *
     * @return int[]
     */
    private static function explode_to_ints( string $csv ): array {
        return array_filter( array_map( 'absint', explode( ',', $csv ) ) );
    }

    private static function map_courts( array $data ): array {
        $schedules = [];
        $courts    = $data['court'] ?? [];

        foreach ( $courts as $idx => $name ) {
            $court_idx               = (int) $idx;
            $schedules[ $court_idx ] = new Court_Schedule_DTO(
                sanitize_text_field( $name ),
                sanitize_text_field( $data['courtStartTime'][ $court_idx ] ?? null ),
                self::map_slots( $data, $court_idx )
            );
        }

        return $schedules;
    }

    private static function map_slots( array $data, int $court_idx ): array {
        $slots    = [];
        $fixtures = $data['match'][ $court_idx ] ?? [];

        foreach ( $fixtures as $slot_idx => $fixture_id ) {
            if ( (int) $fixture_id > 0 ) {
                $slots[ (int) $slot_idx ] = new Scheduled_Fixture_DTO(
                    (int) $fixture_id,
                    (int) ( $data['matchtime'][ $court_idx ][ $slot_idx ] ?? 0 )
                );
            }
        }

        return $slots;
    }

    private static function parse_entries( array $data, array $selected_ids ): array {
        $items = [];

        foreach ( $selected_ids as $event_id ) {
            $entry      = new stdClass();
            $entry->fee = (float) ( $data['eventFee'][ $event_id ] ?? 0.00 );

            // Partner Logic (Optional for singles, required for doubles).
            $entry->partner_name = sanitize_text_field( $data['partner'][ $event_id ] ?? '' );
            $entry->partner_id   = absint( $data['partnerId'][ $event_id ] ?? 0 );

            $items[ $event_id ] = $entry;
        }

        return $items;
    }

    /**
     * Return the integer value of the first non-null and non-empty string argument.
     */
    private static function parse_int_fallback( mixed ...$values ): ?int {
        foreach ( $values as $value ) {
            if ( null !== $value && '' !== $value ) {
                return intval( $value );
            }
        }

        return null;
    }
}
