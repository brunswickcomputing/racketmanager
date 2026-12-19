<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Competition\Validators;

use DateMalformedStringException;
use DateTime;
use LogicException;
use Racketmanager\Application\Competition\Competition_Error;
use Racketmanager\Application\Ports\Current_User_Interface;
use Racketmanager\Domain\Club\Ports\Club_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Domain\Player\Ports\Player_Repository_Interface;
use Racketmanager\Domain\Team\Ports\Team_Repository_Interface;
use Racketmanager\Domain\Shared\Validation_Failed_Exception;
use stdClass;
use Throwable;

/**
 * Typed application input validator for league and cup competition entries.
 */
final class Competition_Entry_Input_Validator {

    public private(set) bool $error         = false;
    public private(set) array $err_flds     = [];
    public private(set) array $err_msgs     = [];
    public private(set) array $err_codes    = [];
    public private(set) array $err_context  = [];
    public private(set) array $err_statuses = [];
    public private(set) ?int $status        = null;
    public private(set) ?string $msg        = null;

    /**
     * Creates the validator with the repositories needed for lookup-based checks.
     *
     * @param ?Club_Repository_Interface   $club_repository Club repository.
     * @param ?Team_Repository_Interface   $team_repository Team repository.
     * @param ?Player_Repository_Interface $player_repository Player repository.
     * @param ?Event_Repository_Interface  $event_repository Event repository.
     * @param ?League_Repository_Interface $league_repository League repository.
     */
    public function __construct(
        private readonly ?Club_Repository_Interface $club_repository = null,
        private readonly ?Team_Repository_Interface $team_repository = null,
        private readonly ?Player_Repository_Interface $player_repository = null,
        private readonly ?Event_Repository_Interface $event_repository = null,
        private readonly ?League_Repository_Interface $league_repository = null,
    ) {
    }

    /**
     * Checks that an entry is submitted by a logged-in user.
     *
     * @param Current_User_Interface $current_user Current user port.
     *
     * @return self
     */
    public function logged_in_entry( Current_User_Interface $current_user ): self {
        if ( $current_user->id() <= 0 ) {
            $this->add_error( 'clubId', Competition_Error::LOGIN_REQUIRED_FOR_ENTRY );
        }
        return $this;
    }

    /**
     * Checks that the competition is open for entries.
     *
     * @param object $competition Competition being entered.
     *
     * @return self
     */
    public function competition_open( object $competition ): self {
        if ( ! $competition->is_open ) {
            $this->add_error( 'acceptance', Competition_Error::COMPETITION_NOT_OPEN_FOR_ENTRIES );
        }
        return $this;
    }

    /**
     * Checks that a season is given and exists in the competition seasons.
     *
     * @param ?string $season Season name.
     * @param ?array  $seasons Competition seasons keyed by name.
     *
     * @return self
     */
    public function season_set( ?string $season, ?array $seasons ): self {
        $error_field = 'season';
        if ( empty( $season ) ) {
            $this->add_error( $error_field, Competition_Error::SEASON_IS_REQUIRED );
        } elseif ( empty( $seasons ) ) {
            $this->add_error( $error_field, Competition_Error::NO_SEASONS_FOUND );
        } elseif ( empty( $seasons[ $season ] ) ) {
            $this->add_error( $error_field, Competition_Error::SEASON_NOT_FOUND );
        }
        return $this;
    }

    /**
     * Checks that the club is given and exists.
     *
     * @param ?string $club_id Club id.
     * @param string  $error_field Field the error belongs to.
     *
     * @return self
     * @throws LogicException When the required repository is not configured.
     */
    public function club( ?string $club_id, string $error_field = 'club' ): self {
        if ( empty( $club_id ) ) {
            $this->add_error( $error_field, Competition_Error::CLUB_NOT_FOUND, 404 );
            return $this;
        }
        if ( null === $this->club_repository ) {
            throw new LogicException( 'Club repository is required to validate club.' );
        }
        $club = $this->club_repository->find_by_id( (int) $club_id );
        if ( ! $club ) {
            $this->add_error( $error_field, Competition_Error::CLUB_NOT_FOUND, 404 );
        }
        return $this;
    }

