<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Fixture\DTOs;

/**
 * The read model for the fixture header fragment.
 */
class Fixture_Header_Read_Model {
    /**
     * Backward-compatible property hook for legacy callers reading $model->league_title.
     *
     * @var string
     */
    public string $league_title {
    final get => $this->league_name;
    }

    /**
     * Creates a fixture view model with match, team, scoring, permission, and display metadata.
     *
     * @param int         $id Fixture identifier.
     * @param string      $event_name Event name.
     * @param string      $event_url Event URL.
     * @param string      $league_name League name.
     * @param string      $league_url League URL.
     * @param string      $season Season label.
     * @param string|null $round_name Round name, or null when unavailable.
     * @param int|null    $match_day Match day number, or null when unavailable.
     * @param int|null    $leg Leg number, or null when unavailable.
     * @param string      $fixture_date Fixture date value.
     * @param string      $formatted_date Human-readable fixture date.
     * @param string|null $original_date_formatted Human-readable original fixture date, or null when unavailable.
     * @param string      $home_team_name Home team name.
     * @param string      $home_team_url Home team URL.
     * @param bool        $home_team_withdrawn Whether the home team has withdrawn.
     * @param string      $away_team_name Away team name.
     * @param string      $away_team_url Away team URL.
     * @param bool        $away_team_withdrawn Whether the away team has withdrawn.
     * @param bool        $is_pending Whether the fixture result or status is pending.
     * @param string      $score_class CSS class or display classification for the score.
     * @param string      $home_points Home team points display value.
     * @param string      $away_points Away team points display value.
     * @param string      $match_time Match time display value.
     * @param string|null $status_message Status message, or null when unavailable.
     * @param string|null $status_description Status description, or null when unavailable.
     * @param bool        $show_menu Whether to show fixture actions.
     * @param bool        $allow_amend_score Whether score amendment is allowed.
     * @param bool        $allow_schedule_match Whether match scheduling is allowed.
     * @param bool        $allow_switch_match Whether switching match details is allowed.
     * @param bool        $allow_reset_fixture_result Whether resetting the fixture result is allowed.
     * @param string      $amend_score_label Label for the amend score action.
     * @param string      $match_link Match details URL.
     * @param string      $rubbers_score Rubbers score display value.
     * @param string      $sets_score Sets score display value.
     * @param string      $games_score Games score display value.
     * @param bool        $edit_mode Whether the fixture is rendered in edit mode.
     * @param bool        $user_can_update Whether the current user can update the fixture.
     * @param bool        $match_approval_mode Whether match approval mode is active.
     * @param bool        $is_shortcode Whether the fixture is rendered from a shortcode.
     * @param bool        $show_home_away_labels Whether to show home and away labels.
     * @param string      $start_time_display Start time display value.
     * @param string      $pencil_icon_url Pencil icon URL.
     * @param string      $plus_icon_url Plus icon URL.
     *
     * @return void
     */
    public function __construct(
        public int $id,
        public string $event_name,
        public string $event_url,
        public string $league_name,
        public string $league_url,
        public string $season,
        public ?string $round_name,
        public ?int $match_day,
        public ?int $leg,
        public string $fixture_date,
        public string $formatted_date,
        public ?string $original_date_formatted,
        public string $home_team_name,
        public string $home_team_url,
        public bool $home_team_withdrawn,
        public string $away_team_name,
        public string $away_team_url,
        public bool $away_team_withdrawn,
        public bool $is_pending,
        public string $score_class,
        public string $home_points,
        public string $away_points,
        public string $match_time,
        public ?string $status_message,
        public ?string $status_description,
        public bool $show_menu,
        public bool $allow_amend_score,
        public bool $allow_schedule_match,
        public bool $allow_switch_match,
        public bool $allow_reset_fixture_result,
        public string $amend_score_label,
        public string $match_link,
        public string $rubbers_score,
        public string $sets_score,
        public string $games_score,
        public bool $edit_mode,
        public bool $user_can_update,
        public bool $match_approval_mode,
        public bool $is_shortcode = false,
        public bool $show_home_away_labels = true,
        public string $start_time_display = '',
        public string $pencil_icon_url = '',
        public string $plus_icon_url = ''
    ) {}
}
