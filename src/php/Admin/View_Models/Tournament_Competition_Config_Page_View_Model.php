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

/**
 * Tournament competition config page view model.
 */
final readonly class Tournament_Competition_Config_Page_View_Model {

    public object $config;
    public string $title;

    /**
     * @param Competition     $competition Competition.
     * @param Tournament|null $tournament Tournament.
     * @param array           $rules_options Rule options.
     * @param Club[]          $clubs Clubs.
     * @param Event[]         $events Events.
     * @param array           $sports Sport options.
     * @param array           $point_formats Point format options.
     * @param string          $tab Active tab.
     * @param Error_Bag       $errors Validation errors.
     * @param object|null     $config Config override.
     * @param string|null     $title Title override.
     */
    public function __construct(
        public Competition $competition,
        public ?Tournament $tournament,
        public array $rules_options,
        public array $clubs,
        public array $events,
        public array $sports,
        public array $point_formats,
        public string $tab = 'general',
        public Error_Bag $errors = new Error_Bag(),
        ?object $config = null,
        ?string $title = null,
    ) {
        $this->config = $config ?? ( $competition->config ?? (object) $competition->get_settings() );
        $this->title  = $title ?? ( $competition->name ?? '' );
    }
}
