<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Services;

use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Club\Club_Role;
use Racketmanager\Domain\Enums\Club_Role as Club_Role_Id;
use Racketmanager\Infrastructure\Wordpress\Options\Option_Service;
use Racketmanager\Repositories\Club_Repository;
use Racketmanager\Domain\Club\Ports\Club_Role_Repository_Interface;
use Racketmanager\Domain\Club\Ports\Registration_Repository_Interface;
use Racketmanager\Repositories\Player_Repository;
use Racketmanager\Repositories\Team_Repository;
use Racketmanager\Services\Club_Service;
use Racketmanager\Services\Player_Service;

class Club_Service_Test extends TestCase {
    private Club_Service $club_service;
    private Club_Role_Repository_Interface $club_role_repository;

    protected function setUp(): void {
        parent::setUp();

        $this->club_role_repository = $this->createStub( Club_Role_Repository_Interface::class );
        $this->club_service         = $this->make_club_service( $this->club_role_repository );
    }

    public function test_can_user_update_players_returns_false_if_not_logged_in(): void {
        // This relies on is_user_logged_in() which needs to be stubbed if it doesn't exist.
        $this->assertFalse( $this->club_service->can_user_update_players( 1 ) );
    }

    public function test_reassign_role_user_clears_stale_loaded_user_and_updates_user_id(): void {
        $club_role_repository = $this->createMock( Club_Role_Repository_Interface::class );
        $club_service         = $this->make_club_service( $club_role_repository );
        $role = new Club_Role();
        $role->set_id( 10 );
        $role->set_user_id( 20 );
        $role->set_user( (object) array( 'id' => 20, 'name' => 'Previous User' ) );

        $club_role_repository
            ->expects( $this->once() )
            ->method( 'find' )
            ->with( 10 )
            ->willReturn( $role );

        $club_role_repository
            ->expects( $this->once() )
            ->method( 'save' )
            ->with( $role );

        $result = $club_service->reassign_role_user( 10, 30 );

        $this->assertSame( $role, $result );
        $this->assertSame( 30, $result->user_id );
        $this->assertSame( 30, $result->get_user_id() );
        $this->assertNull( $result->user );
        $this->assertNull( $result->get_user() );
    }

    public function test_reassign_role_user_returns_null_when_role_not_found(): void {
        $club_role_repository = $this->createMock( Club_Role_Repository_Interface::class );
        $club_service         = $this->make_club_service( $club_role_repository );

        $club_role_repository
            ->expects( $this->once() )
            ->method( 'find' )
            ->with( 999 )
            ->willReturn( null );

        $club_role_repository
            ->expects( $this->never() )
            ->method( 'save' );

        $result = $club_service->reassign_role_user( 999, 30 );

        $this->assertNull( $result );
    }

    public function test_set_club_role_uses_domain_limit_for_match_secretary(): void {
        $role = new Club_Role();
        $role->set_id( 12 );
        $club_role_repository = $this->createMock( Club_Role_Repository_Interface::class );
        $club_role_repository->expects( $this->once() )->method( 'search' )
            ->with( array( 'club' => 3, 'role' => Club_Role_Id::MATCH_SECRETARY->value ) )
            ->willReturn( array( $role ) );
        $club_role_repository->expects( $this->once() )->method( 'find' )->with( 12 )->willReturn( $role );
        $club_role_repository->expects( $this->once() )->method( 'save' )->with( $role );

        $result = $this->make_club_service( $club_role_repository )->set_club_role( 3, Club_Role_Id::MATCH_SECRETARY->value, 7 );

        $this->assertSame( $role, $result );
        $this->assertSame( 7, $role->get_user_id() );
    }

