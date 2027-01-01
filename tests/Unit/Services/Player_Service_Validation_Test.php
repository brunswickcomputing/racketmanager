<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Services;

use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Player\Player;
use Racketmanager\Domain\Ports\Rating_Gateway_Interface;
use Racketmanager\Domain\Player\Exceptions\Player_Not_Updated_Exception;
use Racketmanager\Application\Mail\Mailer_Interface;
use Racketmanager\Repositories\Club_Repository;
use Racketmanager\Domain\Club\Ports\Club_Role_Repository_Interface;
use Racketmanager\Domain\Player\Ports\Player_Error_Repository_Interface;
use Racketmanager\Domain\Club\Ports\Registration_Repository_Interface;
use Racketmanager\Repositories\League_Team_Repository;
use Racketmanager\Repositories\Player_Repository;
use Racketmanager\Services\Player_Service;
use Racketmanager\Tests\Helpers\Player_Test_Factory;
use stdClass;

require_once __DIR__ . '/../../wp-stubs.php';

final class Player_Service_Validation_Test extends TestCase {
    private Player_Repository $player_repository;
    private Player_Service $service;

    protected function setUp(): void {
        parent::setUp();

        $this->player_repository       = $this->createStub( Player_Repository::class );
        $player_error_repository       = $this->createStub( Player_Error_Repository_Interface::class );
        $club_role_repository          = $this->createStub( Club_Role_Repository_Interface::class );
        $rating_gateway                = $this->createStub( Rating_Gateway_Interface::class );
        $league_team_repository        = $this->createStub( League_Team_Repository::class );
        $club_repository               = $this->createStub( Club_Repository::class );
        $registration_repository       = $this->createStub( Registration_Repository_Interface::class );
        $mailer                        = $this->createStub( Mailer_Interface::class );

        $this->service = new Player_Service(
            $this->createStub( \Racketmanager\Application\Ports\View_Renderer_Interface::class ),
            $this->createStub( \Racketmanager\Infrastructure\Wordpress\Options\Option_Service::class ),
            $this->player_repository,
            $player_error_repository,
            $club_role_repository,
            $rating_gateway,
            $league_team_repository,
            $club_repository,
            $registration_repository,
            $mailer,
            new \Racketmanager\Tests\Support\Fixed_Clock( '2026-06-01 12:00:00' )
        );

        $_POST    = [];
        $_GET     = [];
        $_REQUEST = [];
    }

    public function test_validate_player_uses_request_array_when_post_has_conflicting_values(): void {
        $_POST = [
            'playerId'      => '999',
            'firstname'     => 'WrongFirst',
            'surname'       => 'WrongLast',
            'gender'        => 'F',
            'btm'           => '99999999',
            'contactno'     => '09999999999',
            'email'         => 'wrong@example.com',
            'locked'        => '1',
            'year_of_birth' => '1980',
        ];

        $request = [
            'playerId'      => 42,
            'firstname'     => 'Alice',
            'surname'       => 'Smith',
            'gender'        => 'F',
            'btm'           => '12345678',
            'contactno'     => '01234567890',
            'email'         => 'alice.smith@example.com',
            'year_of_birth' => '1995',
        ];

        $result = $this->service->validate_player( $request );

        $this->assertInstanceOf( stdClass::class, $result );
        $this->assertSame( 42, $result->id );
        $this->assertSame( 'Alice', $result->firstname );
        $this->assertSame( 'Smith', $result->surname );
        $this->assertSame( 'Alice Smith', $result->fullname );
        $this->assertSame( 'alice.smith', $result->user_login );
        $this->assertSame( 'alice.smith@example.com', $result->email );
        $this->assertSame( '12345678', $result->btm );
        $this->assertSame( '01234567890', $result->contactno );
        $this->assertSame( 'F', $result->gender );
        $this->assertFalse( $result->locked );
        $this->assertSame( 1995, $result->year_of_birth );
    }