    /**
     * Checks that the league is given and exists.
     *
     * @param ?int $league_id League id.
     *
     * @return self
     * @throws LogicException When the required repository is not configured.
     */
    public function league( ?int $league_id ): self {
        if ( empty( $league_id ) ) {
            $this->add_error( 'league_id', Competition_Error::LEAGUE_ID_NOT_FOUND, 404 );
            return $this;
        }
        if ( null === $this->league_repository ) {
            throw new LogicException( 'League repository is required to validate league.' );
        }
        $league = $this->league_repository->find_by_id( $league_id );
        if ( ! $league ) {
            $this->add_error( 'league_id', Competition_Error::LEAGUE_NOT_FOUND, 404 );
        }
        return $this;
    }

    /**
     * Checks that the player is given and exists.
     *
     * @param ?int $player_id Player id.
     *
     * @return self
     * @throws LogicException When the required repository is not configured.
     */
    public function player( ?int $player_id ): self {
        if ( empty( $player_id ) ) {
            $this->add_error( 'contactno', Competition_Error::PLAYER_ID_REQUIRED, 404 );
            return $this;
        }
        if ( null === $this->player_repository ) {
            throw new LogicException( 'Player repository is required to validate player.' );
        }
        $player = $this->player_repository->find( $player_id );
        if ( ! $player ) {
            $this->add_error( 'contactno', Competition_Error::PLAYER_NOT_FOUND, 404 );
        }
        return $this;
    }

