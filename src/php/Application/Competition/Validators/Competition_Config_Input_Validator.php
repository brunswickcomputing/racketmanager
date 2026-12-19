<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Competition\Validators;

use Racketmanager\Application\Common\Age_Group_Lookup;
use Racketmanager\Application\Common\Competition_Type_Lookup;
use Racketmanager\Application\Competition\Competition_Error;
use Racketmanager\Application\Competition\Ports\Competition_Season_Config_Validator_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Lookup_Interface;
use Racketmanager\Domain\Competition\Competition_Config_Policy;
use stdClass;
use Throwable;

/**
 * Validates competition configuration input and records field-specific validation errors.
 *
 * Provides a fluent validation interface for required competition settings, including
 * competition identity, type, entry rules, team limits, scoring configuration, fixture
 * generation options, point formats, and match scheduling defaults.
 *
 * Validation failures are accumulated internally so callers can inspect whether any
 * error occurred, which fields failed validation, and their codes and scalar context.
 * The validator does not stop at the first failure, allowing multiple input
 * problems to be reported together.
 *
 * An optional competition service may be supplied for validations that require access
 * to competition data or related domain services.
 */
final class Competition_Config_Input_Validator implements Competition_Season_Config_Validator_Interface {

    public private(set) bool $error        = false;
    public private(set) array $err_flds    = [];
    public private(set) array $err_codes   = [];
    public private(set) array $err_context = [];
    public private(set) ?int $status       = null;
    public private(set) ?string $msg_code  = null;

    /**
     * Initialises the instance with an optional competition service.
     *
     * @param Competition_Lookup_Interface|null $competition_service Competition service used by the instance, or null if unavailable.
     *
     * @return void
     */
    public function __construct(
        private readonly ?Competition_Lookup_Interface $competition_service = null,
    ) {
    }

    /**
     * Validates that a name has been specified.
     *
     * @param string|null $name Name value to validate, or null if not provided.
     *
     * @return self Current instance after validation.
     */
    public function name( ?string $name ): self {
        if ( ! $name ) {
            $this->add_error( 'name', Competition_Error::NAME_MUST_BE_SPECIFIED );
        }

        return $this;
    }

    /**
     * Validates that a sport value has been specified.
     *
     * @param string|null $sport Sport value to validate.
     *
     * @return self Current instance.
     */
    public function sport( ?string $sport ): self {
        if ( ! $sport ) {
            $this->add_error( 'sport', Competition_Error::SPORT_MUST_BE_SPECIFIED );
        }

        return $this;
    }

    /**
     * Validates that a competition type has been provided and is valid.
     *
     * @param string|null $type Competition type to validate.
     *
     * @return self Current instance.
     */
    public function competition_type( ?string $type ): self {
        if ( empty( $type ) ) {
            $this->add_error( 'type', Competition_Error::COMPETITION_TYPE_NOT_SPECIFIED );
        } else {
            $valid = Competition_Type_Lookup::label( $type );
            if ( ! $valid ) {
                $this->add_error( 'type', Competition_Error::COMPETITION_TYPE_NOT_VALID );
            }
        }

        return $this;
    }

    /**
     * Validates that a type value has been specified.
     *
     * @param string|null $type Type value to validate.
     *
     * @return self Current instance.
     */
    public function type( ?string $type ): self {
        if ( ! $type ) {
            $this->add_error( 'type', Competition_Error::TYPE_MUST_BE_SPECIFIED );
        }

        return $this;
    }

    /**
     * Validates that an entry type value has been specified.
     *
     * @param string|null $entry_type Entry type value to validate.
     *
     * @return self Current instance.
     */
    public function entry_type( ?string $entry_type ): self {
        if ( ! $entry_type ) {
            $this->add_error( 'entry_type', Competition_Error::ENTRY_TYPE_MUST_BE_SPECIFIED );
        }

        return $this;
    }

    /**
     * Validates that an age group has been specified and is valid.
     *
     * @param string|null $age_group Age group value to validate.
     *
     * @return self Current instance.
     */
    public function age_group( ?string $age_group ): self {
        if ( empty( $age_group ) ) {
            $this->add_error( 'age_group', Competition_Error::AGE_GROUP_NOT_SPECIFIED );
        } else {
            $valid = Age_Group_Lookup::label( $age_group );
            if ( ! $valid ) {
                $this->add_error( 'age_group', Competition_Error::AGE_GROUP_NOT_VALID );
            }
        }

        return $this;
    }

