<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Admin\Ports;

/**
 * Port for the Draw_Action_Dispatcher admin action dispatcher.
 */
interface Draw_Action_Dispatcher_Interface {

    /**
     * Dispatch the admin action.
     *
     * @param object $dto Action request DTO.
     *
     * @return \Racketmanager\Admin\DTO\Championship\Draw_Action_Response_DTO
     *
     * @phpstan-param \Racketmanager\Application\Tournament\DTO\Draw_Action_Request_DTO $dto
     * @todo P1-7 Move transport DTOs to the Application boundary and restore precise native types.
     */
    public function handle( object $dto ): object;
}
