<?php
declare( strict_types=1 );
/**
 * Tournament competition config page view model
 *
 * @package RacketManager
 * @subpackage Admin/View_Models
 */

namespace Racketmanager\Admin\View_Models;

use Racketmanager\Domain\Club\Club;
use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\Tournament\Tournament;

readonly final class Tournament_Competition_Config_Page_View_Model {

    public object $config;
    public string $title;

    /**
     * @param Competition $competition
     * @param Tournament|null $tournament
     * @param array $rules_options
     * @param Club[] $clubs
     * @param Event[] $events
     * @param string $tab
     */
    public function __construct(
        public Competition $competition,
        public ?Tournament $tournament,
        public array $rules_options,
        public array $clubs,
        public array $events,
        public string $tab = 'general',
        public Error_Bag $errors = new Error_Bag(),
        ?object $config = null,
        ?string $title = null,
    ) {
        $this->config = $config ?? ( $competition->config ?? (object) $competition->get_settings() );
        $this->title  = $title ?? ( $competition->name ?? '' );
    }
}
