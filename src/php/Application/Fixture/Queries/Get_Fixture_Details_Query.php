<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Fixture\Queries;

final readonly class Get_Fixture_Details_Query {
    public function __construct(
        public ?int $fixture_id = null,
        public array $slug_criteria = [],
        public ?int $focus_player_id = null,
        public ?int $focus_team_id = null
    ) {
    }
}
