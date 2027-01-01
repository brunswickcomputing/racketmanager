<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Ports;

/**
 * Port for looking up a player in the LTA system by LTA tennis number.
 */
interface Lta_Player_Lookup_Interface {
    /**
     * Search the LTA system for a player by LTA tennis number.
     *
     * The result is only successful when the LTA number on the found player matches the searched number.
     *
     * @param string $btm LTA tennis number.
     * @return array{status:bool,firstname?:string,surname?:string,year_of_birth?:?string,message?:string}
     */
    public function find_player_by_btm( string $btm ): array;
}