    /**
     * Checks that at least one event is entered.
     *
     * @param array $events Entered events.
     *
     * @return self
     */
    public function events_entry( array $events ): self {
        if ( empty( $events ) ) {
            $this->add_error( 'event', Competition_Error::YOU_MUST_SELECT_A_EVENT_TO_ENTER );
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
                $this->add_error( 'event', Competition_Error::EVENTS_NOT_AVAILABLE_FOR_SEASON );
                break;
            }
        }
        return $this;
    }

    /**
     * Records an error for each event that has no teams selected.
     *
     * @param array|null|int $events Entered events.
     *
     * @return self
     */
    public function events_missing_teams( array|null|int $events ): self {
        if ( ! empty( $events ) ) {
            foreach ( (array) $events as $event_id ) {
                $this->add_error( 'event-' . $event_id, Competition_Error::NO_TEAMS_SELECTED_FOR_THIS_EVENT );
            }
        }
        return $this;
    }

    /**
     * Checks that a team is selected for the event.
     *
     * @param ?int  $team_id Team id.
     * @param mixed $event_id Event id.
     *
     * @return self
     */
    public function events_has_teams( ?int $team_id, mixed $event_id = null ): self {
        if ( empty( $team_id ) ) {
            $this->add_error( 'event-' . $event_id, Competition_Error::NO_TEAMS_SELECTED_FOR_THIS_EVENT );
        }
        return $this;
    }

    /**
     * Checks that the team exists.
     *
     * @param mixed  $team Team, or empty when not found.
     * @param string $field_ref Field reference suffix.
     *
     * @return self
     */
    public function team_exists( mixed $team, string $field_ref ): self {
        if ( empty( $team ) ) {
            $this->add_error( 'teamEvent-' . $field_ref, Competition_Error::TEAM_NOT_FOUND );
        }
        return $this;
    }

    /**
     * Checks that the team is given and exists.
     *
     * @param ?int $team_id Team id.
     *
     * @return self
     * @throws LogicException When the required repository is not configured.
     */
    public function team( ?int $team_id ): self {
        if ( empty( $team_id ) ) {
            $this->add_error( 'contactno', Competition_Error::TEAM_ID_NOT_FOUND, 404 );
            return $this;
        }
        if ( null === $this->team_repository ) {
            throw new LogicException( 'Team repository is required to validate team.' );
        }
        $team = $this->team_repository->find_by_id( $team_id );
        if ( ! $team ) {
            $this->add_error( 'contactno', Competition_Error::TEAM_NOT_FOUND, 404 );
        }
        return $this;
    }

    /**
     * Records a team registered in conflicting divisions.
     *
     * @param string $field_ref Field reference suffix.
     *
     * @return self
     */
    public function team_duplicate( string $field_ref ): self {
        $this->add_error( 'teamEvent-' . $field_ref, Competition_Error::TEAM_IN_CONFLICTING_DIVISIONS );
        return $this;
    }

    /**
     * Records a higher-ranked team withdrawn while lower-ranked teams remain.
     *
     * @param string $field_ref Field reference suffix.
     *
     * @return self
     */
    public function withdrawn_team( string $field_ref ): self {
        $this->add_error( 'teamEvent-' . $field_ref, Competition_Error::HIGHER_TEAM_WITHDRAWN );
        return $this;
    }

    /**
     * Alias of withdrawn_team().
     *
     * @param string $field_ref Field reference suffix.
     *
     * @return self
     */
    public function team_withdrawn( string $field_ref ): self {
        return $this->withdrawn_team( $field_ref );
    }

    /**
     * Checks the captain and their contact details.
     *
     * @param ?string $captain Captain name.
     * @param ?string $contactno Contact telephone number.
     * @param ?string $contactemail Contact email address.
     * @param string  $field_ref Field reference suffix.
     * @param mixed   $captain_id Captain player id.
     *
     * @return self
     */
    public function captain( ?string $captain, ?string $contactno, ?string $contactemail, string $field_ref, mixed $captain_id = null ): self {
        if ( empty( $captain ) ) {
            $this->add_error( 'captain-' . $field_ref, Competition_Error::CAPTAIN_NOT_SELECTED );
        } else {
            if ( null === $captain_id || '' === $captain_id || ! is_numeric( $captain_id ) || (int) $captain_id <= 0 || (string) (int) $captain_id !== (string) $captain_id ) {
                $this->add_error( 'captainId-' . $field_ref, Competition_Error::CAPTAIN_ID_MUST_BE_NUMERIC );
            }
            if ( empty( $contactno ) ) {
                $this->add_error( 'contactno-' . $field_ref, Competition_Error::TELEPHONE_NUMBER_REQUIRED );
            }
            if ( empty( $contactemail ) ) {
                $this->add_error( 'contactemail-' . $field_ref, Competition_Error::EMAIL_REQUIRED );
            }
        }
        return $this;
    }

    /**
     * Checks that a telephone number is given.
     *
     * @param ?string $telephone Telephone number.
     * @param ?string $field_ref Field reference suffix.
     * @param bool    $field_ref_override Whether the field reference is the whole field name.
     *
     * @return self
     */
    public function telephone( ?string $telephone, ?string $field_ref = null, bool $field_ref_override = false ): self {
        $err_field = 'contactno';
        if ( $field_ref_override ) {
            $err_field = (string) $field_ref;
        } elseif ( $field_ref ) {
            $err_field .= '-' . $field_ref;
        }
        if ( empty( $telephone ) ) {
            $this->add_error( $err_field, Competition_Error::TELEPHONE_NUMBER_REQUIRED );
        }
        return $this;
    }

    /**
     * Checks that an email address is given and not used by another player.
     *
     * @param ?string $email Email address.
     * @param ?int    $player_id Player id.
     * @param bool    $email_required Whether an email address is required.
     * @param ?string $field_ref Field reference suffix.
     * @param bool    $field_ref_override Whether the field reference is the whole field name.
     *
     * @return self
     * @throws LogicException When the required repository is not configured.
     */
    public function email( ?string $email, ?int $player_id = null, bool $email_required = true, ?string $field_ref = null, bool $field_ref_override = false ): self {
        $err_field = 'contactemail';
        if ( $field_ref_override ) {
            $err_field = (string) $field_ref;
        } elseif ( $field_ref ) {
            $err_field .= '-' . $field_ref;
        }

        if ( empty( $email ) ) {
            if ( $email_required ) {
                $this->add_error( $err_field, Competition_Error::EMAIL_ADDRESS_IS_REQUIRED );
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
                $this->add_error( $err_field, Competition_Error::EMAIL_USED_BY, 400, [ 'name' => $name ] );
            }
        }

        return $this;
    }

    /**
     * Checks that a match day is selected and allowed for the event.
     *
     * @param ?int   $match_day Match day.
     * @param string $field_ref Field reference suffix.
     * @param bool   $match_day_restriction Whether match days are restricted.
     * @param array  $match_days_allowed Allowed match days.
     *
     * @return self
     */
    public function match_day( ?int $match_day, string $field_ref, bool $match_day_restriction = false, array $match_days_allowed = [] ): self {
        $error_field = 'matchday-' . $field_ref;
        if ( empty( $match_day ) && 0 !== $match_day ) {
            $this->add_error( $error_field, Competition_Error::MATCH_DAY_NOT_SELECTED );
        } elseif ( $match_day_restriction ) {
            if ( ! empty( $match_days_allowed ) && empty( $match_days_allowed[ $match_day ] ) ) {
                $this->add_error( $error_field, Competition_Error::MATCH_DAY_NOT_VALID_FOR_EVENT );
            }
        }
        return $this;
    }

    /**
     * Checks that a match time is selected and within the allowed start times.
     *
     * @param ?string $match_time Match time.
     * @param string  $field_ref Field reference suffix.
     * @param ?int    $match_day Match day.
     * @param ?array  $start_times Allowed start times keyed by weekday/weekend.
     *
     * @return self
     */
    public function match_time( ?string $match_time, string $field_ref, ?int $match_day = null, ?array $start_times = [] ): self {
        $error_field = 'matchtime-' . $field_ref;
        if ( empty( $match_time ) ) {
            $this->add_error( $error_field, Competition_Error::MATCH_TIME_NOT_SELECTED );
        } elseif ( isset( $match_day ) && $match_day >= 0 ) {
            $match_time = substr( $match_time, 0, 5 );
            $index      = ( $match_day <= 4 ) ? 'weekday' : 'weekend';
            if ( isset( $start_times[ $index ] ) ) {
                if ( $match_time < $start_times[ $index ]['min'] ) {
                    $this->add_error( $error_field, Competition_Error::MATCH_TIME_LESS_THAN_EARLIEST_START );
                } elseif ( $match_time > $start_times[ $index ]['max'] ) {
                    $this->add_error( $error_field, Competition_Error::MATCH_TIME_GREATER_THAN_LATEST_START );
                }
            }
        }
        return $this;
    }

    /**
     * Checks that the number of courts available is given.
     *
     * @param ?int $num_courts_available Number of courts available.
     *
     * @return self
     */
    public function num_courts_available( ?int $num_courts_available ): self {
        if ( empty( $num_courts_available ) ) {
            $this->add_error( 'numCourtsAvailable', Competition_Error::COURTS_AVAILABLE_REQUIRED );
        }
        return $this;
    }

    /**
     * Checks that enough courts are available for the teams playing on a day and time.
     *
     * @param int    $num_courts_available Number of courts available.
     * @param array  $court_data Courts and teams for the slot.
     * @param string $match_day Match day.
     * @param string $match_time Match time.
     *
     * @return self
     */
    public function court_needs( int $num_courts_available, array $court_data, string $match_day, string $match_time ): self {
        $court_needs        = $court_data['courts'] / $court_data['teams'];
        $court_needs_by_day = $court_needs * ceil( $court_data['teams'] / 2 );
        if ( $court_needs_by_day > $num_courts_available ) {
            $error_field = 'numCourtsAvailable';
            $this->add_error(
                $error_field,
                Competition_Error::NOT_ENOUGH_COURTS,
                400,
                [
                    'match_day'     => $match_day,
                    'match_time'    => $match_time,
                    'courts_needed' => $court_needs_by_day,
                ]
            );
        }
        return $this;
    }

    /**
     * Checks that the match time does not overlap a scheduled match.
     *
     * @param string $match_time Match time.
     * @param string $schedule_time Time of an already scheduled match.
     * @param string $field_ref Field reference suffix.
     *
     * @return self
     */
    public function match_overlap( string $match_time, string $schedule_time, string $field_ref ): self {
        $date_format = '!H:i:s';
        $start_time  = DateTime::createFromFormat( $date_format, $match_time );
        $error_field = 'matchtime-' . $field_ref;
        try {
            if ( false === $start_time ) {
                $this->add_error( $error_field, Competition_Error::INVALID_TIME );
                return $this;
            }
            $start_time->modify( '-2 hours' );
            $end_time = DateTime::createFromFormat( $date_format, $match_time );
            $end_time->modify( '+2 hours' );
            $current_match_time = DateTime::createFromFormat( $date_format, $schedule_time );
            if ( false !== $current_match_time && $current_match_time > $start_time && $current_match_time < $end_time ) {
                $this->add_error( $error_field, Competition_Error::MATCH_OVERLAP );
            }
        } catch ( DateMalformedStringException | Throwable ) {
            $this->add_error( $error_field, Competition_Error::INVALID_TIME );
        }
        return $this;
    }

    /**
     * Records a lower-numbered team scheduled at the weekend.
     *
     * @param string $field_ref Field reference suffix.
     *
     * @return self
     */
    public function weekend_match( string $field_ref ): self {
        $this->add_error( 'matchday-' . $field_ref, Competition_Error::ONLY_HIGHEST_TEAMS_AT_WEEKEND );
        return $this;
    }

    /**
     * Checks that weekday slots are full before weekend games are allowed.
     *
     * @param string $slots Number of free weekday slots.
     *
     * @return self
     */
    public function free_slots( string $slots ): self {
        if ( intval( $slots ) < 1 ) {
            $this->add_error( 'event', Competition_Error::WEEKEND_GAMES_WITH_FREE_WEEKDAY );
        }
        return $this;
    }

    /**
     * Checks that the entry rules have been accepted.
     *
     * @param bool $acceptance Whether the rules were accepted.
     *
     * @return self
     */
    public function entry_acceptance( bool $acceptance ): self {
        if ( empty( $acceptance ) ) {
            $this->add_error( 'acceptance', Competition_Error::YOU_MUST_AGREE_TO_THE_RULES );
        }
        return $this;
    }

    /**
     * Checks that the event is given and exists.
     *
     * @param object|int|null|string $event Event object, id or name.
     *
     * @return self
     * @throws LogicException When the required repository is not configured.
     */
    public function event( object|int|null|string $event = null ): self {
        if ( empty( $event ) ) {
            $this->add_error( 'event', Competition_Error::EVENT_ID_NOT_FOUND, 404 );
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
            $this->add_error( 'event', Competition_Error::EVENT_NOT_FOUND, 404 );
        }
        return $this;
    }

    /**
     * Sets the top-level message.
     *
     * @param ?string $msg Message, or null to clear.
     *
     * @return self
     */
    public function set_message( ?string $msg ): self {
        $this->msg = $msg;
        return $this;
    }

    /**
     * Marks the validation as failed with an optional top-level message.
     *
     * @param ?string $message Message, or null to keep the current one.
     * @param int     $status HTTP status.
     *
     * @return self
     */
    public function mark_error( ?string $message = null, int $status = 400 ): self {
        $this->error  = true;
        $this->status = $status;
        if ( null !== $message ) {
            $this->msg = $message;
        }
        return $this;
    }

    /**
     * Imports errors from a validation exception, keeping codes and context for coded fields.
     *
     * @param Validation_Failed_Exception $e Exception raised by a service.
     * @param int                         $status HTTP status.
     *
     * @return self
     */
    public function import_exception( Validation_Failed_Exception $e, int $status = 400 ): self {
        $fields = array_keys( $e->errors );
        foreach ( $fields as $field ) {
            $code = $e->codes[ $field ] ?? null;
            if ( null !== $code && null !== Competition_Error::tryFrom( (string) $code ) ) {
                $this->add_error( (string) $field, Competition_Error::from( (string) $code ), $status, $e->contexts[ $field ] ?? [] );
            } else {
                $this->set_errors( (string) $field, (string) $e->errors[ $field ], $status );
            }
        }
        if ( empty( $fields ) ) {
            $this->mark_error( null, $status );
        }
        return $this;
    }

    /**
     * Imports legacy text errors (no codes) from parallel field and message lists.
     *
     * @param array $fields Error fields.
     * @param array $messages Error messages, parallel to the fields.
     * @param int   $status HTTP status.
     *
     * @return self
     */
    public function import_errors( array $fields, array $messages, int $status = 400 ): self {
        foreach ( $fields as $index => $field ) {
            $this->set_errors( (string) $field, (string) ( $messages[ $index ] ?? '' ), $status );
        }
        if ( empty( $fields ) ) {
            $this->mark_error( null, $status );
        }
        return $this;
    }

    /**
     * Records an error whose text was built by a legacy service (no code).
     *
     * @param string $field Field name.
     * @param string $message Message text.
     * @param int    $status HTTP status.
     *
     * @return void
     */
    public function set_errors( string $field, string $message, int $status = 400 ): void {
        $this->error         = true;
        $this->err_flds[]    = $field;
        $this->err_msgs[]    = $message;
        $this->err_codes[]   = null;
        $this->err_context[] = [];
        $this->err_statuses[ array_key_last( $this->err_flds ) ] = $status;
        $this->status = $status;
    }

    /**
     * Records a coded error; the outer layer maps the code and context to text.
     *
     * @param string               $field Field name.
     * @param Competition_Error    $error Error code.
     * @param int|null             $status HTTP status.
     * @param array<string,scalar> $context Scalar context.
     *
     * @return self
     */
    public function add_error( string $field, Competition_Error $error, ?int $status = null, array $context = [] ): self {
        $this->error         = true;
        $this->err_flds[]    = $field;
        $this->err_msgs[]    = $error->value;
        $this->err_codes[]   = $error->value;
        $this->err_context[] = $context;
        if ( null !== $status ) {
            $index                        = array_key_last( $this->err_flds );
            $this->err_statuses[ $index ] = $status;
            $this->status                 = $status;
        }

        return $this;
    }

    /**
     * Reports whether any error was recorded.
     *
     * @return bool
     */
    public function has_errors(): bool {
        return $this->error;
    }

    /**
     * Reads the error fields in the order raised.
     *
     * @return array
     */
    public function get_error_fields(): array {
        return $this->err_flds;
    }

    /**
     * Reads the error entries: codes for coded errors, text for legacy errors.
     *
     * @return array
     */
    public function get_error_messages(): array {
        return $this->err_msgs;
    }

    /**
     * Reads the error codes, null for legacy text errors.
     *
     * @return array
     */
    public function get_error_codes(): array {
        return $this->err_codes;
    }

    /**
     * Reads the scalar context for each error.
     *
     * @return array
     */
    public function get_error_context(): array {
        return $this->err_context;
    }

    /**
     * Reads the HTTP status per error index.
     *
     * @return array
     */
    public function get_error_statuses(): array {
        return $this->err_statuses;
    }

    /**
     * Reads the HTTP status, defaulting to 400.
     *
     * @return int
     */
    public function get_status(): int {
        return $this->status ?? 400;
    }

    /**
     * Reads the first error entry.
     *
     * @return ?string
     */
    public function get_first_error_message(): ?string {
        return $this->err_msgs[0] ?? null;
    }

    /**
     * Reads the top-level message.
     *
     * @return ?string
     */
    public function get_message(): ?string {
        return $this->msg;
    }

    /**
     * Builds the error details for the response.
     *
     * @return stdClass
     */
    public function get_details(): stdClass {
        $details              = new stdClass();
        $details->error       = $this->error;
        $details->err_flds    = $this->err_flds;
        $details->err_msgs    = $this->err_msgs;
        $details->err_codes   = $this->err_codes;
        $details->err_context = $this->err_context;
        $details->msg         = $this->msg;
        if ( $this->error && empty( $this->status ) ) {
            $this->status = 400;
        }
        $details->status = $this->status;

        return $details;
    }
}
