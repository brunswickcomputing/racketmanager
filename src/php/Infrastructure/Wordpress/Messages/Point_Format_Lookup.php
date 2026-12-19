<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Messages;

use Racketmanager\Application\Ports\Filter_Gateway_Interface;

/**
 * Application lookup for league point formats.
 *
 * @package RacketManager
 * @subpackage Application\Common
 */
class Point_Format_Lookup {

    /**
     * Constructor.
     *
     * @param Filter_Gateway_Interface $filters Filter gateway.
     */
    public function __construct( private readonly Filter_Gateway_Interface $filters ) {}

    /**
     * Get available point formats.
     *
     * @return array<string, string>
     */
    public function all(): array {
        $point_formats = [
            '%s:%s'       => '%s:%s',
            '%s'          => '%s',
            '%d:%d'       => '%d:%d',
            '%d - %d'     => '%d - %d',
            '%d'          => '%d',
            '%.1f:%.1f'   => '%f:%f',
            '%.1f - %.1f' => '%f - %f',
            '%.1f'        => '%f',
        ];

        /**
         * Fired when league point formats are built.
         *
         * @param array<string, string> $point_formats Point formats.
         * @return array<string, string>
         * @category wp-filter
         */
        return $this->filters->apply( 'racketmanager_point_formats', $point_formats );
    }
}
