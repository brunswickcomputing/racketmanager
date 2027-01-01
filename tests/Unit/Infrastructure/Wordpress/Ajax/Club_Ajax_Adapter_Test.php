<?php

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Ajax;

use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Club\Club;
use Racketmanager\Infrastructure\Wordpress\Request\Wp_Http_Request;
use Racketmanager\Domain\Club\Club_Role;
use Racketmanager\Domain\Player\Player;
use Racketmanager\Domain\Player\Player_Factory;
use Racketmanager\Domain\Player\User;
use Racketmanager\Domain\Player\User_Factory;
use Racketmanager\Domain\Club\Exceptions\Club_Not_Found_Exception;
use Racketmanager\Application\Ports\Security_Service_Interface;
use Racketmanager\Infrastructure\Wordpress\Ajax\Ajax_Registry;
use Racketmanager\Infrastructure\Wordpress\Ajax\Ajax_Request_Guard;
use Racketmanager\Infrastructure\Wordpress\Ajax\Club_Ajax_Adapter;
use Racketmanager\Infrastructure\Wordpress\Ajax\Club_Ajax_Controller;
use Racketmanager\Application\Ports\Json_Response_Factory_Interface;
use Racketmanager\Application\Ports\Json_Result;
use Racketmanager\Domain\Club\Ports\Club_Repository_Interface;
use Racketmanager\Domain\Club\Ports\Club_Role_Repository_Interface;
use Racketmanager\Domain\Player\Ports\Player_Repository_Interface;
use Racketmanager\Domain\Player\Ports\User_Repository_Interface;
use Racketmanager\Services\Club_Service;
use Racketmanager\Application\Player\Ports\Registration_Service_Interface;
use Racketmanager\Application\Club\Ports\Club_Authorization_Service_Interface;
use Racketmanager\Domain\Ports\Lta_Player_Lookup_Interface;
use Racketmanager\Tests\Helpers\Club_Test_Factory;
use WP_Error;

class Club_Ajax_Adapter_Test extends TestCase {
    private Stub|Security_Service_Interface $security_service;
    private Club_Service|MockObject|Stub $club_service;
    private Registration_Service_Interface|MockObject|Stub $registration_service;
    private User_Repository_Interface|MockObject|Stub $user_repository;
    private Club_Role_Repository_Interface|MockObject|Stub $club_role_repository;
    private Club_Ajax_Adapter $adapter;
    /** @var array<int, Club> clubs the Validator can find by id. */
    private array $validator_clubs = [];
    /** @var array<int, Player> players the Validator can find by id. */
    private array $validator_players = [];
    private Club_Repository_Interface $club_repository;
    private Club_Authorization_Service_Interface $club_authorization;
    private Player_Repository_Interface $player_repository;

    protected function setUp(): void {
        parent::setUp();
        $this->validator_clubs   = [];
        $this->validator_players = [];
        $this->club_authorization = $this->createStub( Club_Authorization_Service_Interface::class );
        $this->club_authorization->method( 'can_user_update_players' )->willReturn( true );
        $this->install_validator_container();
        $this->security_service     = $this->createStub( Security_Service_Interface::class );
        $this->club_service         = $this->createStub( Club_Service::class );
        $this->registration_service = $this->createStub( Registration_Service_Interface::class );
        $this->user_repository      = $this->createStub( User_Repository_Interface::class );
        $this->club_role_repository = $this->createStub( Club_Role_Repository_Interface::class );
        $this->adapter              = $this->make_adapter();
        $_POST                      = array();
        $_REQUEST                   = array();
        unset( $GLOBALS['wp_stubs_club_roles'] );
    }

    /**
     * Club input validator receives its club / player repositories from the adapter.
     */
    private function install_validator_container(): void {
        $this->club_repository = $this->createStub( Club_Repository_Interface::class );
        $this->club_repository->method( 'find_by_id' )->willReturnCallback( fn( $id ): ?Club => $this->validator_clubs[ (int) $id ] ?? null );
        $this->player_repository = $this->createStub( Player_Repository_Interface::class );
        $this->player_repository->method( 'find' )->willReturnCallback( fn( $id ): ?Player => $this->validator_players[ (int) $id ] ?? null );
    }

