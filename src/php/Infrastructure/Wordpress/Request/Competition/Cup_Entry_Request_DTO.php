<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Request\Competition;

use stdClass;

/**
 * Class to implement the Cup Entry Request Data Transfer Object
 */
readonly class Cup_Entry_Request_DTO {
    public ?int $competition_id;
    public ?string $season;
    public ?int $club_id;
    public bool $acceptance;
    public ?string $comments;
    /** @var array<int, stdClass> Map of [event_id] => team_object */
    public array $events_entered;
    public ?int $user_id;
    public bool $is_admin;

    /**
     * Initialises a cup entry from submitted data or explicit constructor values.
     *
     * When submitted data is provided, it takes precedence over matching explicit arguments, sanitises supported fields, and parses submitted event rows before assigning object state.
     *
     * @param array<string, mixed> $data Submitted entry data keyed by form field name.
     * @param int|null             $competition_id Competition ID used when not supplied in submitted data.
     * @param string|null          $season Season identifier used when not supplied in submitted data.
     * @param int|null             $club_id Club ID used when not supplied in submitted data.
     * @param bool                 $acceptance Whether the entry terms have been accepted.
     * @param string|null          $comments Optional entry comments used when not supplied in submitted data.
     * @param array<int, mixed>    $events_entered Pre-parsed entered events used when submitted event data is absent.
     * @param int|null             $user_id User ID associated with the entry.
     * @param bool                 $is_admin Whether the entry is being created or managed by an administrator.
     *
     * @return void
     */
    public function __construct(
        array $data = [],
        ?int $competition_id = null,
        ?string $season = null,
        ?int $club_id = null,
        bool $acceptance = false,
        ?string $comments = null,
        array $events_entered = [],
        ?int $user_id = null,
        bool $is_admin = false
    ) {
        if ( ! empty( $data ) ) {
            $this->competition_id = isset( $data['competitionId'] ) ? absint( $data['competitionId'] ) : ( isset( $data['competition_id'] ) ? absint( $data['competition_id'] ) : $competition_id );
            $this->season         = isset( $data['season'] ) ? sanitize_text_field( wp_unslash( $data['season'] ) ) : $season;
            $this->club_id        = isset( $data['clubId'] ) ? absint( $data['clubId'] ) : ( isset( $data['club_id'] ) ? absint( $data['club_id'] ) : $club_id );
            $this->comments       = isset( $data['commentDetails'] ) ? sanitize_textarea_field( wp_unslash( $data['commentDetails'] ) ) : ( isset( $data['comments'] ) ? sanitize_textarea_field( wp_unslash( $data['comments'] ) ) : $comments );
            $this->acceptance     = isset( $data['acceptance'] ) ? (bool) $data['acceptance'] : $acceptance;
            $this->user_id        = $user_id;
            $this->is_admin       = $is_admin;

            $raw_events           = (array) ( $data['event'] ?? [] );
            $this->events_entered = ! empty( $raw_events ) ? $this->parse_cup_data( $data, $raw_events ) : $events_entered;
        } else {
            $this->competition_id = $competition_id;
            $this->season         = $season;
            $this->club_id        = $club_id;
            $this->acceptance     = $acceptance;
            $this->comments       = $comments;
            $this->events_entered = $events_entered;
            $this->user_id        = $user_id;
            $this->is_admin       = $is_admin;
        }
    }

    /**
     * Organises submitted cup data by selected event ID.
     *
     * Non-scalar event identifiers are grouped under the `invalid_event` key, while scalar identifiers are normalised before mapping their row data.
     *
     * @param array $data Submitted cup form data keyed by field name and event ID.
     * @param array $selected_events Raw selected event identifiers to parse.
     *
     * @return array<int|string, stdClass> Parsed cup rows keyed by normalized event ID or `invalid_event`.
     */
    private function parse_cup_data( array $data, array $selected_events ): array {
        $organized = [];

        foreach ( $selected_events as $raw_event_id ) {
            if ( ! is_scalar( $raw_event_id ) ) {
                $organized['invalid_event'] = new stdClass();
                continue;
            }
            $raw_event_str = trim( (string) $raw_event_id );
            $is_valid_id   = '' !== $raw_event_str && ctype_digit( $raw_event_str ) && (int) $raw_event_str > 0;
            $event_id      = $is_valid_id ? (int) $raw_event_str : $raw_event_str;
            // Map the data into a clean object using the event_id as the primary key.
            $organized[ $event_id ] = $this->map_cup_row( $data, (int) $event_id );
        }

        return $organized;
    }

    /**
     * Maps submitted cup data for an event into a sanitised row object.
     *
     * The returned captain ID may be an integer, a sanitised string for non-numeric scalar input, null when omitted, or "invalid" when the submitted value is non-scalar.
     *
     * @param array<string, array<int, mixed>> $data Submitted cup data keyed by field name and event ID.
     * @param int                              $e_id Event ID used to select the nested submitted values.
     *
     * @return stdClass Sanitized row containing team, captain, contact, and match scheduling fields.
     */
    private function map_cup_row( array $data, int $e_id ): stdClass {
        $row = new stdClass();

        // Internal helper to fetch and sanitise nested POST values [field][event].
        $fetch = function ( $key, $is_int = false ) use ( $data, $e_id ) {
            $val = $data[ $key ][ $e_id ] ?? '';
            $val = wp_unslash( $val );

            return $is_int ? absint( $val ) : sanitize_text_field( $val );
        };

        $row->team_id   = $fetch( 'team', true );
        $row->captain   = $fetch( 'captain' );
        $raw_captain_id = $data['captainId'][ $e_id ] ?? null;
        if ( null !== $raw_captain_id && '' !== $raw_captain_id ) {
            if ( ! is_scalar( $raw_captain_id ) ) {
                $row->captain_id = 'invalid';
            } else {
                $raw_captain_str = trim( (string) wp_unslash( $raw_captain_id ) );
                $row->captain_id = ( ctype_digit( $raw_captain_str ) && (int) $raw_captain_str >= 0 ) ? (int) $raw_captain_str : $raw_captain_str;
            }
        } else {
            $row->captain_id = null;
        }
        $row->phone      = $fetch( 'contactno' );
        $row->email      = sanitize_email( $data['contactemail'][ $e_id ] ?? '' );
        $row->match_day  = $fetch( 'matchday', true );
        $row->match_time = $fetch( 'matchtime' );

        return $row;
    }
}
