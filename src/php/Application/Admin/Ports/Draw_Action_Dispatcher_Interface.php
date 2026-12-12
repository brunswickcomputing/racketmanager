<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Admin\Ports;

use Racketmanager\Application\Admin\DTO\Championship\Draw_Action_Response_DTO;
use Racketmanager\Application\Tournament\DTO\Draw_Action_Request_DTO;

/**
 * Port for the Draw_Action_Dispatcher admin action dispatcher.
 */
interface Draw_Action_Dispatcher_Interface {

    /**
     * Dispatch the admin action.
     *
     * @param Draw_Action_Request_DTO $dto Action request DTO.
     *
     * @return Draw_Action_Response_DTO
     */
    public function handle( Draw_Action_Request_DTO $dto ): Draw_Action_Response_DTO;
}
