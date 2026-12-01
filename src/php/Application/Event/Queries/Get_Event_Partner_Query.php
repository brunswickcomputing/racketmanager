<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Event\Queries;


final readonly class Get_Event_Partner_Query {
    public function __construct(
        public ?int $event_id = null,
        public ?string $event_name = null,
        public ?string $season = null,
        public int|string|null $player_id = null,
        public ?string $gender = null,
        public ?string $date_end = null,
        public ?string $modal = null,
        public int|string|null $partner_id = null,
        public int|string|null $tournament_id = null,
        public string $template = ''
    ) {}

    private static function to_int_or_string( mixed $value ): int|string|null {
        if ( null === $value || '' === $value ) {
            return null;
        }
        if ( is_numeric( $value ) ) {
            return (int) $value;
        }
        return (string) $value;
    }

}
