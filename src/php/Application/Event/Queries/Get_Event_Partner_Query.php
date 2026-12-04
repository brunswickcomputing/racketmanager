<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Event\Queries;

/**
 * Represents an immutable query object for retrieving event partner data.
 */
final readonly class Get_Event_Partner_Query {
    /**
     * Initialises the event data transfer object with optional event, player, partner, and template details.
     *
     * @param int|null        $event_id Event ID.
     * @param string|null     $event_name Event name.
     * @param string|null     $season Season.
     * @param int|string|null $player_id Player ID.
     * @param string|null     $gender Gender.
     * @param string|null     $date_end End date.
     * @param string|null     $modal Modal.
     * @param int|string|null $partner_id Partner ID.
     * @param int|string|null $tournament_id Tournament ID.
     * @param string          $template Template.
     *
     * @return void
     */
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
}