    /**
     * Validates that a grade value has been specified.
     *
     * @param string|null $grade Grade value to validate.
     *
     * @return self Current instance.
     */
    public function grade( ?string $grade ): self {
        if ( ! $grade ) {
            $this->add_error( 'grade', Competition_Error::GRADE_MUST_BE_SPECIFIED );
        }

        return $this;
    }

    /**
     * Validates that a maximum number of teams has been specified.
     *
     * @param int|null $max_teams Maximum number of teams to validate.
     *
     * @return self Current instance.
     */
    public function max_teams( ?int $max_teams ): self {
        if ( ! $max_teams ) {
            $this->add_error( 'max_teams', Competition_Error::MAXIMUM_TEAMS_MUST_BE_SPECIFIED );
        }

        return $this;
    }

    /**
     * Validates that the number of teams per club has been set.
     *
     * @param int|null $teams_per_club Number of teams per club to validate.
     *
     * @return self Current instance.
     */
    public function teams_per_club( ?int $teams_per_club ): self {
        if ( ! $teams_per_club ) {
            $this->add_error( 'teams_per_club', Competition_Error::NUMBER_OF_TEAMS_PER_CLUB_MUST_BE_SET );
        }

        return $this;
    }

    /**
     * Validates the number of promoted or relegated teams.
     *
     * @param int|null $teams_prom_relg Number of promoted or relegated teams to validate.
     * @param int|null $teams_per_club Maximum number of teams allowed per club.
     *
     * @return self Current instance.
     */
    public function teams_prom_relg( ?int $teams_prom_relg, ?int $teams_per_club ): self {
        if ( ! $teams_prom_relg ) {
            $this->add_error( 'teams_prom_relg', Competition_Error::PROMOTED_RELEGATED_REQUIRED );
        } elseif ( ! Competition_Config_Policy::is_valid_promotion_relegation_count( $teams_prom_relg, $teams_per_club ) ) {
            $this->add_error( 'teams_prom_relg', Competition_Error::PROMOTED_RELEGATED_EXCEEDS_TEAMS );
        }

        return $this;
    }

    /**
     * Validates that the lowest promotion position has been specified.
     *
     * @param int|null $lowest_promotion Lowest promotion position to validate.
     *
     * @return self Current instance.
     */
    public function lowest_promotion( ?int $lowest_promotion ): self {
        if ( ! $lowest_promotion ) {
            $this->add_error( 'lowest_promotion', Competition_Error::LOWEST_PROMOTION_POSITION_MUST_BE_SET );
        }

        return $this;
    }

    /**
     * Validates that the maximum number of entries has been set.
     *
     * @param int|null $num_entries Maximum number of entries to validate.
     *
     * @return self Current instance.
     */
    public function num_entries( ?int $num_entries ): self {
        if ( ! $num_entries ) {
            $this->add_error( 'num_entries', Competition_Error::MAXIMUM_NUMBER_OF_ENTRIES_MUST_BE_SET );
        }

        return $this;
    }

    /**
     * Validates that a team ranking value has been specified.
     *
     * @param string|null $team_ranking Team ranking value to validate.
     *
     * @return self Current instance.
     */
    public function team_ranking( ?string $team_ranking ): self {
        if ( ! $team_ranking ) {
            $this->add_error( 'team_ranking', Competition_Error::RANKING_TYPE_MUST_BE_SET );
        }

        return $this;
    }

    /**
     * Validates that a point rule has been set.
     *
     * @param string|null $point_rule Point rule value to validate.
     *
     * @return self Current instance.
     */
    public function point_rule( ?string $point_rule ): self {
        if ( ! $point_rule ) {
            $this->add_error( 'point_rule', Competition_Error::POINT_RULE_MUST_BE_SET );
        }

        return $this;
    }

    /**
     * Validates that a scoring method has been set.
     *
     * @param string|null $scoring Scoring method to validate.
     *
     * @return self Current instance.
     */
    public function scoring( ?string $scoring ): self {
        if ( ! $scoring ) {
            $this->add_error( 'scoring', Competition_Error::SCORING_METHOD_MUST_BE_SET );
        }

        return $this;
    }

