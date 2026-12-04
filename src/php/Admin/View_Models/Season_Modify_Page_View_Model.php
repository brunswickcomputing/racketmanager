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
     * @param Competition     $competition The competition associated with the data.
     * @param string|int|null $season The selected season identifier.
     * @param ?object         $current_season The current season object, or null when unavailable.
     * @param array           $seasons The list of available seasons.
     * @param array           $clubs The list of clubs for the competition.
     * @param bool            $edit_mode Whether the data is being used in edit mode.
     * @param Error_Bag       $errors The validation or processing errors.
     * @param array           $available_events The list of available events.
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
    ) {
    }

    /**
     * Converts the competition season data into template variables.
     *
     * @return array The template variables containing competition, season, current season, seasons, clubs, edit mode, errors, and available events data.
     * @throws Throwable No exceptions are thrown by this method.
     */
    public function to_template_vars(): array {
        return array(
            'competition'      => $this->competition,
            'season'           => $this->season,
            'current_season'   => $this->current_season,
            'seasons'          => $this->seasons,
            'clubs'            => $this->clubs,
            'edit_mode'        => $this->edit_mode,
            'errors'           => $this->errors,
            'available_events' => $this->available_events,
        );
    }
}
