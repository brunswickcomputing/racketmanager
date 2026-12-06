<?php
declare( strict_types=1 );
/**
 * Team_Fixture_Settings_DTO API: Team_Fixture_Settings_DTO class
 *
 * @author Paul Moffat
 * @package RacketManager
 * @subpackage Domain
 */

namespace Racketmanager\Domain\DTO\Team;

use Racketmanager\Domain\Match\Match_Day;

/**
 * Class to implement the Team Fixture Settings Data Transfer Object
 */
class Team_Fixture_Settings_DTO {
    public $captain_id;
    public $captain_name;
    public $captain_email;
    public $captain_contact_no;
    public $match_day;
    public int $match_day_num;
    public $match_time;

    /**
     * Initialises the instance using captain and match details from the provided data object or array.
     *
     * @param object|array $data Object or array containing captain and match information.
     *
     * @return void
     */
    public function __construct( object|array $data ) {
        if ( is_array( $data ) ) {
            $data = (object) $data;
        }
        $this->captain_id         = $data->captain_id ?? null;
        $this->captain_name       = $data->captain_name ?? null;
        $this->captain_email      = $data->captain_email ?? null;
        $this->captain_contact_no = $data->captain_contact_no ?? null;
        $this->match_day          = $data->match_day ?? null;
        $this->match_day_num      = Match_Day::number( (string) ( $data->match_day ?? '' ) );
        $this->match_time         = $data->match_time ?? null;
    }
}
