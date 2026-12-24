<?php
/**
 * Season add/edit form display mapping.
 *
 * @package RacketManager
 * @subpackage Admin/Presenters
 */

declare( strict_types=1 );

namespace Racketmanager\Admin\Presenters;

use Racketmanager\Admin\View_Models\Error_Bag;
use Racketmanager\Admin\View_Models\Season_Event_Option_View;
use Racketmanager\Admin\View_Models\Season_Form_Field_View;
use Racketmanager\Admin\View_Models\Season_Modify_Page_View_Model;
use Racketmanager\Admin\View_Models\Season_Option_View;
use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Infrastructure\Wordpress\Messages\Event_Grade_Lookup;
use Racketmanager\Public_Api;

/**
 * Maps competition, season, club, event and error data into the season form view model.
 */
final readonly class Season_Modify_Form_Builder {
    /**
     * Builds the season form view model.
     *
     * @param Competition $competition Competition.
     * @param string|null $season Season name.
     * @param bool        $edit_mode Whether editing.
     * @param object|null $current_season Current season state.
     * @param array       $all_seasons All seasons.
     * @param array       $clubs Clubs.
     * @param array       $available_events Available events.
     * @param Error_Bag   $errors Errors.
     * @param string|null $page_message Page message.
     *
     * @return Season_Modify_Page_View_Model
     */
    public function build(
        Competition $competition,
        ?string $season,
        bool $edit_mode,
        ?object $current_season,
        array $all_seasons,
        array $clubs,
        array $available_events,
        Error_Bag $errors,
        ?string $page_message
    ): Season_Modify_Page_View_Model {
        $header = $this->season_header( $competition, $season, $edit_mode, $current_season );
        $fields = $this->field_views( $errors, $competition, $current_season );
        $grade  = $current_season->grade ?? ( $competition->settings['grade'] ?? null );

        return new Season_Modify_Page_View_Model(
            competition: $competition,
            season: $season,
            current_season: $current_season,
            seasons: $all_seasons,
            clubs: $clubs,
            edit_mode: $edit_mode,
            errors: $errors,
            available_events: $available_events,
            form_title: $header['form_title'],
            form_action_url: $header['form_action_url'],
            submit_label: $header['submit_label'],
            nonce_action: $header['nonce_action'],
            breadcrumb_items: $header['breadcrumb_items'],
            general_errors: $this->general_errors( $errors, $page_message ),
            fields: $fields,
            season_options: $edit_mode ? array() : $this->season_options( $competition, $all_seasons, $current_season ),
            grade_options: $this->grade_options( $grade ),
            event_options: $this->event_options( $available_events, $current_season ),
            venue_options: $this->venue_options( $clubs, $current_season ),
            fixed_match_date_options: $this->boolean_options( $fields['fixed_match_dates']->value, __( 'True', 'racketmanager' ), __( 'False', 'racketmanager' ) ),
            home_away_options: $this->boolean_options(
                $fields['home_away']->value,
                $competition->is_league ? __( 'Home and away', 'racketmanager' ) : __( 'Two legs', 'racketmanager' ),
                $competition->is_league ? __( 'Home only', 'racketmanager' ) : __( 'Single leg', 'racketmanager' )
            ),
            season_placeholder_selected: empty( $current_season->name ),
            grade_placeholder_selected: empty( $grade ),
            fee_id: empty( $current_season->fee_id ) ? null : (string) $current_season->fee_id,
            fees_locked: ! empty( $current_season->fee_status ) && 'final' === $current_season->fee_status,
            action_field: $edit_mode ? 'editSeason' : 'addSeason',
            is_league: (bool) $competition->is_league,
            show_venue: ! $competition->is_league,
            show_fixture_gap: $competition->is_league || $competition->is_cup,
            date_end_readonly: 'league' === $competition->get_type(),
            competition_id: (string) $competition->id,
            competition_type: (string) $competition->get_type(),
            competition_type_label: ucfirst( (string) $competition->get_type() ),
            venue_placeholder_selected: null === $fields['venue']->value,
            fixed_match_dates_field: $fields['fixedMatchDates']->is_invalid ? $fields['fixedMatchDates'] : $fields['fixed_match_dates'],
            home_away_field: $fields['homeAway']->is_invalid ? $fields['homeAway'] : $fields['home_away'],
        );
    }

    /**
     * Builds season select options.
     *
     * @param Competition $competition Competition.
     * @param array       $seasons All seasons.
     * @param object|null $current_season Current season.
     *
     * @return Season_Option_View[]
     */
    private function season_options( Competition $competition, array $seasons, ?object $current_season ): array {
        $existing = $competition->get_seasons();
        $current  = isset( $current_season->name ) ? (string) $current_season->name : '';
        $options  = array();
        foreach ( $seasons as $season_option ) {
            $name      = (string) $season_option->name;
            $options[] = new Season_Option_View( $name, $name, $name === $current, isset( $existing[ $name ] ) );
        }
        return $options;
    }

    /**
     * Builds venue select options.
     *
     * @param array       $clubs Clubs.
     * @param object|null $current_season Current season.
     *
     * @return Season_Option_View[]
     */
    private function venue_options( array $clubs, ?object $current_season ): array {
        $venue   = empty( $current_season->venue ) ? null : (string) $current_season->venue;
        $options = array();
        foreach ( $clubs as $club ) {
            $value     = (string) $club->id;
            $options[] = new Season_Option_View( $value, (string) $club->name, $value === $venue );
        }
        return $options;
    }

    /**
     * Builds grade select options.
     *
     * @param mixed $grade Current season grade or competition default.
     *
     * @return Season_Option_View[]
     */
    private function grade_options( mixed $grade ): array {
        $current = empty( $grade ) ? '' : (string) $grade;
        $options = array();
        foreach ( array_keys( Event_Grade_Lookup::all() ) as $value ) {
            $value     = (string) $value;
            $options[] = new Season_Option_View( $value, __( 'Grade', 'racketmanager' ) . ' ' . $value, $value === $current );
        }
        return $options;
    }

    /**
     * Builds two mutually exclusive radio options from the display value.
     *
     * @param mixed  $value Current setting value.
     * @param string $true_label Label for the true option.
     * @param string $false_label Label for the false option.
     *
     * @return Season_Option_View[]
     */
    private function boolean_options( mixed $value, string $true_label, string $false_label ): array {
        $selected = ! empty( $value );
        return array(
            new Season_Option_View( 'true', $true_label, $selected ),
            new Season_Option_View( 'false', $false_label, ! $selected ),
        );
    }

    /**
     * Builds entry event checkboxes.
     *
     * @param array       $events Available events.
     * @param object|null $current_season Current season.
     *
     * @return Season_Event_Option_View[]
     */
    private function event_options( array $events, ?object $current_season ): array {
        $unconfigured = ! isset( $current_season->entry_events );
        $selected     = $unconfigured ? array() : (array) $current_season->entry_events;
        $options      = array();
        foreach ( $events as $event ) {
            $options[] = new Season_Event_Option_View(
                (string) $event->id,
                (string) ( $event->name ?? '' ),
                $unconfigured || in_array( (int) $event->id, $selected, true )
            );
        }
        return $options;
    }

    /**
     * Builds mode-dependent header data for the season form.
     *
     * @param Competition $competition Competition.
     * @param string|null $season Season name.
     * @param bool        $edit_mode Whether editing an existing season.
     * @param object|null $current_season Current season.
     *
     * @return array{form_title:string,form_action_url:string,submit_label:string,nonce_action:string,breadcrumb_items:array}
     */
    private function season_header( Competition $competition, ?string $season, bool $edit_mode, ?object $current_season ): array {
        $comp_type = $competition->get_type() . 's';
        $id        = (string) ( $competition->id ?? '' );
        $name      = (string) ( $competition->name ?? '' );
        $items     = array(
            array(
                'label' => ucfirst( $competition->get_type() ) . 's',
                'url'   => Public_Api::manage_url( $comp_type ),
            ),
            array(
                'label' => $name,
                'url'   => Public_Api::manage_url( $comp_type, 'seasons', array( 'competition_id' => $id ) ),
            ),
        );
        if ( ! $edit_mode ) {
            $items[] = array(
                'label' => __( 'Add season', 'racketmanager' ),
                'url'   => null,
            );
            return array(
                /* translators: %s: competition name */
                'form_title'       => sprintf( __( 'Add season to %s', 'racketmanager' ), $name ),
                'form_action_url'  => Public_Api::manage_url( $comp_type, 'modify', array( 'competition_id' => $id ) ),
                'submit_label'     => __( 'Add', 'racketmanager' ),
                'nonce_action'     => 'racketmanager_add-season',
                'breadcrumb_items' => $items,
            );
        }
        $items[] = array(
            'label' => (string) $season,
            'url'   => Public_Api::manage_url(
                $comp_type,
                'overview',
                array(
                    'competition_id' => $id,
                    'season'         => (string) $season,
                )
            ),
        );
        $items[] = array(
            'label' => __( 'Modify season', 'racketmanager' ),
            'url'   => null,
        );
        return array(
            /* translators: %s: competition name */
            'form_title'       => sprintf( __( 'Modify season for %s', 'racketmanager' ), $name ),
            'form_action_url'  => Public_Api::manage_url(
                $comp_type,
                'modify',
                array(
                    'competition_id' => $id,
                    'season'         => (string) ( $current_season->name ?? $season ),
                )
            ),
            'submit_label'     => __( 'Update', 'racketmanager' ),
            'nonce_action'     => 'racketmanager_manage-season',
            'breadcrumb_items' => $items,
        );
    }

    /**
     * Lists form fields rendered by the season form.
     *
     * @return string[]
     */
    private function season_field_names(): array {
        return array(
            'season',
            'grade',
            'venue',
            'competition_code',
            'max_teams',
            'teams_per_club',
            'teams_prom_relg',
            'lowest_promotion',
            'fixedMatchDates',
            'fixed_match_dates',
            'homeAway',
            'home_away',
            'num_match_days',
            'round_length',
            'home_away_diff',
            'filler_weeks',
            'feeClub',
            'feeTeam',
            'feeLeadTime',
            'date_open',
            'date_closing',
            'date_start',
            'date_end',
            'entry_events',
        );
    }

    /**
     * Collects errors that do not belong to a field, excluding the page message.
     *
     * @param Error_Bag   $errors Errors.
     * @param string|null $page_message Page message.
     *
     * @return string[]
     */
    private function general_errors( Error_Bag $errors, ?string $page_message ): array {
        $known   = $this->season_field_names();
        $general = array();
        foreach ( $errors->all() as $field => $message ) {
            $field = (string) $field;
            if ( in_array( $field, $known, true ) && 'general' !== $field ) {
                continue;
            }
            $message = (string) $message;
            if ( '' === $message || ( null !== $page_message && $message === $page_message ) ) {
                continue;
            }
            $general[] = $message;
        }
        return $general;
    }

    /**
     * Builds per-field value and error state.
     *
     * @param Error_Bag   $errors Errors.
     * @param Competition $competition Competition.
     * @param object|null $current_season Current season.
     *
     * @return array<string,Season_Form_Field_View>
     */
    private function field_views( Error_Bag $errors, Competition $competition, ?object $current_season ): array {
        $values = $this->field_values( $competition, $current_season );
        $fields = array();
        foreach ( $this->season_field_names() as $name ) {
            $fields[ $name ] = new Season_Form_Field_View(
                value: $values[ $name ] ?? null,
                is_invalid: $errors->has( $name ),
                message: $errors->message( $name ),
            );
        }
        return $fields;
    }

    /**
     * Computes display values for season form fields.
     *
     * @param Competition $competition Competition.
     * @param object|null $current_season Current season.
     *
     * @return array<string,mixed>
     */
    private function field_values( Competition $competition, ?object $current_season ): array {
        $settings = $competition->settings ?? array();
        $values   = array();
        foreach ( array( 'competition_code', 'max_teams', 'teams_per_club', 'teams_prom_relg', 'lowest_promotion', 'home_away', 'round_length', 'home_away_diff', 'filler_weeks' ) as $key ) {
            $values[ $key ] = isset( $current_season->$key ) ? $current_season->$key : ( $settings[ $key ] ?? null );
        }
        $values['num_match_days']    = $current_season->num_match_days ?? $competition->num_match_days;
        $values['fixed_match_dates'] = isset( $current_season->fixed_match_dates )
            ? $current_season->fixed_match_dates
            : ( isset( $current_season->settings['fixed_match_dates'] ) ? $current_season->settings['fixed_match_dates'] : ( $settings['fixed_match_dates'] ?? null ) );
        foreach ( array(
            'feeClub'      => 'fee_competition',
            'feeTeam'      => 'fee_event',
            'feeLeadTime'  => 'fee_lead_time',
            'date_open'    => 'date_open',
            'date_closing' => 'date_closing',
            'date_start'   => 'date_start',
            'date_end'     => 'date_end',
        ) as $field => $prop ) {
            $values[ $field ] = $current_season->$prop ?? null;
        }
        $values['season'] = $current_season->name ?? null;
        $values['venue']  = empty( $current_season->venue ) ? null : $current_season->venue;
        return $values;
    }
}
