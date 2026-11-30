<?php
declare( strict_types=1 );

namespace Racketmanager\Infrastructure\Wordpress;

use function basename;

/**
 * WordPress upload path helper for RacketManager uploads.
 *
 * @package RacketManager
 * @subpackage Infrastructure\Wordpress
 */
class Upload_Path {

    /**
     * Get upload directory or file path within leagues directory.
     *
     * @param false|string $file File name.
     * @return string Upload path.
     */
    public static function get_file_path( false|string $file = false ): string {
        $base = WP_CONTENT_DIR . '/uploads/leagues';

        if ( $file ) {
            return $base . '/' . basename( $file );
        }

        return $base;
    }
}
