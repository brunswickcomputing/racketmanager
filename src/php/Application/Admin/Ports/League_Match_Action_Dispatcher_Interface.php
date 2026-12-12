<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Admin\Ports;

/**
 * Port for the League_Match_Action_Dispatcher admin action dispatcher.
 */
interface League_Match_Action_Dispatcher_Interface {

    /**
     * Dispatch the admin action.
     *
     * @param array<string, mixed>                          $query Dispatch context.
     * @param array<string, mixed>                          $post Dispatch context.
     * @param \Racketmanager\Domain\Competition\League|null $league Dispatch context.
     *
     * @return \Racketmanager\Application\Admin\DTO\Action_Result_DTO
     *
     * @todo APP-3 Move transport DTOs to the Application boundary and restore precise native types.
     */
    public function handle( array $query, array $post, ?\Racketmanager\Domain\Competition\League $league = null ): object;
}