    public function test_validate_player_with_null_argument_falls_back_to_post(): void {
        $_POST = [
            'playerId'      => 7,
            'firstname'     => 'Bob',
            'surname'       => 'Jones',
            'gender'        => 'M',
            'btm'           => '87654321',
            'contactno'     => '07700900123',
            'email'         => 'bob.jones@example.com',
            'locked'        => '1',
            'year_of_birth' => '2000',
        ];

        $result = $this->service->validate_player();

        $this->assertInstanceOf( stdClass::class, $result );
        $this->assertSame( 7, $result->id );
        $this->assertSame( 'Bob', $result->firstname );
        $this->assertSame( 'Jones', $result->surname );
        $this->assertSame( 'Bob Jones', $result->fullname );
        $this->assertSame( 'bob.jones', $result->user_login );
        $this->assertSame( 'bob.jones@example.com', $result->email );
        $this->assertSame( '87654321', $result->btm );
        $this->assertSame( '07700900123', $result->contactno );
        $this->assertSame( 'M', $result->gender );
        $this->assertTrue( $result->locked );
        $this->assertSame( 2000, $result->year_of_birth );
    }

    public function test_validate_player_with_empty_array_does_not_leak_into_post(): void {
        $_POST = [
            'playerId'      => 99,
            'firstname'     => 'LeakedFirst',
            'surname'       => 'LeakedLast',
            'gender'        => 'M',
            'btm'           => '11111111',
            'contactno'     => '01111111111',
            'email'         => 'leaked@example.com',
        ];

        // Passing empty array explicitly: should NOT read $_POST
        try {
            $this->service->validate_player( [] );
            $this->fail( 'Expected Validation_Failed_Exception' );
        } catch ( \Racketmanager\Domain\Shared\Validation_Failed_Exception $e ) {
            // firstname, surname, gender are missing.
            $this->assertArrayHasKey( 'firstname', $e->errors );
            $this->assertSame( 'First name is required', $e->errors['firstname'] );
        }
    }

    public function test_amend_player_details_with_request_updates_player(): void {
        $_POST = [
            'firstname' => 'ShouldBeIgnored',
        ];

        $player = Player_Test_Factory::create_sparse(
            [
                'id'           => 15,
                'display_name' => 'Charlie Brown',
                'btm'          => '55555555',
                'firstname'    => 'Charlie',
                'surname'      => 'Brown',
                'email'        => 'charlie@example.com',
                'gender'       => 'M',
            ]
        );

        $player_repo = $this->createMock( Player_Repository::class );
        // Two id lookups by the service plus the Validator's btm and email uniqueness checks.
        $player_repo->expects( $this->exactly( 4 ) )
            ->method( 'find' )
            ->willReturnCallback(
                function ( $value, string $search_term = 'id' ) use ( $player ): ?Player {
                    $this->assertContains( [ $value, $search_term ], [ [ 15, 'id' ], [ 55555555, 'btm' ], [ 'charlie@example.com', 'email' ] ] );
                    return $player;
                }
            );
        $player_repo->expects( $this->once() )
            ->method( 'update' )
            ->with(
                $this->callback(
                    function ( Player $p ) {
                        return 'Charles' === $p->firstname;
                    }
                ),
                $this->callback(
                    function ( array $updates ) {
                        return isset( $updates['core'] ) && true === $updates['core'];
                    }
                )
            );

        $service = new Player_Service(
            $this->createStub( \Racketmanager\Application\Ports\View_Renderer_Interface::class ),
            $this->createStub( \Racketmanager\Infrastructure\Wordpress\Options\Option_Service::class ),
            $player_repo,
            $this->createStub( Player_Error_Repository_Interface::class ),
            $this->createStub( Club_Role_Repository_Interface::class ),
            $this->createStub( Rating_Gateway_Interface::class ),
            $this->createStub( League_Team_Repository::class ),
            $this->createStub( Club_Repository::class ),
            $this->createStub( Registration_Repository_Interface::class ),
            $this->createStub( Mailer_Interface::class ),
            new \Racketmanager\Tests\Support\Fixed_Clock( '2026-06-01 12:00:00' )
        );

        $request = [
            'playerId'  => 15,
            'firstname' => 'Charles',
            'surname'   => 'Brown',
            'gender'    => 'M',
            'btm'       => '55555555',
            'email'     => 'charlie@example.com',
        ];

        $result = $service->amend_player_details( 15, $request );
        $this->assertInstanceOf( Player::class, $result );
        $this->assertSame( 'Charles', $result->firstname );
    }

