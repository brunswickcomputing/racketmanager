<?php
declare( strict_types=1 );
/**
 * Entry Form Validation API: Entry form validator class
 *
 * @author Paul Moffat
 * @package RacketManager
 * @subpackage Validate
 */

namespace Racketmanager\Services\Validator;

use DateMalformedStringException;
use DateTime;
use Racketmanager\Application\Common\Match_Day_Lookup;

/**
 * Class to implement the Entry form Validator object
 */
final class Validator_Entry_Form extends Validator {
    /**
     * Validated events list
     *
     * @var array
     */
    public array $validated_events = array();

    /**
     * Validate if user logged in
     *
     * @return object updated validation object.
     */
    public function logged_in_entry(): object {
        if ( ! is_user_logged_in() ) {
            $error_field   = 'clubId';
            $error_message = __( 'You must be logged in to submit an entry', 'racketmanager' );
            $this->set_errors( $error_field, $error_message );
        }
        return $this;
    }

    /**
     * Validate club
     *
     * @param string|null $club_id club.
     *
     * @return object $validation updated validation object.
     */
    public function club_membership( ?string $club_id ): object {
        if ( ! $club_id ) {
            $error_field   = 'clubId';
            $error_message = __( 'Select the club you are a member of', 'racketmanager' );
            $this->set_errors( $error_field, $error_message );
        }
        return $this;
    }

    /**
     * Validate events
     *
     * @param array      $events array of events.
     * @param int|null   $max_entries maximum number of entries.
     * @param array|null $allowed_event_ids allowed event ids.
     * @return object $validation updated validation object.
     */
    public function events_entry( array $events, ?int $max_entries = null, ?array $allowed_event_ids = null ): object {
        $this->validated_events = array();
        $error_field            = 'event';
        if ( empty( $events ) ) {
            $error_message = __( 'You must select a event to enter', 'racketmanager' );
            $this->set_errors( $error_field, $error_message );
        } elseif ( null === $allowed_event_ids ) {
            $this->validated_events = $events;
        } else {
            $allowed_event_ids = array_map( 'intval', $allowed_event_ids );
            foreach ( $events as $event_key => $event_entry ) {
                $event_id = (int) $event_key;
                if ( $event_id < 1 || ! in_array( $event_id, $allowed_event_ids, true ) ) {
                    $error_message = __( 'One or more selected events are not available for this season', 'racketmanager' );
                    $this->set_errors( $error_field, $error_message );
                    continue;
                }
                $this->validated_events[ $event_key ] = $event_entry;
            }
        }
        if ( ! empty( $max_entries ) ) {
            $count = ! empty( $this->validated_events ) ? count( $this->validated_events ) : count( $events );
            if ( $count > $max_entries ) {
                $error_message = __( 'You have entered too many events', 'racketmanager' );
                $this->set_errors( $error_field, $error_message );
            }
        }
        return $this;
    }

    /**
     * Validate withdrawn team
     *
     * @param string $field_ref field reference.
     * @return object $validation updated validation object.
     */
    public function withdrawn_team( string $field_ref ): object {
        $error_field   = 'teamEvent-' . $field_ref;
        $error_message = __( 'A higher ranked team cannot be withdrawn if there are still active lower ranked teams', 'racketmanager' );
        $this->set_errors( $error_field, $error_message );
        return $this;
    }

    /**
     * Validate team withdrawn (alias)
     *
     * @param string $field_ref field reference.
     * @return object $validation updated validation object.
     */
    public function team_withdrawn( string $field_ref ): object {
        return $this->withdrawn_team( $field_ref );
    }

    /**
     * Validate team exists
     *
     * @param mixed  $team team object or identifier.
     * @param string $field_ref field reference.
     * @return object $validation updated validation object.
     */
    public function team_exists( mixed $team, string $field_ref ): object {
        if ( empty( $team ) ) {
            $error_field   = 'teamEvent-' . $field_ref;
            $error_message = __( 'Team not found', 'racketmanager' );
            $this->set_errors( $error_field, $error_message );
        }
        return $this;
    }

    /**
     * Validate team duplicate / conflicting division
     *
     * @param string $field_ref field reference.
     * @return object $validation updated validation object.
     */
    public function team_duplicate( string $field_ref ): object {
        $error_field   = 'teamEvent-' . $field_ref;
        $error_message = __( 'Team is already registered in conflicting divisions', 'racketmanager' );
        $this->set_errors( $error_field, $error_message );
        return $this;
    }

