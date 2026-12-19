<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Admin\Commands;

/**
 * Command to generate constitution matches.
 */
final readonly class Generate_Constitution_Matches_Command {
    /**
     * Constructor.
     *
     * @param int|null $event_id Event id.
     * @param int|null $latest_season Latest season.
     */
    public function __construct(
        public ?int $event_id,
        public ?int $latest_season
    ) {
    }
}
