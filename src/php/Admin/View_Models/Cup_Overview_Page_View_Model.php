<?php
declare( strict_types=1 );
/**
 * Cup Overview Page View Model
 *
 * @package RacketManager
 * @subpackage Admin/View_Models
 */

namespace Racketmanager\Admin\View_Models;

/**
 * View model for the cup overview admin page.
 */
final readonly class Cup_Overview_Page_View_Model {

    /**
     * @param object                 $competition          Competition entity.
     * @param string                 $season               Requested season name.
     * @param object                 $cup_season           Cup season data.
     * @param object|null            $competition_overview Competition overview data.
     * @param array<int, object>     $competition_events   Events with leagues.
     * @param array<string, string>  $draw_sizes           Draw sizes keyed by league id.
     * @param array<string, string>  $entry_urls           Entry URLs keyed by club.
     * @param string                 $tab                  Active tab.
     * @param array<int|string, int> $entry_counts         Season entry counts keyed by league id.
     */
    public function __construct(
        public object $competition,
        public string $season,
        public object $cup_season,
        public ?object $competition_overview,
        public array $competition_events,
        public array $draw_sizes,
        public array $entry_urls,
        public string $tab = 'overview',
        public array $entry_counts = array(),
    ) {
    }
}
