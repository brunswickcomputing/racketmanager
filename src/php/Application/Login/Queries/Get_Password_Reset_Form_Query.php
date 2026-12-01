<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Login\Queries;

readonly class Get_Password_Reset_Form_Query {
    public function __construct(
        public bool $show_title = false,
        public ?string $login = null,
        public ?string $key = null,
        public ?string $error = null
    ) {}
}
