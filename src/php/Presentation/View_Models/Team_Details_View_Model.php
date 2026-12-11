<?php
declare( strict_types=1 );

namespace Racketmanager\Presentation\View_Models;

/**
 * Immutable view model for team details presentation.
 */
final readonly class Team_Details_View_Model {
    /**
     * @param bool                      $show_wtn Whether WTN rating display is enabled.
     * @param string|null               $format WTN match format (e.g. 'S' or 'D').
     * @param string|null               $help_text Tooltip / help text for WTN.
     * @param string                    $standings_link Canonical URL for standings.
     * @param string                    $club_link Canonical URL for the club page.
     * @param array<int|string, string> $player_links Canonical URLs for team players keyed by player ID.
     * @param string|null               $match_time_formatted Localised match start time.
     * @param bool                      $user_can_edit_team Whether to display the team edit control.
     * @param string                    $calendar_url Calendar export URL for this team and season.
     * @param object|null               $team_details Team details read model rendered by the template.
     * @param object|null               $object League or event the team belongs to.
     * @param object|null               $league League the team belongs to (when rendered from a league).
     */
    public function __construct(
        public bool $show_wtn = false,
        public ?string $format = null,
        public ?string $help_text = null,
        public string $standings_link = '',
        public string $club_link = '',
        public array $player_links = [],
        public ?string $match_time_formatted = null,
        public bool $user_can_edit_team = false,
        public string $calendar_url = '',
        public ?object $team_details = null,
        public ?object $object = null,
        public ?object $league = null,
        public ?object $team = null,
        public ?object $club = null,
    ) {
    }

    /**
     * Copy of this view model carrying the rendering context the template reads from $vm.
     *
     * @param object|null $team_details Team details read model.
     * @param object|null $object       League or event object.
     * @param object|null $league       League object.
     * @return self
     */
    public function with_context( ?object $team_details, ?object $object, ?object $league = null ): self {
        $args                 = get_object_vars( $this );
        $args['team_details'] = $team_details;
        $args['object']       = $object;
        $args['league']       = $league;
        $args['team']         = $team_details?->team ?? $object?->team ?? null;
        $args['club']         = $team_details?->club ?? $object?->club ?? null;
        return new self( ...$args );
    }
}