    /**
     * Checks whether a player is eligible to enter an event based on gender, event type,
     * age limit, age offset, and tournament end year.
     *
     * @param object $player Player object containing gender and year of birth data, either as properties or getter methods.
     * @param object $event Event object containing type, age limit, and optional age offset data.
     * @param int    $tournament_end_year Tournament end year used to calculate the player's age for eligibility checks.
     *
     * @return array Eligibility result with an eligible boolean and a reason string when ineligible.
     */
    public static function check_player_event_eligibility( object $player, object $event, int $tournament_end_year ): array {
        $gender     = $player->gender ?? ( method_exists( $player, 'get_gender' ) ? $player->get_gender() : '' );
        $event_type = $event->type ?? ( method_exists( $event, 'get_type' ) ? $event->get_type() : '' );
        $age_limit  = $event->age_limit ?? null;
        $age_offset = $event->age_offset ?? 0;

        if ( 'M' === $gender ) {
            if ( str_starts_with( $event_type, 'W' ) || str_starts_with( $event_type, 'G' ) ) {
                return [
                    'eligible' => false,
                    'reason'   => 'gender_invalid',
                ];
            }
        } elseif ( 'F' === $gender ) {
            if ( str_starts_with( $event_type, 'M' ) || str_starts_with( $event_type, 'B' ) ) {
                return [
                    'eligible' => false,
                    'reason'   => 'gender_invalid',
                ];
            }
        } else {
            return [
                'eligible' => false,
                'reason'   => 'gender_invalid',
            ];
        }

        if ( empty( $age_limit ) || 'open' === $age_limit ) {
            return [
                'eligible' => true,
                'reason'   => '',
            ];
        }

        if ( $tournament_end_year <= 0 ) {
            return [
                'eligible' => false,
                'reason'   => 'missing_tournament_year',
            ];
        }

        $yob = $player->year_of_birth ?? ( method_exists( $player, 'get_year_of_birth' ) ? $player->get_year_of_birth() : 0 );
        if ( empty( $yob ) ) {
            return [
                'eligible' => false,
                'reason'   => 'no_age_specified',
            ];
        }

        $player_age = $tournament_end_year - (int) $yob;
        if ( (int) $age_limit >= 30 ) {
            $min_age = (int) $age_limit;
            if ( 'F' === $gender && ! empty( $age_offset ) ) {
                $min_age -= (int) $age_offset;
            }
            if ( $player_age < $min_age ) {
                return [
                    'eligible' => false,
                    'reason'   => 'too_young',
                ];
            }
        } elseif ( $player_age > (int) $age_limit ) {
            return [
                'eligible' => false,
                'reason'   => 'too_old',
            ];
        }

        return [
            'eligible' => true,
            'reason'   => '',
        ];
    }

    /**
     * Checks whether a partner is eligible for an event and records an error message when ineligible.
     *
     * @param object $partner Partner object to validate against the event eligibility rules.
     * @param object $event Event object containing eligibility criteria.
     * @param int    $tournament_end_year Tournament end year used for age-based eligibility checks.
     * @param string $err_field Error field key used when storing an eligibility error.
     *
     * @return object Current instance for method chaining.
     */
    public function partner_eligibility( object $partner, object $event, int $tournament_end_year, string $err_field ): object {
        $result = self::check_player_event_eligibility( $partner, $event, $tournament_end_year );
        if ( ! $result['eligible'] ) {
            $message = match ( $result['reason'] ) {
                'no_age_specified' => __( 'Partner has no age specified', 'racketmanager' ),
                'too_young'        => __( 'Partner is too young', 'racketmanager' ),
                'too_old'          => __( 'Partner is too old', 'racketmanager' ),
                default            => __( 'Partner is not eligible for this event', 'racketmanager' ),
            };
            $this->set_errors( $err_field, $message );
        }

        return $this;
    }

    /**
     * Adds an error for each provided event that has no teams selected.
     *
     * @param array|null|int $events Event IDs to mark as missing teams.
     *
     * @return object Current instance after adding missing team errors.
     */
    public function events_missing_teams( array|null|int $events ): object {
        if ( ! empty( $events ) ) {
            foreach ( $events as $event_id ) {
                $error_field   = 'event-' . $event_id;
                $error_message = __( 'No teams selected for this event', 'racketmanager' );
                $this->set_errors( $error_field, $error_message );
            }
        }
        return $this;
    }

    /**
     * Validates that an event has a selected team and records an error when no team is provided.
     *
     * @param int|null $team_id Selected team ID, or null when no team has been selected.
     * @param mixed    $event_id Event identifier used to build the validation error field.
     *
     * @return object Current instance for method chaining.
     */
    public function events_has_teams( ?int $team_id, mixed $event_id = null ): object {
        if ( empty( $team_id ) ) {
            $error_field   = 'event-' . $event_id;
            $error_message = __( 'No teams selected for this event', 'racketmanager' );
            $this->set_errors( $error_field, $error_message );
        }
        return $this;
    }

