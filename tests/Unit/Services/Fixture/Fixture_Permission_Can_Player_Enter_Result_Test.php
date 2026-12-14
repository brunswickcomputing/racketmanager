<?php
declare( strict_types=1 );

namespace {
    // Mock functions if they don't exist in the environment
    if ( ! function_exists( '__' ) ) {
        function __( $text, $domain ) {
            return $text;
        }
    }
}

namespace Racketmanager\Tests\Unit\Services\Fixture {

    use PHPUnit\Framework\TestCase;
    use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
    use Racketmanager\Services\Fixture\Fixture_Permission_Service;
    use Racketmanager\Domain\Fixture\Result_Entry_Permission;
    use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
    use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
    use Racketmanager\Domain\Team\Ports\Team_Repository_Interface;
    use Racketmanager\Domain\Club\Ports\Club_Repository_Interface;
    use Racketmanager\Services\Registration_Service;
    use Racketmanager\Domain\Player\Exceptions\Player_Not_Found_Exception;

    #[AllowMockObjectsWithoutExpectations]
    class Fixture_Permission_Can_Player_Enter_Result_Test extends TestCase {
        private $permission_service;
        private $registration_service;

        protected function setUp(): void {
            parent::setUp();
            $this->registration_service = $this->createMock( Registration_Service::class );

            $this->permission_service = new Fixture_Permission_Service(
                $this->createStub( Fixture_Repository_Interface::class ),
                $this->createStub( League_Repository_Interface::class ),
                $this->createStub( Team_Repository_Interface::class ),
                $this->createStub( Club_Repository_Interface::class ),
                $this->registration_service
            );
        }

        protected function tearDown(): void {
            unset( $GLOBALS['current_user_id'] );
            parent::tearDown();
        }

        public function test_can_player_enter_result_not_permitted(): void {
            $is_update_allowed = (object) [
                'user_can_update' => false,
                'user_type' => 'player',
            ];
            $match_players = [];

            $result = $this->permission_service->can_player_enter_result( $is_update_allowed, $match_players );

            $this->assertInstanceOf( Result_Entry_Permission::class, $result );
            $this->assertTrue( $result->is_denied() );
            $this->assertSame( [ 'Result entry not permitted' ], $result->get_error_messages() );
            $this->assertEquals( 'Result entry not permitted', $result->get_message() );
            $this->assertEquals( 403, $result->get_status() );
        }

        public function test_can_player_enter_result_admin_success(): void {
            $is_update_allowed = (object) [
                'user_can_update' => true,
                'user_type' => 'admin',
            ];
            $match_players = [];

            $result = $this->permission_service->can_player_enter_result( $is_update_allowed, $match_players );

            $this->assertInstanceOf( Result_Entry_Permission::class, $result );
            $this->assertTrue( $result->is_permitted() );
            $this->assertSame( [], $result->get_error_messages() );
        }

        public function test_can_player_enter_result_player_found_success(): void {
            $is_update_allowed = (object) [
                'user_can_update' => true,
                'user_type' => 'player',
            ];

            // match_players is deeply nested: match_players -> teams -> players -> player_id
            $match_players = [
                'rubber_1' => [
                    'home' => [
                        'player_1' => '456',
                        'player_2' => '789',
                    ],
                ],
            ];

            $registration = (object) [ 'registration_id' => 456 ];
            // get_current_user_id() from wp-stubs.php returns 1
            $this->registration_service->expects( $this->once() )->method( 'get_clubs_for_player' )
                ->with( 1 )
                ->willReturn( [ $registration ] );

            $result = $this->permission_service->can_player_enter_result( $is_update_allowed, $match_players );

            $this->assertInstanceOf( Result_Entry_Permission::class, $result );
            $this->assertTrue( $result->is_permitted() );
            $this->assertFalse( $result->is_denied() );
        }

        public function test_can_player_enter_result_player_not_found_error(): void {
            $is_update_allowed = (object) [
                'user_can_update' => true,
                'user_type' => 'player',
            ];

            $match_players = [
                'rubber_1' => [
                    'home' => [
                        'player_1' => '999',
                    ],
                ],
            ];

            $registration = (object) [ 'registration_id' => 456 ];
            // get_current_user_id() from wp-stubs.php returns 1
            $this->registration_service->expects( $this->once() )->method( 'get_clubs_for_player' )
                ->with( 1 )
                ->willReturn( [ $registration ] );

            $result = $this->permission_service->can_player_enter_result( $is_update_allowed, $match_players );

            $this->assertInstanceOf( Result_Entry_Permission::class, $result );
            $this->assertTrue( $result->is_denied() );
            $this->assertSame( [ 'Player cannot submit results' ], $result->get_error_messages() );
            $this->assertEquals( 'Player cannot submit results', $result->get_message() );
            $this->assertEquals( 403, $result->get_status() );
        }

        public function test_can_player_enter_result_player_not_found_exception(): void {
            $is_update_allowed = (object) [
                'user_can_update' => true,
                'user_type' => 'player',
            ];

            $match_players = [
                'rubber_1' => [
                    'home' => [
                        'player_1' => '456',
                    ],
                ],
            ];

            // get_current_user_id() from wp-stubs.php returns 1
            $this->registration_service->expects( $this->once() )->method( 'get_clubs_for_player' )
                ->with( 1 )
                ->willThrowException( new Player_Not_Found_Exception() );

            $result = $this->permission_service->can_player_enter_result( $is_update_allowed, $match_players );

            $this->assertInstanceOf( Result_Entry_Permission::class, $result );
            $this->assertTrue( $result->is_denied() );
            $this->assertSame( [ 'Player not found' ], $result->get_error_messages() );
            $this->assertEquals( 'Player not found', $result->get_message() );
            $this->assertEquals( 403, $result->get_status() );
        }
    }
}
