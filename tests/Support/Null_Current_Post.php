<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Support;

use Racketmanager\Application\Ports\Current_Post_Interface;

/**
 * Test double for a request with no current post.
 */
final class Null_Current_Post implements Current_Post_Interface {
    /**
     * No current post.
     *
     * @return int
     */
    public function id(): int {
        return 0;
    }

    /**
     * No permalink.
     *
     * @param int $post_id Post identifier.
     *
     * @return string
     */
    public function permalink( int $post_id ): string {
        return '';
    }
}