    /**
     * Determines whether the available courts are sufficient for the scheduled match day and time,
     * and records a validation error when the calculated court requirement exceeds availability.
     *
     * @param int    $num_courts_available Number of courts available for the match slot.
     * @param array  $court_data Court allocation data containing court and team counts.
     * @param string $match_day Match day identifier used to resolve the display label.
     * @param string $match_time Match time used in the validation error message.
     *
     * @return object Current instance after court availability validation.
     */
    public function court_needs( int $num_courts_available, array $court_data, string $match_day, string $match_time ): object {
        $court_needs        = $court_data['courts'] / $court_data['teams'];
        $court_needs_by_day = $court_needs * ceil( $court_data['teams'] / 2 );
        $match_day_name     = Match_Day_Lookup::label( $match_day );
        if ( $court_needs_by_day > $num_courts_available ) {
            $error_field = 'numCourtsAvailable';
            /* translators: %1$s: match day, %2$s: match time, %3$s: courts needed */
            $error_message = sprintf( __( 'There are not enough courts available for %1$s at %2$s. You need %3$s courts.', 'racketmanager' ), $match_day_name, $match_time, $court_needs_by_day );
            $this->set_errors( $error_field, $error_message );
        }
        return $this;
    }

    /**
     * Validates whether the rules acceptance flag has been provided and records an error when not accepted.
     *
     * @param bool $acceptance Whether the entrant has agreed to the rules.
     *
     * @return object Current instance for method chaining.
     */
    public function entry_acceptance( bool $acceptance ): object {
        if ( empty( $acceptance ) ) {
            $error_field   = 'acceptance';
            $error_message = __( 'You must agree to the rules', 'racketmanager' );
            $this->set_errors( $error_field, $error_message );
        }
        return $this;
    }

    /**
     * Checks whether a scheduled match time falls within a two-hour overlap window around another match time.
     *
     * @param string $match_time Match time used as the center point for the overlap window, in H:i:s format.
     * @param string $schedule_time Scheduled time to compare against the overlap window, in H:i:s format.
     * @param string $field_ref Field reference used to build the error field key when validation fails.
     *
     * @return object Current instance after overlap validation and any applicable error assignment.
     */
    public function match_overlap( string $match_time, string $schedule_time, string $field_ref ): object {
        $date_format = '!H:i:s';
        $start_time  = DateTime::createFromFormat( $date_format, $match_time );
        $error_field = 'matchtime-' . $field_ref;
        try {
            $start_time->modify( '-2 hours' );
            $end_time = DateTime::createFromFormat( $date_format, $match_time );
            $end_time->modify( '+2 hours' );
            $current_match_time = DateTime::createFromFormat( $date_format, $schedule_time );
            if ( $current_match_time > $start_time && $current_match_time < $end_time ) {
                $error_message = __( 'Match overlap', 'racketmanager' );
                $this->set_errors( $error_field, $error_message );
            }
        } catch ( DateMalformedStringException ) {
            $error_message = __( 'Invalid time', 'racketmanager' );
            $this->set_errors( $error_field, $error_message );
        }
        return $this;
    }

    /**
     * Validates whether a tournament is open for entries and records an error when it is not.
     *
     * @param object $tournament Tournament object containing closing date and entry status flags.
     *
     * @return object Current instance after validation errors have been set when applicable.
     */
    public function tournament_open( object $tournament ): object {
        $error_field = 'tournament';
        if ( empty( $tournament->date_closing ) ) {
            $error_message = __( 'Tournament close date not set', 'racketmanager' );
            $this->set_errors( $error_field, $error_message );
        } elseif ( ! $tournament->is_open && ! $tournament->is_closed && ( ! current_user_can( 'manage_racketmanager' ) || ! $tournament->is_started ) ) {
                $error_message = __( 'Tournament not open for entries', 'racketmanager' );
                $this->set_errors( $error_field, $error_message );
        }
        return $this;
    }

    /**
     * Checks whether a competition is open for entries and records an error when it is closed.
     *
     * @param object $competition Competition object containing the entry open status.
     *
     * @return object Current instance for method chaining.
     */
    public function competition_open( object $competition ): object {
        if ( ! $competition->is_open ) {
            $error_field   = 'acceptance';
            $error_message = __( 'Competition not open for entries', 'racketmanager' );
            $this->set_errors( $error_field, $error_message );
        }
        return $this;
    }

    /**
     * Adds a validation error indicating that only the highest numbered team or teams can play at the weekend.
     *
     * @param string $field_ref Field reference used to build the matchday error field identifier.
     *
     * @return object Current instance with the validation error set.
     */
    public function weekend_match( string $field_ref ): object {
        $error_field   = 'matchday-' . $field_ref;
        $error_message = __( 'Only the highest numbered team(s) can play at the weekend', 'racketmanager' );
        $this->set_errors( $error_field, $error_message );
        return $this;
    }

    /**
     * Validates that weekend games are not allowed when free weekday slots are available.
     *
     * @param string $slots Number of available free weekday slots to validate.
     *
     * @return object Current instance for method chaining.
     */
    public function free_slots( string $slots ): object {
        if ( $slots < 1 ) {
            $error_field   = 'event';
            $error_message = __( 'Weekend games not allowed when free weekday slots', 'racketmanager' );
            $this->set_errors( $error_field, $error_message );
        }
        return $this;
    }
}
