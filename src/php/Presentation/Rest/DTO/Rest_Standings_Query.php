<?php
/**
 * REST standings query DTO
 *
 * @package RacketManager
 * @subpackage Presentation/Rest/DTO
 */

declare( strict_types=1 );

namespace Racketmanager\Presentation\Rest\DTO;

/**
 * Typed query DTO for REST standings endpoint.
 */
final readonly class Rest_Standings_Query {

    public function __construct(
        public ?string $club = null,
        public ?string $competition = null,
        public ?string $event = null,
        public ?string $league = null,
        public ?string $season = null,
    ) {
    }
}
