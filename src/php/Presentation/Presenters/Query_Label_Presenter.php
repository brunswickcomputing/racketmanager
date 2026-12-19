<?php
declare( strict_types=1 );

namespace Racketmanager\Presentation\Presenters;

use Racketmanager\Application\Common\Query_Label;

/**
 * Presenter holding the user-visible text for Query_Label codes.
 */
final class Query_Label_Presenter {
    /**
     * Localised text for a code string; unknown strings are returned unchanged.
     *
     * @param string $label_code Label code.
     *
     * @return string
     */
    public static function text( string $label_code ): string {
        $label = Query_Label::tryFrom( $label_code );
        return null === $label ? $label_code : self::text_for( $label );
    }

    /**
     * Localised text for a code.
     *
     * @param Query_Label $label Label code.
     *
     * @return string
     */
    public static function text_for( Query_Label $label ): string {
        return match ( $label ) {
            Query_Label::OVERVIEW => __( 'Overview', 'racketmanager' ),
            Query_Label::EVENTS => __( 'Events', 'racketmanager' ),
            Query_Label::DRAWS => __( 'Draws', 'racketmanager' ),
            Query_Label::MATCHES => __( 'Matches', 'racketmanager' ),
            Query_Label::PLAYERS => __( 'Players', 'racketmanager' ),
            Query_Label::ORDER_OF_PLAY => __( 'Order of play', 'racketmanager' ),
            Query_Label::WINNERS => __( 'Winners', 'racketmanager' ),
            Query_Label::CLUBS => __( 'Clubs', 'racketmanager' ),
            Query_Label::TEAMS => __( 'Teams', 'racketmanager' ),
            Query_Label::LEAGUES => __( 'Leagues', 'racketmanager' ),
            Query_Label::CUPS => __( 'Cups', 'racketmanager' ),
            Query_Label::TOURNAMENTS => __( 'Tournaments', 'racketmanager' ),
            Query_Label::COMPETITIONS => __( 'Competitions', 'racketmanager' ),
            Query_Label::DRAW => __( 'Draw', 'racketmanager' ),
            Query_Label::STANDINGS => __( 'Standings', 'racketmanager' ),
            Query_Label::NEW_TEAM => __( 'New team', 'racketmanager' ),
            Query_Label::NOT_ENTERED_INTO_ANY_EVENT => __( 'You are not currently entered into any event.', 'racketmanager' ),
        };
    }

    /**
     * Maps the description of every menu option.
     *
     * @param array $options Menu options.
     *
     * @return array
     */
    public static function menu( array $options ): array {
        foreach ( $options as $key => $option ) {
            if ( is_array( $option ) && isset( $option['description'] ) ) {
                $options[ $key ]['description'] = self::text( (string) $option['description'] );
            }
        }
        return $options;
    }
}
