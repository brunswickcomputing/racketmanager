<?php
declare( strict_types=1 );

namespace Racketmanager\Services;

use Racketmanager\Domain\Season\Season;
use Racketmanager\Domain\Season\Season_Factory;
use Racketmanager\Domain\Season\Ports\Season_Repository_Interface;
use Racketmanager\Domain\Shared\Validation_Failed_Exception;

/**
 * Provides season management operations backed by a season repository.
 *
 * Handles retrieval, creation, lookup, and deletion of seasons, including
 * validation for required season names and prevention of duplicate season
 * records.
 */
class Season_Service implements \Racketmanager\Application\Competition\Ports\Season_Service_Interface {
    private Season_Repository_Interface $season_repository;

    /**
     * Initialises the service with a season repository dependency.
     *
     * @param Season_Repository_Interface $season_repository Repository used to access season data.
     *
     * @return void
     */
    public function __construct( Season_Repository_Interface $season_repository ) {
        $this->season_repository = $season_repository;
    }

    /**
     * Retrieves all available seasons.
     *
     * @return array List of season instances.
     */
    public function get_all_seasons(): array {
        return $this->season_repository->find_all();
    }

    /**
     * Creates a new season with the specified name.
     *
     * @param string|null $season_name Name of the season to create.
     *
     * @return bool|int Result of the save operation.
     * @throws Validation_Failed_Exception If the season name is missing or already exists.
     */
    public function create_season( ?string $season_name ): bool|int {
        $error_field = 'seasonName';
        if ( empty( $season_name ) ) {
            throw new Validation_Failed_Exception( array( $error_field => __( 'Season must be specified', 'racketmanager' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }
        $season_exists = $this->get_season_by_name( $season_name );
        if ( $season_exists ) {
            throw new Validation_Failed_Exception( array( $error_field => __( 'Season already exists', 'racketmanager' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }
        $season = Season_Factory::from_array( array( 'name' => $season_name ) );
        return $this->season_repository->save( $season );
    }

    /**
     * Retrieves a season by its name.
     *
     * @param mixed $season_id Season name value used to locate the season.
     *
     * @return Season|null Matching season instance, or null if no season is found.
     */
    public function get_season_by_name( mixed $season_id ): ?Season {
        return $this->season_repository->find_by_id( $season_id, 'name' );
    }

    /**
     * Deletes a season by its identifier.
     *
     * @param int|null $season_id Season identifier to delete.
     *
     * @return bool True if the season is deleted successfully, false if no valid season identifier is provided or deletion fails.
     */
    public function delete_season( ?int $season_id ): bool {
        if ( $season_id ) {
            return $this->season_repository->delete( $season_id );
        } else {
            return false;
        }
    }
}