    public function test_validate_player_defaults_missing_or_empty_contactno_to_null(): void {
        $base = [
            'firstname' => 'Alice',
            'surname'   => 'Smith',
            'gender'    => 'F',
            'btm'       => '12345678',
            'email'     => 'alice.smith@example.com',
        ];

        $missing = $this->service->validate_player( $base );
        $this->assertInstanceOf( stdClass::class, $missing );
        $this->assertNull( $missing->contactno );

        $empty = $this->service->validate_player( $base + [ 'contactno' => '' ] );
        $this->assertInstanceOf( stdClass::class, $empty );
        $this->assertNull( $empty->contactno );
    }

    public function test_amend_player_details_without_changes_and_null_contactno_raises_no_changes(): void {
        $player = Player_Test_Factory::create_sparse(
            [
                'id'            => 15,
                'display_name'  => 'Charlie Brown',
                'btm'           => '55555555',
                'firstname'     => 'Charlie',
                'surname'       => 'Brown',
                'email'         => 'charlie@example.com',
                'gender'        => 'M',
                'contactno'     => null,
                'year_of_birth' => null,
                'locked'        => false,
            ]
        );

        $player_repo = $this->createMock( Player_Repository::class );
        $player_repo->method( 'find' )->willReturn( $player );
        $player_repo->expects( $this->never() )->method( 'update' );

        $service = new Player_Service(
            $this->createStub( \Racketmanager\Application\Ports\View_Renderer_Interface::class ),
            $this->createStub( \Racketmanager\Infrastructure\Wordpress\Options\Option_Service::class ),
            $player_repo,
            $this->createStub( Player_Error_Repository_Interface::class ),
            $this->createStub( Club_Role_Repository_Interface::class ),
            $this->createStub( Rating_Gateway_Interface::class ),
            $this->createStub( League_Team_Repository::class ),
            $this->createStub( Club_Repository::class ),
            $this->createStub( Registration_Repository_Interface::class ),
            $this->createStub( Mailer_Interface::class ),
            new \Racketmanager\Tests\Support\Fixed_Clock( '2026-06-01 12:00:00' )
        );

        $this->expectException( Player_Not_Updated_Exception::class );
        $this->expectExceptionMessage( 'No changes to update' );

        $service->amend_player_details(
            15,
            [
                'playerId'  => 15,
                'firstname' => 'Charlie',
                'surname'   => 'Brown',
                'gender'    => 'M',
                'btm'       => '55555555',
                'email'     => 'charlie@example.com',
                'contactno' => '',
            ]
        );
    }

    public function test_add_player_rebuilds_when_given_player_instance(): void {
        $player_repo = $this->createMock( Player_Repository::class );
        $player_repo->method( 'find_by_email' )->willReturn( false );
        $player_repo->method( 'find_by_btm' )->willReturn( false );

        $player_repo->expects( $this->once() )
            ->method( 'add' )
            ->with(
                $this->callback(
                    function ( Player $p ): bool {
                        return 'Jannik Sinner' === $p->display_name
                            && 'jannik.sinner' === $p->user_login
                            && 'jannik.sinner1' === $p->user_pass
                            && ! empty( $p->user_registered );
                    }
                )
            );

        $service = new Player_Service(
            $this->createStub( \Racketmanager\Application\Ports\View_Renderer_Interface::class ),
            $this->createStub( \Racketmanager\Infrastructure\Wordpress\Options\Option_Service::class ),
            $player_repo,
            $this->createStub( Player_Error_Repository_Interface::class ),
            $this->createStub( Club_Role_Repository_Interface::class ),
            $this->createStub( Rating_Gateway_Interface::class ),
            $this->createStub( League_Team_Repository::class ),
            $this->createStub( Club_Repository::class ),
            $this->createStub( Registration_Repository_Interface::class ),
            $this->createStub( Mailer_Interface::class ),
            new \Racketmanager\Tests\Support\Fixed_Clock( '2026-06-01 12:00:00' )
        );

        $input = Player_Test_Factory::create_sparse(
            [
                'firstname' => 'Jannik',
                'surname'   => 'Sinner',
                'email'     => 'jannik@example.com',
                'btm'       => '998877',
            ]
        );

        $result = $service->add_player( $input );

        $this->assertInstanceOf( Player::class, $result );
        $this->assertSame( 'Jannik Sinner', $result->display_name );
        $this->assertSame( 'jannik@example.com', $result->email );
        $this->assertSame( '998877', $result->btm );
        $this->assertSame( 'jannik.sinner', $result->user_login );
        $this->assertSame( 'jannik.sinner1', $result->user_pass );
        $this->assertNotEmpty( $result->user_registered );
    }

