<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Application\Fixture\Validators;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Fixture\Validators\Fixture_Result_Input_Validator;
use Racketmanager\Application\Ports\Security_Service_Interface;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use LogicException;

#[AllowMockObjectsWithoutExpectations]
final class Fixture_Result_Input_Validator_Test extends TestCase {

    public function test_initial_state_has_no_errors(): void {
        $validator = new Fixture_Result_Input_Validator();

        $this->assertFalse( $validator->has_errors() );
        $this->assertFalse( $validator->error );
        $this->assertSame( [], $validator->err_flds );
        $this->assertSame( [], $validator->err_msgs );
        $this->assertNull( $validator->status );
        $this->assertNull( $validator->msg );

        $details = $validator->get_details();
        $this->assertFalse( $details->error );
        $this->assertSame( [], $details->err_flds );
        $this->assertSame( [], $details->err_msgs );
        $this->assertNull( $details->msg );
        $this->assertNull( $details->status );
    }

    public function test_match_validation_success(): void {
        $fixture = $this->createStub( Fixture::class );
        $repo    = $this->createMock( Fixture_Repository_Interface::class );
        $repo->expects( $this->once() )->method( 'find_by_id' )->with( 10 )->willReturn( $fixture );

        $validator = new Fixture_Result_Input_Validator( fixture_repository: $repo );
        $validator->match( 10 );

        $this->assertFalse( $validator->has_errors() );
    }

    public function test_match_validation_missing_id(): void {
        $validator = new Fixture_Result_Input_Validator();
        $validator->match( null );

        $this->assertTrue( $validator->has_errors() );
        $this->assertSame( [ 'match' ], $validator->err_flds );
        $this->assertContains( 'Match id not supplied', $validator->err_msgs );
        $this->assertSame( 404, $validator->status );
    }

    public function test_match_validation_not_found(): void {
        $repo = $this->createMock( Fixture_Repository_Interface::class );
        $repo->expects( $this->once() )->method( 'find_by_id' )->with( 999 )->willReturn( null );

        $validator = new Fixture_Result_Input_Validator( fixture_repository: $repo );
        $validator->match( 999 );

        $this->assertTrue( $validator->has_errors() );
        $this->assertContains( 'Match not found', $validator->err_msgs );
        $this->assertSame( 404, $validator->status );
    }

    public function test_match_validation_without_repository_throws(): void {
        $validator = new Fixture_Result_Input_Validator();

        $this->expectException( LogicException::class );
        $this->expectExceptionMessage( 'Fixture repository has not been configured' );

        $validator->match( 10 );
    }

    public function test_result_confirm_validation(): void {
        $valid = new Fixture_Result_Input_Validator();
        $valid->result_confirm( 'A', null );
        $this->assertFalse( $valid->has_errors() );

        $challenged = new Fixture_Result_Input_Validator();
        $challenged->result_confirm( 'C', 'Incorrect scores' );
        $this->assertFalse( $challenged->has_errors() );

        $challenge_without_comments = new Fixture_Result_Input_Validator();
        $challenge_without_comments->result_confirm( 'C', '' );
        $this->assertTrue( $challenge_without_comments->has_errors() );
        $this->assertSame( [ 'resultConfirmComments' ], $challenge_without_comments->err_flds );

        $unspecified = new Fixture_Result_Input_Validator();
        $unspecified->result_confirm( null, null );
        $this->assertTrue( $unspecified->has_errors() );
        $this->assertContains( 'Either confirm or challenge result', $unspecified->err_msgs );
    }

    public function test_check_security_token_valid(): void {
        $security = $this->createMock( Security_Service_Interface::class );
        $security->expects( $this->once() )
            ->method( 'verify_nonce' )
            ->with( 'valid-token', 'ajax-nonce' )
            ->willReturn( true );

        $validator = new Fixture_Result_Input_Validator( security_service: $security );
        $validator->check_security_token( 'security', 'ajax-nonce', [ 'security' => 'valid-token' ] );

        $this->assertFalse( $validator->has_errors() );
    }

    public function test_check_security_token_missing(): void {
        $validator = new Fixture_Result_Input_Validator();
        $validator->check_security_token( 'security', 'ajax-nonce', [] );

        $this->assertTrue( $validator->has_errors() );
        $this->assertSame( 403, $validator->status );
        $this->assertSame( [ 'security' ], $validator->err_flds );
        $this->assertContains( 'There was a problem with your request. Please try again or refresh the page', $validator->err_msgs );
    }

    public function test_check_security_token_invalid(): void {
        $security = $this->createMock( Security_Service_Interface::class );
        $security->expects( $this->once() )
            ->method( 'verify_nonce' )
            ->with( 'bad-token', 'ajax-nonce' )
            ->willReturn( false );

        $validator = new Fixture_Result_Input_Validator( security_service: $security );
        $validator->check_security_token( 'security', 'ajax-nonce', [ 'security' => 'bad-token' ] );

        $this->assertTrue( $validator->has_errors() );
        $this->assertSame( 403, $validator->status );
        $this->assertSame( [ 'security' ], $validator->err_flds );
        $this->assertContains( 'Sorry, the action could not be completed. The link or form you are using has expired or is invalid. Please try again, or go back to the previous page and try again', $validator->err_msgs );
    }

    public function test_check_security_token_without_security_service_fails_closed(): void {
        $validator = new Fixture_Result_Input_Validator();
        $validator->check_security_token( 'security', 'ajax-nonce', [ 'security' => 'any-token' ] );

        $this->assertTrue( $validator->has_errors() );
        $this->assertSame( 403, $validator->status );
        $this->assertContains( 'Sorry, the action could not be completed. The link or form you are using has expired or is invalid. Please try again, or go back to the previous page and try again', $validator->err_msgs );
    }

    public function test_from_errors_factory(): void {
        $validator = Fixture_Result_Input_Validator::from_errors(
            err_flds: [ 'field1' ],
            err_msgs: [ 'Error message' ],
            status: 400,
            error: true
        );

        $this->assertTrue( $validator->has_errors() );
        $this->assertSame( [ 'field1' ], $validator->err_flds );
        $this->assertSame( [ 'Error message' ], $validator->err_msgs );
        $this->assertSame( 400, $validator->status );
    }
}
