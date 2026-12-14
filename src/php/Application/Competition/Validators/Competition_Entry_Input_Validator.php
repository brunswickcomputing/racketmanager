<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Competition\Validators;

use DateMalformedStringException;
use DateTime;
use LogicException;
use Racketmanager\Application\Common\Match_Day_Lookup;
use Racketmanager\Application\Ports\Current_User_Interface;
use Racketmanager\Domain\Club\Ports\Club_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Domain\Player\Ports\Player_Repository_Interface;
use Racketmanager\Domain\Team\Ports\Team_Repository_Interface;
use stdClass;
use Throwable;

/**
 * Typed application input validator for league and cup competition entries.
 */
final class Competition_Entry_Input_Validator {

    public private(set) bool $error         = false;
    public private(set) array $err_flds     = [];
    public private(set) array $err_msgs     = [];
    public private(set) array $err_statuses = [];
    public private(set) ?int $status        = null;
    public private(set) ?string $msg        = null;

    public function __construct(
        private readonly ?Club_Repository_Interface $club_repository = null,
        private readonly ?Team_Repository_Interface $team_repository = null,
        private readonly ?Player_Repository_Interface $player_repository = null,
        private readonly ?Event_Repository_Interface $event_repository = null,
        private readonly ?League_Repository_Interface $league_repository = null,
    ) {
    }

    public function logged_in_entry( Current_User_Interface $current_user ): self {
        if ( $current_user->id() <= 0 ) {
            $this->add_error( 'clubId', __( 'You must be logged in to submit an entry', 'racketmanager' ) );
        }
        return $this;
    }

    public function competition_open( object $competition ): self {
        if ( ! $competition->is_open ) {
            $this->add_error( 'acceptance', __( 'Competition not open for entries', 'racketmanager' ) );
        }
        return $this;
    }

    public function season_set( ?string $season, ?array $seasons ): self {
        $error_field = 'season';
        if ( empty( $season ) ) {
            $this->add_error( $error_field, __( 'Season is required', 'racketmanager' ) );
        } elseif ( empty( $seasons ) ) {
            $this->add_error( $error_field, __( 'No seasons found', 'racketmanager' ) );
        } elseif ( empty( $seasons[ $season ] ) ) {
            $this->add_error( $error_field, __( 'Season not found', 'racketmanager' ) );
        }
        return $this;
    }

    public function club( ?string $club_id, string $error_field = 'club' ): self {
        if ( empty( $club_id ) ) {
            $this->add_error( $error_field, __( 'Club not found', 'racketmanager' ), 404 );
            return $this;
        }
        if ( null === $this->club_repository ) {
            throw new LogicException( 'Club repository is required to validate club.' );
        }
        $club = $this->club_repository->find_by_id( (int) $club_id );
        if ( ! $club ) {
            $this->add_error( $error_field, __( 'Club not found', 'racketmanager' ), 404 );
        }
        return $this;
    }

    public function league( ?int $league_id ): self {
        if ( empty( $league_id ) ) {
            $this->add_error( 'league_id', __( 'League id not found', 'racketmanager' ), 404 );
            return $this;
        }
        if ( null === $this->league_repository ) {
            throw new LogicException( 'League repository is required to validate league.' );
        }
        $league = $this->league_repository->find_by_id( $league_id );
        if ( ! $league ) {
            $this->add_error( 'league_id', __( 'League not found', 'racketmanager' ), 404 );
        }
        return $this;
    }

    public function player( ?int $player_id ): self {
        if ( empty( $player_id ) ) {
            $this->add_error( 'contactno', __( 'Player id required', 'racketmanager' ), 404 );
            return $this;
        }
        if ( null === $this->player_repository ) {
            throw new LogicException( 'Player repository is required to validate player.' );
        }
        $player = $this->player_repository->find( $player_id );
        if ( ! $player ) {
            $this->add_error( 'contactno', __( 'Player not found', 'racketmanager' ), 404 );
        }
        return $this;
    }

    public function events_entry( array $events ): self {
        if ( empty( $events ) ) {
            $this->add_error( 'event', __( 'You must select a event to enter', 'racketmanager' ) );
        }
        return $this;
    }

