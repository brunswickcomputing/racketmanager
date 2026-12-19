<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Messages;

use function __;

/**
 * Application lookup for standings display options.
 *
 * @package RacketManager
 * @subpackage Application\Common
 */
class Standings_Display_Option_Lookup {

    /**
     * Get standings display options.
     *
     * @return array<string, string>
     */
    public static function all(): array {
        return [
            'status'     => __( 'Team Status', 'racketmanager' ),
            'pld'        => __( 'Played Games', 'racketmanager' ),
            'won'        => __( 'Won Games', 'racketmanager' ),
            'tie'        => __( 'Tie Games', 'racketmanager' ),
            'lost'       => __( 'Lost Games', 'racketmanager' ),
            'winPercent' => __( 'Win Percentage', 'racketmanager' ),
            'last5'      => __( 'Last 5 Matches', 'racketmanager' ),
            'sets'       => __( 'Sets', 'racketmanager' ),
            'games'      => __( 'Games', 'racketmanager' ),
        ];
    }

    /**
     * Get localized standings display option label.
     *
     * @param string|null $option Option key.
     * @return string|false
     */
    public static function label( ?string $option ): string|false {
        $options = self::all();

        return empty( $options[ $option ] ) ? false : $options[ $option ];
    }
}
