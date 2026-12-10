<?php
/**
 * Collaborator bundle for Competition_Scheduler.
 *
 * @package Racketmanager\Domain\Competition\Scheduling
 */

declare( strict_types=1 );

namespace Racketmanager\Domain\Competition\Scheduling;

/**
 * Value object encapsulating optional domain collaborators for the Competition_Scheduler facade.
 */
final class Scheduler_Collaborators {

    /**
     * @param Resource_Court_Mapper|null      $court_mapper  Optional court resource mapper collaborator.
     * @param Division_Seed_Assigner|null     $seed_assigner Optional division seed assigner collaborator.
     * @param Fixture_Conflict_Simulator|null $simulator      Optional fixture conflict simulator collaborator.
     * @param Bye_Match_Replacer|null         $bye_replacer  Optional bye match replacer collaborator.
     */
    public function __construct(
        public readonly ?Resource_Court_Mapper $court_mapper = null,
        public readonly ?Division_Seed_Assigner $seed_assigner = null,
        public readonly ?Fixture_Conflict_Simulator $simulator = null,
        public readonly ?Bye_Match_Replacer $bye_replacer = null,
    ) {
    }
}
