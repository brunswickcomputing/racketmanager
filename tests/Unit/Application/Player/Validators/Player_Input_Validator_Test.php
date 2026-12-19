<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Application\Player\Validators;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Player\Ports\Player_Roster_Policy_Interface;
use Racketmanager\Application\Player\Validators\Player_Input_Validator;
use Racketmanager\Domain\DTO\Player\Player_Hydration_DTO;
use Racketmanager\Domain\Player\Player;
use Racketmanager\Domain\Player\Ports\Player_Repository_Interface;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;
use stdClass;

require_once dirname( __DIR__, 4 ) . '/wp-stubs.php';

final class Player_Input_Validator_Test extends TestCase {
    use Manages_Wordpress_Globals;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();
    }

    protected function tearDown(): void {
        $this->restore_globals();
        parent::tearDown();
    }

    public function test_name_and_gender_validation(): void {
        $validator = new Player_Input_Validator();
        $validator->first_name( '' );
        $validator->surname( '' );
        $validator->gender( '' );

        $this->assertTrue( $validator->has_errors() );
        $this->assertSame( [ 'firstname', 'surname', 'gender' ], $validator->get_error_fields() );
        $this->assertSame( 'player_first_name_required', $validator->get_first_error_message() );
    }

    public function test_telephone_validation(): void {
        $validator = new Player_Input_Validator();
        $validator->telephone( '', 'partner' );

        $this->assertTrue( $validator->has_errors() );
        $this->assertSame( [ 'contactno-partner' ], $validator->get_error_fields() );

        $validator_override = new Player_Input_Validator();
        $validator_override->telephone( '', 'custom_phone', true );
        $this->assertSame( [ 'custom_phone' ], $validator_override->get_error_fields() );
    }

    public function test_email_validation_with_repository_lookup(): void {
        $player_repo = $this->createMock( Player_Repository_Interface::class );
        $existing_player = new Player( new Player_Hydration_DTO( id: 10, display_name: 'John Doe' ) );

        $player_repo->expects( $this->exactly( 2 ) )
            ->method( 'find' )
            ->with( 'test@example.com', 'email' )
            ->willReturn( $existing_player );

        $validator = new Player_Input_Validator( $player_repo );

        // Same player ID -> valid
        $validator->email( 'test@example.com', 10 );
        $this->assertFalse( $validator->has_errors() );

        // Different player ID -> error
        $validator->email( 'test@example.com', 20 );
        $this->assertTrue( $validator->has_errors() );
        $this->assertSame( 'player_email_already_used', $validator->get_error_messages()[0] );
        $this->assertSame( [ 'name' => 'John Doe' ], $validator->err_context[0] );
    }

    public function test_btm_validation_with_repository_lookup(): void {
        $player_repo = $this->createMock( Player_Repository_Interface::class );
        $existing_player = new Player( new Player_Hydration_DTO( id: 10, display_name: 'Jane Doe' ) );

        $player_repo->expects( $this->exactly( 2 ) )
            ->method( 'find' )
            ->with( 12345678, 'btm' )
            ->willReturn( $existing_player );

        $policy = $this->createStub( Player_Roster_Policy_Interface::class );
        $policy->method( 'is_lta_number_required' )->willReturn( true );

        $validator = new Player_Input_Validator(
            player_repository: $player_repo,
            roster_policy: $policy,
        );
        // Same player ID -> valid
        $validator->btm( 12345678, 10 );
        $this->assertFalse( $validator->has_errors() );

        // Different player ID -> error
        $validator->btm( 12345678, 20 );
        $this->assertTrue( $validator->has_errors() );
        $this->assertSame( 'player_lta_number_already_used', $validator->get_error_messages()[0] );
        $this->assertSame( [ 'name' => 'Jane Doe' ], $validator->err_context[0] );
    }

    public function test_player_id_lookup(): void {
        $player_repo = $this->createMock( Player_Repository_Interface::class );
        $player_repo->expects( $this->once() )
            ->method( 'find' )
            ->with( 999 )
            ->willReturn( null );

        $validator = new Player_Input_Validator( $player_repo );
        $validator->player( null );
        $this->assertSame( [ 'contactno' ], $validator->get_error_fields() );
        $this->assertSame( 404, $validator->get_status() );

        $validator2 = new Player_Input_Validator( $player_repo );
        $validator2->player( 999 );
        $this->assertSame( [ 'contactno' ], $validator2->get_error_fields() );
        $this->assertSame( 'player_not_found_validation', $validator2->get_first_error_message() );
        $this->assertSame( 404, $validator2->get_status() );
    }

    public function test_set_errors_keys_err_statuses_by_err_flds_index(): void {
        $validator = new Player_Input_Validator();
        $validator->telephone( '' );
        $validator->set_errors( 'clubId', 'Club not found', 404 );
        $validator->set_errors( 'event', 'Invalid event', 400 );

        $this->assertSame( [ 'contactno', 'clubId', 'event' ], $validator->get_error_fields() );
        $this->assertSame(
            [
                1 => 404,
                2 => 400,
            ],
            $validator->get_error_statuses()
        );
        $this->assertSame( 400, $validator->get_status() );
    }

    public function test_get_details_returns_status_and_errors(): void {
        $validator = new Player_Input_Validator();
        $validator->mark_error( 'Failed action', 403 );

        $details = $validator->get_details();
        $this->assertTrue( $details->error );
        $this->assertSame( 403, $details->status );
        $this->assertSame( 'Failed action', $details->msg );
    }

    public function test_missing_player_repository_throws_logic_exception_for_player_lookup(): void {
        $validator = new Player_Input_Validator();

        $this->expectException( \LogicException::class );
        $validator->player( 10 );
    }

    public function test_missing_player_repository_throws_logic_exception_for_email_lookup(): void {
        $validator = new Player_Input_Validator();

        $this->expectException( \LogicException::class );
        $validator->email( 'test@example.com' );
    }

    public function test_missing_player_repository_throws_logic_exception_for_btm_lookup(): void {
        $validator = new Player_Input_Validator();

        $this->expectException( \LogicException::class );
        $validator->btm( 12345 );
    }

    public function test_last_status_wins_consistently_and_message_mutator(): void {
        $validator = new Player_Input_Validator();
        $validator->add_error( 'first', 'First error', 404 );
        $this->assertSame( 404, $validator->get_status() );

        $validator->add_error( 'second', 'Second error', 422 );
        $this->assertSame( 422, $validator->get_status() );

        $validator->mark_error( 'Marked error', 400 );
        $this->assertSame( 400, $validator->get_status() );
        $this->assertSame( 'Marked error', $validator->get_message() );

        $validator->set_message( 'Custom message' );
        $this->assertSame( 'Custom message', $validator->get_message() );
    }
}