    /**
     * Validate that every entered event is on the season's entry allowlist.
     *
     * A null allowlist means none is configured (all season events allowed); an empty array
     * means entries are closed for every event. Event keys must be strictly numeric.
     *
     * @param array      $events            Entered events keyed by event id.
     * @param array|null $allowed_event_ids Allowed event ids, or null when no allowlist is configured.
     */
    public function events_allowed( array $events, ?array $allowed_event_ids ): self {
        if ( null === $allowed_event_ids || empty( $events ) ) {
            return $this;
        }
        $allowed_event_ids = array_map( 'intval', $allowed_event_ids );
        foreach ( array_keys( $events ) as $event_key ) {
            if ( ( ! is_int( $event_key ) && ! ctype_digit( (string) $event_key ) ) || (int) $event_key < 1 || ! in_array( (int) $event_key, $allowed_event_ids, true ) ) {
                $this->add_error( 'event', __( 'One or more selected events are not available for this season', 'racketmanager' ) );
                break;
            }
        }
        return $this;
    }

    public function events_missing_teams( array|null|int $events ): self {
        if ( ! empty( $events ) ) {
            foreach ( (array) $events as $event_id ) {
                $this->add_error( 'event-' . $event_id, __( 'No teams selected for this event', 'racketmanager' ) );
            }
        }
        return $this;
    }

    public function events_has_teams( ?int $team_id, mixed $event_id = null ): self {
        if ( empty( $team_id ) ) {
            $this->add_error( 'event-' . $event_id, __( 'No teams selected for this event', 'racketmanager' ) );
        }
        return $this;
    }

    public function team_exists( mixed $team, string $field_ref ): self {
        if ( empty( $team ) ) {
            $this->add_error( 'teamEvent-' . $field_ref, __( 'Team not found', 'racketmanager' ) );
        }
        return $this;
    }

    public function team( ?int $team_id ): self {
        if ( empty( $team_id ) ) {
            $this->add_error( 'contactno', __( 'Team id not found', 'racketmanager' ), 404 );
            return $this;
        }
        if ( null === $this->team_repository ) {
            throw new LogicException( 'Team repository is required to validate team.' );
        }
        $team = $this->team_repository->find_by_id( $team_id );
        if ( ! $team ) {
            $this->add_error( 'contactno', __( 'Team not found', 'racketmanager' ), 404 );
        }
        return $this;
    }

    public function team_duplicate( string $field_ref ): self {
        $this->add_error( 'teamEvent-' . $field_ref, __( 'Team is already registered in conflicting divisions', 'racketmanager' ) );
        return $this;
    }

    public function withdrawn_team( string $field_ref ): self {
        $this->add_error( 'teamEvent-' . $field_ref, __( 'A higher ranked team cannot be withdrawn if there are still active lower ranked teams', 'racketmanager' ) );
        return $this;
    }

    public function team_withdrawn( string $field_ref ): self {
        return $this->withdrawn_team( $field_ref );
    }

    public function captain( ?string $captain, ?string $contactno, ?string $contactemail, string $field_ref, mixed $captain_id = null ): self {
        if ( empty( $captain ) ) {
            $this->add_error( 'captain-' . $field_ref, __( 'Captain not selected', 'racketmanager' ) );
        } else {
            if ( null === $captain_id || '' === $captain_id || ! is_numeric( $captain_id ) || (int) $captain_id <= 0 || (string) (int) $captain_id !== (string) $captain_id ) {
                $this->add_error( 'captainId-' . $field_ref, __( 'Captain ID must be numeric', 'racketmanager' ) );
            }
            if ( empty( $contactno ) ) {
                $this->add_error( 'contactno-' . $field_ref, __( 'Telephone number required', 'racketmanager' ) );
            }
            if ( empty( $contactemail ) ) {
                $this->add_error( 'contactemail-' . $field_ref, __( 'Email required', 'racketmanager' ) );
            }
        }
        return $this;
    }

    public function telephone( ?string $telephone, ?string $field_ref = null, bool $field_ref_override = false ): self {
        $err_field = 'contactno';
        if ( $field_ref_override ) {
            $err_field = (string) $field_ref;
        } elseif ( $field_ref ) {
            $err_field .= '-' . $field_ref;
        }
        if ( empty( $telephone ) ) {
            $this->add_error( $err_field, __( 'Telephone number required', 'racketmanager' ) );
        }
        return $this;
    }

