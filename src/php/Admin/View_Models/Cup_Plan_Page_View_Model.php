<?php
declare( strict_types=1 );

namespace Racketmanager\Admin\View_Models;

/**
 * Carries cup finals schedule data for the cup plan page view.
 */
final readonly class Cup_Plan_Page_View_Model {

    /**
     * Initialises the finals schedule data object.
     *
     * @param object    $competition Competition object.
     * @param object    $cup_season Cup season object.
     * @param string    $season Season.
     * @param array     $final_matches Array of final matches.
     * @param string    $tab Tab.
     * @param int       $num_events Number of events.
     * @param array     $order_of_play Array of order of play.
     * @param Error_Bag $errors Error bag.
     * @param int       $max_schedules Maximum number of schedules.
     * @param int       $column_width Column width.
     * @param array     $schedule_slots Array of schedule slots.
     * @param array     $final_cards Array of final cards.
     *
     * @return void
     */
    public function __construct(
        public object $competition,
        public object $cup_season,
        public string $season,
        public array $final_matches,
        public string $tab,
        public int $num_events,
        public array $order_of_play,
        public Error_Bag $errors,
        public int $max_schedules,
        public int $column_width,
        public array $schedule_slots,
        public array $final_cards,
    ) {
    }
}
