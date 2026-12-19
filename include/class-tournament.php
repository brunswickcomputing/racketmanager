<?php
/**
 * Tournament API: tournament class
 *
 * @author Paul Moffat
 * @package RacketManager
 * @subpackage Tournament
 */

namespace Racketmanager;

use stdClass;

/**
 * Class to implement the Tournament object
 */
final class Tournament {

    /**
     * Id
     *
     * @var int
     */
    public int $id;
    /**
     * Tournament name
     *
     * @var string
     */
    public string $name;
    /**
     * Competition id
     *
     * @var int|null
     */
    public ? int $competition_id;
    /**
     * Competition
     *
     * @var object|null
     */
    public null|object $competition;
    /**
     * Tournament season
     *
     * @var string|null
     */
    public ? string $season;
    /**
     * Number of courts available for matches
     *
     * @var int|null
     */
    public ?int $num_courts;
    /**
     * Start time
     *
     * @var string|null
     */
    public ?string $start_time;
    /**
     * Date
     *
     * @var string
     */
    public string $date;
    /**
     * Date display
     *
     * @var string|int|false
     */
    public string|int|false $date_display;
    /**
     * Closing Date
     *
     * @var string
     */
    public string $date_closing;
    /**
     * Closing Date display
     *
     * @var string|false
     */
    public string|false $date_closing_display;
    /**
     * Date withdrawal variable
     *
     * @var string|null
     */
    public ?string $date_withdrawal;
    /**
     * Date withdrawal display
     *
     * @var string|false
     */
    public string|false $date_withdrawal_display;
    /**
     * Date open variable
     *
     * @var string|null
     */
    public ?string $date_open;
    /**
     * Date open display variable
     *
     * @var string|false
     */
    public string|false $date_open_display;
    /**
     * Date start variable
     *
     * @var string|null
     */
    public ?string $date_start;
    /**
     * Date start display variable
     *
     * @var string|false
     */
    public string|false $date_start_display;
    /**
     * Venue
     *
     * @var int|null
     */
    public ? int $venue;
    /**
     * Venue name
     *
     * @var string
     */
    public string $venue_name;
    /**
     * Is tournament active
     *
     * @var boolean
     */
    public bool $is_active;
    /**
     * Order of play
     *
     * @var string|array|null
     */
    public string|array|null $order_of_play = array();
    /**
     * Time increment for finals day matches
     *
     * @var string|null
     */
    public ?string $time_increment;
    /**
     * Competitions variable
     *
     * @var array
     */
    public array $competitions;
    /**
     * Events variable
     *
     * @var array
     */
    public array $events = array();
    /**
     * Players variable
     *
     * @var array
     */
    public array $players = array();
    /**
     * Current phase variable
     *
     * @var string
     */
    public string $current_phase;
    /**
     * Is complete
     *
     * @var boolean
     */
    public bool $is_complete = false;
    /**
     * Is started
     *
     * @var boolean
     */
    public bool $is_started = false;
    /**
     * Is closed
     *
     * @var boolean
     */
    public bool $is_closed = false;
    /**
     * Is withdrawal
     *
     * @var boolean
     */
    public bool $is_withdrawal = false;
    /**
     * Is open
     *
     * @var boolean
     */
    public bool $is_open = false;
    /**
     * Link variable
     *
     * @var string
     */
    public string $link;
    /**
     * Competition code variable
     *
     * @var string|null
     */
    public ?string $competition_code;
    /**
     * Finals variable
     *
     * @var array
     */
    public array $finals;
    /**
     * Grade variable
     *
     * @var string|null
     */
    public ?string $grade;
    /**
     * Fees
     *
     * @var object
     */
    public object $fees;
    /**
     * Entry errors keyed by form field, set when set_player_entry() fails
     *
     * @var array
     */
    public array $entry_errors = array();
    /**
     * Charge object
     *
     * @var object
     */
    public object $charge;
    /**
     * Number of entries
     *
     * @var int|null
     */
    public ?int $num_entries;
    /**
     * Type
     *
     * @var string
     */
    public string $type;
    /**
     * Date end
     *
     * @var string
     */
    public string $date_end;
    /**
     * Matches
     *
     * @var array
     */
    public array $matches;
    /**
     * Payments
     *
     * @var array|null
     */
    public ?array $payments;
    /**
     * Entries
     *
     * @var array
     */
    public array $entries;
    /**
     * Match dates
     *
     * @var array
     */
    public array $match_dates;
    /**
     * Entry link.
     *
     * @var string
     */
    private string $entry_link;
    /**
     * Information.
     *
     * @var string|object|null
     */
    public string|null|object $information = null;
    /**
     * Tournament-specific event selection from the admin form.
     *
     * @var array|null
     */
    public ?array $entry_events = null;
    /**
     * Retrieve tournament instance
     *
     * @param int|string $tournament_id tournament id.
     * @param string $search_term search term - defaults to id.
     * @return object|boolean /boolean
     */
    public static function get_instance(int|string $tournament_id, string $search_term = 'id' ): object|bool {
        global $wpdb;
        if ( ! $tournament_id ) {
            return false;
        }
        switch ( $search_term ) {
            case 'name':
                $search = $wpdb->prepare(
                    '`name` = %s',
                    $tournament_id
                );
                break;
            case 'shortcode':
                $search_terms   = explode( ',', $tournament_id );
                $competition_id = $search_terms[0];
                $season         = $search_terms[1];
                $search         = $wpdb->prepare(
                    '`competition_id` = %d AND `season` = %s',
                    intval( $competition_id ),
                    $season,
                );
                break;
            case 'id':
            default:
                $tournament_id = (int) $tournament_id;
                $search        = $wpdb->prepare(
                    '`id` = %d',
                    $tournament_id
                );
                break;
        }
        $tournament = wp_cache_get( $tournament_id, 'tournaments' );

        if ( ! $tournament ) {
            $tournament = $wpdb->get_row(
                $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                    "SELECT `id`, `name`, `competition_id`, `season`, `venue`, DATE_FORMAT(`date`, '%%Y-%%m-%%d') AS date, DATE_FORMAT(`date_closing`, '%%Y-%%m-%%d') AS `date_closing`, `date_start`, `date_open`, `date_withdrawal`, `grade`, `num_entries`, `numcourts` AS `num_courts`, `starttime` as `start_time`, `timeincrement` AS `time_increment`, `orderofplay` as `order_of_play`, `competition_code`, `information` FROM $wpdb->racketmanager_tournaments WHERE $search"
                )
            ); // db call ok.
            if ( ! $tournament ) {
                return false;
            }
            $tournament = new Tournament( $tournament );
            wp_cache_set( $tournament_id, $tournament, 'tournaments' );
        }

