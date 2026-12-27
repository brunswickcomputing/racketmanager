<?php
/**
 * Competition admin page view model preparation.
 *
 * @package RacketManager
 */

declare( strict_types=1 );

namespace Racketmanager\Admin\Presenters;

use Racketmanager\Admin\View_Models\Error_Bag;
use Racketmanager\Admin\View_Models\Season_Modify_Page_View_Model;
use Racketmanager\Admin\View_Models\Tournament_Competition_Config_Page_View_Model;
use Racketmanager\Infrastructure\Wordpress\Messages\Point_Format_Lookup;
use Racketmanager\Infrastructure\Wordpress\Messages\Sport_Lookup;
use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Domain\Tournament\Tournament;
use Racketmanager\Application\Club\Ports\Club_Query_Service_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Event_Query_Interface;
use Racketmanager\Application\Competition\Ports\Competition_Overview_Query_Interface;
use Racketmanager\Application\Ports\Charge_Service_Interface;
use Racketmanager\Application\Competition\Ports\Season_Service_Interface;
use Throwable;
use TypeError;

/**
 * Assembles view models for administrative competition pages.
 *
 * Coordinates competition, club, season, and finance services to prepare normalised data for
 * configuration and season management screens, including submitted form values, validation
 * errors, related clubs, events, season details, and fee information.
 */
