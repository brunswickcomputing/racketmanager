<?php
declare( strict_types=1 );

namespace Racketmanager\Services;

use Racketmanager\Domain\Season\Season;
use Racketmanager\Domain\Season\Season_Factory;
use Racketmanager\Domain\Season\Ports\Season_Repository_Interface;
use WP_Error;

/**
 * Season_Service
 */
class Season_Service {
    private Season_Repository_Interface $season_repository;

    /**
     * Constructor
     */
    public function __construct( Season_Repository_Interface $season_repository ) {
        $this->season_repository = $season_repository;
    }

    /**
     * @return Season[]
     */
    public function get_all_seasons(): array {
        return $this->season_repository->find_all();
    }

    /**
     * @param string|null $season_name
     *
     * @return bool|int|WP_Error
     */
    public function create_season( ?string $season_name ): bool|int|WP_Error {
        $error_field = 'seasonName';
        if ( empty( $season_name ) ) {
            return new WP_Error( $error_field, __( 'Season must be specified', 'racketmanager' ) );
        }
        $season_exists = $this->get_season_by_name( $season_name );
        if ( $season_exists ) {
            return new WP_Error( $error_field, __( 'Season already exists', 'racketmanager' ) );
        }
        $season = Season_Factory::from_array( array( 'name' => $season_name ) );
        return $this->season_repository->save( $season );
    }

    public function get_season_by_name( $season_id ): ?Season {
        return $this->season_repository->find_by_id( $season_id, 'name' );
    }

    public function delete_season( ?int $season_id ): bool {
        if ( $season_id ) {
            return $this->season_repository->delete( $season_id );
        } else {
            return false;
        }
    }
}