    public function test_is_user_match_secretary_passes_user_and_club_to_role_search(): void {
        $club_repository = $this->createStub( Club_Repository::class );
        $club_repository->method( 'find_by_id' )->willReturn( $this->createStub( \Racketmanager\Domain\Club\Club::class ) );
        $roles = $this->createMock( Club_Role_Repository_Interface::class );
        $roles->expects( $this->once() )->method( 'search' )
            ->with( $this->callback( static fn( array $a ): bool => 3 === $a['club'] && 7 === $a['user'] ) )
            ->willReturn( array() );
        $service = new Club_Service(
            $club_repository,
            $this->createStub( Registration_Repository_Interface::class ),
            $roles,
            $this->createStub( Player_Repository::class ),
            $this->createStub( Team_Repository::class ),
            $this->createStub( Player_Service::class ),
            $this->createStub( Option_Service::class )
        );
        $this->assertFalse( $service->is_user_match_secretary( 7, 3 ) );
    }

    private function authz_service( array $search, bool $captain = false, array $options = array() ): array {
        $club_repository = $this->createStub( Club_Repository::class );
        $club_repository->method( 'find_by_id' )->willReturn( $this->createStub( \Racketmanager\Domain\Club\Club::class ) );
        $roles = $this->createMock( Club_Role_Repository_Interface::class );
        $roles->expects( $this->atLeastOnce() )->method( 'search' )->with( $this->callback( static fn( array $a ): bool => 3 === $a['club'] && 7 === $a['user'] ) )->willReturn( $search );
        $teams = $this->createStub( Team_Repository::class );
        $teams->method( 'find_captain' )->willReturn( $captain );
        $players = $this->createStub( Player_Repository::class );
        $players->method( 'find' )->willReturn( $this->createStub( \Racketmanager\Domain\Player\Player::class ) );
        $opts = $this->createStub( Option_Service::class );
        $opts->method( 'get_options' )->willReturn( $options );
        $GLOBALS['wp_stubs_is_user_logged_in'] = true;
        $GLOBALS['wp_stubs_current_user_can']  = false;
        $GLOBALS['wp_stubs_current_user']      = (object) array( 'ID' => 7 );
        return array( new Club_Service( $club_repository, $this->createStub( Registration_Repository_Interface::class ), $roles, $players, $teams, $this->createStub( Player_Service::class ), $opts ) );
    }

    protected function tearDown(): void {
        unset( $GLOBALS['wp_stubs_is_user_logged_in'], $GLOBALS['wp_stubs_current_user_can'], $GLOBALS['wp_stubs_current_user'] );
        parent::tearDown();
    }

    public function test_match_secretary_positive(): void {
        [ $s ] = $this->authz_service( array( new \stdClass() ) );
        $this->assertTrue( $s->is_user_match_secretary( 7, 3 ) );
    }

    public function test_can_user_update_uses_user_and_club(): void {
        [ $s ] = $this->authz_service( array( new \stdClass() ) );
        $this->assertTrue( $s->can_user_update( 3 ) );
        [ $s ] = $this->authz_service( array() );
        $this->assertFalse( $s->can_user_update( 3 ) );
    }

    public function test_can_user_update_players_uses_user_and_club(): void {
        [ $s ] = $this->authz_service( array( new \stdClass() ) );
        $this->assertTrue( $s->can_user_update_players( 3 ) );
        [ $s ] = $this->authz_service( array() );
        $this->assertFalse( $s->can_user_update_players( 3 ) );
    }

    public function test_can_user_update_players_captain_path(): void {
        [ $s ] = $this->authz_service( array(), true, array( 'rosterEntry' => 'captain' ) );
        $this->assertTrue( $s->can_user_update_players( 3 ) );
        [ $s ] = $this->authz_service( array(), true, array( 'rosterEntry' => 'admin' ) );
        $this->assertFalse( $s->can_user_update_players( 3 ) );
        [ $s ] = $this->authz_service( array(), false, array( 'rosterEntry' => 'captain' ) );
        $this->assertFalse( $s->can_user_update_players( 3 ) );
    }

    private function make_club_service( Club_Role_Repository_Interface $club_role_repository ): Club_Service {
        return new Club_Service(
            $this->createStub( Club_Repository::class ),
            $this->createStub( Registration_Repository_Interface::class ),
            $club_role_repository,
            $this->createStub( Player_Repository::class ),
            $this->createStub( Team_Repository::class ),
            $this->createStub( Player_Service::class ),
            $this->createStub( Option_Service::class )
        );
    }
}
