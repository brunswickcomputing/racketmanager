<?php
declare( strict_types=1 );
/**
 * Manage Route Mapper
 *
 * @package RacketManager
 * @subpackage Infrastructure/Wordpress/Routing
 */

namespace Racketmanager\Infrastructure\Wordpress\Routing;

use Racketmanager\Admin\Admin_Club;
use Racketmanager\Admin\Admin_Cup;
use Racketmanager\Admin\Admin_Finances;
use Racketmanager\Admin\Admin_Import;
use Racketmanager\Admin\Admin_Index;
use Racketmanager\Admin\Admin_League;
use Racketmanager\Admin\Admin_Options;
use Racketmanager\Admin\Admin_Player;
use Racketmanager\Admin\Admin_Result;
use Racketmanager\Admin\Admin_Season;
use Racketmanager\Admin\Admin_Tournament;
use Racketmanager\Admin\View_Models\Documentation_Page_View_Model;
use Racketmanager\Admin\View_Models\Overview_Page_View_Model;

/**
 * Class Manage_Route_Mapper
 *
 * Maps clean frontend management section slugs to WordPress admin page slugs and screen classes.
 */
final readonly class Manage_Route_Mapper {

    /**
     * Map of section slug to admin page query slug.
     *
     * @var array<string, string>
     */
    private const array SECTION_TO_ADMIN_PAGE = [
        'overview'      => 'racketmanager-overview',
        'competitions'  => 'racketmanager',
        'clubs'         => 'racketmanager-clubs',
        'leagues'       => 'racketmanager-leagues',
        'cups'          => 'racketmanager-cups',
        'tournaments'   => 'racketmanager-tournaments',
        'results'       => 'racketmanager-results',
        'players'       => 'racketmanager-players',
        'seasons'       => 'racketmanager-seasons',
        'finances'      => 'racketmanager-finances',
        'settings'      => 'racketmanager-settings',
        'import'        => 'racketmanager-import',
        'documentation' => 'racketmanager-doc',
        'doc'           => 'racketmanager-doc',
    ];

    /**
     * Normalise section slug alias (e.g. 'doc' -> 'documentation').
     *
     * @param string $section Section slug.
     *
     * @return string
     */
    public function normalize_section( string $section ): string {
        $section = strtolower( trim( $section ) );
        if ( 'doc' === $section ) {
            return 'documentation';
        }
        return $section;
    }

    /**
     * Map a section slug to its legacy wp-admin page slug.
     *
     * @param string $section Section slug.
     *
     * @return string
     */
    public function section_to_admin_page( string $section ): string {
        $normalized = $this->normalize_section( $section );
        return self::SECTION_TO_ADMIN_PAGE[ $normalized ] ?? 'racketmanager';
    }
}
