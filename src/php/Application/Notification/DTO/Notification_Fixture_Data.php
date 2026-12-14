<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Notification\DTO;

use Racketmanager\Application\Fixture\DTO\Fixture_Presentation_Row;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Team\Team;
use Racketmanager\Domain\Tournament\Tournament;

/**
 * Read model: records a notification presenter needs for one fixture.
 */
final readonly class Notification_Fixture_Data {
    /**
     * @param Fixture_Presentation_Row $presentation_row     Resolved fixture row for presentation.
     * @param Team|null                $home_team            Home team.
     * @param Team|null                $away_team            Away team.
     * @param string|null              $home_club_shortcode  Home club shortcode.
     * @param string|null              $away_club_shortcode  Away club shortcode.
     * @param Tournament|null          $tournament                Tournament, when requested.
     * @param Fixture[]                $league_fixtures           Fixtures of the league season (only when a team is a placeholder).
     * @param array                    $placeholder_team_details  Team details keyed by team reference for previous-fixture titles.
     * @phpstan-param array<string, \Racketmanager\Domain\DTO\Team\Team_Details_DTO|null> $placeholder_team_details
     */
    public function __construct(
        public Fixture_Presentation_Row $presentation_row,
        public ?Team $home_team = null,
        public ?Team $away_team = null,
        public ?string $home_club_shortcode = null,
        public ?string $away_club_shortcode = null,
        public ?Tournament $tournament = null,
        public array $league_fixtures = array(),
        public array $placeholder_team_details = array()
    ) {
    }
}
