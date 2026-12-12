<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Tournament\DTO;

use Racketmanager\Domain\Tournament\Tournament;

/**
 * Transfers tournament draw data between application layers.
 */
final readonly class Tournament_Draw_Data_DTO {

    /**
     * Creates a tournament data container for a league season tab.
     *
     * @param Tournament $tournament The tournament instance.
     * @param object     $league The league data object.
     * @param string     $tab The active tab identifier.
     * @param string     $season The season identifier.
     * @param array      $matches The match data.
     * @param array      $teams The team data.
     * @param array      $finals The finals data.
     *
     * @return void
     */
    public function __construct(
        public Tournament $tournament,
        public object $league,
        public string $tab,
        public string $season,
        public array $matches = array(),
        public array $teams = array(),
        public array $finals = array(),
    ) {
    }
}
