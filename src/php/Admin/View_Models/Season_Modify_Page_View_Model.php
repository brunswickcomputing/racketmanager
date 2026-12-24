<?php

declare( strict_types=1 );

namespace Racketmanager\Admin\View_Models;

use Racketmanager\Domain\Competition\Competition;
use Throwable;

/**
 * Provides immutable view data for rendering the season modification page.
 */
final readonly class Season_Modify_Page_View_Model {

    /**
     * Initialises the competition season data container.
     *
     * @param Competition            $competition The competition associated with the data.
     * @param string|int|null        $season The selected season identifier.
     * @param ?object                $current_season The current season object, or null when unavailable.
     * @param array                  $seasons The list of available seasons.
     * @param array                  $clubs The list of clubs for the competition.
     * @param bool                   $edit_mode Whether the data is being used in edit mode.
     * @param Error_Bag              $errors The validation or processing errors.
     * @param array                  $available_events The list of available events.
     * @param string                 $form_title Page heading.
     * @param string                 $form_action_url Form action URL.
     * @param string                 $submit_label Submit button label.
     * @param string                 $nonce_action Nonce action for the form.
     * @param array                  $breadcrumb_items Items with label and url (url null for the last item).
     * @param string[]               $general_errors Errors not tied to a form field.
     * @param array                  $fields Map of field name to Season_Form_Field_View.
     * @param array                  $season_options Season_Option_View list for the season select.
     * @param array                  $grade_options Season_Option_View list for the grade select.
     * @param array                  $event_options Season_Event_Option_View list.
     * @param array                  $venue_options Season_Option_View list for the venue select.
     * @param array                  $fixed_match_date_options True and false radio options.
     * @param array                  $home_away_options Home/away radio options.
     * @param bool                   $season_placeholder_selected Whether to select the season placeholder.
     * @param bool                   $grade_placeholder_selected Whether to select the grade placeholder.
     * @param string|null            $fee_id Existing fee identifier, if any.
     * @param bool                   $fees_locked Whether fee inputs are read-only.
     * @param string                 $action_field Name of the hidden submit-action field.
     * @param bool                   $is_league Whether the competition is a league.
     * @param bool                   $show_venue Whether to show the venue select.
     * @param bool                   $show_fixture_gap Whether to show fixture gap and filler weeks.
     * @param bool                   $date_end_readonly Whether the end date is read-only.
     * @param string                 $competition_id Competition id.
     * @param string                 $competition_type Competition type.
     * @param string                 $competition_type_label Capitalised competition type.
     * @param bool                   $venue_placeholder_selected Whether to select the venue placeholder.
     * @param Season_Form_Field_View $fixed_match_dates_field Field state for fixed match dates.
     * @param Season_Form_Field_View $home_away_field Field state for home/away.
     *
     * @return void
     * @throws Throwable If initialization of a default dependency fails.
     */
    public function __construct(
        public Competition $competition,
        public string|int|null $season,
        public ?object $current_season,
        public array $seasons,
        public array $clubs,
        public bool $edit_mode,
        public Error_Bag $errors = new Error_Bag(),
        public array $available_events = [],
        public string $form_title = '',
        public string $form_action_url = '',
        public string $submit_label = '',
        public string $nonce_action = '',
        public array $breadcrumb_items = [],
        public array $general_errors = [],
        public array $fields = [],
        public array $season_options = [],
        public array $grade_options = [],
        public array $event_options = [],
        public array $venue_options = [],
        public array $fixed_match_date_options = [],
        public array $home_away_options = [],
        public bool $season_placeholder_selected = true,
        public bool $grade_placeholder_selected = true,
        public ?string $fee_id = null,
        public bool $fees_locked = false,
        public string $action_field = '',
        public bool $is_league = false,
        public bool $show_venue = false,
        public bool $show_fixture_gap = false,
        public bool $date_end_readonly = false,
        public string $competition_id = '',
        public string $competition_type = '',
        public string $competition_type_label = '',
        public bool $venue_placeholder_selected = true,
        public Season_Form_Field_View $fixed_match_dates_field = new Season_Form_Field_View(),
        public Season_Form_Field_View $home_away_field = new Season_Form_Field_View(),
    ) {
    }
}