    private function make_adapter(): Club_Ajax_Adapter {
        $response_factory = $this->createStub( Json_Response_Factory_Interface::class );
        $response_factory->method( 'create_success_response' )->willReturnCallback(
            static function ( $data, $status = null ) {
                return new Json_Result( $data, $status ?? 200 );
            }
        );
        $response_factory->method( 'create_error_response' )->willReturnCallback(
            static function ( $data, $status = null ) {
                return new Json_Result( $data, $status ?? 400 );
            }
        );
        $response_factory->method( 'create_raw_response' )->willReturnCallback(
            static function ( $content, $status = null ) {
                return new Json_Result( $content, $status ?? 200 );
            }
        );

        return new Club_Ajax_Adapter(
            $this->security_service,
            $response_factory,
            $this->club_service,
            $this->club_service,
            $this->club_service,
            $this->registration_service,
            $this->user_repository,
            $this->club_role_repository,
            $this->createStub( Lta_Player_Lookup_Interface::class ),
            $this->club_authorization,
            $this->player_repository,
            $this->club_repository
        );
    }

    public function test_register_hooks_uses_single_priv_and_nopriv_ownership(): void {
        $controller = new Club_Ajax_Controller( $this->createStub( \Racketmanager\Infrastructure\Wordpress\Ajax\Club_Ajax_Adapter::class ), new Wp_Http_Request() );
        $guard      = $this->createStub( Ajax_Request_Guard::class );
        $registry   = new Ajax_Registry( $guard );
        $GLOBALS['wp_action_hooks'] = array();
        $controller->register_hooks( $registry );

        $this->assertArrayHasKey( 'wp_ajax_racketmanager_update_club', $GLOBALS['wp_action_hooks'] );
        $this->assertIsCallable( $GLOBALS['wp_action_hooks']['wp_ajax_racketmanager_update_club'][0] );
        $this->assertSame( array( $controller, 'logged_out' ), $GLOBALS['wp_action_hooks']['wp_ajax_nopriv_racketmanager_update_club'][0] );

        $this->assertArrayHasKey( 'wp_ajax_racketmanager_club_player_request', $GLOBALS['wp_action_hooks'] );
        $this->assertIsCallable( $GLOBALS['wp_action_hooks']['wp_ajax_racketmanager_club_player_request'][0] );
        $this->assertSame( array( $controller, 'logged_out' ), $GLOBALS['wp_action_hooks']['wp_ajax_nopriv_racketmanager_club_player_request'][0] );

        $this->assertArrayHasKey( 'wp_ajax_racketmanager_club_players_remove', $GLOBALS['wp_action_hooks'] );
        $this->assertIsCallable( $GLOBALS['wp_action_hooks']['wp_ajax_racketmanager_club_players_remove'][0] );
        $this->assertSame( array( $controller, 'logged_out' ), $GLOBALS['wp_action_hooks']['wp_ajax_nopriv_racketmanager_club_players_remove'][0] );

        $this->assertArrayHasKey( 'wp_ajax_racketmanager_club_role_modal', $GLOBALS['wp_action_hooks'] );
        $this->assertIsCallable( $GLOBALS['wp_action_hooks']['wp_ajax_racketmanager_club_role_modal'][0] );
        $this->assertSame( array( $controller, 'logged_out_modal' ), $GLOBALS['wp_action_hooks']['wp_ajax_nopriv_racketmanager_club_role_modal'][0] );

        $this->assertArrayHasKey( 'wp_ajax_racketmanager_set_club_role', $GLOBALS['wp_action_hooks'] );
        $this->assertIsCallable( $GLOBALS['wp_action_hooks']['wp_ajax_racketmanager_set_club_role'][0] );
        $this->assertSame( array( $controller, 'logged_out_modal' ), $GLOBALS['wp_action_hooks']['wp_ajax_nopriv_racketmanager_set_club_role'][0] );

        $this->assertCount( 1, $GLOBALS['wp_action_hooks']['wp_ajax_racketmanager_update_club'] );
    }

    public function test_update_club_rejects_invalid_nonce(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( false );
        $request = array( 'racketmanager_nonce' => 'bad' );

        $this->club_service = $this->createMock( Club_Service::class );
        $this->club_service->expects( $this->never() )->method( 'update_club' );
        $this->adapter = $this->make_adapter();

        $response = $this->adapter->update_club( $request );
        $data     = $response->get_content();
        $this->assertSame( 403, $response->get_status_code() );
        $this->assertSame( 'Serious error in club update', $data->msg );
    }

