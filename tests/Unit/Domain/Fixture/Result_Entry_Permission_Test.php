<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\Fixture;

use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Fixture\Result_Entry_Permission;

final class Result_Entry_Permission_Test extends TestCase {

    public function test_permitted_factory(): void {
        $permission = Result_Entry_Permission::permitted();

        $this->assertTrue( $permission->is_permitted() );
        $this->assertFalse( $permission->is_denied() );
        $this->assertSame( 200, $permission->get_status() );
        $this->assertNull( $permission->get_message() );
        $this->assertSame( [], $permission->get_error_messages() );
        $this->assertSame( [], $permission->get_error_fields() );

    }

    public function test_denied_factory(): void {
        $permission = Result_Entry_Permission::denied(
            message: 'Result entry not permitted',
            status: 403,
            error_fields: [ 'field1' ]
        );

        $this->assertFalse( $permission->is_permitted() );
        $this->assertTrue( $permission->is_denied() );
        $this->assertSame( 403, $permission->get_status() );
        $this->assertSame( 'Result entry not permitted', $permission->get_message() );
        $this->assertSame( [ 'Result entry not permitted' ], $permission->get_error_messages() );
        $this->assertSame( [ 'field1' ], $permission->get_error_fields() );

    }

    public function test_constructor_is_private_and_denied_factory_rejects_success_status(): void {
        $constructor = new \ReflectionMethod( Result_Entry_Permission::class, '__construct' );

        $this->assertTrue( $constructor->isPrivate() );
        $this->expectException( \InvalidArgumentException::class );

        Result_Entry_Permission::denied( 'Result entry not permitted', 200 );
    }
}
