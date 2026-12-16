<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Admin\Ports;

use Racketmanager\Application\Admin\DTO\Action_Result_DTO;

/**
 * Port for the League_Constitution_Action_Dispatcher admin action dispatcher.
 */
interface League_Constitution_Action_Dispatcher_Interface {

    /**
     * Dispatch the admin action.
     *
     * @param array<string, mixed> $query Dispatch context.
     * @param array<string, mixed> $post Dispatch context.
     * @param object|null          $event Dispatch context.
     *
     * @return Action_Result_DTO
     */
    public function handle( array $query, array $post, ?object $event = null ): Action_Result_DTO;
}
