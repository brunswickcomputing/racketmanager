<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Ports;

/**
 * Port for the post being rendered and its public URL.
 */
interface Current_Post_Interface {
    /**
     * Identifier of the post currently being rendered, or 0 when there is none.
     *
     * @return int
     */
    public function id(): int;

    /**
     * Public URL of a post, or an empty string when unknown.
     *
     * @param int $post_id Post identifier.
     *
     * @return string
     */
    public function permalink( int $post_id ): string;
}
