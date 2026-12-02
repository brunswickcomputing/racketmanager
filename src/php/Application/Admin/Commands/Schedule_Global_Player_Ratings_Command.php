<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Admin\Commands;

/**
 * Represents a command requesting that global player ratings be scheduled for processing.
 *
 * Intended to be handled by the application layer to initiate or enqueue the rating
 * calculation workflow without carrying additional command payload data.
 */
final readonly class Schedule_Global_Player_Ratings_Command {
}
