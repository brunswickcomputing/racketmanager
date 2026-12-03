<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\Enums;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Enums\Fixture_Confirmed_Status;

require_once dirname( __DIR__, 3 ) . '/wp-stubs.php';

#[CoversClass( Fixture_Confirmed_Status::class )]
final class Fixture_Confirmed_Status_Test extends TestCase {

    public function test_backing_values(): void {
        $this->assertSame( 'P', Fixture_Confirmed_Status::PENDING->value );
        $this->assertSame( 'A', Fixture_Confirmed_Status::APPROVED->value );
        $this->assertSame( 'C', Fixture_Confirmed_Status::CHALLENGED->value );
        $this->assertSame( 'Y', Fixture_Confirmed_Status::CONFIRMED->value );
    }

    public function test_labels(): void {
        $this->assertSame( 'Awaiting confirmation', Fixture_Confirmed_Status::PENDING->label() );
        $this->assertSame( 'Approved', Fixture_Confirmed_Status::APPROVED->label() );
        $this->assertSame( 'Challenged', Fixture_Confirmed_Status::CHALLENGED->label() );
        $this->assertSame( 'Confirmed', Fixture_Confirmed_Status::CONFIRMED->label() );
    }

    public function test_helper_inspection_methods(): void {
        $this->assertTrue( Fixture_Confirmed_Status::PENDING->is_pending() );
        $this->assertFalse( Fixture_Confirmed_Status::PENDING->is_approved() );
        $this->assertFalse( Fixture_Confirmed_Status::PENDING->is_challenged() );
        $this->assertFalse( Fixture_Confirmed_Status::PENDING->is_confirmed() );

        $this->assertFalse( Fixture_Confirmed_Status::APPROVED->is_pending() );
        $this->assertTrue( Fixture_Confirmed_Status::APPROVED->is_approved() );
        $this->assertFalse( Fixture_Confirmed_Status::APPROVED->is_challenged() );
        $this->assertFalse( Fixture_Confirmed_Status::APPROVED->is_confirmed() );

        $this->assertFalse( Fixture_Confirmed_Status::CHALLENGED->is_pending() );
        $this->assertFalse( Fixture_Confirmed_Status::CHALLENGED->is_approved() );
        $this->assertTrue( Fixture_Confirmed_Status::CHALLENGED->is_challenged() );
        $this->assertFalse( Fixture_Confirmed_Status::CHALLENGED->is_confirmed() );

        $this->assertFalse( Fixture_Confirmed_Status::CONFIRMED->is_pending() );
        $this->assertFalse( Fixture_Confirmed_Status::CONFIRMED->is_approved() );
        $this->assertFalse( Fixture_Confirmed_Status::CONFIRMED->is_challenged() );
        $this->assertTrue( Fixture_Confirmed_Status::CONFIRMED->is_confirmed() );
    }

    public function test_from_value(): void {
        $this->assertSame( Fixture_Confirmed_Status::PENDING, Fixture_Confirmed_Status::from_value( 'p' ) );
        $this->assertSame( Fixture_Confirmed_Status::APPROVED, Fixture_Confirmed_Status::from_value( Fixture_Confirmed_Status::APPROVED ) );
    }

    public function test_from_value_throws_for_invalid_value(): void {
        $this->expectException( \ValueError::class );
        Fixture_Confirmed_Status::from_value( 'X' );
    }

