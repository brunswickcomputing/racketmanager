<?php
declare( strict_types=1 );
/**
 * Fixture shortcode controller
 *
 * @package    RacketManager
 * @subpackage Infrastructure/Wordpress/Shortcodes
 */

namespace Racketmanager\Infrastructure\Wordpress\Shortcodes;

/**
 * Implement shortcode fixture responses.
 *
 * @author Paul Moffat
 */
class Fixture_Shortcode_Controller {
    /**
     * @param Fixture_Shortcode_Adapter $adapter Fixture shortcode adapter.
     */
    public function __construct( private readonly Fixture_Shortcode_Adapter $adapter ) {}

    /**
     * Handle the fixture shortcode.
     *
     * @param array|string $atts Shortcode attributes.
     *
     * @return string HTML output.
     */
    public function handle( array|string $atts ): string {
        return $this->adapter->handle( $atts );
    }
}
