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
     * @param ?string         $page_message The active page notice message if any.
     *
     * @return void
     * @throws Throwable If initialization of a default dependency fails.
     */
    public function __construct(
        public readonly Competition $competition,
        public readonly string|int|null $season,
        public readonly ?object $current_season,
        public readonly array $seasons,
        public readonly array $clubs,
        public readonly bool $edit_mode,
        public readonly Error_Bag $errors = new Error_Bag(),
        public readonly array $available_events = [],
        public readonly ?string $page_message = null,
    ) {
    }
}
