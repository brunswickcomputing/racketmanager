<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Result\DTO;

use Racketmanager\Domain\Player\Player;
use Racketmanager\Domain\Result\Results_Checker;
use Racketmanager\Domain\Team\Team;

/**
 * Read model: a results checker entry with the data a list row shows.
 */
final readonly class Results_Checker_Row {
    /**
     * @param Results_Checker $checker    Checker entry.
     * @param string|null     $match_date Raw date of the fixture.
     * @param string          $match_link Link to the fixture result page.
     * @param string          $match_title Fixture title ("Home vs Away"), empty when unknown.
     * @param Player|null     $player     Player.
     * @param Team|null       $team       Team.
     */
    public function __construct(
        public Results_Checker $checker,
        public ?string $match_date,
        public string $match_link,
        public string $match_title,
        public ?Player $player,
        public ?Team $team
    ) {
    }
}