    public function test_add_player_handles_stdclass_input(): void {
        $player_repo = $this->createMock( Player_Repository::class );
        $player_repo->method( 'find_by_email' )->willReturn( false );
        $player_repo->method( 'find_by_btm' )->willReturn( false );
        $player_repo->expects( $this->once() )
            ->method( 'add' )
            ->with( $this->isInstanceOf( Player::class ) );

        $service = new Player_Service(
            $this->createStub( \Racketmanager\Application\Ports\View_Renderer_Interface::class ),
            $this->createStub( \Racketmanager\Infrastructure\Wordpress\Options\Option_Service::class ),
            $player_repo,
            $this->createStub( Player_Error_Repository_Interface::class ),
            $this->createStub( Club_Role_Repository_Interface::class ),
            $this->createStub( Rating_Gateway_Interface::class ),
            $this->createStub( League_Team_Repository::class ),
            $this->createStub( Club_Repository::class ),
            $this->createStub( Registration_Repository_Interface::class ),
            $this->createStub( Mailer_Interface::class ),
            new \Racketmanager\Tests\Support\Fixed_Clock( '2026-06-01 12:00:00' )
        );

        $input            = new stdClass();
        $input->firstname = 'Iga';
        $input->surname   = 'Swiatek';
        $input->email     = 'iga@example.com';
        $input->btm       = '112233';

        $result = $service->add_player( $input );

        $this->assertInstanceOf( Player::class, $result );
        $this->assertSame( 'Iga Swiatek', $result->display_name );
        $this->assertSame( 'iga.swiatek', $result->user_login );
        $this->assertSame( 'iga.swiatek1', $result->user_pass );
    }

    public function test_update_player_supports_stdclass_input(): void {
        $existing = Player_Test_Factory::create_sparse(
            [
                'id'            => 10,
                'firstname'     => 'Aryna',
                'surname'       => 'Sabalenka',
                'display_name'  => 'Aryna Sabalenka',
                'email'         => 'aryna@example.com',
                'gender'        => 'F',
                'btm'           => '445566',
                'contactno'     => '111',
                'year_of_birth' => 1998,
                'locked'        => false,
            ]
        );

        $player_repo = $this->createMock( Player_Repository::class );
        $player_repo->expects( $this->once() )
            ->method( 'find' )
            ->with( 10 )
            ->willReturn( $existing );
        $player_repo->expects( $this->once() )
            ->method( 'update' )
            ->with(
                $this->isInstanceOf( Player::class ),
                $this->callback(
                    function ( array $updates ): bool {
                        return isset( $updates['core'] ) && isset( $updates['contactno'] );
                    }
                )
            );

        $service = new Player_Service(
            $this->createStub( \Racketmanager\Application\Ports\View_Renderer_Interface::class ),
            $this->createStub( \Racketmanager\Infrastructure\Wordpress\Options\Option_Service::class ),
            $player_repo,
            $this->createStub( Player_Error_Repository_Interface::class ),
            $this->createStub( Club_Role_Repository_Interface::class ),
            $this->createStub( Rating_Gateway_Interface::class ),
            $this->createStub( League_Team_Repository::class ),
            $this->createStub( Club_Repository::class ),
            $this->createStub( Registration_Repository_Interface::class ),
            $this->createStub( Mailer_Interface::class ),
            new \Racketmanager\Tests\Support\Fixed_Clock( '2026-06-01 12:00:00' )
        );

        $update_data            = new stdClass();
        $update_data->firstname = 'Aryna';
        $update_data->surname   = 'Tiger';
        $update_data->display_name = 'Aryna Tiger';
        $update_data->email     = 'aryna@example.com';
        $update_data->gender    = 'F';
        $update_data->btm       = '445566';
        $update_data->contactno = '222';
        $update_data->year_of_birth = 1998;
        $update_data->locked    = false;

        $updated = $service->update_player( 10, $update_data );

        $this->assertInstanceOf( Player::class, $updated );
        $this->assertSame( 'Aryna Tiger', $updated->display_name );
        $this->assertSame( 'Tiger', $updated->surname );
        $this->assertSame( '222', $updated->contactno );
    }

