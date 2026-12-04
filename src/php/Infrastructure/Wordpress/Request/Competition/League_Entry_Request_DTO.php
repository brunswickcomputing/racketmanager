<?php
declare( strict_types=1 );
/**
 * League_Entry_Request_DTO API: League_Entry_Request_DTO class
 *
 * @author Paul Moffat
 * @package RacketManager
 * @subpackage Infrastructure/Wordpress/Request
 */

namespace Racketmanager\Infrastructure\Wordpress\Request\Competition;

use stdClass;
use Throwable;

/**
 * Class to implement the League Entry Request Data Transfer Object
 */
readonly class League_Entry_Request_DTO {
    public ?int $competition_id;
    public ?string $season;
    public ?int $club_id;
    public ?string $comments;
    public bool $acceptance;
    public ?int $num_courts_available;
    public array $events_entered;
    /** @var int[] List of event IDs the user did NOT check */
    public array $missed_event_ids;
    /** @var array<int, int[]> [event_id => [missed_team_id, ...]] */
    public array $missed_team_ids;
    /** @var int[] Event IDs selected with zero teams */
    public array $empty_event_ids;
    public ?int $user_id;
    public bool $is_admin;

    /**
     * Initialises a competition entry from submitted form data or explicit values.
     *
     * When submission data is provided, the constructor normalises supported camelCase and snake_case keys,
     * sanitises text fields, parses entered events, and derives missed event, missed team, and empty event IDs.
     *
     * @param array<string, mixed>     $data Submitted form data used to populate and derive entry state.
     * @param int|null                 $competition_id Competition ID used when not provided in submitted data.
     * @param string|null              $season Season identifier used when not provided in submitted data.
     * @param int|null                 $club_id Club ID used when not provided in submitted data.
     * @param string|null              $comments Comment text used when not provided in submitted data.
     * @param bool                     $acceptance Whether the entry terms have been accepted.
     * @param int|null                 $num_courts_available Number of courts available for the entry.
     * @param array<int|string, mixed> $events_entered Pre-parsed entered event data.
     * @param array<int, int>          $missed_event_ids Event IDs not entered.
     * @param array<int, int>          $missed_team_ids Team IDs missed within selected events.
     * @param array<int, int>          $empty_event_ids Selected event IDs without team data.
     * @param int|null                 $user_id User ID associated with the entry.
     * @param bool                     $is_admin Whether the entry is being created in an administrative context.
     *
     * @return void
     * @throws Throwable When the entry data is invalid.
     */
    public function __construct(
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
    ) {
        if ( ! empty( $data ) ) {
            $this->competition_id       = isset( $data['competitionId'] ) ? intval( $data['competitionId'] ) : ( isset( $data['competition_id'] ) ? intval( $data['competition_id'] ) : $competition_id );
            $this->season               = isset( $data['season'] ) ? sanitize_text_field( wp_unslash( $data['season'] ) ) : $season;
            $this->club_id              = isset( $data['clubId'] ) ? intval( $data['clubId'] ) : ( isset( $data['club_id'] ) ? intval( $data['club_id'] ) : $club_id );
            $this->comments             = isset( $data['commentDetails'] ) ? sanitize_text_field( wp_unslash( $data['commentDetails'] ) ) : ( isset( $data['comments'] ) ? sanitize_text_field( wp_unslash( $data['comments'] ) ) : $comments );
            $this->num_courts_available = isset( $data['numCourtsAvailable'] ) ? intval( $data['numCourtsAvailable'] ) : ( isset( $data['num_courts_available'] ) ? intval( $data['num_courts_available'] ) : $num_courts_available );
            $this->acceptance           = isset( $data['acceptance'] ) ? (bool) $data['acceptance'] : $acceptance;
            $this->user_id              = $user_id;
            $this->is_admin             = $is_admin;
            $this->events_entered       = ! empty( $data['event'] ) ? $this->parse_submissions( $data ) : $events_entered;
            // 1. Identify all possible events from the competition_events string
            $all_possible_events = array_filter( array_map( 'absint', explode( ',', (string) ( $data['competition_events'] ?? '' ) ) ) );
            // 2. Identify which ones were actually selected
            $selected_event_ids = array_map( 'absint', (array) ( $data['event'] ?? [] ) );
            // 3. Find the difference (Events not entered)
            $this->missed_event_ids = ! empty( $all_possible_events ) ? array_diff( $all_possible_events, $selected_event_ids ) : $missed_event_ids;
            // 4. Find missed teams within selected events
            $this->missed_team_ids = ! empty( $selected_event_ids ) ? $this->identify_missed_teams( $data, $selected_event_ids ) : $missed_team_ids;
            // 5. Get IDs of all events the user actually CHECKED
            $selected_event_ids = array_map( 'absint', (array) ( $data['event'] ?? [] ) );
            // 6. Identify which events actually have team data organised
            $events_with_teams = array_keys( $this->events_entered );
            // 7. The difference is events that were selected but are empty
            $this->empty_event_ids = ! empty( $selected_event_ids ) ? array_values( array_diff( $selected_event_ids, $events_with_teams ) ) : $empty_event_ids;
        } else {
            $this->competition_id       = $competition_id;
            $this->season               = $season;
            $this->club_id              = $club_id;
            $this->comments             = $comments;
            $this->num_courts_available = $num_courts_available;
            $this->acceptance           = $acceptance;
            $this->events_entered       = $events_entered;
            $this->missed_event_ids     = $missed_event_ids;
            $this->missed_team_ids      = $missed_team_ids;
            $this->empty_event_ids      = $empty_event_ids;
            $this->user_id              = $user_id;
            $this->is_admin             = $is_admin;
        }
    }

    /**
     * Parses submitted event and team selections into mapped entry rows.
     *
     * Non-scalar event identifiers are grouped under an `invalid_event` key, while positive numeric event IDs are
     * normalised to integers before each selected team is mapped.
     *
     * @param array<string, mixed> $data Submitted form data containing event selections and team selections.
     *
     * @return array<int|string, array<int, mixed>> Parsed submissions keyed by event ID and team ID.
     * @throws Throwable If mapping a selected team row fails.
     */
    private function parse_submissions( array $data ): array {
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
                $team_id = absint( $team_id );
                // Map the data into a clean object using a helper.
                $result[ $event_id ][ $team_id ] = $this->map_row( $data, (int) $event_id, $team_id );
            }
        }
        return $result;
    }

    /**
     * Maps submitted team event data to a sanitised row object.
     *
     * The captain ID is preserved as an integer when it contains a non-negative numeric string, set to null when absent,
     * or marked as "invalid" when the submitted value is not scalar.
     *
     * @param array<string, mixed> $data Nested submitted form data keyed by field name, event ID, and team ID.
     * @param int                  $e_id Event ID used to locate the submitted values.
     * @param int                  $t_id Team ID used to locate the submitted values.
     *
     * @return stdClass Sanitized row data for the selected event team.
     */
    private function map_row( array $data, int $e_id, int $t_id ): stdClass {
        $row = new stdClass();
        // Internal helper to fetch and sanitise nested POST values.
        $fetch             = function ( $key, $is_int = false ) use ( $data, $e_id, $t_id ) {
            $val = $data[ $key ][ $e_id ][ $t_id ] ?? '';
            $val = wp_unslash( $val );
            return $is_int ? absint( $val ) : sanitize_text_field( $val );
        };
        $row->team_name    = $fetch( 'teamEventTitle' );
        $row->league_id    = $fetch( 'teamEventLeague', true );
        $row->captain_name = $fetch( 'captain' );
        $raw_captain_id    = $data['captainId'][ $e_id ][ $t_id ] ?? null;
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
        $row->email      = sanitize_email( $data['contactemail'][ $e_id ][ $t_id ] ?? '' );
        $row->match_day  = $fetch( 'matchday', true );
        $row->match_time = $fetch( 'matchtime' );
        return $row;
    }

    /**
     * Identifies previously entered teams that were not selected for each selected event.
     *
     * Compares all stored teams for each selected event against the checked submitted teams and returns only
     * events that have one or more unchecked teams.
     *
     * @param array<string, mixed>   $data Submitted event data containing event_teams and teamEvent entries.
     * @param array<int, int|string> $selected_events Event IDs to inspect for missed teams.
     *
     * @return array<int, array<int, int>> Missed team IDs keyed by event ID.
     */
    private function identify_missed_teams( array $data, array $selected_events ): array {
        $missed = [];
        foreach ( $selected_events as $event_id ) {
            // event_teams contains ALL previously entered teams for this event.
            $all_teams_for_event = array_filter( array_map( 'absint', explode( ',', (string) ( $data['event_teams'][ $event_id ] ?? '' ) ) ) );
            // teamEvent contains ONLY checked teams.
            $selected_teams_for_event = array_map( 'absint', (array) ( $data['teamEvent'][ $event_id ] ?? [] ) );
            // Teams that exist for this event but were unchecked.
            $diff = array_diff( $all_teams_for_event, $selected_teams_for_event );
            if ( ! empty( $diff ) ) {
                $missed[ $event_id ] = array_values( $diff );
            }
        }
        return $missed;
    }
}
