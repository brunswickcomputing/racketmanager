<?php
declare( strict_types=1 );

namespace Racketmanager\Admin\View_Models;

/**
 * Represents the data required to render a cup draw page.
 */
final readonly class Cup_Draw_Page_View_Model {

    /**
     * Initialises the competition view context.
     *
     * @param object      $competition The competition data object.
     * @param object      $league The league data object.
     * @param string      $season The selected season identifier.
     * @param string      $tab The active tab name.
     * @param array       $finals The finals data.
     * @param array       $teams The league standings (teams).
     * @param string|null $page The optional page identifier.
     * @param string|null $view The optional view identifier.
     *
     * @return void
     */
    public function __construct(
        public object $competition,
        public object $league,
        public string $season,
        public string $tab,
        public array $finals,
        public array $teams = array(),
        public ?string $page = null,
        public ?string $view = null,
    ) {
    }
}