    public function email( ?string $email, ?int $player_id = null, bool $email_required = true, ?string $field_ref = null, bool $field_ref_override = false ): self {
        $err_field = 'contactemail';
        if ( $field_ref_override ) {
            $err_field = (string) $field_ref;
        } elseif ( $field_ref ) {
            $err_field .= '-' . $field_ref;
        }

        if ( empty( $email ) ) {
            if ( $email_required ) {
                $this->add_error( $err_field, __( 'Email address is required', 'racketmanager' ) );
            }
            return $this;
        }
        if ( null === $this->player_repository ) {
            throw new LogicException( 'Player repository is required to validate email.' );
        }
        $player = $this->player_repository->find( $email, 'email' );
        if ( $player ) {
            $id = (int) ( $player->ID ?? $player->id ?? ( method_exists( $player, 'get_id' ) ? $player->get_id() : 0 ) );
            if ( $player_id !== $id ) {
                $name = $player->display_name ?? ( method_exists( $player, 'get_fullname' ) ? $player->get_fullname() : '' );
                $this->add_error( $err_field, sprintf( __( 'Email address already used by %s', 'racketmanager' ), $name ) );
            }
        }

        return $this;
    }

    public function match_day( ?int $match_day, string $field_ref, bool $match_day_restriction = false, array $match_days_allowed = [] ): self {
        $error_field = 'matchday-' . $field_ref;
        if ( empty( $match_day ) && 0 !== $match_day ) {
            $this->add_error( $error_field, __( 'Match day not selected', 'racketmanager' ) );
        } elseif ( $match_day_restriction ) {
            if ( ! empty( $match_days_allowed ) && empty( $match_days_allowed[ $match_day ] ) ) {
                $this->add_error( $error_field, __( 'Match day not valid for event', 'racketmanager' ) );
            }
        }
        return $this;
    }

    public function match_time( ?string $match_time, string $field_ref, ?int $match_day = null, ?array $start_times = [] ): self {
        $error_field = 'matchtime-' . $field_ref;
        if ( empty( $match_time ) ) {
            $this->add_error( $error_field, __( 'Match time not selected', 'racketmanager' ) );
        } elseif ( isset( $match_day ) && $match_day >= 0 ) {
            $match_time = substr( $match_time, 0, 5 );
            $index      = ( $match_day <= 4 ) ? 'weekday' : 'weekend';
            if ( isset( $start_times[ $index ] ) ) {
                if ( $match_time < $start_times[ $index ]['min'] ) {
                    $this->add_error( $error_field, __( 'Match time less than earliest start', 'racketmanager' ) );
                } elseif ( $match_time > $start_times[ $index ]['max'] ) {
                    $this->add_error( $error_field, __( 'Match time greater than latest start', 'racketmanager' ) );
                }
            }
        }
        return $this;
    }

    public function num_courts_available( ?int $num_courts_available ): self {
        if ( empty( $num_courts_available ) ) {
            $this->add_error( 'numCourtsAvailable', __( 'You must specify the number of courts available', 'racketmanager' ) );
        }
        return $this;
    }

    public function court_needs( int $num_courts_available, array $court_data, string $match_day, string $match_time ): self {
        $court_needs        = $court_data['courts'] / $court_data['teams'];
        $court_needs_by_day = $court_needs * ceil( $court_data['teams'] / 2 );
        $match_day_name     = Match_Day_Lookup::label( $match_day );
        if ( $court_needs_by_day > $num_courts_available ) {
            $error_field   = 'numCourtsAvailable';
            $error_message = sprintf( __( 'There are not enough courts available for %1$s at %2$s. You need %3$s courts.', 'racketmanager' ), $match_day_name, $match_time, $court_needs_by_day );
            $this->add_error( $error_field, $error_message );
        }
        return $this;
    }