        return $tournament;
    }

    /**
     * Constructor
     *
     * @param object|null $tournament Tournament object.
     */
    public function __construct( ?object $tournament = null ) {
        global $racketmanager, $wp;
        if ( ! is_null( $tournament ) ) {
            if ( isset( $tournament->information ) && is_string( $tournament->information ) ) {
                $tournament->information = json_decode( $tournament->information );
            }
            foreach ( $tournament as $key => $value ) {
                $this->$key = $value;
            }

            if ( ! isset( $this->id ) ) {
                $this->add();
            }
            $dummy_time                    = '0000-00-00';
            $this->link                    = '/tournament/' . seo_url( $this->name ) . '/';
            $this->entry_link              = $racketmanager->site_url . '/entry-form/' . seo_url( $this->name ) . '-tournament/';
            $this->date_display            = ( str_starts_with( $this->date, $dummy_time ) ) ? 'TBC' : mysql2date( $racketmanager->date_format, $this->date );
            $this->date_closing_display    = ( str_starts_with( $this->date_closing, $dummy_time ) ) ? 'N/A' : mysql2date( $racketmanager->date_format, $this->date_closing );
            $this->date_withdrawal_display = ( str_starts_with( $this->date_closing, $dummy_time ) ) ? 'N/A' : mysql2date( $racketmanager->date_format, $this->date_withdrawal );
            $this->date_open_display       = empty( $this->date_open ) ? 'N/A' : mysql2date( $racketmanager->date_format, $this->date_open );
            $this->date_start_display      = empty( $this->date_start ) ? 'N/A' : mysql2date( $racketmanager->date_format, $this->date_start );
            $today                         = gmdate( 'Y-m-d' );
            if ( $today > $this->date ) {
                $this->current_phase = 'end';
                $this->is_complete   = true;
            } else {
                $this->current_phase = '';
                if ( ! empty( $this->date_start ) && $today >= $this->date_start ) {
                    $this->current_phase = 'start';
                    $this->is_started    = true;
                } elseif ( ! empty( $this->date_withdrawal ) && $today > $this->date_withdrawal ) {
                    $this->current_phase = 'withdraw';
                    $this->is_withdrawal = true;
                } elseif ( ! empty( $this->date_closing ) && $today > $this->date_closing ) {
                    $this->current_phase = 'close';
                    $this->is_closed     = true;
                } elseif ( ! empty( $this->date_open ) && $today >= $this->date_open ) {
                    $this->current_phase = 'open';
                    $this->is_open       = true;
                }
            }
            if ( empty( $this->venue ) ) {
                $this->venue      = null;
                $this->venue_name = 'TBC';
            } else {
                $this->venue_name = get_club( $tournament->venue )->shortcode;
            }
            if ( isset( $this->date_closing ) && $this->date_closing <= gmdate( 'Y-m-d' ) ) {
                $this->is_active = true;
            } else {
                $this->is_active = false;
            }
            $this->order_of_play = (array) maybe_unserialize( $this->order_of_play );
            if ( $this->competition_id ) {
                $this->competition = get_competition( $this->competition_id );
            }
            $finals     = array();
            $max_rounds = 6;
            $r          = $max_rounds;
            for ( $round = 1; $round <= $max_rounds; ++$round ) {
                $num_teams      = pow( 2, $round );
                $num_matches    = $num_teams / 2;
                $key            = Util::get_final_key( $num_teams );
                $name           = Util::get_final_name( $key );
                $finals[ $key ] = array(
                    'key'         => $key,
                    'name'        => $name,
                    'num_matches' => $num_matches,
                    'num_teams'   => $num_teams,
                    'round'       => $r,
                );
                --$r;
            }
            $this->finals = $finals;
            $wp->set_query_var( 'season', $this->season );
            $charge_key = $this->competition_id . '_' . $this->season;
            $charge     = get_charge( $charge_key );
            if ( $charge ) {
                $this->charge = $charge;
            }
        }
    }

    /**
     * Add tournament
     */
    private function add(): void {
        global $wpdb;
        $wpdb->query( //phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->prepare(
                "INSERT INTO $wpdb->racketmanager_tournaments (`name`, `competition_id`, `season`, `venue`, `date_open`, `date_closing`, `date_withdrawal`, `date_start`, `date`, `competition_code`, `grade`, `num_entries` ) VALUES (%s, %s, %d, %d, %s, %s, %s, %s, %s, %s, %s, %d )",
                $this->name,
                $this->competition_id,
                $this->season,
                $this->venue,
                $this->date_open,
                $this->date_closing,
                $this->date_withdrawal,
                $this->date_start,
                $this->date,
                $this->competition_code,
                $this->grade,
                $this->num_entries,
            )
        );
        $this->id            = $wpdb->insert_id;
        $this->order_of_play = '';
    }

    /**
     * Update tournament
     *
     * @param object $updated updated tournament values.
     *
     * @return bool
     */
    public function update( object $updated ): bool {
        global $wpdb;
        $updates = false;
        if ( isset( $updated->entry_events ) ) {
            if ( $this->set_entry_events( $updated->entry_events ) ) {
                $updates = true;
            }
        }
        if ( $this->name !== $updated->name ) {
            $updates    = true;
            $this->name = $updated->name;
        }
        if ( $this->competition_id !== $updated->competition_id ) {
            $updates              = true;
            $this->competition_id = $updated->competition_id;
        }
        if ( $this->season !== $updated->season ) {
            $updates      = true;
            $this->season = $updated->season;
        }
        if ( $this->venue !== $updated->venue ) {
            $updates     = true;
            $this->venue = $updated->venue;
        }
        if ( $this->date_open !== $updated->date_open ) {
            $updates         = true;
            $this->date_open = $updated->date_open;
        }
        if ( $this->date_closing !== $updated->date_closing ) {
            $updates            = true;
            $this->date_closing = $updated->date_closing;
        }
        if ( $this->date_withdrawal !== $updated->date_withdrawal ) {
            $updates               = true;
            $this->date_withdrawal = $updated->date_withdrawal;
        }
        if ( $this->date_start !== $updated->date_start ) {
            $updates          = true;
            $this->date_start = $updated->date_start;
        }
        if ( $this->date !== $updated->date ) {
            $updates    = true;
            $this->date = $updated->date;
        }
        if ( $this->competition_code !== $updated->competition_code ) {
            $updates                = true;
            $this->competition_code = $updated->competition_code;
        }
        if ( $this->grade !== $updated->grade ) {
            $updates     = true;
            $this->grade = $updated->grade;
        }
        if ( $this->num_entries !== $updated->num_entries ) {
            $updates           = true;
            $this->num_entries = $updated->num_entries;
        }
        if ( $updates ) {
            $wpdb->query( //phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching
                $wpdb->prepare(
                    "UPDATE $wpdb->racketmanager_tournaments SET `name` = %s, `competition_id` = %d, `season` = %s, `venue` = %d, `date_open` = %s, `date_closing` = %s, `date_withdrawal` = %s, `date_start` = %s, `date` = %s, `competition_code` = %s, `grade` = %s, `num_entries` = %d WHERE `id` = %d",
                    $this->name,
                    $this->competition_id,
                    $this->season,
                    $this->venue,
                    $this->date_open,
                    $this->date_closing,
                    $this->date_withdrawal,
                    $this->date_start,
                    $this->date,
                    $this->competition_code,
                    $this->grade,
                    $this->num_entries,
                    $this->id
                )
            );
            wp_cache_set( $this->id, $this, 'tournaments' );
        }
        $charge_updates = $this->update_charges( $updated->fees );
        if ( $charge_updates ) {
            $updates = true;
        }
        return $updates;
    }

    /**
     * Resolve and return tournament competition object safely.
     *
     * @return Competition|null
     */
    public function get_competition_object(): ?Competition {
        if ( ! isset( $this->competition ) || ! $this->competition ) {
            if ( isset( $this->competition_id ) && $this->competition_id ) {
                $this->competition = get_competition( $this->competition_id );
            }
        }
        return ( isset( $this->competition ) && $this->competition instanceof Competition ) ? $this->competition : null;
    }

    /**
     * Get allowlisted event IDs for this tournament.
     *
     * @param bool $for_entry Whether resolving for entry validation (explicit [] denies all) vs frontend viewing (empty/unset allows all).
     * @return array|null Null means unrestricted (all season events allowed), array of int IDs means restricted list.
     */
    public function get_allowlist_event_ids( bool $for_entry = false ): ?array {
        if ( empty( $this->season ) ) {
            return array();
        }
        $information = $this->information;
        if ( is_string( $information ) ) {
            $information = json_decode( $information );
        }
        $entry_events = ( is_object( $information ) && property_exists( $information, 'entry_events' ) )
            ? $information->entry_events
            : null;

        if ( $for_entry ) {
            // Entry validation: null/unset means all season events; explicit [] means closed/none
            if ( ! is_object( $information ) || ! property_exists( $information, 'entry_events' ) || is_null( $entry_events ) ) {
                return null;
            }
            return is_array( $entry_events ) ? array_map( 'intval', $entry_events ) : array();
        }

        // Frontend viewing: null/unset or empty [] means all season events allowed
        if ( empty( $entry_events ) || ! is_array( $entry_events ) ) {
            return null;
        }

        return array_map( 'intval', $entry_events );
    }

    /**
     * Get events available for entry in this tournament.
     * Used for entry forms and entry submission validation.
     * An explicitly empty entry_events list [] denies all entry.
     *
     * @return array
     */
    public function get_entry_events(): array {
        $competition = $this->get_competition_object();
        if ( ! $competition || empty( $this->season ) ) {
            return array();
        }
        $allowed_ids = $this->get_allowlist_event_ids( true );
        $events      = $competition->get_events( array( 'season' => $this->season ) );
        if ( null === $allowed_ids ) {
            return array_values( $events );
        }

        foreach ( $events as $index => $event ) {
            if ( ! in_array( (int) $event->id, $allowed_ids, true ) ) {
                unset( $events[ $index ] );
            }
        }
        return array_values( $events );
    }

    /**
     * Get frontend active/allowlisted events for this tournament.
     * Unset or empty allowlist displays all competition season events.
     *
     * @return array
     */
    public function get_frontend_events(): array {
        return $this->get_events( false, true );
    }

    /**
     * Check if an event is allowed in this tournament.
     *
     * @param int|string|object $event Event ID, event name/slug, or Event object.
     * @param bool              $for_entry Whether checking for entry submission (where [] denies all) vs frontend viewing (where [] allows all).
     * @return bool
     */
    public function is_event_allowed( int|string|object $event, bool $for_entry = false ): bool {
        $competition = $this->get_competition_object();
        if ( ! $competition || empty( $this->season ) ) {
            return false;
        }

        $event_obj = $competition->resolve_event( $event, $this->season );
        if ( ! $event_obj ) {
            return false;
        }

        $allowed_ids = $this->get_allowlist_event_ids( $for_entry );
        if ( null === $allowed_ids ) {
            return true;
        }

        return in_array( (int) $event_obj->id, $allowed_ids, true );
    }

    /**
     * Save the tournament-specific entry event selection.
     *
     * @param array $event_ids selected event IDs.
     * @return bool
     */
    public function set_entry_events( array $event_ids ): bool {
        $information = $this->information;
        if ( is_string( $information ) ) {
            $information = json_decode( $information );
        }
        $information = is_object( $information ) ? clone $information : new stdClass();
        $information->entry_events = array_values( array_unique( array_map( 'intval', $event_ids ) ) );
        return $this->set_information( $information );
    }

    /**
     * Function to update tournament fees
     *
     * @param object $fees tournament fees.
     *
     * @return bool
     */
    private function update_charges( object $fees ): bool {
        $updates       = false;
        $charge_create = false;
        $charge_update = false;
        if ( isset( $this->charge ) ) {
            if ( floatval( $this->charge->fee_competition ) !== $fees->competition ) {
                $this->charge->set_club_fee( $fees->competition );
                $this->fees->competition = $fees->competition;
                $charge_update = true;
            }
            if ( floatval( $this->charge->fee_event ) !== $fees->event ) {
                $this->charge->set_team_fee( $fees->event );
                $this->fees->event = $fees->event;
                $charge_update = true;
            }
        } elseif ( ! empty( $fees->competition ) || ! empty( $fees->event ) ) {
            $charge_create = true;
        }
        if ( $charge_update ) {
            $updates = true;
        }
        if ( $charge_create ) {
            $updates                 = true;
            $charge                  = new stdClass();
            $charge->competition_id  = $this->competition_id;
            $charge->season          = $this->season;
            $charge->date            = $this->date_start;
            $charge->fee_competition = $fees->competition;
            $charge->fee_event       = $fees->event;
            $this->charge            = new Charges( $charge );
            $this->fees->competition = $fees->competition;
            $this->fees->event       = $fees->event;
        }
        return $updates;
    }
    /**
     * Update tournament plan
     *
     * @param string $start_time start time.
     * @param int    $num_courts number of courts.
     * @param string $time_increment time increment for matches.
     * @return boolean updates performed
     */
    public function update_plan( string $start_time, int $num_courts, string $time_increment ): bool {
        global $wpdb;

        $update = false;
        if ( $start_time !== $this->start_time || $num_courts !== $this->num_courts || $time_increment !== $this->time_increment ) {
            $this->start_time      = $start_time;
            $this->num_courts     = $num_courts;
            $this->time_increment = $time_increment;
            $wpdb->query( //phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching
                $wpdb->prepare(
                    "UPDATE $wpdb->racketmanager_tournaments SET `starttime` = %s, `numcourts` = %d, `timeincrement` = %s WHERE `id` = %d",
                    $start_time,
                    $num_courts,
                    $time_increment,
                    $this->id
                )
            );
            wp_cache_set( $this->id, $this, 'tournaments' );
            $update = true;
        }
        return $update;
    }

    /**
     * Update tournament plan
     *
     * @param array $courts number of courts available.
     * @param array $start_times start times of matches.
     * @param array $matches matches.
     * @param array $match_times match times.
     * @return boolean updates performed
     */
    public function save_plan(array $courts, array $start_times, array $matches, array $match_times ): bool {
        global $wpdb;
        $order_of_play = array();
        $num_courts    = count( $courts );
        for ( $i = 0; $i < $num_courts; $i++ ) {
            $order_of_play[ $i ]['court']      = $courts[ $i ];
            $order_of_play[ $i ]['start_time'] = $start_times[ $i ];
            $order_of_play[ $i ]['matches']    = $matches[ $i ];
            $num_matches                       = count( $matches[ $i ] );
            for ( $m = 0; $m < $num_matches; $m++ ) {
                $match_id = trim( $matches[ $i ][ $m ] );
                if ( ! empty( $match_id ) ) {
                    $time  = strtotime( $start_times[ $i ] ) + $match_times[ $i ][ $m ];
                    $match = get_match( $match_id );
                    if ( $match ) {
                        $month    = str_pad( $match->month, 2, '0', STR_PAD_LEFT );
                        $day      = str_pad( $match->day, 2, '0', STR_PAD_LEFT );
                        $date     = $match->year . '-' . $month . '-' . $day . ' ' . gmdate( 'H:i', $time );
                        $location = $courts[ $i ];
                        if ( $date !== $match->date || $location !== $match->location ) {
                            $match->set_match_date_in_db( $date );
                            $match->set_location( $location );
                        }
                    }
                }
            }
        }
        if ( $order_of_play !== $this->order_of_play ) {
            $this->order_of_play = $order_of_play;
            $order_of_play       = maybe_serialize( $order_of_play );
            $wpdb->query( //phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching
                $wpdb->prepare(
                    "UPDATE $wpdb->racketmanager_tournaments SET `orderofplay` = %s WHERE `id` = %d",
                    $order_of_play,
                    $this->id
                )
            );
            wp_cache_set( $this->id, $this, 'tournaments' );
            return true;
        } else {
            return false;
        }
    }
    /**
     * Reset tournament plan
     *
     * @return boolean updates performed
     */
    public function reset_plan(): bool {
        global $wpdb, $racketmanager;

        $updates       = false;
        $order_of_play = array();
        $final_matches = $racketmanager->get_matches(
            array(
                'season'         => $this->season,
                'final'          => 'final',
                'competition_id' => $this->competition_id,
            )
        );

        foreach ( $final_matches as $match ) {
            $month    = str_pad( $match->month, 2, '0', STR_PAD_LEFT );
            $day      = str_pad( $match->day, 2, '0', STR_PAD_LEFT );
            $date     = $match->year . '-' . $month . '-' . $day . ' 00:00';
            $location = '';
            if ( $date !== $match->date || $location !== $match->location ) {
                $match->set_match_date_in_db( $date );
                $match->set_location( $location );
                $updates = true;
            }
        }
        if ( $order_of_play !== $this->order_of_play ) {
            $this->order_of_play = $order_of_play;
            $order_of_play     = maybe_serialize( $order_of_play );
            $wpdb->query( //phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching
                $wpdb->prepare(
                    "UPDATE $wpdb->racketmanager_tournaments SET `orderofplay` = %s WHERE `id` = %d",
                    $order_of_play,
                    $this->id
                )
            );
            wp_cache_set( $this->id, $this, 'tournaments' );
            $updates = true;
        }
        return $updates;
    }
    /**
     * Delete tournament
     */
    public function delete(): bool {
        global $wpdb;
        $schedule_name = 'rm_calculate_tournament_ratings';
        $schedule_args = array( $this->id );
        Util::clear_scheduled_event( $schedule_name, $schedule_args );
        $schedule_name = 'rm_notify_tournament_entry_open';
        Util::clear_scheduled_event( $schedule_name, $schedule_args );
        $schedule_name = 'rm_notify_tournament_entry_reminder';
        Util::clear_scheduled_event( $schedule_name, $schedule_args );
        $schedule_name = 'rm_notify_tournament_entry_pending';
        Util::clear_scheduled_event( $schedule_name, $schedule_args );
        $schedule_name = 'rm_notify_tournament_entry_unpaid';
        Util::clear_scheduled_event( $schedule_name, $schedule_args );
        $schedule_name = 'rm_notify_tournament_finalists';
        Util::clear_scheduled_event( $schedule_name, $schedule_args );
        if ( isset( $this->charge ) ) {
            $this->charge->delete();
        }
        $wpdb->query( //phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->prepare(
                "DELETE FROM $wpdb->racketmanager_tournaments WHERE `id` = %d",
                $this->id
            )
        );
        wp_cache_delete( $this->id, 'tournaments' );
        return true;
    }
    /**
     * Get events function
     *
     * @param false|string $name         name of event (optional).
     * @param bool         $allowed_only whether to restrict to tournament allowlisted events.
     * @return array|object
     */
    public function get_events( false|string $name = false, bool $allowed_only = false ): object|array {
        $competition = $this->get_competition_object();
        if ( ! $competition || empty( $this->season ) ) {
            return array();
        }

        $event_args           = array();
        $event_args['season'] = $this->season;
        $events               = $competition->get_events( $event_args );
        $this->events         = array();

        $allowed_event_ids = $allowed_only ? $this->get_allowlist_event_ids( false ) : null;

        foreach ( $events as $event ) {
            $event = get_event( $event );
            if ( $allowed_only && null !== $allowed_event_ids && ! in_array( (int) $event->id, $allowed_event_ids, true ) ) {
                continue;
            }
            if ( $name ) {
                $clean_name = str_replace( '-', ' ', $name );
                if (
                    $event->name === ucwords( $name ) ||
                    strcasecmp( $event->name, $name ) === 0 ||
                    strcasecmp( $event->name, $clean_name ) === 0 ||
                    sanitize_title( $event->name ) === sanitize_title( $name )
                ) {
                    return $event;
                }
            } else {
                $event->team_count   = $event->get_teams(
                    array(
                        'season' => $this->season,
                        'count'  => true,
                    )
                );
                $event->player_count = $event->get_players(
                    array(
                        'season' => $this->season,
                        'count'  => true,
                    )
                );
                $this->events[]      = $event;
            }
        }
        return $this->events;
    }
    /**
     * Get players function
     *
     * @param array $args optional arguments.
     * @return array|int
     */
    public function get_players(array $args = array() ): array|int {
        global $wpdb;

        $defaults = array(
            'orderby' => array(),
            'count'   => false,
            'player'  => false,
            'active'  => false,
            'pending' => false,
            'round'   => false,
        );
        $args     = array_merge( $defaults, $args );
        $orderby  = $args['orderby'];
        $count    = $args['count'];
        $player   = $args['player'];
        $active   = $args['active'];
        $pending  = $args['pending'];
        $round    = $args['round'];

        if ( $count ) {
            $sql = 'SELECT COUNT(distinct(`player_id`))';
        } else {
            $sql = 'SELECT DISTINCT `player_id`';
        }
        $sql          .= " FROM $wpdb->racketmanager_team_players tp, $wpdb->racketmanager_table t, $wpdb->racketmanager l, $wpdb->racketmanager_events e  WHERE tp.`team_id` = t.`team_id` AND t.`league_id` = l.`id` AND l.`event_id` = e.`id` AND e.`competition_id` = %d AND t.`season` = %d";
        $search_terms  = array();
        $search_args   = array();
        $search_args[] = $this->competition_id;
        $search_args[] = $this->season;
        if ( $player ) {
            $search_terms[] = 'tp.`player_id` = %d';
            $search_args[]  = $player;
        }
        if ( $active ) {
            $search_terms[] = "( t.team_id in (SELECT `home_team` FROM $wpdb->racketmanager_matches m WHERE t.league_id = m.league_id AND t.season = m.season AND m.winner_id = 0) or t.team_id in (SELECT `away_team` FROM $wpdb->racketmanager_matches m WHERE t.league_id = m.league_id AND t.season = m.season AND m.winner_id = 0) )";
        }
        if ( $pending ) {
            $search_terms[] = "`player_id` in (SELECT `player_id` FROM $wpdb->racketmanager_tournament_entries WHERE `tournament_id` = %d AND `status` = 0) ";
            $search_args[]  = $this->id;
        }
        if ( $round ) {
            $search_terms[] = "( t.team_id in (SELECT `home_team` FROM $wpdb->racketmanager_matches m WHERE t.league_id = m.league_id AND t.season = m.season AND m.final = %s) or t.team_id in (SELECT `away_team` FROM $wpdb->racketmanager_matches m WHERE t.league_id = m.league_id AND t.season = m.season AND m.final = %s) )";
            $search_args[]  = $round;
            $search_args[]  = $round;
        }
        $sql .= Util::search_string( $search_terms );
        if ( $count ) {
            $sql = $wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
                $sql,
                $search_args,
            );
            $num_players = wp_cache_get( md5( $sql ), 'tournament_players' );
            if ( ! $num_players ) {
                $num_players = $wpdb->get_var(
                // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
                    $sql
                ); // db call ok.
                wp_cache_set( md5( $sql ), $num_players, 'tournament_players' );
            }
            return $num_players;
        }
        $sql .= Util::order_by_string( $orderby );
        $sql  = $wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            $sql,
            $search_args,
        );
        $players = wp_cache_get( md5( $sql ), 'tournament_players' );
        if ( ! $players ) {
            $players = $wpdb->get_results(
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
                $sql
            ); // db call ok.
            wp_cache_set( md5( $sql ), $players, 'tournament_players' );
        }
        $i = 0;
        foreach ( $players as $player ) {
            $player = get_player( $player->player_id );
            if ( $player ) {
                $players[ $i ] = $player;
            }
            ++$i;
        }
        $this->players = $players;
        return $this->players;
    }
    /**
     * Get Tournament Entries function
     *
     * @param array $args optional arguments.
     * @return array|int
     */
    public function get_entries(array $args = array() ): array|int {
        global $wpdb;

        $defaults = array(
            'orderby' => array(),
            'count'   => false,
            'status'  => false,
        );
        $args     = array_merge( $defaults, $args );
        $orderby  = $args['orderby'];
        $count    = $args['count'];
        $status   = $args['status'];
        if ( $count ) {
            $sql = 'SELECT COUNT(*)';
        } else {
            $sql = 'SELECT `id`, `player_id`, `status`, `club_id`';
        }
        $sql          .= " FROM $wpdb->racketmanager_tournament_entries WHERE `tournament_id` = %d";
        $search_terms  = array();
        $search_args   = array();
        $search_args[] = $this->id;
        if ( $status ) {
            if ( 'active' === $status ) {
                $search_terms[] = '`status` != 3';
            } elseif ( 'pending' === $status ) {
                $search_terms[] = '`status` = 0';
            } elseif ( 'unpaid' === $status ) {
                if ( ! empty( $this->charge ) ) {
                    $search_terms[] = '`status` = 2';
                    $search_terms[] = "`player_id` IN (SELECT `player_id` FROM $wpdb->racketmanager_invoices WHERE `charge_id` = %d AND `status` != 'paid' AND `amount` > 0)";
                    $search_args[]  = $this->charge->id;
                } else {
                    $search_terms[] = '`status` = 99';
                }
            } elseif ( 'refund' === $status ) {
                if ( ! empty( $this->charge ) ) {
                    $search_terms[] = '`status` IN (2, 3)';
                    $search_terms[] = "`player_id` IN (SELECT `player_id` FROM $wpdb->racketmanager_invoices WHERE `charge_id` = %d AND `status` != 'paid' AND `amount` < 0)";
                    $search_args[]  = $this->charge->id;
                } else {
                    $search_terms[] = '`status` = 99';
                }
            } elseif ( 'confirmed' === $status ) {
                $search_terms[] = '`status` = 2';
                if ( ! empty( $this->charge ) ) {
                    $search_terms[] = "`player_id` NOT IN (SELECT `player_id` FROM $wpdb->racketmanager_invoices WHERE `charge_id` = %d AND `status` != 'paid')";
                    $search_args[]  = $this->charge->id;
                }
            } elseif ( 'withdrawn' === $status ) {
                $search_terms[] = '`status` = 3';
            }
        }
        $sql .= Util::search_string( $search_terms );
        if ( $count ) {
            $sql = $wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
                $sql,
                $search_args,
            );
            $num_players = wp_cache_get( md5( $sql ), 'tournament_entries' );
            if ( ! $num_players ) {
                $num_players = $wpdb->get_var(
                // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
                    $sql
                ); // db call ok.
                wp_cache_set( md5( $sql ), $num_players, 'tournament_entries' );
            }
            return $num_players;
        }
        $sql .= Util::order_by_string( $orderby );
        $sql  = $wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            $sql,
            $search_args,
        );
        $tournament_entries = wp_cache_get( md5( $sql ), 'tournament_entries' );
        if ( ! $tournament_entries ) {
            $tournament_entries = $wpdb->get_results(
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
                $sql
            ); // db call ok.
            wp_cache_set( md5( $sql ), $tournament_entries, 'tournament_entries' );
        }
        $i = 0;
        foreach ( $tournament_entries as $tournament_entry ) {
            $player = get_player( $tournament_entry->player_id );
            if ( $player ) {
                $player->status   = $tournament_entry->status;
                $player->entry_id = $tournament_entry->id;
                $player->club     = null;
                if ( $tournament_entry->club_id ) {
                    $club = get_club( $tournament_entry->club_id );
                    if ( $club ) {
                        $player->club = $club;
                    }
                }
                $tournament_entries[ $i ] = $player;
            }
            ++$i;
        }
        return $tournament_entries;
    }
    /**
     * Schedule tournament ratings setting function
     *
     * @return void
     */
    public function schedule_tournament_ratings(): void {
        global $racketmanager;
        $date_schedule  = Util::amend_date( $this->date_closing, 1 );
        $schedule_date  = strtotime( $date_schedule );
        $day            = intval( gmdate( 'd', $schedule_date ) );
        $month          = intval( gmdate( 'm', $schedule_date ) );
        $year           = intval( gmdate( 'Y', $schedule_date ) );
        $schedule_start = mktime( 00, 00, 01, $month, $day, $year );
        $schedule_name  = 'rm_calculate_tournament_ratings';
        $schedule_args  = array( $this->id );
        Util::clear_scheduled_event( $schedule_name, $schedule_args );
        $success = wp_schedule_single_event( $schedule_start, $schedule_name, $schedule_args );
        if ( ! $success ) {
            $racketmanager->set_message( __( 'Error scheduling tournament ratings calculation', 'racketmanager' ), true );
        }
    }
    /**
     * Get unique match dates function
     *
     * @return array
     */
    public function get_match_dates(): array {
        global $wpdb;
        return $wpdb->get_results( //phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->prepare(
                "SELECT distinct DATE_FORMAT(m.`date`, %s) AS `date` FROM $wpdb->racketmanager_matches AS m, $wpdb->racketmanager AS l, $wpdb->racketmanager_events e WHERE m.`league_id` = l.`id` AND l.`event_id` = e.`id` AND e.`competition_id` = %d AND m.`season` = %d ORDER BY 1 ",
                '%Y-%m-%d',
                $this->competition_id,
                $this->season,
            )
        );
    }
    /**
     * Schedule tournament activities function
     *
     * @return void
     */
    public function schedule_activities(): void {
        if ( ! $this->is_closed && ! $this->is_active ) {
            $this->schedule_tournament_ratings();
            $this->schedule_emails();
        }
    }
    /**
     * Schedule tournament emails function
     *
     * @return void
     */
    private function schedule_emails(): void {
        $schedule_args = array( $this->id );
        if ( ! empty( $this->date_open ) ) {
            $schedule_date   = strtotime( $this->date_open );
            $day             = intval( gmdate( 'd', $schedule_date ) );
            $month           = intval( gmdate( 'm', $schedule_date ) );
            $year            = intval( gmdate( 'Y', $schedule_date ) );
            $schedule_start  = mktime( 00, 00, 01, $month, $day, $year );
            $schedule_name   = 'rm_notify_tournament_entry_open';
            Util::clear_scheduled_event( $schedule_name, $schedule_args );
            $success = wp_schedule_single_event( $schedule_start, $schedule_name, $schedule_args );
            if ( ! $success ) {
                error_log( __( 'Error scheduling tournament open emails', 'racketmanager' ) ); //phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            }
        }
        if ( ! empty( $this->date_closing ) ) {
            $chase_date     = Util::amend_date( $this->date_closing, 7, '-' );
            $day            = substr( $chase_date, 8, 2 );
            $month          = substr( $chase_date, 5, 2 );
            $year           = substr( $chase_date, 0, 4 );
            $schedule_start = mktime( 00, 00, 01, $month, $day, $year );
            $schedule_name  = 'rm_notify_tournament_entry_reminder';
            Util::clear_scheduled_event( $schedule_name, $schedule_args );
            $success = wp_schedule_single_event( $schedule_start, $schedule_name, $schedule_args );
            if ( ! $success ) {
                error_log( __( 'Error scheduling tournament reminder emails', 'racketmanager' ) ); //phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            }

            $close_date     = Util::amend_date( $this->date_closing, 1 );
            $day            = substr( $close_date, 8, 2 );
            $month          = substr( $close_date, 5, 2 );
            $year           = substr( $close_date, 0, 4 );
            $schedule_start = mktime( 00, 00, 01, $month, $day, $year );

            $schedule_name = 'rm_notify_tournament_entry_pending';
            Util::clear_scheduled_event( $schedule_name, $schedule_args );
            $success = wp_schedule_single_event( $schedule_start, $schedule_name, $schedule_args );
            if ( ! $success ) {
                error_log( __( 'Error scheduling tournament pending entry emails', 'racketmanager' ) ); //phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            }

            $schedule_name = 'rm_notify_tournament_entry_unpaid';
            Util::clear_scheduled_event( $schedule_name, $schedule_args );
            $success = wp_schedule_single_event( $schedule_start, $schedule_name, $schedule_args );
            if ( ! $success ) {
                error_log( __( 'Error scheduling tournament unpaid entry emails', 'racketmanager' ) ); //phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            }
        }
        if ( ! empty( $this->date ) ) {
            $finalists_date = Util::amend_date( $this->date, 5, '-' );
            $day            = substr( $finalists_date, 8, 2 );
            $month          = substr( $finalists_date, 5, 2 );
            $year           = substr( $finalists_date, 0, 4 );
            $schedule_start = mktime( 00, 00, 01, $month, $day, $year );
            $schedule_name  = 'rm_notify_tournament_finalists';
            Util::clear_scheduled_event( $schedule_name, $schedule_args );
            $success = wp_schedule_single_event( $schedule_start, $schedule_name, $schedule_args );
            if ( ! $success ) {
                error_log( __( 'Error scheduling tournament finalists emails', 'racketmanager' ) ); //phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            }
        }
    }
    /**
     * Notify clubs entries open
     *
     * @return object notification status
     */
    public function notify_entry_open(): object {
        global $racketmanager;
        $return           = new stdClass();
        $msg              = array();
        $url              = $this->entry_link;
        $competition_name = $this->name . ' ' . __( 'Tournament', 'racketmanager' );
        if ( empty( $return->error ) ) {
            $clubs = $racketmanager->get_clubs(
                array(
                    'type' => 'affiliated',
                )
            );
            $player_args            = array();
            $player_args['limit']   = 2;
            $player_args['entered'] = true;
            $players                = $this->get_player_list( $player_args );

            $headers    = array();
            $from_email = $racketmanager->get_confirmation_email( 'tournament' );
            if ( $from_email ) {
                $message_sent      = false;
                $headers[]         = RACKETMANAGER_FROM_EMAIL . 'Tournament Secretary <' . $from_email . '>';
                $headers[]         = RACKETMANAGER_CC_EMAIL . 'Tournament Secretary <' . $from_email . '>';
                $organisation_name = $racketmanager->site_name;
                $account_link      = '<a href="' . $racketmanager->site_url . '/member-account/" style="text-decoration: none; color: #006800;">' . __( 'link', 'racketmanager' ) . '</a>';
                $email_subject     = $racketmanager->site_name . ' - ' . ucwords( $competition_name ) . ' ' . __( 'Entry Open', 'racketmanager' );
                foreach ( $players as $player ) {
                    $email_to      = $player->display_name . ' <' . $player->email . '>';
                    $action_url    = $url;
                    $email_message = $racketmanager->shortcodes->load_template(
                        'tournament-entry-open',
                        array(
                            'email_subject' => $email_subject,
                            'from_email'    => $from_email,
                            'action_url'    => $action_url,
                            'organisation'  => $organisation_name,
                            'tournament'    => $this,
                            'addressee'     => $player->display_name,
                            'type'          => 'player',
                            'account_link'  => $account_link,
                        ),
                        'email'
                    );
                    wp_mail( $email_to, $email_subject, $email_message, $headers );
                    $message_sent = true;
                }
                $base_subject = $email_subject;
                foreach ( $clubs as $club ) {
                    $email_subject = $base_subject . ' - ' . $club->name;
                    $email_to      = $club->match_secretary_name . ' <' . $club->match_secretary_email . '>';
                    $action_url    = $url . seo_url( $club->shortcode ) . '/';
                    $email_message = $racketmanager->shortcodes->load_template(
                        'tournament-entry-open',
                        array(
                            'email_subject' => $email_subject,
                            'from_email'    => $from_email,
                            'action_url'    => $action_url,
                            'organisation'  => $organisation_name,
                            'tournament'    => $this,
                            'addressee'     => $club->match_secretary_name,
                            'type'          => 'club',
                        ),
                        'email'
                    );
                    wp_mail( $email_to, $email_subject, $email_message, $headers );
                    $message_sent = true;
                }
                if ( $message_sent ) {
                    $return->msg = __( 'Players notified', 'racketmanager' );
                } else {
                    $return->error = true;
                    $msg[]         = __( 'No notification', 'racketmanager' );
                }
            } else {
                $return->error = true;
                $msg[]         = __( 'No secretary email', 'racketmanager' );
            }
        }
        if ( ! empty( $return->error ) ) {
            $return->msg = __( 'Notification error', 'racketmanager' );
            foreach ( $msg as $error ) {
                $return->msg .= '<br>' . $error;
            }
        }
        return $return;
    }
    /**
     * Notify previous entrants entries open reminder
     *
     * @return object notification status
     */
    public function notify_entry_reminder(): object {
        global $racketmanager;
        $return           = new stdClass();
        $msg              = array();
        $url              = $this->entry_link;
        $competition_name = $this->name . ' ' . __( 'Tournament', 'racketmanager' );
        $date_closing     = date_create( $this->date_closing );
        $now              = date_create();
        $remaining_time   = date_diff( $now, $date_closing );
        $days_remaining   = $remaining_time->days;
        $args             = array();
        $args['limit']    = 2;
        $args['entered']  = false;
        $players          = $this->get_player_list( $args );
        if ( $players ) {
            $headers    = array();
            $from_email = $racketmanager->get_confirmation_email( 'tournament' );
            if ( $from_email ) {
                $message_sent      = false;
                $headers[]         = RACKETMANAGER_FROM_EMAIL . 'Tournament Secretary <' . $from_email . '>';
                $headers[]         = RACKETMANAGER_CC_EMAIL . 'Tournament Secretary <' . $from_email . '>';
                $organisation_name = $racketmanager->site_name;
                $account_link      = '<a href="' . $racketmanager->site_url . '/member-account/" style="text-decoration: none; color: #006800;">' . __( 'link', 'racketmanager' ) . '</a>';
                foreach ( $players as $player ) {
                    $email_subject = $racketmanager->site_name . ' - ' . ucwords( $competition_name ) . ' ' . __( 'Entry Open', 'racketmanager' ) . ' - ' . __( 'Reminder', 'racketmanager' );
                    $email_to      = $player->display_name . ' <' . $player->email . '>';
                    $action_url    = $url;
                    $email_message = $racketmanager->shortcodes->load_template(
                        'tournament-entry-open',
                        array(
                            'email_subject'  => $email_subject,
                            'from_email'     => $from_email,
                            'action_url'     => $action_url,
                            'organisation'   => $organisation_name,
                            'tournament'     => $this,
                            'addressee'      => $player->display_name,
                            'days_remaining' => $days_remaining,
                            'type'           => 'reminder',
                            'account_link'   => $account_link,
                        ),
                        'email'
                    );
                    wp_mail( $email_to, $email_subject, $email_message, $headers );
                    $message_sent = true;
                }
                if ( $message_sent ) {
                    $return->msg = __( 'Players notified', 'racketmanager' );
                } else {
                    $return->error = true;
                    $msg[]         = __( 'No notification', 'racketmanager' );
                }
            } else {
                $return->error = true;
                $msg[]         = __( 'No secretary email', 'racketmanager' );
            }
        }
        if ( ! empty( $return->error ) ) {
            $return->msg = __( 'Notification error', 'racketmanager' );
            foreach ( $msg as $error ) {
                $return->msg .= '<br>' . $error;
            }
        }
        return $return;
    }
    /**
     * Get partners for a player in this tournament
     *
     * @param int $player_id player id.
     *
     * @return array array of Player objects
     */
    public function get_player_partners( int $player_id ): array {
        global $wpdb;
        $partners = array();
        if ( ! empty( $this->competition_id ) && ! empty( $this->season ) ) {
            $sql = "SELECT DISTINCT tp2.`player_id`
                FROM $wpdb->racketmanager_team_players tp1
                JOIN $wpdb->racketmanager_team_players tp2 ON tp1.`team_id` = tp2.`team_id` AND tp2.`player_id` != tp1.`player_id`
                JOIN $wpdb->racketmanager_table t ON t.`team_id` = tp1.`team_id`
                JOIN $wpdb->racketmanager l ON l.`id` = t.`league_id`
                JOIN $wpdb->racketmanager_events e ON e.`id` = l.`event_id`
                WHERE tp1.`player_id` = %d AND e.`competition_id` = %d AND t.`season` = %s";
            $partner_rows = $wpdb->get_results(
                $wpdb->prepare(
                    // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
                    $sql,
                    $player_id,
                    $this->competition_id,
                    $this->season,
                )
            );
            if ( ! empty( $partner_rows ) && is_array( $partner_rows ) ) {
                foreach ( $partner_rows as $row ) {
                    $partner = get_player( (int) $row->player_id );
                    if ( $partner ) {
                        $partners[ $partner->id ] = $partner;
                    }
                }
            }
        }
        if ( empty( $partners ) && method_exists( $this, 'get_events' ) ) {
            $events = $this->get_events();
            if ( is_array( $events ) ) {
                foreach ( $events as $event ) {
                    $event = get_event( $event );
                    if ( $event && method_exists( $event, 'get_teams' ) ) {
                        $teams = $event->get_teams(
                            array(
                                'player' => $player_id,
                                'season' => $this->season,
                            )
                        );
                        if ( is_array( $teams ) ) {
                            foreach ( $teams as $team ) {
                                if ( ! empty( $team->players ) ) {
                                    foreach ( $team->players as $team_player ) {
                                        if ( (int) $team_player->id !== $player_id ) {
                                            $partners[ $team_player->id ] = $team_player;
                                        }
                                    }
                                }
                            }
                        }
                    }
                }
            }
        }
        return $partners;
    }
    /**
     * Get player entered events with partners for this tournament
     *
     * @param int $player_id player id.
     *
     * @return array array of event arrays with event_name and partner
     */
    public function get_player_events( int $player_id ): array {
        $player_events = array();
        if ( method_exists( $this, 'get_events' ) ) {
            $events = $this->get_events();
            if ( is_array( $events ) ) {
                foreach ( $events as $event_item ) {
                    $event = is_object( $event_item ) ? $event_item : get_event( $event_item );
                    if ( $event && method_exists( $event, 'get_teams' ) ) {
                        $teams = $event->get_teams(
                            array(
                                'player' => $player_id,
                                'season' => $this->season,
                            )
                        );
                        if ( ! empty( $teams ) && is_array( $teams ) ) {
                            $partner_name = null;
                            foreach ( $teams as $team ) {
                                if ( ! empty( $team->players ) && is_array( $team->players ) ) {
                                    foreach ( $team->players as $team_player ) {
                                        if ( (int) $team_player->id !== $player_id ) {
                                            $partner_name = $team_player->fullname ?? ( $team_player->display_name ?? null );
                                            break;
                                        }
                                    }
                                }
                            }
                            $player_events[] = array(
                                'event_name' => $event->name,
                                'partner'    => $partner_name,
                            );
                        }
                    }
                }
            }
        }
        return $player_events;
    }
    /**
     * Notify pending entries (partners entered but not entered themselves)
     *
     * @return object notification status
     */
    public function notify_entry_pending(): object {
        global $racketmanager;
        $return             = new stdClass();
        $msg                = array();
        $url                = $this->entry_link;
        $competition_name   = $this->name . ' ' . __( 'Tournament', 'racketmanager' );
        $entries            = $this->get_entries( array( 'status' => 'pending' ) );
        $players            = array();
        $partners_to_notify = array();
        foreach ( $entries as $player ) {
            if ( is_object( $player ) ) {
                if ( ! empty( $player->email ) ) {
                    $players[ $player->id ] = $player;
                } else {
                    $partners = $this->get_player_partners( $player->id );
                    foreach ( $partners as $partner ) {
                        if ( is_object( $partner ) && ! empty( $partner->email ) ) {
                            $key                        = $partner->id . '_' . $player->id;
                            $partners_to_notify[ $key ] = array(
                                'partner'        => $partner,
                                'pending_player' => $player,
                            );
                        }
                    }
                }
            }
        }
        if ( ! empty( $players ) || ! empty( $partners_to_notify ) ) {
            $headers    = array();
            $from_email = $racketmanager->get_confirmation_email( 'tournament' );
            if ( $from_email ) {
                $message_sent      = false;
                $headers[]         = RACKETMANAGER_FROM_EMAIL . 'Tournament Secretary <' . $from_email . '>';
                $headers[]         = RACKETMANAGER_CC_EMAIL . 'Tournament Secretary <' . $from_email . '>';
                $organisation_name = $racketmanager->site_name;
                $account_link      = '<a href="' . $racketmanager->site_url . '/member-account/" style="text-decoration: none; color: #006800;">' . __( 'link', 'racketmanager' ) . '</a>';
                $email_subject     = $racketmanager->site_name . ' - ' . ucwords( $competition_name ) . ' ' . __( 'Entry Confirmation', 'racketmanager' );
                foreach ( $players as $player ) {
                    $email_to      = $player->display_name . ' <' . $player->email . '>';
                    $action_url    = $url;
                    $email_message = $racketmanager->shortcodes->load_template(
                        'tournament-entry-pending',
                        array(
                            'email_subject' => $email_subject,
                            'from_email'    => $from_email,
                            'action_url'    => $action_url,
                            'organisation'  => $organisation_name,
                            'tournament'    => $this,
                            'addressee'     => $player->display_name,
                            'account_link'  => $account_link,
                        ),
                        'email'
                    );
                    wp_mail( $email_to, $email_subject, $email_message, $headers );
                    $message_sent = true;
                }
                $partner_email_subject = $racketmanager->site_name . ' - ' . ucwords( $competition_name ) . ' ' . __( 'Partner Entry Confirmation', 'racketmanager' );
                foreach ( $partners_to_notify as $item ) {
                    $partner        = $item['partner'];
                    $pending_player = $item['pending_player'];
                    $email_to       = $partner->display_name . ' <' . $partner->email . '>';
                    $action_url     = $url;
                    $email_message  = $racketmanager->shortcodes->load_template(
                        'tournament-entry-pending-partner',
                        array(
                            'email_subject' => $partner_email_subject,
                            'from_email'    => $from_email,
                            'action_url'    => $action_url,
                            'organisation'  => $organisation_name,
                            'tournament'    => $this,
                            'addressee'     => $partner->display_name,
                            'partner_name'  => $pending_player->display_name,
                            'account_link'  => $account_link,
                        ),
                        'email'
                    );
                    wp_mail( $email_to, $partner_email_subject, $email_message, $headers );
                    $message_sent = true;
                }
                if ( $message_sent ) {
                    $return->msg = __( 'Players notified', 'racketmanager' );
                } else {
                    $return->error = true;
                    $msg[]         = __( 'No notification', 'racketmanager' );
                }
            } else {
                $return->error = true;
                $msg[]         = __( 'No secretary email', 'racketmanager' );
            }
        } else {
            $return->msg = __( 'No players to notify', 'racketmanager' );
        }
        if ( ! empty( $return->error ) ) {
            $return->msg = __( 'Notification error', 'racketmanager' );
            foreach ( $msg as $error ) {
                $return->msg .= '<br>' . $error;
            }
        }
        return $return;
    }
    /**
     * Notify unpaid entries
     *
     * @return object notification status
     */
    public function notify_entry_unpaid(): object {
        global $racketmanager;
        $return           = new stdClass();
        $msg              = array();
        $url              = $this->entry_link . 'payment/';
        $competition_name = $this->name . ' ' . __( 'Tournament', 'racketmanager' );
        $entries          = $this->get_entries( array( 'status' => 'unpaid' ) );
        $players          = array();
        foreach ( $entries as $player ) {
            if ( is_object( $player ) && ! empty( $player->email ) ) {
                $players[ $player->id ] = $player;
            }
        }
        if ( ! empty( $players ) ) {
            $headers    = array();
            $from_email = $racketmanager->get_confirmation_email( 'tournament' );
            if ( $from_email ) {
                $message_sent      = false;
                $headers[]         = RACKETMANAGER_FROM_EMAIL . 'Tournament Secretary <' . $from_email . '>';
                $headers[]         = RACKETMANAGER_CC_EMAIL . 'Tournament Secretary <' . $from_email . '>';
                $organisation_name = $racketmanager->site_name;
                $account_link      = '<a href="' . $racketmanager->site_url . '/member-account/" style="text-decoration: none; color: #006800;">' . __( 'link', 'racketmanager' ) . '</a>';
                $email_subject     = $racketmanager->site_name . ' - ' . ucwords( $competition_name ) . ' ' . __( 'Payment Reminder', 'racketmanager' );
                foreach ( $players as $player ) {
                    $email_to      = $player->display_name . ' <' . $player->email . '>';
                    $action_url    = $url;
                    $email_message = $racketmanager->shortcodes->load_template(
                        'tournament-entry-unpaid',
                        array(
                            'email_subject' => $email_subject,
                            'from_email'    => $from_email,
                            'action_url'    => $action_url,
                            'organisation'  => $organisation_name,
                            'tournament'    => $this,
                            'addressee'     => $player->display_name,
                            'account_link'  => $account_link,
                        ),
                        'email'
                    );
                    wp_mail( $email_to, $email_subject, $email_message, $headers );
                    $message_sent = true;
                }
                if ( $message_sent ) {
                    $return->msg = __( 'Players notified', 'racketmanager' );
                } else {
                    $return->error = true;
                    $msg[]         = __( 'No notification', 'racketmanager' );
                }
            } else {
                $return->error = true;
                $msg[]         = __( 'No secretary email', 'racketmanager' );
            }
        } else {
            $return->msg = __( 'No players to notify', 'racketmanager' );
        }
        if ( ! empty( $return->error ) ) {
            $return->msg = __( 'Notification error', 'racketmanager' );
            foreach ( $msg as $error ) {
                $return->msg .= '<br>' . $error;
            }
        }
        return $return;
    }
    /**
     * Get list of players function
     *
     * @param array $args argument array.
     * @return array array of player objects
     */
    private function get_player_list(array $args ): array {
        global $wpdb;
        $defaults = array(
            'limit'   => 1,
            'entered' => false,
        );
        $args_input = array_merge( $defaults, $args );
        $limit     = $args_input['limit'];
        $entered   = $args_input['entered'];
        $search_terms  = array();
        $search_args   = array();
        $search_args[] = $this->competition->age_group;
        $search_args[] = $this->id;
        $search_args[] = $limit;
        $search_args[] = $this->competition->age_group;
        if ( ! $entered ) {
            $search_terms[] = "te.`player_id` NOT IN (SELECT `player_id` FROM $wpdb->racketmanager_tournament_entries WHERE `tournament_id` = %d)";
            $search_args[]  = $this->id;
        }
        $search  = Util::search_string( $search_terms );
        $sql     = $wpdb->prepare(
            "SELECT DISTINCT(te.player_id) FROM $wpdb->racketmanager_tournament_entries te, $wpdb->racketmanager_competitions c, $wpdb->racketmanager_tournaments t INNER JOIN (SELECT t.`id` FROM $wpdb->racketmanager_tournaments t, $wpdb->racketmanager_competitions c WHERE t.`competition_id` = c.`id` AND c.`age_group` = %s AND t.`id` != %d ORDER BY t.`id` DESC LIMIT %d) t1 ON t.`id` = t1.`id` WHERE te.`tournament_id` = t.`id` AND c.`id` = t.`competition_id` AND c.`age_group` = %s AND te.`player_id` IN (SELECT DISTINCT `player_id` FROM $wpdb->racketmanager_club_players WHERE `removed_date` IS NULL) " . $search,
                $search_args
        );
        $players = wp_cache_get( md5( $sql ), 'tournament_players' );
        if ( ! $players ) {
            $players = $wpdb->get_results(
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
                $sql
            ); // db call ok.
            wp_cache_set( md5( $sql ), $players, 'tournament_players' );
        }
        foreach ( $players as $i => $player_ref ) {
            $player = get_player( $player_ref->player_id );
            if ( $player ) {
                if ( empty( $player->email ) ) {
                    unset( $players[ $i ] );
                } elseif ( in_array( '1', $player->opt_ins, true ) ) {
                    $players[ $i ] = $player;
                } else {
                    unset( $players[ $i ] );
                }
            }
        }
        return $players;
    }
    /**
     * Get fees for tournament function
     *
     * @return object fees
     */
    public function get_fees(): object {
        global $racketmanager;
        $args                = array();
        $args['competition'] = $this->competition_id;
        $args['season']      = $this->season;
        $charges             = $racketmanager->get_charges( $args );
        $competition_fee     = null;
        $event_fee           = null;
        $fee_id              = null;
        $fee_status          = null;
        if ( $charges ) {
            $competition_fee = 0;
            $event_fee       = 0;
            foreach ( $charges as $charge ) {
                $competition_fee += $charge->fee_competition;
                $event_fee       += $charge->fee_event;
                $fee_id           = $charge->id;
                $fee_status       = $charge->status;
            }
        }
        $fees              = new stdClass();
        $fees->competition = $competition_fee;
        $fees->event       = $event_fee;
        $fees->id          = $fee_id;
        $fees->status      = $fee_status;
        $this->fees        = $fees;
        return $this->fees;
    }

    /**
     * Replace the partner of an existing doubles team, preserving the table row
     *
     * @param object $team existing team (event team row).
     * @param object $player entering player.
     * @param object|null|false $partner new partner.
     * @param object $club club.
     * @param object $league league.
     * @param object $event event.
     * @return string|null null on success, otherwise error message.
     */
    private function swap_doubles_partner( object $team, object $player, mixed $partner, object $club, object $league, object $event ): ?string {
        global $racketmanager;
        $error_default = __( 'Partner could not be changed. Please try again', 'racketmanager' );
        if ( ! $partner || empty( $team->table_id ) ) {
            return $error_default;
        }
        // The league team cache is keyed inconsistently so verify identity before any write.
        $league_entry = get_league_team( $team->table_id );
        $is_match     = fn( $lt ): bool => $lt && (int) $lt->table_id === (int) $team->table_id && (int) $lt->id === (int) $team->team_id && (int) $lt->league_id === (int) $league->id && (string) $lt->season === (string) $this->season;
        if ( ! $is_match( $league_entry ) ) {
            wp_cache_delete( $team->table_id, 'league-teams' );
            $league_entry = get_league_team( $team->table_id );
            if ( ! $is_match( $league_entry ) ) {
                return $error_default;
            }
        }
        $target_team = null;
        $resolver    = function () use ( $racketmanager, $player, $partner, $club, $league, &$target_team ): int {
            $existing_teams = $racketmanager->get_teams(
                array(
                    'player'  => $player->id,
                    'partner' => $partner->id,
                )
            );
            if ( $existing_teams ) {
                $target_team = $existing_teams[0];
            } else {
                $new_team              = new stdClass();
                $new_team->player_1    = $player->display_name;
                $new_team->player_1_id = $player->id;
                $new_team->player_2    = $partner->fullname;
                $new_team->player_2_id = $partner->id;
                $new_team->type        = $league->type;
                $new_team->team_type   = 'P';
                $new_team->club_id     = $club->id;
                $target_team           = new Team( $new_team );
            }
            if ( empty( $target_team->id ) ) {
                return 0;
            }
            $target_team->set_event( $league->event_id, $player->id, $player->contactno, $player->email );
            return (int) $target_team->id;
        };
        if ( ! $league_entry->swap_team( $resolver ) ) {
            switch ( $league_entry->swap_error ) {
                case 'played':
                    return __( 'Partner cannot be changed because match play has already started', 'racketmanager' );
                case 'duplicate':
                    return __( 'Partner cannot be changed because that pairing is already entered in this event', 'racketmanager' );
                default:
                    return $error_default;
            }
        }
        $league_entry->set_player_rating( $target_team, $event );
        return null;
    }
    /**
     * Set player entry function
     *
     * @param object $entry entry details.
     * @return bool|int payment required indicator
     */
    public function set_player_entry(object $entry ): bool|int {
        global $racketmanager;
        $updates = false;
        $player  = get_player( $entry->player_id );
        if ( $player->update_btm( $entry->btm ) ) {
            $updates = true;
        }
        if ( $player->update_contact( $entry->contactno, $entry->contactemail ) ) {
            $updates = true;
        }
        $club               = get_club( $entry->club_id );
        $fee_due              = 0;
        $tournament_entries   = array();
        $is_post_closing      = ( ! empty( $this->is_closed ) || ! empty( $this->is_withdrawal ) || ! empty( $this->is_started ) || ! empty( $this->is_complete ) );
        $is_withdrawal_closed = ( ! empty( $this->is_withdrawal ) || ! empty( $this->is_started ) || ! empty( $this->is_complete ) );
        $is_admin_allowed     = current_user_can( 'manage_racketmanager' ) && ! $is_withdrawal_closed;
        $removed_partners     = array();
        if ( $this->set_tournament_entry( $player->id, $club->id, $fee_due ) ) {
            $updates = true;
        }
        if ( ! empty( $entry->comments ) ) {
            $updates = true;
        }
        $this->entry_errors = array();
        $ordered_events     = array();
        $other_events       = array();
        foreach ( $entry->all_events as $event_id ) {
            $event_check = get_event( $event_id );
            if ( $event_check && count( $event_check->get_teams( array( 'player' => $entry->player_id, 'season' => $this->season ) ) ) ) {
                $ordered_events[] = $event_id;
            } else {
                $other_events[] = $event_id;
            }
        }
        $ordered_events = array_merge( $ordered_events, $other_events );
        foreach ( $ordered_events as $event_id ) {
            $event = get_event( $event_id );
            if ( $event ) {
                if ( ! empty( $event->primary_league ) ) {
                    $league = get_league( $event->primary_league );
                } else {
                    $leagues = $event->get_leagues();
                    $league  = get_league( $leagues[0] );
                }
                $teams = $event->get_teams(
                    array(
                        'player' => $entry->player_id,
                        'season' => $this->season,
                    )
                );
                $is_selected = false;
                if ( isset( $entry->events ) ) {
                    if ( is_array( $entry->events ) ) {
                        $is_selected = isset( $entry->events[ $event_id ] ) || in_array( $event_id, $entry->events, false ) || in_array( (string) $event_id, $entry->events, true );
                    } elseif ( is_object( $entry->events ) ) {
                        $is_selected = isset( $entry->events->$event_id );
                    }
                }
                if ( $is_selected || ( $is_post_closing && count( $teams ) ) ) {
                    $tournament_entry = array();
                    $partner          = '';
                    $partner_name     = null;
                    $partner_id       = null;
                    $new_team         = false;
                    $existing_entry   = false;
                    $new_entry        = false;
                    $team             = null;
                    $is_doubles       = false;
                    if ( count( $teams ) ) {
                        $existing_entry = true;
                        $team           = $teams[0];
                    } else {
                        $new_entry    = ! $is_post_closing || $is_admin_allowed;
                    }
                    if ( ! $existing_entry && ! $new_entry ) {
                        continue;
                    }
                    if ( substr( $event->type, 1, 1 ) === 'D' ) {
                        $is_doubles = true;
                        $partner_id = $entry->partners[$event->id] ?? null;
                        if ( $partner_id ) {
                            $partner = get_player( $partner_id );
                            if ( $partner ) {
                                $partner_name                = $partner->fullname;
                                $tournament_entry['partner'] = $partner_name;
                            }
                        }
                        if ( $existing_entry ) {
                            $same_partner   = false;
                            $old_partner_id = null;
                            if ( ! empty( $team->players ) ) {
                                foreach ( $team->players as $team_player ) {
                                    if ( ! empty( $partner_id ) && (int) $team_player->id === (int) $partner_id ) {
                                        $same_partner = true;
                                    }
                                    if ( (int) $team_player->id !== (int) $player->id ) {
                                        $old_partner_id = (int) $team_player->id;
                                    }
                                }
                            } elseif ( ! empty( $team->player_id ) ) {
                                foreach ( $team->player_id as $team_player_id ) {
                                    if ( ! empty( $partner_id ) && (int) $team_player_id === (int) $partner_id ) {
                                        $same_partner = true;
                                    }
                                    if ( (int) $team_player_id !== (int) $player->id ) {
                                        $old_partner_id = (int) $team_player_id;
                                    }
                                }
                            }
                            if ( ! $same_partner && ! empty( $partner_id ) ) {
                                if ( ! $is_post_closing ) {
                                    $league->delete_team( $team->team_id, $this->season );
                                    wp_cache_flush_group( 'event_teams' );
                                    wp_cache_flush_group( 'teams' );
                                    $new_entry = true;
                                    if ( ! empty( $old_partner_id ) ) {
                                        $removed_partners[ $old_partner_id ][] = $event->name;
                                    }
                                } elseif ( $is_admin_allowed ) {
                                    $swap_error = $this->swap_doubles_partner( $team, $player, $partner, $club, $league, $event );
                                    if ( null !== $swap_error ) {
                                        $this->entry_errors[ 'partner[' . $event->id . ']' ] = $swap_error;
                                        foreach ( $removed_partners as $removed_partner_id => $affected_event_names ) {
                                            $this->notify_partner_removal( $removed_partner_id, (int) $player->id, array_values( array_unique( $affected_event_names ) ) );
                                        }
                                        return false;
                                    }
                                    wp_cache_flush_group( 'event_teams' );
                                    wp_cache_flush_group( 'teams' );
                                    $this->set_tournament_entry( $partner_id );
                                    $tournament_entry['partner'] = $partner_name;
                                    $updates                     = true;
                                    if ( ! empty( $old_partner_id ) ) {
                                        $removed_partners[ $old_partner_id ][] = $event->name;
                                    }
                                }
                            }
                            if ( empty( $partner_name ) || ( $is_post_closing && ! $same_partner && ! $is_admin_allowed ) ) {
                                if ( ! empty( $team->players ) ) {
                                    foreach ( $team->players as $team_player ) {
                                        if ( (int) $team_player->id !== (int) $entry->player_id ) {
                                            $partner_name                = $team_player->fullname;
                                            $tournament_entry['partner'] = $partner_name;
                                            break;
                                        }
                                    }
                                } elseif ( ! empty( $team->player_id ) ) {
                                    foreach ( $team->player_id as $team_player_id ) {
                                        if ( (int) $team_player_id !== (int) $entry->player_id ) {
                                            $partner = get_player( $team_player_id );
                                            if ( $partner ) {
                                                $partner_name                = $partner->fullname;
                                                $tournament_entry['partner'] = $partner_name;
                                            }
                                            break;
                                        }
                                    }
                                }
                            }
                        }
                    }
                    if ( $new_entry && ( ! $is_post_closing || $is_admin_allowed ) ) {
                        if ( $is_doubles ) {
                            $team_args            = array();
                            $team_args['player']  = $player->id;
                            $team_args['partner'] = $partner ? $partner->id : $partner_id;
                            $teams                = $racketmanager->get_teams( $team_args );
                            if ( $teams ) {
                                $team = $teams[0];
                            } else {
                                $new_team  = true;
                            }
                            $this->set_tournament_entry( $partner_id );
                        } else {
                            $team = get_team( $player->display_name );
                            if ( ! $team ) {
                                $new_team  = true;
                            }
                        }
                        if ( $new_team ) {
                            $team              = new stdClass();
                            $team->player_1    = $player->display_name;
                            $team->player_1_id = $player->id;
                            $team->player_2    = $partner_name;
                            $team->player_2_id = $partner_id;
                            $team->type        = $league->type;
                            $team->team_type   = 'P';
                            $team->club_id     = $club->id;
                            $team              = new Team( $team );
                        }
                        $team->set_event( $league->event_id, $player->id, $player->contactno, $player->email );
                        $league_entry_id = $league->add_team( $team->id, $this->season );
                        if ( $league_entry_id ) {
                            $league_entry = get_league_team( $league_entry_id );
                            $league_entry?->set_player_rating($team, $event);
                        }
                        $updates = true;
                    }
                    $tournament_entry['event_name'] = $event->name;
                    $tournament_entries[]           = $tournament_entry;
                } else {
                    if ( ! $is_post_closing ) {
                        $deleted_any = false;
                        foreach ( $teams as $team ) {
                            $updates = true;
                            if ( substr( $event->type, 1, 1 ) === 'D' ) {
                                $deselected_partner_id = $this->get_team_partner_id( $team, (int) $player->id );
                                if ( ! empty( $deselected_partner_id ) ) {
                                    $removed_partners[ $deselected_partner_id ][] = $event->name;
                                }
                            }
                            $league->delete_team( $team->team_id, $this->season );
                            $deleted_any = true;
                        }
                        if ( $deleted_any ) {
                            wp_cache_flush_group( 'event_teams' );
                            wp_cache_flush_group( 'teams' );
                        }
                    }
                }
            }
        }
        foreach ( $removed_partners as $removed_partner_id => $affected_event_names ) {
            $this->notify_partner_removal( $removed_partner_id, (int) $player->id, array_values( array_unique( $affected_event_names ) ) );
        }
        if ( empty( $entry->fee ) ) {
            $status = 0;
        } else {
            $fee_due = $entry->fee - $entry->paid;
            if ( empty( $fee_due ) ) {
                $this->cancel_player_invoices( $entry->player_id );
                $status = 0;
            } else {
                if ( $fee_due > 0 ) {
                    if ( $entry->player_id !== get_current_user_id() ) {
                        $status = 4;
                    } else {
                        $status = 1;
                    }
                } else {
                    $status = 2;
                }
                if ( ! $this->has_cancelled_player_invoice( $entry->player_id ) ) {
                    $this->create_player_invoice( $entry->player_id, $fee_due );
                }
            }
        }
        if ( $updates ) {
            $player->set_opt_in( '1' );
            $email_to                            = $player->display_name . ' <' . $player->email . '>';
            $email_from                          = $racketmanager->get_confirmation_email( 'tournament' );
            $email_subject                       = $racketmanager->site_name . ' - ' . $this->name . ' Tournament Entry';
            $action_url                          = $this->entry_link;
            $tournament_link                     = '<a href="' . $racketmanager->site_url . ( $this->link ) . '/">' . $this->name . '</a>';
            $headers                             = array();
            $secretary_email                     = __( 'Tournament Secretary', 'racketmanager' ) . ' <' . $email_from . '>';
            $headers[]                           = RACKETMANAGER_FROM_EMAIL . $secretary_email;
            $headers[]                           = RACKETMANAGER_CC_EMAIL . $secretary_email;
            $template                            = 'tournament-entry';
            $template_args['tournament_name']    = $this->name;
            $template_args['tournament_link']    = $tournament_link;
            $template_args['action_url']         = $action_url;
            $template_args['tournament_entries'] = $tournament_entries;
            $template_args['organisation']       = $racketmanager->site_name;
            $template_args['season']             = $this->season;
            $template_args['contactno']          = $player->contactno;
            $template_args['contactemail']       = $player->email;
            $template_args['player']             = $player;
            $template_args['club']               = $club->name;
            $template_args['comments']           = $entry->comments;
            $template_args['contact_email']      = $email_from;
            $racketmanager->email_entry_form( $template, $template_args, $email_to, $email_subject, $headers );
        } elseif ( empty( $status ) ) {
            $status = 3;
        }
        return $status;
    }
    /**
     * Check whether player has a cancelled invoice for the tournament charge
     *
     * @param int $player_id player id.
     * @return bool
     */
    public function has_cancelled_player_invoice( int $player_id ): bool {
        if ( empty( $player_id ) || empty( $this->charge ) ) {
            return false;
        }
        $charge = get_charge( $this->charge );
        return $charge && $charge->has_cancelled_invoice( 'player', $player_id );
    }
    /**
     * Create invoice for player function
     *
     * @param int $player_id player id.
     * @param string $fee payment required value.
     * @return void
     */
    private function create_player_invoice(int $player_id, string $fee ): void {
        global $racketmanager;
        if ( empty( $player_id ) || empty( $fee ) ) {
            return;
        }
        if ( $this->charge ) {
            $this->cancel_player_invoices( $player_id );
            $invoice            = new stdClass();
            $invoice->charge_id = $this->charge->id;
            $invoice->player_id = $player_id;
            $invoice->date      = gmdate( 'Y-m-d' );
            $invoice            = new Invoice( $invoice );
            $invoice->set_amount( $fee );
            $player         = get_player( $player_id );
            $charge         = get_charge( $this->charge );
            $details        = $charge->get_player_entry( $player );
            $args           = array();
            $paid_amount    = 0;
            $args['player'] = $player_id;
            $args['charge'] = $this->charge->id;
            $args['status'] = 'paid';
            $args['before'] = $invoice->id;
            $prev_invoices  = $racketmanager->get_invoices( $args );
            foreach ( $prev_invoices as $prev_invoice ) {
                $paid_amount += $prev_invoice->amount;
            }
            if ( $details ) {
                $details->paid = $paid_amount;
                $invoice->set_details( $details );
            }
        }
    }
    /**
     * Cancel outstanding invoices for player function
     *
     * @param int $player_id player id.
     * @return void
     */
    private function cancel_player_invoices( int $player_id ): void {
        if ( empty( $player_id ) ) {
            return;
        }
        if ( $this->charge ) {
            $args['player'] = $player_id;
            $args['status'] = 'open';
            $outstanding_payments = $this->get_payments( $args );
            foreach ( $outstanding_payments as $payment ) {
                $payment->delete();
            }
        }
    }
    /**
     * Set tournament entry function
     *
     * @param int $player player id.
     * @param false|int $club club id - false if partner entry.
     * @param false|string $payment_required payment required value.
     * @return bool
     */
    private function set_tournament_entry(int $player, false|int $club = false, false|string $payment_required = false ): bool {
        $updates = false;
        if ( $club ) {
            $status = 2;
        } else {
            $status = 0;
        }
        $search           = $this->id . '_' . $player;
        $tournament_entry = get_tournament_entry( $search, 'key' );
        if ( $tournament_entry ) {
            if ( $club ) {
                if ( empty( $tournament_entry->club_id ) || (int) $tournament_entry->club_id !== (int) $club ) {
                    $tournament_entry->set_club( $club );
                    $updates = true;
                }
                if ( $tournament_entry->status !== $status ) {
                    $tournament_entry->set_status( $status, $payment_required );
                    $updates = true;
                }
            }
        } else {
            $tournament_entry                = new stdClass();
            $tournament_entry->status        = $status;
            $tournament_entry->tournament_id = $this->id;
            $tournament_entry->player_id     = $player;
            $tournament_entry->fee           = $payment_required;
            if ( $club ) {
                $tournament_entry->club_id = $club;
            }
            new Tournament_Entry( $tournament_entry );
            $updates = true;
        }
        return $updates;
    }

    /**
     * Withdraw tournament entry
     *
     * @param $player_id
     * @return int|string refund amount.
     */
    public function withdraw_player_entry( $player_id ): int|string {
        global $racketmanager;
        $amount_refund = 0;
        $updates       = false;
        $player        = get_player( $player_id );
        if ( $player ) {
            $updates = $this->withdraw_from_event( $player_id );
        }
        if ( $updates ) {
            $amount_paid    = 0;
            $args['player'] = $player_id;
            $args['status'] = 'paid';
            $payments = $this->get_payments( $args );
            foreach ( $payments as $payment ) {
                $amount_paid += $payment->amount;
            }
            if ( $amount_paid ) {
                $amount_refund = 0 - $amount_paid;
                $this->create_player_invoice( $player_id, $amount_refund );
            } else {
                $this->cancel_player_invoices( $player->id );
            }
            $this->set_tournament_entry_withdrawn( $player->id );
            $email_to                         = $player->display_name . ' <' . $player->email . '>';
            $email_from                       = $racketmanager->get_confirmation_email( 'tournament' );
            $email_subject                    = $racketmanager->site_name . ' - ' . $this->name . ' Tournament Withdrawal';
            $action_url                       = $this->entry_link;
            $tournament_link                  = '<a href="' . $racketmanager->site_url . ( $this->link ) . '/">' . $this->name . '</a>';
            $headers                          = array();
            $secretary_email                  = __( 'Tournament Secretary', 'racketmanager' ) . ' <' . $email_from . '>';
            $headers[]                        = RACKETMANAGER_FROM_EMAIL . $secretary_email;
            $headers[]                        = RACKETMANAGER_CC_EMAIL . $secretary_email;
            $template                         = 'tournament-withdrawal';
            $template_args['tournament']      = $this;
            $template_args['tournament_name'] = $this->name;
            $template_args['tournament_link'] = $tournament_link;
            $template_args['action_url']      = $action_url;
            $template_args['organisation']    = $racketmanager->site_name;
            $template_args['player']          = $player;
            $template_args['contact_email']   = $email_from;
            $email_message                    = $racketmanager->shortcodes->load_template(
                $template,
                $template_args,
                'email'
            );
            wp_mail( $email_to, $email_subject, $email_message, $headers );
        }
        return $amount_refund;
    }

    /**
     * Function to withdrawn player from event
     *
     * @param int $player_id
     *
     * @return bool
     */
    private function withdraw_from_event( int $player_id ): bool {
        $updates          = false;
        $removed_partners = array();
        $events           = $this->competition->get_events();
        foreach ( $events as $event ) {
            $teams  = $event->get_teams(
                array(
                    'player' => $player_id,
                    'season' => $this->season,
                )
            );
            $league = get_league( $event->primary_league );
            if ( $league ) {
                foreach ( $teams as $team ) {
                    $updates = true;
                    if ( substr( $event->type, 1, 1 ) === 'D' ) {
                        $partner_id = $this->get_team_partner_id( $team, $player_id );
                        if ( ! empty( $partner_id ) ) {
                            $removed_partners[ $partner_id ][] = $event->name;
                        }
                    }
                    $league->delete_team( $team->team_id, $this->season );
                }
            }
        }
        if ( $updates ) {
            wp_cache_flush_group( 'event_teams' );
            wp_cache_flush_group( 'teams' );
        }
        foreach ( $removed_partners as $partner_id => $event_names ) {
            $this->notify_partner_removal( $partner_id, $player_id, array_values( array_unique( $event_names ) ) );
        }
        return $updates;
    }
    /**
     * Set tournament entry to withdrawn
     *
     * @param int $player player id.
     * @return void
     */
    private function set_tournament_entry_withdrawn( int $player ): void {
        $search           = $this->id . '_' . $player;
        $tournament_entry = get_tournament_entry( $search, 'key' );
        $tournament_entry?->set_status(3);
    }
    /**
     * Reconcile partner financials and entry status upon removal from doubles event(s)
     *
     * @param int   $partner_id       partner player id.
     * @param array $remaining_events array of remaining events.
     * @return array{ amount_paid: float, new_fee: float, fee_due: float, refund_amount: float }
     */
    private function reconcile_partner_financials( int $partner_id, array $remaining_events ): array {
        $amount_paid   = 0.0;
        $paid_payments = $this->get_payments(
            array(
                'player' => $partner_id,
                'status' => 'paid',
            )
        );
        if ( ! empty( $paid_payments ) ) {
            foreach ( $paid_payments as $payment ) {
                $amount_paid += (float) $payment->amount;
            }
        }
        $amount_paid = round( $amount_paid, 2 );

        $new_fee = 0.0;
        if ( ! empty( $remaining_events ) && ! empty( $this->charge ) ) {
            $charge  = get_charge( $this->charge );
            $partner = get_player( $partner_id );
            if ( $charge && $partner ) {
                $entry_details = $charge->get_player_entry( $partner );
                if ( $entry_details && isset( $entry_details->fee ) ) {
                    $new_fee = (float) $entry_details->fee;
                }
            }
        }
        $new_fee = round( $new_fee, 2 );

        $fee_due       = round( $new_fee - $amount_paid, 2 );
        $refund_amount = $fee_due < 0.0 ? round( abs( $fee_due ), 2 ) : 0.0;

        $open_payments = $this->get_payments(
            array(
                'player' => $partner_id,
                'status' => 'open',
            )
        );
        $has_open_invoices  = ! empty( $open_payments );
        $has_paid_invoices  = ! empty( $paid_payments );
        $has_prior_invoices = $has_open_invoices || $has_paid_invoices;

        if ( ! $has_prior_invoices ) {
            // Unbilled pending partner: do not create invoices.
        } elseif ( $fee_due < 0.0 ) {
            $this->create_player_invoice( $partner_id, (string) $fee_due );
        } elseif ( 0.0 === $fee_due ) {
            $this->cancel_player_invoices( $partner_id );
        } elseif ( $fee_due > 0.0 ) {
            $this->create_player_invoice( $partner_id, (string) $fee_due );
        }

        if ( empty( $remaining_events ) ) {
            $this->set_tournament_entry_withdrawn( $partner_id );
        } else {
            $search           = $this->id . '_' . $partner_id;
            $tournament_entry = get_tournament_entry( $search, 'key' );
            if ( $tournament_entry ) {
                $existing_status = (int) $tournament_entry->status;
                if ( 1 === $existing_status ) {
                    $existing_status = 0;
                }
                $tournament_entry->set_status( $existing_status, (string) $new_fee );
            }
        }

        return array(
            'amount_paid'   => (float) $amount_paid,
            'new_fee'       => (float) $new_fee,
            'fee_due'       => (float) $fee_due,
            'refund_amount' => (float) $refund_amount,
        );
    }
    /**
     * Get doubles partner ID from team object
     *
     * @param object $team team object.
     * @param int    $player_id player ID to exclude.
     * @return int|null partner ID or null.
     */
    private function get_team_partner_id( object $team, int $player_id ): ?int {
        if ( ! empty( $team->players ) ) {
            foreach ( $team->players as $team_player ) {
                if ( (int) $team_player->id !== $player_id ) {
                    return (int) $team_player->id;
                }
            }
        }
        if ( ! empty( $team->player_id ) ) {
            foreach ( $team->player_id as $team_player_id ) {
                if ( (int) $team_player_id !== $player_id ) {
                    return (int) $team_player_id;
                }
            }
        }
        if ( ! empty( $team->player_1_id ) && (int) $team->player_1_id !== $player_id ) {
            return (int) $team->player_1_id;
        }
        if ( ! empty( $team->player_2_id ) && (int) $team->player_2_id !== $player_id ) {
            return (int) $team->player_2_id;
        }
        if ( ! empty( $team->team_id ) || ! empty( $team->id ) ) {
            $team_id     = $team->team_id ?? $team->id;
            $loaded_team = get_team( $team_id );
            if ( $loaded_team ) {
                if ( ! empty( $loaded_team->players ) ) {
                    foreach ( $loaded_team->players as $team_player ) {
                        if ( (int) $team_player->id !== $player_id ) {
                            return (int) $team_player->id;
                        }
                    }
                }
                if ( ! empty( $loaded_team->player_id ) ) {
                    foreach ( $loaded_team->player_id as $team_player_id ) {
                        if ( (int) $team_player_id !== $player_id ) {
                            return (int) $team_player_id;
                        }
                    }
                }
                if ( ! empty( $loaded_team->player_1_id ) && (int) $loaded_team->player_1_id !== $player_id ) {
                    return (int) $loaded_team->player_1_id;
                }
                if ( ! empty( $loaded_team->player_2_id ) && (int) $loaded_team->player_2_id !== $player_id ) {
                    return (int) $loaded_team->player_2_id;
                }
            }
        }
        return null;
    }

    /**
     * Notify doubles partner of removal and reconcile entry finances
     *
     * @param int   $partner_id  removed partner player id.
     * @param int   $player_id   removing player id.
     * @param array $event_names names of events from which partner was removed.
     * @return bool whether notification email was sent.
     */
    private function notify_partner_removal( int $partner_id, int $player_id, array $event_names ): bool {
        global $racketmanager;

        if ( empty( $partner_id ) || $partner_id === $player_id ) {
            return false;
        }

        $remaining_events = $this->get_player_events( $partner_id );
        $reconciliation   = $this->reconcile_partner_financials( $partner_id, $remaining_events );

        $partner = get_player( $partner_id );
        if ( empty( $partner ) || empty( $partner->email ) ) {
            return false;
        }

        $player = get_player( $player_id );
        if ( empty( $player ) ) {
            return false;
        }

        $from_email = $racketmanager->get_confirmation_email( 'tournament' );
        if ( empty( $from_email ) || empty( $racketmanager->shortcodes ) ) {
            return false;
        }

        $email_to        = $partner->display_name . ' <' . $partner->email . '>';
        $email_subject   = __( 'Tournament Partner Removal', 'racketmanager' ) . ( ! empty( $this->name ) ? ' - ' . ucfirst( $this->name ) : '' );
        $tournament_link = '<a href="' . $racketmanager->site_url . ( $this->link ) . '/">' . ( function_exists( 'esc_html' ) ? esc_html( $this->name ) : htmlspecialchars( (string) $this->name ) ) . '</a>';

        $headers   = array();
        $secretary = __( 'Tournament Secretary', 'racketmanager' ) . ' <' . $from_email . '>';
        $headers[] = RACKETMANAGER_FROM_EMAIL . $secretary;
        $headers[] = RACKETMANAGER_CC_EMAIL . $secretary;

        $template_args = array(
            'tournament'       => $this,
            'tournament_name'  => $this->name,
            'tournament_link'  => $tournament_link,
            'action_url'       => $this->entry_link,
            'partner_name'     => $partner->display_name,
            'player_name'      => $player->display_name,
            'event_names'      => $event_names,
            'refund_amount'    => $reconciliation['refund_amount'] ?? 0.0,
            'remaining_events' => $remaining_events,
            'contact_email'    => $from_email,
            'organisation'     => $racketmanager->site_name,
            'email_subject'    => $email_subject,
        );

        $email_message = $racketmanager->shortcodes->load_template(
            'tournament-partner-removed',
            $template_args,
            'email'
        );

        return (bool) wp_mail( $email_to, $email_subject, $email_message, $headers );
    }
    /**
     * Function to get payments due for tournament
     *
     * @param array $args_input arguments to search invoices.
     * @return array|null payments or null
     */
    public function get_payments( array $args_input ): ?array {
        global $racketmanager;
        $defaults = array(
            'status' => array(),
            'player' => false,
        );
        $args_input = array_merge( $defaults, $args_input );
        $status     = $args_input['status'];
        $player     = $args_input['player'];
        if ( ! empty( $this->charge ) ) {
            $args['charge'] = $this->charge->id;
            $args['player'] = $player;
            $args['status'] = $status;
            $payments = $racketmanager->get_invoices( $args );
        } else {
            $payments = null;
        }
        return $payments;
    }
    /**
     * Function to set team ratings for tournament
     */
    public function calculate_player_team_ratings(): void {
        $events      = $this->get_events();
        foreach( $events as $event ) {
            $type  = substr( $event->type, 1, 1 );
            $teams = $event->get_teams( array( 'season' => $this->season ) );
            foreach( $teams as $team ) {
                $team_rating = 0;
                if ( ! empty( $team->players ) ) {
                    foreach( $team->players as $player ) {
                        $rating = empty( $player->wtn[ $type ] ) ? 40.9 : floatval( $player->wtn[ $type ] );
                        $team_rating += $rating;
                    }
                    $league_team = get_league_team( $team->table_id );
                    $league_team?->set_rating($team_rating);
                }
            }
        }
    }
    /**
     * Contact Competition Teams
     *
     * @param string $email_message message.
     * @param bool   $active active indicator.
     * @param bool   $pending pending indicator.
     *
     * @return boolean
     */
    public function contact_teams( string $email_message, bool $active = false, bool $pending = false ): bool {
        global $racketmanager;
        $email_message = str_replace( '\"', '"', $email_message );
        $headers       = array();
        $email_from    = $racketmanager->get_confirmation_email( $this->competition->type );
        $headers[]     = RACKETMANAGER_FROM_EMAIL . ucfirst( $this->competition->type ) . ' Secretary <' . $email_from . '>';
        $headers[]     = RACKETMANAGER_CC_EMAIL . ucfirst( $this->competition->type ) . ' Secretary <' . $email_from . '>';
        $email_subject = $racketmanager->site_name . ' - ' . $this->name . ' - Important Message';
        $email_to      = array();
        $players       = $this->get_players( array( 'active' => $active, 'pending' => $pending ) );
        foreach ( $players as $player_name ) {
            $player = get_player( $player_name, 'name' );
            if ( $player && ! empty( $player->email ) ) {
                $headers[] = RACKETMANAGER_BCC_EMAIL . $player->display_name . ' <' . $player->email . '>';
            }
        }
        wp_mail( $email_to, $email_subject, $email_message, $headers );
        $racketmanager->set_message( __( 'Message sent', 'racketmanager' ) );
        return true;
    }
    /**
     * Set information
     *
     * @param object $information information.
     */
    public function set_information( object $information ): bool {
        global $wpdb;
        if ( $information != $this->information ) {
            $this->information = $information;
            $wpdb->query( //phpcs:ignore WordPress.DB.DirectDatabaseQuery.NoCaching
                $wpdb->prepare(
                    "UPDATE $wpdb->racketmanager_tournaments set `information` = %s WHERE `id` = %d",
                    wp_json_encode( $this->information ),
                    $this->id
                )
            );  // db call ok.
            wp_cache_set( $this->id, $this, 'tournament' );
            $updates = true;
        } else {
            $updates = false;
        }
        return $updates;
    }
    /**
     * Notify finalists of final day details
     *
     * @return object notification status
     */
    public function notify_finalists(): object {
        global $racketmanager;
        $return     = new stdClass();
        $msg        = array();
        $action_url = $racketmanager->site_url . $this->link . 'order_of_play/';
        if ( empty( $return->error ) ) {
            $players = $this->get_players( array( 'round' => 'final' ) );
            foreach ( $players as $i => $player_name ) {
                $player = get_player( $player_name, 'name' );
                if ( $player && ! empty( $player->email ) ) {
                    $players [ $i ] = $player;
                } else {
                    unset( $players[ $i ] );
                }
            }
            $times = array();
            foreach ( $this->order_of_play as $final_courts ) {
                foreach ( $final_courts['matches'] as $match_id ) {
                    if ( $match_id ) {
                        $match = get_match( $match_id );
                        if ( $match ) {
                            $time = $match->hour . ':' . $match->minutes;
                            if ( ! in_array( $time, $times, true ) ) {
                                $times[] = $time;
                            }
                        }
                    }
                }
            }
            sort( $times );
            $headers    = array();
            $from_email = $racketmanager->get_confirmation_email( 'tournament' );
            if ( $from_email ) {
                $message_sent      = false;
                $headers[]         = RACKETMANAGER_FROM_EMAIL . 'Tournament Secretary <' . $from_email . '>';
                $headers[]         = RACKETMANAGER_CC_EMAIL . 'Tournament Secretary <' . $from_email . '>';
                $organisation_name = $racketmanager->site_name;
                $email_subject     = $racketmanager->site_name . ' ' . ucwords( $this->name ) . ' ' . __( 'tournament finals day', 'racketmanager' );
                foreach ( $players as $player ) {
                    $email_to      = $player->display_name . ' <' . $player->email . '>';
                    $email_message = $racketmanager->shortcodes->load_template(
                        'tournament-finalists',
                        array(
                            'email_subject' => $email_subject,
                            'from_email'    => $from_email,
                            'action_url'    => $action_url,
                            'organisation'  => $organisation_name,
                            'tournament'    => $this,
                            'rounds'        => $times,
                            'addressee'     => $player->display_name,
                        ),
                        'email'
                    );
                    wp_mail( $email_to, $email_subject, $email_message, $headers );
                    $message_sent = true;
                }
                if ( $message_sent ) {
                    $return->error = false;
                    $return->msg   = __( 'Finalists notified', 'racketmanager' );
                } else {
                    $return->error = true;
                    $msg[]         = __( 'No notification', 'racketmanager' );
                }
            } else {
                $return->error = true;
                $msg[]         = __( 'No secretary email', 'racketmanager' );
            }
        }
        if ( ! empty( $return->error ) ) {
            $return->msg = __( 'Notification error', 'racketmanager' );
            foreach ( $msg as $error ) {
                $return->msg .= '<br>' . $error;
            }
        }
        return $return;
    }
}