    private function find_stored( string $by ): ?Player {
        if ( 'id' !== $by ) {
            return null;
        }
        return $this->stored_locked_player();
    }

    private function stored_locked_player(): Player {
        return Player_Test_Factory::create_sparse(
            [
                'id'            => 20,
                'display_name'  => 'Jane Doe',
                'btm'           => '555',
                'firstname'     => 'Jane',
                'surname'       => 'Doe',
                'email'         => 'jane@example.com',
                'gender'        => 'F',
                'contactno'     => '0123',
                'year_of_birth' => 1990,
                'locked'        => true,
            ]
        );
    }

    private function merged_payload( array $overrides = [] ): object {
        $validator = new \Racketmanager\Services\Validator\Player_Details_Validator( $this->player_repository );
        return $validator->validate_player(
            array_merge(
                [
                    'playerId'      => 20,
                    'firstname'     => 'Jane',
                    'surname'       => 'Doe',
                    'gender'        => 'F',
                    'btm'           => '555',
                    'email'         => 'jane@example.com',
                    'contactno'     => '0123',
                    'year_of_birth' => 1990,
                    'locked'        => '1',
                ],
                $overrides
            )
        );
    }

    public function test_update_player_with_merged_locked_payload_reports_no_changes(): void {
        $this->player_repository = $this->createMock( Player_Repository::class );
        $this->player_repository->method( 'find' )->willReturnCallback(
            fn( $v, $by = 'id' ) => $this->find_stored( $by )
        );
        $this->player_repository->expects( $this->never() )->method( 'update' );
        $service = $this->service_with_repo( $this->player_repository );

        try {
            $service->update_player( 20, $this->merged_payload() );
            $this->fail( 'Expected no changes' );
        } catch ( Player_Not_Updated_Exception $e ) {
            $this->assertSame( Player_Not_Updated_Exception::NO_CHANGES, $e->getCode() );
        }
    }

    public function test_update_player_with_merged_payload_name_change_keeps_lock_and_contact(): void {
        $this->player_repository = $this->createMock( Player_Repository::class );
        $this->player_repository->method( 'find' )->willReturnCallback(
            fn( $v, $by = 'id' ) => $this->find_stored( $by )
        );
        $this->player_repository->expects( $this->once() )->method( 'update' )
            ->with(
                $this->callback(
                    static fn( Player $p ): bool => 'Janet' === $p->firstname && true === $p->locked && '0123' === $p->contactno && 'jane@example.com' === $p->email
                ),
                $this->callback( static fn( array $u ): bool => array( 'core' => true ) === $u )
            );
        $service = $this->service_with_repo( $this->player_repository );

        $service->update_player( 20, $this->merged_payload( [ 'firstname' => 'Janet' ] ) );
    }

    private function service_with_repo( Player_Repository $repo ): Player_Service {
        return new Player_Service(
            $this->createStub( \Racketmanager\Application\Ports\View_Renderer_Interface::class ),
            $this->createStub( \Racketmanager\Infrastructure\Wordpress\Options\Option_Service::class ),
            $repo,
            $this->createStub( Player_Error_Repository_Interface::class ),
            $this->createStub( Club_Role_Repository_Interface::class ),
            $this->createStub( Rating_Gateway_Interface::class ),
            $this->createStub( League_Team_Repository::class ),
            $this->createStub( Club_Repository::class ),
            $this->createStub( Registration_Repository_Interface::class ),
            $this->createStub( Mailer_Interface::class ),
            new \Racketmanager\Tests\Support\Fixed_Clock( '2026-06-01 12:00:00' )
        );
    }
}
