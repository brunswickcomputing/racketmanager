<?php
declare( strict_types=1 );

namespace Racketmanager\Application\General\Queries;

use Racketmanager\Domain\Shared\Seo_Slug;

class Get_Player_Query {
    public function __construct(
        public readonly ?string $template = null,
        public readonly ?string $player_name = null,
        public readonly ?string $btm = null
    ) {}

}
