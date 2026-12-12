<?php
declare( strict_types=1 );
/**
 * Tournament draw admin page view model
 *
 * @package RacketManager
 * @subpackage Application/Admin/DTO
 */

namespace Racketmanager\Application\Admin\DTO;

/**
 * Carries the data rendered by the tournament draw admin page.
 */
final readonly class Tournament_Draw_Page_View_Model {

    /**
     * Initialises the draw page view model.
     *
     * @param object      $tournament Tournament object.
     * @param object      $league     League object.
     * @param string      $tab        Active tab.
     * @param string      $season     Season.
     * @param array       $matches    Matches.
     * @param array       $teams      Teams.
     * @param array       $finals     Finals.
     * @param string|null $page       Page slug.
     * @param string|null $view       View.
     */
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