    /**
     * Validates that the number of sets has been specified.
     *
     * @param int|null $num_sets Number of sets to validate.
     *
     * @return self Current instance.
     */
    public function num_sets( ?int $num_sets ): self {
        if ( ! $num_sets ) {
            $this->add_error( 'num_sets', Competition_Error::NUMBER_OF_SETS_MUST_BE_SET );
        }

        return $this;
    }

    /**
     * Validates that a number of rubbers has been specified.
     *
     * @param int|null $num_rubbers Number of rubbers to validate.
     *
     * @return self Current instance.
     */
    public function num_rubbers( ?int $num_rubbers ): self {
        if ( ! $num_rubbers ) {
            $this->add_error( 'num_rubbers', Competition_Error::NUMBER_OF_RUBBERS_MUST_BE_SET );
        }

        return $this;
    }

    /**
     * Validates that the match date option has been set.
     *
     * @param bool|null $match_date_option Match date option value to validate.
     *
     * @return self Current instance.
     */
    public function match_date_option( ?bool $match_date_option ): self {
        if ( is_null( $match_date_option ) ) {
            $this->add_error( 'fixed_match_dates', Competition_Error::MATCH_DATE_OPTION_MUST_BE_SET );
        }

        return $this;
    }

    /**
     * Validates that a fixture type value has been set.
     *
     * @param bool|null $fixture_type Fixture type value to validate.
     *
     * @return self Current instance.
     */
    public function fixture_type( ?bool $fixture_type ): self {
        if ( is_null( $fixture_type ) ) {
            $this->add_error( 'home_away', Competition_Error::FIXTURE_TYPES_MUST_BE_SET );
        }

        return $this;
    }

    /**
     * Validates that a round length value has been set.
     *
     * @param int|null $round_length Round length value to validate.
     *
     * @return self Current instance.
     */
    public function round_length( ?int $round_length ): self {
        if ( ! $round_length ) {
            $this->add_error( 'round_length', Competition_Error::ROUND_LENGTH_MUST_BE_SET );
        }

        return $this;
    }

    /**
     * Validates that a fixture gap value has been specified.
     *
     * @param int|null $fixture_gap Fixture gap value to validate.
     *
     * @return self Current instance.
     */
    public function fixture_gap( ?int $fixture_gap ): self {
        if ( is_null( $fixture_gap ) ) {
            $this->add_error( 'home_away_diff', Competition_Error::DIFFERENCE_BETWEEN_FIXTURES_MUST_BE_SET );
        }

        return $this;
    }

    /**
     * Validates that the number of filler weeks has been set.
     *
     * @param int|null $filler_weeks Number of filler weeks to validate.
     *
     * @return self Current instance.
     */
    public function filler_weeks( ?int $filler_weeks ): self {
        if ( is_null( $filler_weeks ) ) {
            $this->add_error( 'filler_weeks', Competition_Error::NUMBER_OF_FILLER_WEEKS_MUST_BE_SET );
        }

        return $this;
    }

    /**
     * Validates that a point format value has been set.
     *
     * @param string|null $point_format Point format value to validate.
     *
     * @return self Current instance.
     */
    public function point_format( ?string $point_format ): self {
        if ( ! $point_format ) {
            $this->add_error( 'point_format', Competition_Error::POINT_FORMAT_MUST_BE_SET );
        }

        return $this;
    }

    /**
     * Validates that a secondary point format value has been set.
     *
     * @param string|null $point_format Secondary point format value to validate.
     *
     * @return self Current instance.
     */
    public function point_2_format( ?string $point_format ): self {
        if ( ! $point_format ) {
            $this->add_error( 'point_2_format', Competition_Error::SECONDARY_POINT_FORMAT_MUST_BE_SET );
        }

        return $this;
    }

    /**
     * Validates that the number of matches per page has been set.
     *
     * @param int|null $num_matches_per_page Number of matches per page to validate.
     *
     * @return self Current instance.
     */
    public function num_matches_per_page( ?int $num_matches_per_page ): self {
        if ( ! $num_matches_per_page ) {
            $this->add_error( 'num_matches_per_page', Competition_Error::NUMBER_OF_MATCHES_PER_PAGE_MUST_BE_SET );
        }

        return $this;
    }

