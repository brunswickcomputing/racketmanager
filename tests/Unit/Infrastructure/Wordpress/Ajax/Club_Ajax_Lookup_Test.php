<?php
declare(strict_types=1);

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Ajax;

use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Club\Ports\Club_Authorization_Service_Interface;
use Racketmanager\Application\Club\Ports\Club_Command_Service_Interface;
use Racketmanager\Application\Club\Ports\Club_Query_Service_Interface;
use Racketmanager\Application\Club\Ports\Club_Role_Service_Interface;
use Racketmanager\Application\Player\Ports\Registration_Service_Interface;
use Racketmanager\Application\Ports\Json_Response_Factory_Interface;
use Racketmanager\Application\Ports\Json_Result;
use Racketmanager\Application\Ports\Security_Service_Interface;
use Racketmanager\Domain\Club\Ports\Club_Role_Repository_Interface;
use Racketmanager\Domain\Player\Player;
use Racketmanager\Tests\Helpers\Player_Test_Factory;
use Racketmanager\Domain\Player\Ports\Player_Repository_Interface;
use Racketmanager\Domain\Player\Ports\User_Repository_Interface;
use Racketmanager\Domain\Ports\Lta_Player_Lookup_Interface;
use Racketmanager\Infrastructure\Wordpress\Ajax\Club_Ajax_Adapter;

final class Club_Ajax_Lookup_Test extends TestCase {
    private Stub|Security_Service_Interface $security;
    private Stub|Club_Authorization_Service_Interface $auth;
    private Stub|Player_Repository_Interface $players;
    private Stub|Registration_Service_Interface $registration;
    private Stub|Lta_Player_Lookup_Interface $lta;

    protected function setUp(): void {
        parent::setUp();
        $GLOBALS['wp_stubs_transients'] = array();
        $this->security                 = $this->createStub( Security_Service_Interface::class );
        $this->security->method( 'verify_nonce' )->willReturn( true );
        $this->auth = $this->createStub( Club_Authorization_Service_Interface::class );
        $this->auth->method( 'can_user_update_players' )->willReturn( true );
        $this->players      = $this->createStub( Player_Repository_Interface::class );
        $this->registration = $this->createStub( Registration_Service_Interface::class );
        $this->lta          = $this->createStub( Lta_Player_Lookup_Interface::class );
    }

    private function adapter( ?Security_Service_Interface $security = null ): Club_Ajax_Adapter {
        $factory = $this->createStub( Json_Response_Factory_Interface::class );
        $factory->method( 'create_success_response' )->willReturnCallback( static fn( $d, $s = null ) => new Json_Result( $d, $s ?? 200 ) );
        $factory->method( 'create_error_response' )->willReturnCallback( static fn( $d, $s = null ) => new Json_Result( $d, $s ?? 400 ) );

        return new Club_Ajax_Adapter(
            $security ?? $this->security,
            $factory,
            $this->createStub( Club_Query_Service_Interface::class ),
            $this->createStub( Club_Command_Service_Interface::class ),
            $this->createStub( Club_Role_Service_Interface::class ),
            $this->registration,
            $this->createStub( User_Repository_Interface::class ),
            $this->createStub( Club_Role_Repository_Interface::class ),
            $this->lta,
            $this->auth,
            $this->players
        );
    }

    private function request( array $extra = array() ): array {
        return array_merge( array( 'racketmanager_nonce' => 'n', 'club' => 5, 'btm' => '103718927' ), $extra );
    }

    private function local_player( int $id = 7 ): void {
        $this->players->method( 'find_by_btm' )->willReturn( (object) array( 'ID' => $id ) );
        $player = Player_Test_Factory::create_sparse( array( 'id' => $id, 'firstname' => 'Paul', 'surname' => 'Moffat', 'gender' => 'M', 'year_of_birth' => 1968 ) );
        $this->players->method( 'find' )->willReturn( $player );
    }

    public function test_bad_nonce_rejected_before_anything_else(): void {
        $security = $this->createStub( Security_Service_Interface::class );
        $security->method( 'verify_nonce' )->willReturn( false );
        $auth = $this->createMock( Club_Authorization_Service_Interface::class );
        $auth->expects( $this->never() )->method( 'can_user_update_players' );
        $this->auth = $auth;
        $result     = $this->adapter( $security )->club_player_lookup( $this->request() );
        self::assertNotSame( 200, $result->status_code );
    }

