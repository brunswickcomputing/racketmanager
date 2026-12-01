<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Tournament\Commands;

use Racketmanager\Domain\DTO\Admin\Championship\Draw_Action_Request_DTO;

/**
 * Command DTO for generating and setting tournament/championship bracket fixtures.
 */
readonly class Generate_Tournament_Bracket_Command {
    /**
     * @param int $league_id
     * @param int|string $season
     * @param string $action 'add' or 'replace'
     * @param array<string, mixed> $rounds Round fixture configurations
     * @param int|null $tournament_id
     */
    public function __construct(
        public int $league_id,
        public int|string $season,
        public string $action = 'add',
        public array $rounds = [],
        public ?int $tournament_id = null
    ) {
    }

    /**
     * Convert to Draw_Action_Request_DTO for downstream admin championship service.
     *
     * @return Draw_Action_Request_DTO
     */
    public function to_draw_action_dto(): Draw_Action_Request_DTO {
        return new Draw_Action_Request_DTO(
            tournament_id: $this->tournament_id ?? 0,
            league_id: $this->league_id,
            season: (string) $this->season,
            post: [
                'action' => $this->action,
                'rounds' => $this->rounds,
                'season' => (string) $this->season,
            ]
        );
    }
}
