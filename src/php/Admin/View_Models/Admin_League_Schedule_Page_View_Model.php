<?php
declare( strict_types=1 );

namespace Racketmanager\Admin\View_Models;

/**
 * Represents the data required to render the admin league schedule page.
 */
final readonly class Admin_League_Schedule_Page_View_Model {

    /**
     * Initializes a competition schedule data transfer object.
     *
     * @param object $competition The competition details.
     * @param string $season The season identifier.
     * @param int    $competition_id The competition identifier.
     * @param array  $events The scheduled events.
     * @param array  $schedule_report The schedule report data.
     *
     * @return void
     */
    public function __construct(
        public object $competition,
        public string $season,
        public int $competition_id,
        public array $events = array(),
        public array $schedule_report = array(),
    ) {
    }

    /**
     * Whether the last scheduling run produced anything worth reporting.
     */
    public function has_schedule_report(): bool {
        return ! empty( $this->schedule_report['conflicts'] )
            || ! empty( $this->schedule_report['alerts'] )
            || ! empty( $this->schedule_report['resource_pairings'] );
    }
}
