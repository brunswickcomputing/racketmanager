<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Competition\Queries;

/**
 * Represents a query object for resolving competition dropdown configuration.
 *
 * Encapsulates the selected competition identifier and optional template name,
 * including creation from shortcode or block attributes with normalised values.
 */
final readonly class Get_Competition_Dropdown_Query {
    /**
     * Creates a new instance with the competition identifier and template.
     *
     * @param int|null $competition_id The competition identifier, or null when not set.
     * @param string   $template The template value.
     * @param string|null $season Optional season name; when set, events are restricted to the season's frontend allowlist.
     *
     * @return void
     */
    public function __construct(
        public ?int $competition_id,
        public string $template = '',
        public ?string $season = null
    ) {}
}
