<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Tournament\Ports;

use Racketmanager\Application\Admin\DTO\Tournament\Tournament_Fixtures_Data_DTO;

/**
 * Port for preparing the tournament fixtures admin page data.
 */
interface Tournament_Fixtures_Admin_Service_Interface {
    /**
     * Prepare fixtures data for a tournament and league view.
     *
     * @param int|null    $tournament_id Tournament id.
     * @param int|null    $league_id     League id.
     * @param string|null $final_key     Final key.
     * @param int|null    $fixture_id    Fixture id.
     * @param string      $view          View.
     *
     * @return Tournament_Fixtures_Data_DTO
     */
    public function prepare_fixtures_data( ?int $tournament_id, ?int $league_id, ?string $final_key, ?int $fixture_id, string $view ): Tournament_Fixtures_Data_DTO;
}
