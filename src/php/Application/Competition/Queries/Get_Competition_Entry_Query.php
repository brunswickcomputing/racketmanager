<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Competition\Queries;

final readonly class Get_Competition_Entry_Query {
    public function __construct(
        public ?string $competition_name = null,
        public ?string $tournament_name = null,
        public ?string $competition_type = null,
        public ?string $season = null,
        public ?string $club_name = null,
        public ?string $player_id = null,
        public int $user_id = 0,
        public bool $is_admin = false,
        public ?string $entry_level = null,
        public string $template = ''
    ) {}

    public function with_entry_level( ?string $entry_level ): self {
        return new self(
            competition_name: $this->competition_name,
            tournament_name: $this->tournament_name,
            competition_type: $this->competition_type,
            season: $this->season,
            club_name: $this->club_name,
            player_id: $this->player_id,
            user_id: $this->user_id,
            is_admin: $this->is_admin,
            entry_level: $entry_level,
            template: $this->template
        );
    }
}
