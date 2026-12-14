<?php
declare( strict_types=1 );

/**
 * WordPress current post adapter.
 *
 * @package RacketManager
 * @subpackage Infrastructure
 */

namespace Racketmanager\Infrastructure\Wordpress;

use Racketmanager\Application\Ports\Current_Post_Interface;

/**
 * Current post via WordPress.
 */
final class Wp_Current_Post implements Current_Post_Interface {
    /**
     * Identifier of the post being rendered.
     *
     * @return int
     */
    public function id(): int {
        return (int) get_the_ID();
    }

    /**
     * Permalink of a post.
     *
     * @param int $post_id Post identifier.
     *
     * @return string
     */
    public function permalink( int $post_id ): string {
        return (string) get_permalink( $post_id );
    }
}
