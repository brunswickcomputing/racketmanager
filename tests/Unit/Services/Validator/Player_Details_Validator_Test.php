<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Services\Validator;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Player\Validators\Player_Input_Validator;
use Racketmanager\Domain\Player\Ports\Player_Repository_Interface;
use Racketmanager\Domain\Shared\Validation_Failed_Exception;
use Racketmanager\Services\Validator\Player_Details_Validator;
use ReflectionMethod;
use stdClass;

require_once __DIR__ . '/../../../wp-stubs.php';

final class Player_Details_Validator_Test extends TestCase {
    private Player_Details_Validator $validator;
    private array $post_backup;

    protected function setUp(): void {
        parent::setUp();
        $this->post_backup = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $_POST             = [];
        $this->validator   = new Player_Details_Validator( $this->createStub( Player_Repository_Interface::class ) );
    }

    protected function tearDown(): void {
        $_POST = $this->post_backup;
        parent::tearDown();
    }

    private function valid_input( array $overrides = [] ): array {
        return array_merge(
            [
                'firstname' => 'Jane',
                'surname'   => 'Doe',
                'gender'    => 'F',
                'email'     => 'jane.doe@example.com',
                'btm'       => '12345678',
            ],
            $overrides
        );
    }

    public function test_repository_is_mandatory(): void {
        $parameter = ( new ReflectionMethod( Player_Details_Validator::class, '__construct' ) )->getParameters()[0];

        $this->assertFalse( $parameter->allowsNull() );
        $this->assertFalse( $parameter->isOptional() );
    }

    public function test_build_player_and_validator_keeps_missing_contactno_null(): void {
        [ $player ] = $this->validator->build_player_and_validator( $this->valid_input() );
        $this->assertNull( $player->contactno );

        [ $player ] = $this->validator->build_player_and_validator( $this->valid_input( [ 'contactno' => '' ] ) );
        $this->assertNull( $player->contactno );
    }

    public function test_validate_player_keeps_contactno_value_and_null_default(): void {
        $with = $this->validator->validate_player( $this->valid_input( [ 'contactno' => '0123456789' ] ) );
        $this->assertInstanceOf( stdClass::class, $with );
        $this->assertSame( '0123456789', $with->contactno );

        $without = $this->validator->validate_player( $this->valid_input() );
        $this->assertInstanceOf( stdClass::class, $without );
        $this->assertNull( $without->contactno );
    }

    public function test_validate_player_details_maps_contactno_to_empty_string(): void {
        $result = $this->validator->validate_player_details( $this->valid_input() );

        $this->assertTrue( $result[0] );
        $this->assertSame( '', $result[1]->contactno );
    }

    public function test_null_input_reads_post_and_explicit_empty_array_does_not(): void {
        $_POST = $this->valid_input();

        $from_post = $this->validator->validate_player( null );
        $this->assertInstanceOf( stdClass::class, $from_post );
        $this->assertSame( 'Jane', $from_post->firstname );

        $this->expectException( \Racketmanager\Domain\Shared\Validation_Failed_Exception::class );
        $this->validator->validate_player( [] );
    }

    public function test_validation_failure_throws_field_keyed_errors_with_status(): void {
        try {
            $this->validator->validate_player( [] );
            $this->fail( 'Expected Validation_Failed_Exception' );
        } catch ( \Racketmanager\Domain\Shared\Validation_Failed_Exception $e ) {
            $this->assertArrayHasKey( 'firstname', $e->errors );
            $this->assertArrayHasKey( 'surname', $e->errors );
            $this->assertSame( 'First name is required', $e->errors['firstname'] );
            $this->assertSame( 'Surname is required', $e->errors['surname'] );
            $this->assertSame( $e->errors['firstname'], $e->getMessage() );
            $this->assertSame( 400, $e->getCode() );
        }
    }

    public function test_failure_keeps_first_message_per_field_but_lists_all_messages(): void {
        try {
            $this->validator->validate_player( [] );
            $this->fail( 'Expected Validation_Failed_Exception' );
        } catch ( \Racketmanager\Domain\Shared\Validation_Failed_Exception $e ) {
            $this->assertCount( count( $e->errors ), array_unique( array_keys( $e->errors ) ) );
            $this->assertGreaterThanOrEqual( count( $e->errors ), count( $e->messages ) );
            $this->assertContains( array_values( $e->errors )[0], $e->messages );
        }
    }

    public function test_mixed_status_uses_first_error_and_preserves_every_message_for_a_field(): void {
        $input = new Player_Input_Validator();
        $input->first_name( null )
            ->add_error( 'firstname', 'First name is invalid' )
            ->add_error( 'btm', 'LTA Tennis Number is required', 404 );

        $exception = ( new ReflectionMethod( Player_Details_Validator::class, 'create_exception_from_validator' ) )
            ->invoke( $this->validator, $input );

        $this->assertInstanceOf( Validation_Failed_Exception::class, $exception );
        $this->assertSame( 400, $exception->getCode() );
        $this->assertSame( 'First name is required', $exception->getMessage() );
        $this->assertSame( [ 'firstname' => 'First name is required', 'btm' => 'LTA Tennis Number is required' ], $exception->errors );
        $this->assertSame( [ 'First name is required', 'First name is invalid', 'LTA Tennis Number is required' ], $exception->messages );
    }

    private function validator_finding( int $owner_id ): Player_Details_Validator {
        $repo = $this->createStub( Player_Repository_Interface::class );
        $repo->method( 'find' )->willReturnCallback(
            static function ( $value, $by = 'id' ) use ( $owner_id ) {
                if ( 'email' === $by || 'btm' === $by ) {
                    return \Racketmanager\Tests\Helpers\Player_Test_Factory::create_sparse( [ 'id' => $owner_id, 'display_name' => 'Owner Person' ] );
                }
                return null;
            }
        );
        return new Player_Details_Validator( $repo );
    }

    public function test_own_email_and_btm_are_accepted_with_own_player_id(): void {
        $validator = $this->validator_finding( 20 );

        $player = $validator->validate_player( $this->valid_input( [ 'playerId' => 20 ] ) );

        $this->assertSame( 20, $player->id );
    }

    public function test_email_and_btm_of_another_player_are_rejected(): void {
        $validator = $this->validator_finding( 21 );

        try {
            $validator->validate_player( $this->valid_input( [ 'playerId' => 20 ] ) );
            $this->fail( 'Expected validation failure' );
        } catch ( Validation_Failed_Exception $e ) {
            $this->assertArrayHasKey( 'btm', $e->errors );
            $this->assertArrayHasKey( 'contactemail', $e->errors );
        }
    }
}
