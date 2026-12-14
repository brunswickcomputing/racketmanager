<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Fixture\DTO;

use Racketmanager\Domain\DTO\Team\Team_Details_DTO;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Fixture\Rubber;

/**
 * Resolved fixture data for presentation without further lookups.
 */
final readonly class Fixture_Presentation_Row {
    /**
     * The competition chain can contain legacy objects attached to a fixture.
     *
     * @param Fixture               $fixture            Fixture to present.
     * @param object|null           $league             Resolved league, including legacy attached objects.
     * @param object|null           $event              Resolved event.
     * @param object|null           $competition        Resolved competition.
     * @param Team_Details_DTO|null $home_team_details  Home team details.
     * @param Team_Details_DTO|null $away_team_details  Away team details.
     * @param string                $link               Resolved fixture link.
     * @param object                $is_update_allowed  Permission context.
     * @param array                 $rubbers            Hydrated rubbers, or the fixture's existing rubbers.
     * @param bool                  $player_in_either_club Current user is in either the home or away club.
     * @phpstan-param Rubber[] $rubbers
     */
    public function __construct(
        public Fixture $fixture,
        public ?object $league,
        public ?object $event,
        public ?object $competition,
        public ?Team_Details_DTO $home_team_details,
        public ?Team_Details_DTO $away_team_details,
        public string $link,
        public object $is_update_allowed,
        public array $rubbers,
        public bool $player_in_either_club = false
    ) {
    }
}