    /**
     * Validates that a default match start time has been set with hour and minutes values.
     *
     * @param array|null $default_match_start_time Default match start time data to validate.
     *
     * @return self Current instance.
     */
    public function default_match_start_time( ?array $default_match_start_time ): self {
        if ( ! $default_match_start_time ) {
            $this->add_error( 'default_match_start_time', Competition_Error::DEFAULT_MATCH_START_TIME_MUST_BE_SET );
        } elseif ( ! isset( $default_match_start_time['hour'] ) ) {
            $this->add_error( 'default_match_start_time', Competition_Error::DEFAULT_MATCH_START_TIME_HOUR_NOT_SET );
        } elseif ( ! isset( $default_match_start_time['minutes'] ) ) {
            $this->add_error( 'default_match_start_time', Competition_Error::DEFAULT_MATCH_START_TIME_MINUTES_NOT_SET );
        }

        return $this;
    }

    /**
     * Validates match day restrictions and required weekday or weekend start time ranges.
     *
     * @param bool|null  $match_day_restriction Whether match days are restricted.
     * @param array|null $match_days_allowed Allowed match days keyed by day number.
     * @param array|null $start_time Start time limits for weekday and weekend fixtures.
     *
     * @return self Current instance.
     */
    public function match_day_restriction( ?bool $match_day_restriction, ?array $match_days_allowed, ?array $start_time ): self {
        if ( ! empty( $match_day_restriction ) && empty( $match_days_allowed ) ) {
            $this->add_error( 'match_day_restriction', Competition_Error::FIXTURE_TYPES_MUST_BE_SET );
        }

        foreach ( $this->get_applicable_time_periods( $match_day_restriction, $match_days_allowed ) as $period ) {
            $this->validate_start_time_period( $period, $start_time[ $period ] ?? null );
        }

        return $this;
    }

    /**
     * Determines which fixture periods (weekday, weekend) require start time validation.
     *
     * @param bool|null  $match_day_restriction Whether match days are restricted.
     * @param array|null $match_days_allowed Allowed match days keyed by day number.
     *
     * @return list<string> Applicable period keys ('weekday' and/or 'weekend').
     */
    private function get_applicable_time_periods( ?bool $match_day_restriction, ?array $match_days_allowed ): array {
        if ( empty( $match_day_restriction ) ) {
            return [ 'weekday', 'weekend' ];
        }

        if ( empty( $match_days_allowed ) ) {
            return [];
        }

        $periods = [];
        foreach ( array_keys( $match_days_allowed ) as $day ) {
            $periods[ $day < 5 ? 'weekday' : 'weekend' ] = true;
        }

        return array_keys( $periods );
    }

    /**
     * Validates min and max start time bounds for a specific period.
     *
     * @param string     $period Period identifier ('weekday' or 'weekend').
     * @param array|null $times Time configuration containing min and max start times.
     *
     * @return void
     */
    private function validate_start_time_period( string $period, ?array $times ): void {
        $min = $times['min'] ?? null;
        $max = $times['max'] ?? null;

        $messages = [
            'weekday' => [
                'min'   => Competition_Error::MINIMUM_WEEKDAY_START_TIME_MUST_BE_SET,
                'max'   => Competition_Error::MAXIMUM_WEEKDAY_START_TIME_MUST_BE_SET,
                'range' => Competition_Error::WEEKDAY_MAX_START_BEFORE_MIN,
            ],
            'weekend' => [
                'min'   => Competition_Error::MINIMUM_WEEKEND_START_TIME_MUST_BE_SET,
                'max'   => Competition_Error::MAXIMUM_WEEKEND_START_TIME_MUST_BE_SET,
                'range' => Competition_Error::WEEKEND_MAX_START_BEFORE_MIN,
            ],
        ];

        if ( empty( $min ) ) {
            $this->add_error( "min_start_time_$period", $messages[ $period ]['min'] );
        }

        if ( empty( $max ) ) {
            $this->add_error( "max_start_time_$period", $messages[ $period ]['max'] );
        } elseif ( ! empty( $min ) && ! Competition_Config_Policy::is_valid_start_time_range( (string) $min, (string) $max ) ) {
            $this->add_error( "max_start_time_$period", $messages[ $period ]['range'] );
        }
    }

