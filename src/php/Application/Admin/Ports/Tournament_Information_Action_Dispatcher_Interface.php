<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Admin\Ports;

/**
 * Port for the Tournament_Information_Action_Dispatcher admin action dispatcher.
 */
interface Tournament_Information_Action_Dispatcher_Interface {

    /**
     * Dispatch the admin action.
     *
     * @param int|null             $tournament_id Dispatch context.
     * @param array<string, mixed> $post Dispatch context.
     *
     * @return \Racketmanager\Application\Admin\DTO\Action_Result_DTO
     *
     * @todo APP-3 Move transport DTOs to the Application boundary and restore precise native types.
     */
    public function handle( ?int $tournament_id, array $post ): object;
}
