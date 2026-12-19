<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress\Messages;

use Racketmanager\Application\Ports\Filter_Gateway_Interface;

/**
 * Application lookup for sports.
 *
 * @package RacketManager
 * @subpackage Application\Common
 */
class Sport_Lookup {

    /**
     * Constructor.
     *
     * @param Filter_Gateway_Interface $filters Filter gateway.
     */
    public function __construct( private readonly Filter_Gateway_Interface $filters ) {}

    /**
     * Get sports.
     *
     * @return array<string, string>
     */
    public function all(): array {
        $types = [];

        /**
         * Add custom league types.
         *
         * @param array<string, string> $types Sports types.
         * @return array<string, string>
         * @category wp-filter
         */
        $types = $this->filters->apply( 'racketmanager_sports', $types );
        asort( $types );

        return $types;
    }

    /**
     * Get sport label.
     *
     * @param string|null $sport Sport key.
     * @return string|false
     */
    public function label( ?string $sport ): string|false {
        $sports = $this->all();

        return empty( $sports[ $sport ] ) ? false : $sports[ $sport ];
    }
}
