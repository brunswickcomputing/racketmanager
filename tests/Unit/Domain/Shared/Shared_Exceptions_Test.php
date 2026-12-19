<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\Shared;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Shared\Not_Permitted_Exception;
use Racketmanager\Domain\Shared\Validation_Failed_Exception;
use RuntimeException;

final class Shared_Exceptions_Test extends TestCase {

    public function test_validation_carries_field_keyed_errors_and_first_message(): void {
        $e = new Validation_Failed_Exception( array( 'email' => 'Bad email', 'name' => 'Required' ) );
        $this->assertSame( array( 'email' => 'Bad email', 'name' => 'Required' ), $e->errors );
        $this->assertSame( 'Bad email', $e->getMessage() );
    }

    public function test_validation_coded_carries_code_and_context(): void {
        $e = Validation_Failed_Exception::coded( 'email', \Racketmanager\Application\Auth\Auth_Error::EMAIL, array( 'n' => 3 ), 422 );
        $this->assertSame( array( 'email' => 'email' ), $e->errors );
        $this->assertSame( array( 'email' => 'email' ), $e->codes );
        $this->assertSame( array( 'email' ), $e->messages );
        $this->assertSame( 'email', $e->getMessage() );
        $this->assertSame( array( 'n' => 3 ), $e->context );
        $this->assertSame( 422, $e->getCode() );
    }

    public function test_validation_legacy_constructor_has_no_codes_or_context(): void {
        $e = new Validation_Failed_Exception( array( 'a' => 'x' ) );
        $this->assertSame( array(), $e->codes );
        $this->assertSame( array(), $e->context );
    }

    public function test_validation_explicit_message_overrides_default(): void {
        $e = new Validation_Failed_Exception( array( 'a' => 'x' ), 'Summary' );
        $this->assertSame( 'Summary', $e->getMessage() );
    }

    public function test_validation_explicit_empty_message_is_kept(): void {
        $e = new Validation_Failed_Exception( array( 'a' => 'x' ), '' );
        $this->assertSame( '', $e->getMessage() );
    }

    public function test_empty_errors_has_fallback_message(): void {
        $this->assertSame( 'Validation failed', ( new Validation_Failed_Exception( array() ) )->getMessage() );
    }

    public function test_validation_status_defaults_to_400_and_is_overridable(): void {
        $this->assertSame( 400, ( new Validation_Failed_Exception( array( 'a' => 'x' ) ) )->getCode() );
        $this->assertSame( 404, ( new Validation_Failed_Exception( array( 'a' => 'x' ), null, 404 ) )->getCode() );
    }

    public function test_validation_is_invalid_argument_exception(): void {
        $this->assertInstanceOf( InvalidArgumentException::class, new Validation_Failed_Exception( array() ) );
    }

    public function test_not_permitted(): void {
        $e = new Not_Permitted_Exception( 'No', 'club' );
        $this->assertSame( 'No', $e->getMessage() );
        $this->assertSame( 'club', $e->field );
        $this->assertInstanceOf( RuntimeException::class, $e );
    }

    public function test_not_permitted_field_defaults_to_empty_string(): void {
        $this->assertSame( '', ( new Not_Permitted_Exception( 'No' ) )->field );
    }
}
