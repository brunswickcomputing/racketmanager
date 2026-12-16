<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Admin\Ports;

use Racketmanager\Application\Admin\DTO\Action_Result_DTO;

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
     * @return Action_Result_DTO
     */
    public function handle( ?int $tournament_id, array $post ): Action_Result_DTO;
}
