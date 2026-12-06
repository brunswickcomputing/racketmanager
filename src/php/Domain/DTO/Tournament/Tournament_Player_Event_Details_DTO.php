<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\DTO\Tournament;

use InvalidArgumentException;

/**
 * Data Transfer Object representing player event details for a tournament event entry.
 */
readonly class Tournament_Player_Event_Details_DTO {

    /**
     * Creates a partner context for the given team.
     *
     * @param int         $team_id Positive team identifier.
     * @param int|null    $partner_id Optional partner identifier.
     * @param string|null $partner_name Optional partner name.
     * @param string|null $partner_email Optional partner email address.
     *
     * @return void
     *
     * @throws InvalidArgumentException If the team ID is not a positive integer.
     */
    public function __construct(
        public int $team_id,
        public ?int $partner_id = null,
        public ?string $partner_name = null,
        public ?string $partner_email = null
    ) {
        if ( $this->team_id <= 0 ) {
            throw new InvalidArgumentException( 'Team ID must be a positive integer.' );
        }
    }

    /**
     * Create an instance from a raw database row object or array.
     *
     * @param object|array|null $data Raw row object or array.
     * @return self|null
     */
    public static function from_object( object|array|null $data ): ?self {
        if ( null === $data ) {
            return null;
        }

        if ( is_array( $data ) ) {
            $data = (object) $data;
        }

        $team_id = (int) ( $data->team_id ?? 0 );
        if ( $team_id <= 0 ) {
            return null;
        }

        return new self(
            team_id: $team_id,
            partner_id: isset( $data->partner_id ) ? (int) $data->partner_id : null,
            partner_name: isset( $data->partner_name ) ? (string) $data->partner_name : null,
            partner_email: isset( $data->partner_email ) ? (string) $data->partner_email : null
        );
    }
}