final readonly class Admin_Competition_Page_Presenter {

    private const array CONFIG_FORM_FIELDS      = array(
        'sport',
        'mode',
        'entry_type',
        'age_group',
        'competition_code',
        'grade',
        'max_teams',
        'num_entries',
        'teams_per_club',
        'teams_prom_relg',
        'lowest_promotion',
        'team_ranking',
        'point_rule',
        'scoring',
        'num_sets',
        'num_rubbers',
        'reverse_rubbers',
        'fixed_match_dates',
        'home_away',
        'round_length',
        'home_away_diff',
        'filler_weeks',
        'match_day_restriction',
        'match_day_weekends',
        'match_days_allowed',
        'point_format',
        'point_2_format',
        'num_matches_per_page',
        'rules',
        'standings',
        'num_courts_available',
    );
    private const array BOOLEAN_CHECKBOX_FIELDS = array( 'reverse_rubbers', 'match_day_restriction', 'match_day_weekends' );
    private const array ARRAY_CHECKBOX_FIELDS   = array( 'match_days_allowed', 'rules' );

    private const array INT_FORM_FIELDS = array(
        'venue'            => 'venue',
        'max_teams'        => 'max_teams',
        'teams_per_club'   => 'teams_per_club',
        'teams_prom_relg'  => 'teams_prom_relg',
        'lowest_promotion' => 'lowest_promotion',
        'num_match_days'   => 'num_match_days',
        'round_length'     => 'round_length',
        'home_away_diff'   => 'home_away_diff',
        'filler_weeks'     => 'filler_weeks',
        'feeLeadTime'      => 'fee_lead_time',
    );

    private const array TEXT_FORM_FIELDS = array(
        'dateStart' => 'date_start',
        'dateEnd'   => 'date_end',
        'dateOpen'  => 'date_open',
        'dateClose' => 'date_closing',
        'grade'     => 'grade',
    );

    private const array BOOL_FORM_FIELDS = array(
        'homeAway'        => 'home_away',
        'fixedMatchDates' => 'fixed_match_dates',
    );

    private const array FLOAT_FORM_FIELDS = array(
        'feeClub' => 'fee_competition',
        'feeTeam' => 'fee_event',
    );

    /**
     * Initialises the service with required dependencies.
     *
     * @param Competition_Event_Query_Interface    $competition_event Competition event port.
     * @param Competition_Overview_Query_Interface $competition_overview Competition overview port.
     * @param Club_Query_Service_Interface         $club_service Club service dependency.
     * @param Season_Service_Interface             $season_service Season service dependency.
     * @param Charge_Service_Interface             $finance_service Finance service dependency.
     * @param Sport_Lookup                         $sport_lookup Sport lookup.
     * @param Point_Format_Lookup                  $point_format_lookup Point format lookup.
     * @param Season_Modify_Form_Builder           $form_builder Season form builder.
     *
     * @return void
     */
    public function __construct(
        private Competition_Event_Query_Interface $competition_event,
        private Competition_Overview_Query_Interface $competition_overview,
        private Club_Query_Service_Interface $club_service,
        private Season_Service_Interface $season_service,
        private Charge_Service_Interface $finance_service,
        private Sport_Lookup $sport_lookup,
        private Point_Format_Lookup $point_format_lookup,
        private Season_Modify_Form_Builder $form_builder,
    ) {
    }

    /**
     * Builds the tournament competition configuration page view model.
     *
     * @param Competition     $competition Competition whose settings are used to build the configuration.
     * @param Tournament|null $tournament Tournament associated with the competition, or null when unavailable.
     * @param string          $tab Active configuration tab identifier.
     * @param array           $flash_data Flash data containing submitted form data and validation errors.
     *
     * @return Tournament_Competition_Config_Page_View_Model View model containing configuration data, options, related clubs, events, and errors.
     * @throws Throwable When retrieving clubs from the club service fails.
     */
    public function config( Competition $competition, ?Tournament $tournament, string $tab, array $flash_data ): Tournament_Competition_Config_Page_View_Model {
        $config    = $this->build_base_config( $competition );
        $title     = $competition->name ?? '';
        $form_data = $flash_data['form_data'] ?? array();
        if ( is_array( $form_data ) && $form_data ) {
            $title = $this->apply_form_data( $config, $form_data, $title );
        }
        return new Tournament_Competition_Config_Page_View_Model(
            competition: $competition,
            tournament: $tournament,
            rules_options: $this->competition_overview->get_rules_options( $competition->get_type() ),
            clubs: $this->affiliated_clubs(),
            events: $this->competition_event->get_events_for_competition( (int) $competition->get_id() ) ?? array(),
            sports: $this->sport_lookup->all(),
            point_formats: $this->point_format_lookup->all(),
            tab: $tab,
            errors: $this->errors( $flash_data ),
            config: $config,
            title: $title,
        );
    }

    /**
     * Builds a base configuration object from the competition settings.
     *
     * @param Competition $competition Competition used to populate the base configuration.
     *
     * @return object Configuration object containing the competition settings, type, and age group.
     * @throws Throwable If any competition accessor fails while building the configuration.
     */
    private function build_base_config( Competition $competition ): object {
        $config            = (object) $competition->get_settings();
        $config->type      = $competition->get_type();
        $config->age_group = $competition->age_group
                             ?? ( method_exists( $competition, 'get_age_group' ) ? $competition->get_age_group() : null );
        return $config;
    }

    /**
     * Applies submitted form data to the competition configuration and returns the resolved title.
     *
     * Mutates the provided configuration object by applying time, field, and checkbox overrides while
     * sanitising the submitted competition title when present.
     *
     * @param object               $config Mutable competition configuration object.
     * @param array<string, mixed> $form_data Submitted form data keyed by field name.
     * @param string               $title Current competition title used as a fallback.
     *
     * @return string Sanitised submitted title when provided, otherwise the original title.
     */
    private function apply_form_data( object $config, array $form_data, string $title ): string {
        if ( isset( $form_data['competition_title'] ) ) {
            $title = sanitize_text_field( wp_unslash( strval( $form_data['competition_title'] ) ) );
        }
        $this->apply_start_time_overrides( $config, $form_data );
        if ( isset( $form_data['default_match_start_time'] ) ) {
            $config->default_match_start_time = $this->parse_match_start_time( $form_data['default_match_start_time'] );
        }
        $this->apply_field_overrides( $config, $form_data );
        $this->reset_missing_checkboxes( $config, $form_data );
        return $title;
    }

    /**
     * Applies submitted weekday and weekend start-time overrides to the configuration.
     *
     * Mutates the given configuration object in place and initialises its start-time structure when it is missing or invalid.
     *
     * @param object               $config Configuration object to update.
     * @param array<string, mixed> $form_data Form data containing optional start-time override values.
     *
     * @return void
     */
    private function apply_start_time_overrides( object $config, array $form_data ): void {
        if ( ! isset( $config->start_time ) || ! is_array( $config->start_time ) ) {
            $config->start_time = $this->empty_start_time();
        }
        foreach ( array( 'weekday', 'weekend' ) as $period ) {
            foreach ( array( 'min', 'max' ) as $bound ) {
                $key = $bound . '_start_time_' . $period;
                if ( isset( $form_data[ $key ] ) ) {
                    $config->start_time[ $period ][ $bound ] = $form_data[ $key ];
                }
            }
        }
    }

    /**
     * Creates an empty start-time range for weekdays and weekends.
     *
     * @return array{weekday: array{min: null, max: null}, weekend: array{min: null, max: null}}
     */
    private function empty_start_time(): array {
        $range = array(
            'min' => null,
            'max' => null,
        );
        return array(
            'weekday' => $range,
            'weekend' => $range,
        );
    }

    /**
     * Parses a colon-separated match start time into hour and minute components.
     *
     * @param mixed $value Value to parse, expected in "HH:MM" format.
     *
     * @return mixed Array with hour, hours, and minutes keys when parseable; otherwise the original value.
     */
    private function parse_match_start_time( mixed $value ): mixed {
        $time = explode( ':', strval( $value ) );
        if ( 2 !== count( $time ) ) {
            return $value;
        }
        return array(
            'hour'    => intval( $time[0] ),
            'hours'   => intval( $time[0] ),
            'minutes' => intval( $time[1] ),
        );
    }

    /**
     * Applies submitted form values to matching configuration fields.
     *
     * Mutates the given configuration object in place, but only for keys listed in
     * the configured form field allowlist.
     *
     * @param object              $config Configuration object to update.
     * @param array<string,mixed> $form_data Submitted form data keyed by field name.
     *
     * @return void
     */
    private function apply_field_overrides( object $config, array $form_data ): void {
        foreach ( self::CONFIG_FORM_FIELDS as $key ) {
            if ( array_key_exists( $key, $form_data ) ) {
                $config->$key = $form_data[ $key ];
            }
        }
    }

    /**
     * Resets checkbox-backed configuration fields that are missing from submitted form data.
     *
     * Missing boolean checkbox fields are set to false, and missing array checkbox fields are set to an empty array on the provided configuration object.
     *
     * @param object               $config Configuration object to mutate with default checkbox values.
     * @param array<string, mixed> $form_data Submitted form data keyed by field name.
     *
     * @return void
     */
    private function reset_missing_checkboxes( object $config, array $form_data ): void {
        $defaults = array_merge( array_fill_keys( self::BOOLEAN_CHECKBOX_FIELDS, false ), array_fill_keys( self::ARRAY_CHECKBOX_FIELDS, array() ) );
        foreach ( $defaults as $key => $default ) {
            if ( ! array_key_exists( $key, $form_data ) ) {
                $config->$key = $default;
            }
        }
    }

    /**
     * Returns affiliated clubs from the club service.
     *
     * @return array Affiliated club records, or an empty array when the service returns a non-array value.
     *
     * @throws Throwable If retrieving clubs from the club service fails.
     */
    private function affiliated_clubs(): array {
        $clubs = $this->club_service->get_clubs( array( 'type' => 'affiliated' ) );
        return is_array( $clubs ) ? $clubs : array();
    }

    /**
     * Builds the view model for creating or editing a competition season.
     *
     * @param Competition $competition Competition that owns the season.
     * @param string|null $season Season name being edited or used as the initial season value.
     * @param bool        $edit_mode Whether the page is editing an existing season.
     * @param array       $flash_data Flash data containing submitted form values and validation errors.
     *
     * @return Season_Modify_Page_View_Model View model populated with competition, season, club, form, fee, and error data.
     * @throws Throwable When an unexpected error occurs.
     */
    public function season( Competition $competition, ?string $season, bool $edit_mode, array $flash_data ): Season_Modify_Page_View_Model {
        $current_season = $edit_mode ? $this->load_season_with_fees( $competition, $season ) : null;

        $form = $flash_data['form_data'] ?? array();
        if ( is_array( $form ) && $form ) {
            $current_season ??= (object) array( 'name' => $season ?? ( $form['season'] ?? null ) );
            $this->apply_season_form_data( $current_season, $form );
        }

        if ( null !== $current_season ) {
            $this->normalise_entry_events( $current_season );
        }

        $season_filter    = null !== $season && '' !== $season ? $season : null;
        $available_events = $this->competition_event->get_events_for_competition( (int) $competition->get_id(), $season_filter );
        $clubs            = $this->club_service->get_clubs();

        return $this->form_builder->build(
            $competition,
            $season,
            $edit_mode,
            $current_season,
            $this->season_service->get_all_seasons(),
            is_array( $clubs ) ? $clubs : array(),
            $available_events,
            $this->errors( $flash_data ),
            $this->page_message( $flash_data )
        );
    }

    /**
     * Loads a competition season and attaches its summarised fee data.
     *
     * @param Competition $competition Competition used to locate the season and related charges.
     * @param string|null $season Season name to load, or null to load the default matching season.
     *
     * @return object Season data enriched with summarized charge properties.
     * @throws Throwable If season lookup, charge retrieval, or charge summarization fails.
     */
    private function load_season_with_fees( Competition $competition, ?string $season ): object {
        $current_season = (object) $competition->get_season_by_name( $season );
        $charges        = $this->finance_service->get_charges_by_criteria(
            array(
                'competition' => $competition->get_id(),
                'season'      => $season,
            )
        );
        foreach ( $this->summarise_charges( $charges ) as $property => $value ) {
            $current_season->$property = $value;
        }
        return $current_season;
    }

    /**
     * Summarises charge fees and status into a single fee summary.
     *
     * Aggregates competition and event fees across all charges, records the last charge status encountered,
     * and preserves the charge ID only when exactly one charge is provided.
     *
     * @param array<int, object{fee_competition:int|float, fee_event:int|float, status:mixed, id?:mixed}> $charges Charges to summarise.
     *
     * @return array{fee_competition:int|float, fee_event:int|float, fee_status:mixed|null, fee_id:mixed|null} Summarised fee totals, status, and optional single-charge ID.
     */
    private function summarise_charges( array $charges ): array {
        $summary = array(
            'fee_competition' => 0,
            'fee_event'       => 0,
            'fee_status'      => null,
            'fee_id'          => null,
        );
        foreach ( $charges as $charge ) {
            $summary['fee_competition'] += $charge->fee_competition;
            $summary['fee_event']       += $charge->fee_event;
            $summary['fee_status']       = $charge->status;
        }
        if ( 1 === count( $charges ) ) {
            $summary['fee_competition'] = $charges[0]->fee_competition;
            $summary['fee_event']       = $charges[0]->fee_event;
            $summary['fee_id']          = $charges[0]->id;
        }
        return $summary;
    }

    /**
     * Applies submitted season form values to the current season object.
     *
     * Mutates the given season object by mapping configured integer, text, boolean, and float fields, and directly assigns entry events when provided as an array.
     *
     * @param object              $current_season Season object to update with submitted form data.
     * @param array<string,mixed> $form Submitted form data keyed by field name.
     *
     * @return void
     * @throws Throwable If applying any mapped field fails.
     */
    private function apply_season_form_data( object $current_season, array $form ): void {
        $this->apply_mapped_fields( $current_season, $form, self::INT_FORM_FIELDS, 'intval' );
        $this->apply_mapped_fields(
            $current_season,
            $form,
            self::TEXT_FORM_FIELDS,
            static fn( $value ) => sanitize_text_field( wp_unslash( strval( $value ) ) )
        );
        $this->apply_mapped_fields( $current_season, $form, self::BOOL_FORM_FIELDS, static fn( $value ) => 'true' === $value );
        $this->apply_mapped_fields( $current_season, $form, self::FLOAT_FORM_FIELDS, 'floatval' );

        if ( isset( $form['entry_events'] ) && is_array( $form['entry_events'] ) ) {
            $current_season->entry_events = $form['entry_events'];
        }
    }

    /**
     * Applies mapped scalar form values to an object.
     *
     * Mutates the target object by assigning cast form values to mapped properties only when the source key exists and contains a scalar value.
     *
     * @param object                   $target Object whose mapped properties will be updated.
     * @param array<array-key, mixed>  $form Form data keyed by source field name.
     * @param array<array-key, string> $field_map Map of form keys to target property names.
     * @param callable(scalar): mixed  $cast Callback used to cast each scalar form value before assignment.
     *
     * @return void
     * @throws Throwable If the cast callback fails while transforming a form value.
     */
    private function apply_mapped_fields( object $target, array $form, array $field_map, callable $cast ): void {
        foreach ( $field_map as $key => $property ) {
            if ( isset( $form[ $key ] ) && is_scalar( $form[ $key ] ) ) {
                $target->$property = $cast( $form[ $key ] );
            }
        }
    }

    /**
     * Normalises the current season entry event identifiers to integer values.
     *
     * Mutates the given season object by replacing `entry_events`, when present, with a re-indexed list of integer IDs.
     *
     * @param object $current_season Season object whose entry event IDs should be normalised.
     *
     * @return void
     * @throws TypeError If `entry_events` is set but is not an array.
     */
    private function normalise_entry_events( object $current_season ): void {
        if ( isset( $current_season->entry_events ) ) {
            $current_season->entry_events = array_values( array_map( 'intval', $current_season->entry_events ) );
        }
    }

    /**
     * Extracts a scalar page message from flash data.
     *
     * @param array<string, mixed> $flash_data Flash data that may contain a message value.
     *
     * @return string|null Message converted to a string, or null when no scalar message exists.
     */
    private function page_message( array $flash_data ): ?string {
        return isset( $flash_data['message'] ) && is_scalar( $flash_data['message'] )
            ? (string) $flash_data['message']
            : null;
    }

    /**
     * Creates an error bag from flash data when available.
     *
     * @param array $flash_data Flash data that may contain an errors array.
     *
     * @return Error_Bag Error bag populated from flash data or an empty error bag.
     */
    private function errors( array $flash_data ): Error_Bag {
        return is_array( $flash_data['errors'] ?? null ) ? new Error_Bag( $flash_data['errors'] ) : new Error_Bag();
    }
}
