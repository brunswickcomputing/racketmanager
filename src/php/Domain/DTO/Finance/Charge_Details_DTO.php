<?php
declare( strict_types=1 );
/**
 * Charge_Details_DTO API: Charge_Details_DTO class
 *
 * @author Paul Moffat
 * @package RacketManager
 * @subpackage Domain\DTO
 */

namespace Racketmanager\Domain\DTO\Finance;

use Racketmanager\Domain\Enums\Charge_Status;
use Racketmanager\Domain\Tournament\Currency;
use Racketmanager\Domain\Value_Objects\Money;

/**
 * Class to implement the Charge Details Data Transfer Object
 */
class Charge_Details_DTO {
    public int $id;
    public string $charge_name;
    public string $status;
    public int $competition_id;
    public string $season;
    public string $date;
    public ?string $fee_competition;
    public ?string $fee_event;
    public string $competition_type;
    public bool $competition_is_team_entry;

    /**
     * Charge_Details_DTO constructor.
     *
     * @param object|array $data Object or array containing charge details.
     */
    public function __construct( object|array $data ) {
        if ( is_array( $data ) ) {
            $data = (object) $data;
        }
        $this->id               = (int) ( $data->id ?? 0 );
        $this->competition_id   = (int) ( $data->competition_id ?? 0 );
        $this->season           = (string) ( $data->season ?? '' );
        $this->status           = (string) ( $data->status ?? '' );
        $this->date             = (string) ( $data->date ?? '' );
        $this->fee_competition  = isset( $data->fee_competition ) ? (string) $data->fee_competition : null;
        $this->fee_event        = isset( $data->fee_event ) ? (string) $data->fee_event : null;
        $competition_name       = (string) ( $data->competition_name ?? '' );
        $this->charge_name      = trim( ( $data->season ?? '' ) . ' ' . $competition_name );
        $this->competition_type = (string) ( $data->competition_type ?? '' );
        if ( 'tournament' === $this->competition_type ) {
            $this->competition_is_team_entry = false;
        } else {
            $this->competition_is_team_entry = true;
        }
    }

    public function get_competition_fee_money( ?Currency $currency = null ): Money {
        return Money::from_string( $this->fee_competition ?? '0', $currency );
    }

    public function get_event_fee_money( ?Currency $currency = null ): Money {
        return Money::from_string( $this->fee_event ?? '0', $currency );
    }

    public function get_total_money( ?Currency $currency = null ): Money {
        return $this->get_competition_fee_money( $currency )->add( $this->get_event_fee_money( $currency ) );
    }

    public function get_status_enum(): ?Charge_Status {
        return Charge_Status::try_from_value( $this->status );
    }

}
