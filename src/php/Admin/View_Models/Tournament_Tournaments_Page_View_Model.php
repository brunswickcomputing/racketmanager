<?php
declare( strict_types=1 );
/**
 * Tournament tournaments list page view model
 *
 * @package RacketManager
 * @subpackage Admin/View_Models
 */

namespace Racketmanager\Admin\View_Models;

readonly final class Tournament_Tournaments_Page_View_Model {

    /**
     * @param array $tournaments
     * @param string $season_select
     * @param string|int $competition_select
     * @param string $age_group_select
     * @param array $seasons
     * @param array $competitions
     * @param array $age_groups
     */
    public function __construct(
        public array $tournaments,
        public string $season_select,
        public string|int $competition_select,
        public string $age_group_select,
        public array $seasons,
        public array $competitions,
        public array $age_groups,
    ) {
    }
}
