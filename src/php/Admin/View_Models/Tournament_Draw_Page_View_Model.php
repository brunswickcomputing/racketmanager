<?php
declare( strict_types=1 );
/**
 * Tournament draw admin page view model
 *
 * @package RacketManager
 * @subpackage Admin/View_Models
 */

namespace Racketmanager\Admin\View_Models;

readonly final class Tournament_Draw_Page_View_Model {

    public function __construct(
        public object $tournament,
        public object $league,
        public string $tab,
        public string $season,
        public array $matches = array(),
        public array $teams = array(),
        public array $finals = array(),
        public ?string $page = null,
        public ?string $view = null,
    ) {
    }
}