    public function test_update_club_success_maps_command_and_updates_service(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $request = array(
            'racketmanager_nonce'     => 'valid',
            'club_id'                 => 12,
            'clubContactNo'           => '012345',
            'facilities'              => '4 courts',
            'founded'                 => 1970,
            'website'                 => 'https://example.test',
            'address'                 => '1 Court Road',
            'matchSecretaryId'        => 44,
            'matchSecretaryContactNo' => '07700',
            'matchSecretaryEmail'     => 'sec@example.test',
        );
        $this->validator_clubs[12]   = $this->createStub( Club::class );
        $this->validator_players[44] = Player::from_array( array( 'ID' => 44, 'display_name' => 'Sec' ) );

        $this->club_service = $this->createMock( Club_Service::class );
        $club               = Club_Test_Factory::create( id: 12 );
        $this->club_service->method( 'get_club' )->willReturn( $club );
        $this->club_service->expects( $this->once() )
            ->method( 'update_club' )
            ->with(
                12,
                $this->callback(
                    static function ( $updated ) {
                        return '012345' === $updated->contactno
                            && '1 Court Road' === $updated->address
                            && 44 === $updated->match_secretary->id;
                    }
                )
            )
            ->willReturn( $club );
        $this->adapter = $this->make_adapter();

        $response = $this->adapter->update_club( $request );
        $data     = $response->get_content();
        $this->assertSame( 200, $response->get_status_code() );
        $this->assertSame( 'Club updated', $data['msg'] );
        $this->assertSame( 'success', $data['status'] );
    }

    public function test_club_player_request_success(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $request = array( 'racketmanager_nonce' => 'valid', 'club' => 9 );
        $this->registration_service = $this->createMock( Registration_Service_Interface::class );
        $this->registration_service->expects( $this->once() )
            ->method( 'register_player_to_club' )
            ->with( 9, 1, $request )
            ->willReturn( 'Player registered' );
        $this->adapter = $this->make_adapter();

        $response = $this->adapter->club_player_request( $request );
        $this->assertSame( 200, $response->get_status_code() );
        $this->assertSame( 'Player registered', $response->get_content()->msg );
        $this->assertSame( 'success', $response->get_content()->status );
    }

    public function test_club_player_request_denied_without_club_permission(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $this->club_authorization = $this->createStub( Club_Authorization_Service_Interface::class );
        $this->club_authorization->method( 'can_user_update_players' )->willReturn( false );
        $this->registration_service = $this->createMock( Registration_Service_Interface::class );
        $this->registration_service->expects( $this->never() )->method( 'register_player_to_club' );
        $this->adapter = $this->make_adapter();

        $response = $this->adapter->club_player_request( array( 'racketmanager_nonce' => 'valid', 'club' => 9, 'playerId' => 5 ) );
        $this->assertTrue( $response->get_content()->error );
    }

    public function test_club_player_request_catches_player_not_found(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $this->registration_service = $this->createStub( Registration_Service_Interface::class );
        $this->registration_service->method( 'register_player_to_club' )
            ->willThrowException( new \Racketmanager\Domain\Player\Exceptions\Player_Not_Found_Exception( 'Player gone' ) );
        $this->adapter = $this->make_adapter();

        $response = $this->adapter->club_player_request( array( 'racketmanager_nonce' => 'valid', 'club' => 9, 'playerId' => 5 ) );
        $this->assertSame( 'Player gone', $response->get_content()->msg );
        $this->assertTrue( $response->get_content()->error );
    }

    public function test_club_player_request_catches_player_not_updated(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $this->registration_service = $this->createStub( Registration_Service_Interface::class );
        $this->registration_service->method( 'register_player_to_club' )
            ->willThrowException( new \Racketmanager\Domain\Player\Exceptions\Player_Not_Updated_Exception( 'Write failed' ) );
        $this->adapter = $this->make_adapter();

        $response = $this->adapter->club_player_request( array( 'racketmanager_nonce' => 'valid', 'club' => 9, 'playerId' => 5 ) );
        $this->assertSame( 'Write failed', $response->get_content()->msg );
        $this->assertTrue( $response->get_content()->error );
    }

    public function test_club_player_request_service_error(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $request = array( 'racketmanager_nonce' => 'valid', 'club' => 9 );
        $this->registration_service = $this->createStub( Registration_Service_Interface::class );
        $this->registration_service->method( 'register_player_to_club' )
            ->willThrowException( new \Racketmanager\Domain\Shared\Validation_Failed_Exception( array( 'already' => 'Already registered' ) ) );
        $this->adapter = $this->make_adapter();

        $response = $this->adapter->club_player_request( $request );
        $data     = $response->get_content();
        $this->assertSame( 401, $response->get_status_code() );
        $this->assertSame( 'Error in player registration', $data->msg );
        $this->assertTrue( $data->error );
        $this->assertSame( 401, $data->status );
        $this->assertSame( array( 'already' ), $data->err_flds );
        $this->assertSame( array( 'Already registered' ), $data->err_msgs );
    }

