<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Messages;

use Racketmanager\Application\Ports\Filter_Gateway_Interface;
use function __;

/**
 * Application lookup for league modes.
 *
 * @package RacketManager
 * @subpackage Application\Common
 */
class League_Mode_Lookup {

    /**
     * Constructor.
     *
     * @param Filter_Gateway_Interface $filters Filter gateway.
     */
    public function __construct( private readonly Filter_Gateway_Interface $filters ) {}

    /**
     * Get available league modes.
     *
     * @return array<string, string>
     */
    public function all(): array {
        $modes = [
            'default'      => __( 'Default', 'racketmanager' ),
            'championship' => __( 'Championship', 'racketmanager' ),
        ];

        /**
         * Fired when league modes are built.
         *
         * @param array<string, string> $modes League modes.
         * @return array<string, string>
         * @category wp-filter
         */
        return $this->filters->apply( 'racketmanager_modes', $modes );
    }

    /**
     * Get localised league mode label.
     *
     * @param string|null $mode Mode key.
     * @return string|false
     */
    public function label( ?string $mode ): string|false {
        $modes = $this->all();

        return empty( $modes[ $mode ] ) ? false : $modes[ $mode ];
    }
}
