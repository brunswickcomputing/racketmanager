<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Admin\DTO\Tournament;

/**
 * Carries immutable tournament fixture data for form rendering and submission handling.
 */
final readonly class Tournament_Fixtures_Data_DTO {

    /**
     * Initialises fixture form data.
     *
     * @param object $league League object.
     * @param object $tournament Tournament object.
     * @param object $competition Competition object.
     * @param string $season Season string.
     * @param string $form_title Form title string.
     * @param string $submit_title Submit title string.
     * @param array  $fixtures Array of fixtures.
     * @param bool   $edit Is edit mode.
     * @param bool   $bulk Is bulk edit mode.
     * @param bool   $is_finals Is finals mode.
     * @param string $mode Mode string.
     * @param array  $teams Array of teams.
     * @param bool   $single_cup_game Is single cup game.
     * @param int    $max_fixtures Max fixtures.
     * @param string $final_key Final name.
     * @param string $home_title Home name.
     * @param string $away_title Away name.
     * @param mixed  $match_day Match day.
     *
     * @return void
     */
    public function __construct(
        public object $league,
        public object $tournament,
        public object $competition,
        public string $season,
        public string $form_title,
        public string $submit_title,
        public array $fixtures,
        public bool $edit,
        public bool $bulk,
        public bool $is_finals,
        public string $mode,
        public array $teams,
        public bool $single_cup_game,
        public int $max_fixtures,
        public string $final_key,
        public string $home_title = '',
        public string $away_title = '',
        public mixed $match_day = null,
    ) {
    }
}
