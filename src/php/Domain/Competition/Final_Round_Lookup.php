<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\Competition;

/**
 * Domain lookup for championship and tournament final rounds.
 *
 * @package RacketManager
 * @subpackage Domain\Competition
 */
class Final_Round_Lookup {

    /**
     * Get the round key based on the number of teams participating in the round.
     *
     * @param int $num_teams Number of teams in round.
     * @return string Round key ('final', 'semi', 'quarter', or 'last-N').
     */
    public static function key( int $num_teams ): string {
        if ( 2 === $num_teams ) {
            return 'final';
        }

        if ( 4 === $num_teams ) {
            return 'semi';
        }

        if ( 8 === $num_teams ) {
            return 'quarter';
        }

        return 'last-' . $num_teams;
    }

    /**
     * Get the canonical name of a final round from its key.
     *
     * @param false|string|null $key Final round key (e.g. 'final', 'semi', 'quarter', 'third', 'last-16').
     * @param callable|null     $translator Optional translator callback (e.g. '__').
     * @return false|string Canonical round name, or false when key is empty.
     */
    public static function name( false|string|null $key = false, ?callable $translator = null ): false|string {
        if ( empty( $key ) ) {
            return false;
        }

        if ( 'final' === $key ) {
            return null !== $translator ? (string) $translator( 'Final', 'racketmanager' ) : 'Final';
        }

        if ( 'third' === $key ) {
            return null !== $translator ? (string) $translator( 'Third Place', 'racketmanager' ) : 'Third Place';
        }

        if ( 'semi' === $key ) {
            return null !== $translator ? (string) $translator( 'Semi Final', 'racketmanager' ) : 'Semi Final';
        }

        if ( 'quarter' === $key ) {
            return null !== $translator ? (string) $translator( 'Quarter Final', 'racketmanager' ) : 'Quarter Final';
        }

        $tmp       = explode( '-', (string) $key );
        $round_num = isset( $tmp[1] ) && is_numeric( $tmp[1] )
            ? (int) $tmp[1]
            : 0;

        if ( null !== $translator ) {
            return sprintf( (string) $translator( 'Round of %d', 'racketmanager' ), $round_num );
        }

        return sprintf( 'Round of %d', $round_num );
    }
}