    public function test_try_from_value(): void {
        $this->assertSame( Fixture_Confirmed_Status::APPROVED, Fixture_Confirmed_Status::try_from_value( Fixture_Confirmed_Status::APPROVED ) );
        $this->assertSame( Fixture_Confirmed_Status::PENDING, Fixture_Confirmed_Status::try_from_value( 'P' ) );
        $this->assertSame( Fixture_Confirmed_Status::PENDING, Fixture_Confirmed_Status::try_from_value( 'p' ) );
        $this->assertSame( Fixture_Confirmed_Status::PENDING, Fixture_Confirmed_Status::try_from_value( " \t P \n " ) );

        $this->assertSame( Fixture_Confirmed_Status::APPROVED, Fixture_Confirmed_Status::try_from_value( 'A' ) );
        $this->assertSame( Fixture_Confirmed_Status::APPROVED, Fixture_Confirmed_Status::try_from_value( 'a' ) );
        $this->assertSame( Fixture_Confirmed_Status::APPROVED, Fixture_Confirmed_Status::try_from_value( ' A ' ) );

        $this->assertSame( Fixture_Confirmed_Status::CHALLENGED, Fixture_Confirmed_Status::try_from_value( 'C' ) );
        $this->assertSame( Fixture_Confirmed_Status::CHALLENGED, Fixture_Confirmed_Status::try_from_value( 'c' ) );
        $this->assertSame( Fixture_Confirmed_Status::CHALLENGED, Fixture_Confirmed_Status::try_from_value( '  c  ' ) );

        $this->assertSame( Fixture_Confirmed_Status::CONFIRMED, Fixture_Confirmed_Status::try_from_value( 'Y' ) );
        $this->assertSame( Fixture_Confirmed_Status::CONFIRMED, Fixture_Confirmed_Status::try_from_value( 'y' ) );
        $this->assertSame( Fixture_Confirmed_Status::CONFIRMED, Fixture_Confirmed_Status::try_from_value( ' Y ' ) );

        $this->assertNull( Fixture_Confirmed_Status::try_from_value( null ) );
        $this->assertNull( Fixture_Confirmed_Status::try_from_value( '' ) );
        $this->assertNull( Fixture_Confirmed_Status::try_from_value( " \t \n " ) );
        $this->assertNull( Fixture_Confirmed_Status::try_from_value( 'invalid' ) );
        $this->assertNull( Fixture_Confirmed_Status::try_from_value( 'X' ) );
    }

    public function test_label_for(): void {
        $this->assertSame( 'Approved', Fixture_Confirmed_Status::label_for( Fixture_Confirmed_Status::APPROVED ) );
        $this->assertSame( 'Awaiting confirmation', Fixture_Confirmed_Status::label_for( 'P' ) );
        $this->assertSame( 'Awaiting confirmation', Fixture_Confirmed_Status::label_for( 'p' ) );
        $this->assertSame( 'Awaiting confirmation', Fixture_Confirmed_Status::label_for( '  P  ' ) );

        $this->assertSame( 'Approved', Fixture_Confirmed_Status::label_for( 'A' ) );
        $this->assertSame( 'Approved', Fixture_Confirmed_Status::label_for( 'a' ) );
        $this->assertSame( 'Approved', Fixture_Confirmed_Status::label_for( '  A  ' ) );

        $this->assertSame( 'Challenged', Fixture_Confirmed_Status::label_for( 'C' ) );
        $this->assertSame( 'Challenged', Fixture_Confirmed_Status::label_for( 'c' ) );
        $this->assertSame( 'Challenged', Fixture_Confirmed_Status::label_for( '  C  ' ) );

        $this->assertSame( 'Confirmed', Fixture_Confirmed_Status::label_for( 'Y' ) );
        $this->assertSame( 'Confirmed', Fixture_Confirmed_Status::label_for( 'y' ) );
        $this->assertSame( 'Confirmed', Fixture_Confirmed_Status::label_for( '  Y  ' ) );

        $this->assertSame( '', Fixture_Confirmed_Status::label_for( null ) );
        $this->assertSame( '', Fixture_Confirmed_Status::label_for( '' ) );
        $this->assertSame( '', Fixture_Confirmed_Status::label_for( "   \t   " ) );
        $this->assertSame( '', Fixture_Confirmed_Status::label_for( 'unknown' ) );
        $this->assertSame( '', Fixture_Confirmed_Status::label_for( 'Z' ) );
    }

    public function test_raw_translatable_label(): void {
        $this->assertSame( 'Awaiting confirmation', Fixture_Confirmed_Status::PENDING->label() );
        $this->assertSame( 'Confirmed', Fixture_Confirmed_Status::label_for( 'y' ) );
    }
}
