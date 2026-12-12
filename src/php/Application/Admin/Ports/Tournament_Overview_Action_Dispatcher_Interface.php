<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Admin\Ports;

/**
 * Port for the Tournament_Overview_Action_Dispatcher admin action dispatcher.
 */
interface Tournament_Overview_Action_Dispatcher_Interface {

    /**
     * Dispatch the admin action.
     *
     * @param object $dto Action request DTO.
     *
     * @return \Racketmanager\Application\Admin\DTO\Action_Result_DTO
     *
     * @phpstan-param \Racketmanager\Application\Admin\DTO\Overview\Tournament_Overview_Action_Request_DTO $dto
     * @todo APP-3 Move transport DTOs to the Application boundary and restore precise native types.
     */
    public function handle( object $dto ): object;
}
