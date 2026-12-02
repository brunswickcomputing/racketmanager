<?php
declare( strict_types=1 );
/**
 * Results_Checker_Repository_Interface interface
 *
 * @author Paul Moffat
 * @package RacketManager
 * @subpackage Repositories
 */

namespace Racketmanager\Domain\Result\Ports;

use Racketmanager\Domain\Ports\Repository_Interface;
use Racketmanager\Domain\Result\Results_Checker;

/**
 * Interface to implement the Results Checker repository
 */
interface Results_Checker_Repository_Interface extends Repository_Interface {
    public function save( object $entity ): bool|int;
    public function find_by_id( int|string|null $id ): ?Results_Checker;
    public function find_by_fixture_id( int $fixture_id ): array;
    public function find_all( array $args = array() ): array|int;
    public function has_results_check( int $fixture_id ): bool;
    public function delete_by_fixture_id( int $fixture_id ): bool;
    public function delete( int $id ): bool;
}