    public function match_overlap( string $match_time, string $schedule_time, string $field_ref ): self {
        $date_format = '!H:i:s';
        $start_time  = DateTime::createFromFormat( $date_format, $match_time );
        $error_field = 'matchtime-' . $field_ref;
        try {
            if ( false === $start_time ) {
                $this->add_error( $error_field, __( 'Invalid time', 'racketmanager' ) );
                return $this;
            }
            $start_time->modify( '-2 hours' );
            $end_time = DateTime::createFromFormat( $date_format, $match_time );
            $end_time->modify( '+2 hours' );
            $current_match_time = DateTime::createFromFormat( $date_format, $schedule_time );
            if ( false !== $current_match_time && $current_match_time > $start_time && $current_match_time < $end_time ) {
                $this->add_error( $error_field, __( 'Match overlap', 'racketmanager' ) );
            }
        } catch ( DateMalformedStringException | Throwable ) {
            $this->add_error( $error_field, __( 'Invalid time', 'racketmanager' ) );
        }
        return $this;
    }

    public function weekend_match( string $field_ref ): self {
        $this->add_error( 'matchday-' . $field_ref, __( 'Only the highest numbered team(s) can play at the weekend', 'racketmanager' ) );
        return $this;
    }

    public function free_slots( string $slots ): self {
        if ( intval( $slots ) < 1 ) {
            $this->add_error( 'event', __( 'Weekend games not allowed when free weekday slots', 'racketmanager' ) );
        }
        return $this;
    }

    public function entry_acceptance( bool $acceptance ): self {
        if ( empty( $acceptance ) ) {
            $this->add_error( 'acceptance', __( 'You must agree to the rules', 'racketmanager' ) );
        }
        return $this;
    }

    public function event( object|int|null|string $event = null ): self {
        if ( empty( $event ) ) {
            $this->add_error( 'event', __( 'Event id not found', 'racketmanager' ), 404 );
            return $this;
        }
        if ( is_object( $event ) ) {
            return $this;
        }
        if ( null === $this->event_repository ) {
            throw new LogicException( 'Event repository is required to validate event identifiers.' );
        }
        $found = is_int( $event )
            ? $this->event_repository->find_by_id( $event )
            : $this->event_repository->find_by_name( (string) $event );
        if ( ! $found ) {
            $this->add_error( 'event', __( 'Event not found', 'racketmanager' ), 404 );
        }
        return $this;
    }

    public function set_message( ?string $msg ): self {
        $this->msg = $msg;
        return $this;
    }

    public function mark_error( ?string $message = null, int $status = 400 ): self {
        $this->error  = true;
        $this->status = $status;
        if ( null !== $message ) {
            $this->msg = $message;
        }
        return $this;
    }

    public function import_errors( array $fields, array $messages, int $status = 400 ): self {
        foreach ( $fields as $index => $field ) {
            $this->add_error( (string) $field, (string) ( $messages[ $index ] ?? '' ), $status );
        }
        if ( empty( $fields ) ) {
            $this->mark_error( null, $status );
        }
        return $this;
    }

    public function set_errors( string $field, string $message, int $status = 400 ): void {
        $this->error      = true;
        $this->err_flds[] = $field;
        $this->err_msgs[] = $message;
        $this->err_statuses[ array_key_last( $this->err_flds ) ] = $status;
        $this->status = $status;
    }

    public function add_error( string $field, string $message, ?int $status = null ): self {
        $this->error      = true;
        $this->err_flds[] = $field;
        $this->err_msgs[] = $message;
        if ( null !== $status ) {
            $index                        = array_key_last( $this->err_flds );
            $this->err_statuses[ $index ] = $status;
            $this->status                 = $status;
        }

        return $this;
    }

    public function has_errors(): bool {
        return $this->error;
    }

    public function get_error_fields(): array {
        return $this->err_flds;
    }

    public function get_error_messages(): array {
        return $this->err_msgs;
    }

    public function get_error_statuses(): array {
        return $this->err_statuses;
    }

    public function get_status(): int {
        return $this->status ?? 400;
    }

    public function get_first_error_message(): ?string {
        return $this->err_msgs[0] ?? null;
    }

    public function get_message(): ?string {
        return $this->msg;
    }

    public function get_details(): stdClass {
        $details           = new stdClass();
        $details->error    = $this->error;
        $details->err_flds = $this->err_flds;
        $details->err_msgs = $this->err_msgs;
        $details->msg      = $this->msg;
        if ( $this->error && empty( $this->status ) ) {
            $this->status = 400;
        }
        $details->status = $this->status;

        return $details;
    }
}