    /**
     * Validates that the number of match days has been set.
     *
     * @param int|null $num_match_days Number of match days to validate.
     *
     * @return self Current instance.
     */
    public function num_match_days( ?int $num_match_days ): self {
        if ( ! $num_match_days ) {
            $this->add_error( 'num_match_days', Competition_Error::NUMBER_OF_MATCH_DAYS_MUST_BE_SET );
        }

        return $this;
    }

    /**
     * Validates that a date value has been specified and follows chronological order when compared to a previous date.
     *
     * @param string|null $date Date value to validate.
     * @param string|null $type Optional date type used to identify the field and error message.
     * @param string|null $prev_date Optional previous date to compare against.
     * @param string|null $prev_type Optional previous date type used in the chronological order error message.
     *
     * @return self Current instance.
     */
    public function date( ?string $date, ?string $type = null, ?string $prev_date = null, ?string $prev_type = null ): self {
        $field_suffix = $type ? '_' . $type : '';
        $error_field  = 'date' . $field_suffix;

        if ( empty( $date ) ) {
            if ( $type ) {
                $this->add_error( $error_field, Competition_Error::DATE_MUST_BE_SET, 400, [ 'type' => $type ] );
            } else {
                $this->add_error( $error_field, Competition_Error::UNTYPED_DATE_REQUIRED );
            }
        } elseif ( ! empty( $prev_date ) && ! Competition_Config_Policy::is_chronological_date_order( $date, $prev_date ) ) {
            $this->add_error(
                $error_field,
                Competition_Error::DATE_ORDER,
                400,
                [
                    'type'      => ucfirst( (string) $type ),
                    'prev_type' => (string) $prev_type,
                ]
            );
        }

        return $this;
    }

    /**
     * Validates that fee lead time is set when required for the specified competition and event.
     *
     * @param string|null $lead_time Fee lead time value to validate.
     * @param string|null $competition Competition value used to determine fee lead time requirements.
     * @param string|null $event Event value used to determine fee lead time requirements.
     *
     * @return self Current instance.
     */
    public function fees( ?string $lead_time, ?string $competition, ?string $event ): self {
        if ( Competition_Config_Policy::is_fee_lead_time_missing( $lead_time, $competition, $event ) ) {
            $this->add_error( 'feeLeadTime', Competition_Error::FEE_LEAD_TIME_MUST_BE_SET );
        }

        return $this;
    }

    /**
     * Validates that an age limit value has been specified.
     *
     * @param string|null $age_limit Age limit value to validate.
     *
     * @return self Current instance.
     */
    public function age_limit( ?string $age_limit ): self {
        if ( ! $age_limit ) {
            $this->add_error( 'age_limit', Competition_Error::AGE_LIMIT_MUST_BE_SPECIFIED );
        }

        return $this;
    }

    /**
     * Validates that an age offset value has been specified.
     *
     * @param string|null $age_offset Age offset value to validate.
     *
     * @return self Current instance.
     */
    public function age_offset( ?string $age_offset ): self {
        if ( is_null( $age_offset ) ) {
            $this->add_error( 'age_offset', Competition_Error::AGE_OFFSET_MUST_BE_SPECIFIED );
        }

        return $this;
    }

    /**
     * Validates that an offset value has been specified.
     *
     * @param string|null $offset Offset value to validate.
     *
     * @return self Current instance.
     */
    public function offset( ?string $offset ): self {
        if ( is_null( $offset ) ) {
            $this->add_error( 'offset', Competition_Error::OFFSET_MUST_BE_SPECIFIED );
        }

        return $this;
    }

    /**
     * Validates that a primary league has been specified.
     *
     * @param int|null $primary_league Primary league identifier to validate.
     *
     * @return self Current instance.
     */
    public function primary_league( ?int $primary_league ): self {
        if ( empty( $primary_league ) ) {
            $this->add_error( 'primary_league', Competition_Error::PRIMARY_LEAGUE_MUST_BE_SPECIFIED );
        }

        return $this;
    }

