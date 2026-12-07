<?php
declare( strict_types=1 );
/**
 * Tournament team page view model
 *
 * @package RacketManager
 * @subpackage Admin/View_Models
 */

namespace Racketmanager\Admin\View_Models;

final readonly class Tournament_Team_Page_View_Model {

    /**
     * @param object $team
     * @param object|null $league
     * @param object|null $tournament
     * @param array $clubs
     * @param string $form_title
     * @param string $form_action
     * @param string $file
     * @param string $season
     * @param array $match_days
     * @param int|null $club_id Club context from the request; null for league forms.
     */
    public function __construct(
        public object $team,
        public ?object $league,
        public ?object $tournament,
        public array $clubs,
        public string $form_title,
        public string $form_action,
        public string $file,
        public string $season = '',
        public array $match_days = array(),
        public ?int $club_id = null,
    ) {
    }
}
