<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Helpers;

use Racketmanager\Domain\Club\Club;
use Racketmanager\Domain\Club\Ports\Club_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Team_Repository_Interface;
use Racketmanager\Services\Competition\Competition_Season_Service;

/**
 * Builds a real Competition_Season_Service for handler tests, backed by stub repositories.
 *
 * Use inside a PHPUnit TestCase.
 */
trait Creates_Competition_Season_Service {
    /**
     * @param array<int, string> $venue_shortcodes Venue club shortcodes keyed by club id.
     */
    private function competition_season_service( array $venue_shortcodes = [] ): Competition_Season_Service {
        $club_repository = $this->createStub( Club_Repository_Interface::class );
        $club_repository->method( 'find_by_id' )->willReturnCallback(
            static function ( null|int|string $id ) use ( $venue_shortcodes ): ?Club {
                if ( ! isset( $venue_shortcodes[ (int) $id ] ) ) {
                    return null;
                }

                return Club_Test_Factory::create( id: (int) $id, shortcode: $venue_shortcodes[ (int) $id ] );
            }
        );

        return new Competition_Season_Service(
            new \Racketmanager\Tests\Support\Fixed_Clock( '2026-06-01 12:00:00' ),
            $this->createStub( League_Team_Repository_Interface::class ),
            $club_repository,
            $this->createStub( Event_Repository_Interface::class ),
            $this->createStub( League_Repository_Interface::class )
        );
    }
}