    public function test_unauthorised_for_club_gets_403_without_lookup(): void {
        $auth = $this->createStub( Club_Authorization_Service_Interface::class );
        $auth->method( 'can_user_update_players' )->willReturn( false );
        $this->auth = $auth;
        $lta        = $this->createMock( Lta_Player_Lookup_Interface::class );
        $lta->expects( $this->never() )->method( 'find_player_by_btm' );
        $this->lta = $lta;
        $result    = $this->adapter()->club_player_lookup( $this->request() );
        self::assertSame( 403, $result->status_code );
    }

    public function test_missing_club_is_forbidden(): void {
        $result = $this->adapter()->club_player_lookup( $this->request( array( 'club' => 0 ) ) );
        self::assertSame( 403, $result->status_code );
    }

    public function test_empty_number_is_error(): void {
        $result = $this->adapter()->club_player_lookup( $this->request( array( 'btm' => ' ' ) ) );
        self::assertSame( 401, $result->status_code );
        self::assertSame( array( 'btm' ), $result->content->err_flds );
    }

    public function test_local_hit_returns_minimal_fields(): void {
        $this->local_player();
        $reg = $this->createMock( Registration_Service_Interface::class );
        $reg->expects( $this->once() )->method( 'is_player_registered' )->with( 5, 7 )->willReturn( false );
        $this->registration = $reg;
        $result = $this->adapter()->club_player_lookup( $this->request() );
        self::assertSame( 200, $result->status_code );
        self::assertSame( 'local', $result->content->source );
        self::assertSame( 7, $result->content->player_id );
        self::assertSame( 'Paul', $result->content->firstname );
        self::assertSame( 'Moffat', $result->content->surname );
        self::assertSame( 'M', $result->content->gender );
        self::assertSame( '1968', $result->content->year_of_birth );
        self::assertFalse( property_exists( $result->content, 'email' ) );
    }

    public function test_local_hit_already_registered_returns_message_without_details(): void {
        $this->local_player();
        $this->registration->method( 'is_player_registered' )->willReturn( true );
        $result = $this->adapter()->club_player_lookup( $this->request() );
        self::assertSame( 401, $result->status_code );
        self::assertSame( 'Player already registered to this club', $result->content->msg );
        self::assertFalse( property_exists( $result->content, 'firstname' ) );
        self::assertFalse( property_exists( $result->content, 'year_of_birth' ) );
    }

    public function test_remote_hit_prefills_name_and_year(): void {
        $this->players->method( 'find_by_btm' )->willReturn( null );
        $this->lta->method( 'find_player_by_btm' )->willReturn(
            array( 'status' => true, 'firstname' => 'Paul', 'surname' => 'Moffat', 'year_of_birth' => '1968' )
        );
        $result = $this->adapter()->club_player_lookup( $this->request() );
        self::assertSame( 200, $result->status_code );
        self::assertSame( 'lta', $result->content->source );
        self::assertSame( 'Paul', $result->content->firstname );
        self::assertSame( '1968', $result->content->year_of_birth );
        self::assertFalse( property_exists( $result->content, 'email' ) );
    }

    public function test_miss_returns_inline_404(): void {
        $this->players->method( 'find_by_btm' )->willReturn( null );
        $this->lta->method( 'find_player_by_btm' )->willReturn( array( 'status' => false, 'message' => 'Player not found' ) );
        $result = $this->adapter()->club_player_lookup( $this->request() );
        self::assertSame( 404, $result->status_code );
        self::assertSame( 'Player not found', $result->content->msg );
    }

    public function test_remote_lookups_are_rate_limited_after_ten(): void {
        $this->players->method( 'find_by_btm' )->willReturn( null );
        $lta = $this->createMock( Lta_Player_Lookup_Interface::class );
        $lta->expects( $this->exactly( 10 ) )->method( 'find_player_by_btm' )->willReturn( array( 'status' => false ) );
        $this->lta = $lta;
        $adapter   = $this->adapter();
        for ( $i = 0; $i < 10; $i++ ) {
            self::assertSame( 404, $adapter->club_player_lookup( $this->request() )->status_code );
        }
        self::assertSame( 429, $adapter->club_player_lookup( $this->request() )->status_code );
    }
}