    public function test_club_player_request_not_found_exception(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $request = array( 'racketmanager_nonce' => 'valid', 'club' => 99 );
        $this->registration_service = $this->createStub( Registration_Service_Interface::class );
        $this->registration_service->method( 'register_player_to_club' )
            ->willThrowException( new Club_Not_Found_Exception( 'Club missing' ) );
        $this->adapter = $this->make_adapter();

        $response = $this->adapter->club_player_request( $request );
        $this->assertSame( 401, $response->get_status_code() );
        $this->assertSame( 'Club missing', $response->get_content()->msg );
        $this->assertTrue( $response->get_content()->error );
        $this->assertSame( 401, $response->get_content()->status );
    }

    public function test_club_player_remove_success(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $request = array( 'racketmanager_nonce' => 'valid', 'club_player' => array( 3, 4 ) );
        $this->registration_service = $this->createMock( Registration_Service_Interface::class );
        $this->registration_service->expects( $this->exactly( 2 ) )->method( 'remove_registration' );
        $this->adapter = $this->make_adapter();

        $response = $this->adapter->club_player_remove( $request );
        $this->assertSame( 200, $response->get_status_code() );
        $this->assertSame( 'Players removed', $response->get_content() );
    }

    public function test_logged_out_payload(): void {
        $response = $this->adapter->logged_out();
        $data     = $response->get_content();
        $this->assertSame( 401, $response->get_status_code() );
        $this->assertStringContainsString( 'Must be logged in', $data[0] );
    }

    private function role_post(): array {
        return array(
            'racketmanager_nonce' => 'valid',
            'clubId'              => 12,
            'userId'              => 5,
            'clubRoleId'          => 9,
            'contactno'           => '07700',
            'contactemail'        => 'role@example.test',
        );
    }

    private function stub_role_user( bool $contact_updated, ?object &$user = null ): void {
        $user = User_Factory::from_array(
            array(
                'id'    => 5,
                'email' => 'old@example.test',
            )
        );
        $this->user_repository = $this->createStub( User_Repository_Interface::class );
        $this->user_repository->method( 'find' )->willReturn( $user );
        $this->user_repository->method( 'find_by_id' )->willReturn( $user );
        $this->user_repository->method( 'update_contact' )->willReturn( $contact_updated );
        $this->validator_clubs[12] = $this->createStub( Club::class );
    }

    public function test_update_club_validation_error_returns_status_and_message(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $request = array(
            'racketmanager_nonce'     => 'valid',
            'club_id'                 => 0,
            'address'                 => '1 High Street',
            'matchSecretaryId'        => 5,
            'matchSecretaryContactNo' => '07700',
            'matchSecretaryEmail'     => 'secretary@example.test',
        );
        $this->validator_players[5] = Player_Factory::from_array( array( 'ID' => 5 ) );
        $this->club_service = $this->createMock( Club_Service::class );
        $this->club_service->expects( $this->never() )->method( 'update_club' );
        $this->adapter = $this->make_adapter();

        $response = $this->adapter->update_club( $request );
        $data     = $response->get_content();
        $this->assertTrue( $data->error );
        $this->assertSame( 'Error in club update', $data->msg );
        $this->assertSame( array( 'Club not found' ), $data->err_msgs );
        $this->assertSame( $data->status, $response->get_status_code() );
    }

    public function test_update_club_maps_email_conflict_with_player_name(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $player = Player_Factory::from_array( array( 'ID' => 17, 'display_name' => 'Jane' ) );
        $this->validator_clubs[12] = $this->createStub( Club::class );
        $this->player_repository = $this->createStub( Player_Repository_Interface::class );
        $this->player_repository->method( 'find' )->willReturn( $player );
        $this->adapter = $this->make_adapter();

        $data = $this->adapter->update_club(
            array(
                'racketmanager_nonce' => 'valid',
                'club_id'              => 12,
                'address'              => '1 High Street',
                'matchSecretaryId'     => 5,
                'matchSecretaryContactNo' => '07700',
                'matchSecretaryEmail'  => 'taken@example.test',
            )
        )->get_content();

        $this->assertSame( array( 'Email address already used by Jane' ), $data->err_msgs );
    }

    public function test_club_player_remove_rejects_invalid_nonce(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( false );
        $request = array( 'racketmanager_nonce' => 'bad', 'club_player' => array( 3 ) );
        $this->registration_service = $this->createMock( Registration_Service_Interface::class );
        $this->registration_service->expects( $this->never() )->method( 'remove_registration' );
        $this->adapter = $this->make_adapter();

        $response = $this->adapter->club_player_remove( $request );
        $this->assertSame( 403, $response->get_status_code() );
        $this->assertTrue( $response->get_content()->error );
    }