    /**
     * Validates a competition identifier or name against the competition service.
     *
     * @param int|string|null $competition Competition ID or name to validate.
     * @param bool            $exists Whether the competition is expected to exist.
     *
     * @return self Current instance.
     */
    public function competition( int|string|null $competition, bool $exists = true ): self {
        $error_field = 'competition';
        if ( empty( $competition ) ) {
            $this->add_error( $error_field, Competition_Error::COMPETITION_NOT_SPECIFIED, 404 );
            return $this;
        }

        if ( $this->competition_service ) {
            try {
                $comp = is_numeric( $competition )
                    ? $this->competition_service->get_by_id( (int) $competition )
                    : $this->competition_service->get_competition( str_replace( '-', ' ', (string) $competition ), 'name' );
            } catch ( Throwable ) {
                $comp = null;
            }
        } else {
            $comp = null;
        }

        if ( ! $comp ) {
            if ( $exists ) {
                $this->add_error( $error_field, Competition_Error::COMPETITION_NOT_FOUND, 404 );
            }
        } elseif ( ! $exists ) {
                $this->add_error( $error_field, Competition_Error::COMPETITION_ALREADY_FOUND, 400 );
        }

        return $this;
    }

    /**
     * Validates that a season value has been provided.
     *
     * @param string|null $season Season value to validate.
     *
     * @return self Current instance.
     */
    public function season( ?string $season ): self {
        if ( empty( $season ) ) {
            $this->add_error( 'season', Competition_Error::SEASON_IS_REQUIRED, 400 );
        }

        return $this;
    }

    /**
     * Validates that a venue has been specified.
     *
     * @param int|null $venue Venue identifier to validate.
     *
     * @return self Current instance.
     */
    public function venue( ?int $venue ): self {
        if ( empty( $venue ) ) {
            $this->add_error( 'venue', Competition_Error::VENUE_IS_REQUIRED );
        }

        return $this;
    }

    /**
     * Validates that an event name is unique within the provided events.
     *
     * @param string|null $name Event name to validate.
     * @param array       $events Existing events to check against.
     *
     * @return self Current instance.
     */
    public function event_name_unique( ?string $name, array $events ): self {
        if ( ! Competition_Config_Policy::is_event_name_unique( $name, $events ) ) {
            $this->add_error( 'name', Competition_Error::EVENT_ALREADY_EXISTS );
            $this->msg_code = Competition_Error::EVENT_ALREADY_EXISTS->value;
        }

        return $this;
    }

    /**
     * Records an error for the specified field and sets the response status when applicable.
     *
     * @param string            $error_field Field associated with the error.
     * @param Competition_Error $error Error code to record.
     * @param int               $status Status code to set when no status has been set or the current status is the default.
     * @param array             $context Scalar placeholder values for the message.
     *
     * @return void
     */
    private function add_error( string $error_field, Competition_Error $error, int $status = 400, array $context = [] ): void {
        $this->error         = true;
        $this->err_flds[]    = $error_field;
        $this->err_codes[]   = $error->value;
        $this->err_context[] = $context;

        if ( null === $this->status || 400 === $this->status ) {
            $this->status = $status;
        }
    }

    /**
     * Determines whether any errors are present.
     *
     * @return bool True if errors exist, false otherwise.
     */
    public function has_errors(): bool {
        return $this->error;
    }

    /**
     * Retrieves the fields that currently have errors.
     *
     * @return array Error field identifiers.
     */
    public function get_error_fields(): array {
        return $this->err_flds;
    }

    /**
     * Retrieves the stored error codes.
     *
     * @return array Error codes.
     */
    public function get_error_messages(): array {
        return $this->err_codes;
    }

    /**
     * Gets the current status code.
     *
     * @return int Current status code, or 400 when no status has been set.
     */
    public function get_status(): int {
        return $this->status ?? 400;
    }

    /**
     * Gets the first stored error code.
     *
     * @return string|null First error code, or null if no errors exist.
     */
    public function get_first_error_message(): ?string {
        return $this->err_codes[0] ?? null;
    }

    /**
     * Retrieves the current result details, including errors, messages, and status.
     *
     * @return object Details object containing error state, error fields, error messages, message, and status.
     */
    public function get_details(): object {
        $details              = new stdClass();
        $details->error       = $this->error;
        $details->err_flds    = $this->err_flds;
        $details->err_codes   = $this->err_codes;
        $details->err_context = $this->err_context;
        $details->msg_code    = $this->msg_code;
        if ( $this->error && empty( $this->status ) ) {
            $this->status = 400;
        }
        $details->status = $this->status;

        return $details;
    }
}
