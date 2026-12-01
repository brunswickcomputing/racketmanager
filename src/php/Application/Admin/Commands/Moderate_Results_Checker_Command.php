<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Admin\Commands;

use InvalidArgumentException;

/**
 * Represents a command to moderate selected result checker entries.
 *
 * The command supports approving, handling, or deleting one or more result checker
 * identifiers and validates that at least one entry is provided.
 */
final readonly class Moderate_Results_Checker_Command {
    /**
     * Initialises the command with an action and the result identifiers to check.
     *
     * @param string $action The action to perform.
     * @param array  $results_checker The result identifiers to validate and process.
     *
     * @return void
     *
     * @throws InvalidArgumentException If the action is invalid, the result identifiers are invalid, or no actions are flagged.
     */
    public function __construct(
        public string $action,
        public array $results_checker
    ) {
        Command_Validation::ids( $this->results_checker, 'results_checker' );
        Command_Validation::choice( $this->action, [ 'approve', 'handle', 'delete' ] );
        if ( [] === $this->results_checker ) {
            throw new InvalidArgumentException( 'No actions flagged' );
        }
    }
}
