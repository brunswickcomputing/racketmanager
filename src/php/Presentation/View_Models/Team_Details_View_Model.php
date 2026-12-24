<?php
declare( strict_types=1 );

namespace Racketmanager\Presentation\View_Models;

/**
 * Immutable view model for team details presentation.
 */
final readonly class Team_Details_View_Model {
    /**
     * Initialises the team display view data.
     *
     * @param bool                     $show_wtn Whether to show WTN information.
     * @param string|null              $format Optional display format.
     * @param string|null              $help_text Optional help text to display.
     * @param string                   $standings_link URL for the standings page.
     * @param string                   $club_link URL for the club page.
     * @param array<int|string, mixed> $player_links Player link data.
     * @param string|null              $match_time_formatted Optional formatted match time.
     * @param bool                     $user_can_edit_team Whether the current user can edit the team.
     * @param string                   $calendar_url URL for the calendar.
     * @param object|null              $team_details Optional team details data.
     * @param object|null              $object Optional source object data.
     * @param object|null              $league Optional league data.
     * @param object|null              $team Optional team data.
     * @param object|null              $club Optional club data.
     * @param bool                     $show_standings Whether to show standings information.
     *
     * @return void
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
        public bool $show_standings = false,
    ) {
    }

    /**
     * Copy of this view model carrying the rendering context the template reads from $vm.
     *
     * @param object|null $team_details Team details read model.
     * @param object|null $object_target League or event object.
     * @param object|null $league       League object.
     *
     * @return self
     */
    public function with_context( ?object $team_details, ?object $object_target, ?object $league = null ): self {
        $args                 = get_object_vars( $this );
        $args['team_details'] = $team_details;
        $args['object']       = $object_target;
        $args['league']       = $league;
        $args['team']         = $team_details?->team ?? $object_target?->team ?? null;
        $args['club']         = $team_details?->club ?? $object_target?->club ?? null;
        return new self( ...$args );
    }
}
