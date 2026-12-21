<?php
declare( strict_types=1 );
/**
 * Tournament\Tournament_Overview_DTO API: Tournament\Tournament_Overview_DTO class
 *
 * @author Paul Moffat
 * @package RacketManager
 * @subpackage Domain
 */

namespace Racketmanager\Domain\DTO\Tournament;

use InvalidArgumentException;

/**
 * Class to implement the Competition Overview Data Transfer Object
 */
class Tournament_Overview_DTO {
    public int $id;
    public string $name;
    public string $season;
    public int $num_events;
    public ?int $competition_id;
    public int $num_entries;
    public ?string $competition_code;
    public string $competition_name;
    public string $age_group;
    public ?string $date_end;
    public ?string $date_closing;
    public ?string $date_withdrawal;
    public ?string $date_open;
    public ?string $date_start;
    public ?string $venue_name;
    public string $phase;

    /**
     * Constructor.
     *
     * @param object|array $data Raw overview data.
     * @throws InvalidArgumentException When the ID is not positive.
     */
    public function __construct( object|array $data ) {
        if ( is_array( $data ) ) {
            $data = (object) $data;
        }

        $id = (int) ( $data->id ?? 0 );
        if ( $id <= 0 ) {
            throw new InvalidArgumentException( 'Tournament ID must be a positive integer.' );
        }

        $this->id               = $id;
        $this->name             = (string) ( $data->tournament_name ?? ( $data->name ?? '' ) );
        $this->season           = (string) ( $data->season ?? '' );
        $this->competition_id   = empty( $data->competition_id ) ? null : (int) $data->competition_id;
        $this->competition_name = (string) ( $data->competition_name ?? '' );
        $this->competition_code = isset( $data->competition_code ) ? (string) $data->competition_code : null;
        $this->age_group        = (string) ( $data->age_group ?? '' );
        $this->date_end         = isset( $data->date_end ) ? (string) $data->date_end : ( isset( $data->date ) ? (string) $data->date : null );
        $this->date_closing     = isset( $data->date_closing ) ? (string) $data->date_closing : null;
        $this->date_withdrawal  = isset( $data->date_withdrawal ) ? (string) $data->date_withdrawal : null;
        $this->date_open        = isset( $data->date_open ) ? (string) $data->date_open : null;
        $this->date_start       = isset( $data->date_start ) ? (string) $data->date_start : null;
        $this->venue_name       = isset( $data->venue_name ) ? (string) $data->venue_name : null;
        $this->phase            = (string) ( $data->phase ?? '' );
        $this->num_events       = (int) ( $data->num_events ?? 0 );
        $this->num_entries      = (int) ( $data->num_entries ?? 0 );
    }

    /**
     * Create an instance from an object or array, returning null if input is null.
     *
     * @param object|array|null $data Raw data.
     * @return self|null
     */
    public static function from_object( object|array|null $data ): ?self {
        if ( null === $data ) {
            return null;
        }

        if ( $data instanceof self ) {
            return $data;
        }

        $id = is_array( $data ) ? ( $data['id'] ?? null ) : ( $data->id ?? null );
        if ( null === $id || (int) $id <= 0 ) {
            return null;
        }

        return new self( $data );
    }
}
