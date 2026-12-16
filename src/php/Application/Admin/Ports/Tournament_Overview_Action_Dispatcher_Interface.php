<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Admin\Ports;

use Racketmanager\Application\Admin\DTO\Action_Result_DTO;

/**
 * Port for the Tournament_Overview_Action_Dispatcher admin action dispatcher.
 */
interface Tournament_Overview_Action_Dispatcher_Interface {

    /**
     * Dispatch the admin action.
     *
     * @param object $dto Action request DTO.
     *
     * @return Action_Result_DTO
     *
     * @phpstan-param \Racketmanager\Application\Admin\DTO\Overview\Tournament_Overview_Action_Request_DTO $dto
     */
    public function handle( object $dto ): Action_Result_DTO;
}
