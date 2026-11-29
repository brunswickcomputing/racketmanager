<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\Match;

use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Match\Match_Type;

final class Match_Type_Test extends TestCase {

    public function test_all_returns_singles_and_doubles(): void {
        $types = Match_Type::all();

        $this->assertSame(
            [
                'S' => 'Singles',
                'D' => 'Doubles',
            ],
            $types
        );
    }

    public function test_label_returns_correct_string_or_false(): void {
        $this->assertSame( 'Singles', Match_Type::label( 'S' ) );
        $this->assertSame( 'Doubles', Match_Type::label( 'D' ) );
        $this->assertFalse( Match_Type::label( 'X' ) );
        $this->assertFalse( Match_Type::label( '' ) );
    }

    public function test_key_returns_correct_key_or_false(): void {
        $this->assertSame( 'S', Match_Type::key( 'Singles' ) );
        $this->assertSame( 'D', Match_Type::key( 'Doubles' ) );
        $this->assertFalse( Match_Type::key( 'singles' ) );
        $this->assertFalse( Match_Type::key( 'DOUBLES' ) );
        $this->assertFalse( Match_Type::key( 'Triples' ) );
        $this->assertFalse( Match_Type::key( '' ) );
    }

    public function test_constants(): void {
        $this->assertSame( 'S', Match_Type::TYPE_SINGLES );
        $this->assertSame( 'D', Match_Type::TYPE_DOUBLES );
    }
}
