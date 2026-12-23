<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Options;

use Racketmanager\Application\Ports\Roster_Policy_Interface;
use Racketmanager\Application\Settings\Roster_Policy;

/**
 * Roster Policy Adapter.
 */
final readonly class Roster_Policy_Adapter implements Roster_Policy_Interface {
    /**
     * Constructor.
     *
     * @param Racketmanager_Option_Reader $reader Value.
     */
    public function __construct( private Racketmanager_Option_Reader $reader ) {
    }

    /**
     * Rosters.
     *
     * @return Roster_Policy
     */
    public function rosters(): Roster_Policy {
        $s = $this->reader->section( 'rosters' );
        $r = Racketmanager_Option_Reader::class;
        return new Roster_Policy(
            $r::flag( $s, 'btm' ),
            $r::str( $s, 'rosterEntry' ),
            $r::str( $s, 'rosterConfirmation' ),
            $r::str( $s, 'rosterConfirmationEmail' ),
            $r::str( $s, 'ageLimitCheck' )
        );
    }
}
