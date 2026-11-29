<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\Event;

use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Event\Event_Grade_Lookup;

/**
 * Unit test for Event_Grade_Lookup.
 */
final class Event_Grade_Lookup_Test extends TestCase {

    public function test_all_returns_all_canonical_grades(): void {
        $grades = Event_Grade_Lookup::all();

        $this->assertCount( 8, $grades );
        $this->assertSame( 'National', $grades['1'] );
        $this->assertSame( 'National', $grades['2'] );
        $this->assertSame( 'Regional', $grades['3'] );
        $this->assertSame( 'County', $grades['4'] );
        $this->assertSame( 'Local', $grades['5'] );
        $this->assertSame( 'Match plays', $grades['6'] );
        $this->assertSame( 'Internal', $grades['7'] );
        $this->assertSame( 'Ungraded', $grades['U'] );
    }

    public function test_label_returns_correct_label_or_unknown(): void {
        $this->assertSame( 'National', Event_Grade_Lookup::label( '1' ) );
        $this->assertSame( 'County', Event_Grade_Lookup::label( '4' ) );
        $this->assertSame( 'Ungraded', Event_Grade_Lookup::label( 'U' ) );
        $this->assertSame( 'Unknown', Event_Grade_Lookup::label( '9' ) );
        $this->assertSame( 'Unknown', Event_Grade_Lookup::label( '' ) );
    }

    public function test_is_valid(): void {
        $this->assertTrue( Event_Grade_Lookup::is_valid( '1' ) );
        $this->assertTrue( Event_Grade_Lookup::is_valid( 'U' ) );
        $this->assertFalse( Event_Grade_Lookup::is_valid( '9' ) );
        $this->assertFalse( Event_Grade_Lookup::is_valid( '' ) );
    }
}
