<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Event\Queries;

use Racketmanager\Domain\Shared\Seo_Slug;

final readonly class Get_Event_Players_Query {
    public function __construct(
        public ?int $event_id = null,
        public ?string $event_name = null,
        public ?string $season = null,
        public int|string|null $player_id = null
    ) {}

}