    public function test_missing_nonce_uses_problem_message_and_present_invalid_uses_expired_message(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( false );
        $missing = $this->adapter->club_player_remove( array() )->get_content();
        $this->assertStringContainsString( 'problem with your request', $missing->msg );

        $empty = $this->adapter->club_player_remove( array( 'racketmanager_nonce' => '' ) )->get_content();
        $this->assertStringContainsString( 'expired or is invalid', $empty->msg );
    }

    public function test_show_club_role_modal_success_returns_raw_html(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $request = array( 'security' => 'valid', 'clubRoleId' => 9, 'modal' => 'roleModal' );

        $response = $this->adapter->show_club_role_modal( $request );
        $this->assertSame( 200, $response->get_status_code() );
        $this->assertStringContainsString( 'club-role', $response->get_content() );
    }

    public function test_show_club_role_modal_nonce_failure_returns_alert_html_with_403(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( false );
        $request = array( 'security' => 'bad' );

        $response = $this->adapter->show_club_role_modal( $request );
        $this->assertSame( 403, $response->get_status_code() );
        $this->assertIsString( $response->get_content() );
        $this->assertStringContainsString( 'alert', $response->get_content() );
    }

    public function test_set_club_role_rejects_invalid_nonce(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( false );
        $request = $this->role_post();
        $request['racketmanager_nonce'] = 'bad';
        $this->club_service = $this->createMock( Club_Service::class );
        $this->club_service->expects( $this->never() )->method( 'reassign_role_user' );
        $this->adapter = $this->make_adapter();

        $response = $this->adapter->set_club_role( $request );
        $this->assertSame( 403, $response->get_status_code() );
    }

    public function test_set_club_role_validation_error_uses_fallback_message(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $request = $this->role_post();
        unset( $request['clubRoleId'] );
        $this->validator_clubs[12] = $this->createStub( Club::class );
        $this->user_repository->method( 'find_by_id' )->willReturn( User_Factory::from_array( array( 'id' => 5 ) ) );
        $this->club_service = $this->createMock( Club_Service::class );
        $this->club_service->expects( $this->never() )->method( 'reassign_role_user' );
        $this->adapter = $this->make_adapter();

        $response = $this->adapter->set_club_role( $request );
        $this->assertSame( 'Unable to set club role', $response->get_content()->msg );
        $this->assertTrue( $response->get_content()->error );
        $this->assertSame( array( 'Club role not found' ), $response->get_content()->err_msgs );
    }

    public function test_set_club_role_reassigns_when_user_changes(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $request = $this->role_post();
        $this->stub_role_user( false );
        $role = new Club_Role();
        $role->set_id( 9 );
        $role->set_user( (object) array( 'id' => 99 ) );
        $this->club_role_repository->method( 'find' )->willReturn( $role );
        $this->club_service = $this->createMock( Club_Service::class );
        $this->club_service->expects( $this->once() )->method( 'reassign_role_user' )->with( 9, 5 )->willReturn( $this->createStub( Club_Role::class ) );
        $this->adapter = $this->make_adapter();

        $content = $this->adapter->set_club_role( $request )->get_content();
        $this->assertSame( 'success', $content->status );
        $this->assertSame( 'Club role updated', $content->msg );
    }

    public function test_set_club_role_same_user_skips_reassign_and_success_when_contact_updated(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $request = $this->role_post();
        $this->stub_role_user( true );
        $role = new Club_Role();
        $role->set_id( 9 );
        $role->set_user( (object) array( 'id' => 5 ) );
        $this->club_role_repository->method( 'find' )->willReturn( $role );
        $this->club_service = $this->createMock( Club_Service::class );
        $this->club_service->expects( $this->never() )->method( 'reassign_role_user' );
        $this->adapter = $this->make_adapter();

        $content = $this->adapter->set_club_role( $request )->get_content();
        $this->assertSame( 'success', $content->status );
    }

    public function test_set_club_role_warns_when_nothing_changed(): void {
        $this->security_service->method( 'verify_nonce' )->willReturn( true );
        $request = $this->role_post();
        $this->stub_role_user( false );
        $role = new Club_Role();
        $role->set_id( 9 );
        $role->set_user( (object) array( 'id' => 5 ) );
        $this->club_role_repository->method( 'find' )->willReturn( $role );
        $this->club_service = $this->createMock( Club_Service::class );
        $this->club_service->expects( $this->never() )->method( 'reassign_role_user' );
        $this->adapter = $this->make_adapter();

        $content = $this->adapter->set_club_role( $request )->get_content();
        $this->assertSame( 'warning', $content->status );
        $this->assertSame( 'No updates', $content->msg );
    }
}
