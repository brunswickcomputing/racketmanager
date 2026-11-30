<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\Competition;

use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Competition\Final_Round_Lookup;

final class Final_Round_Lookup_Test extends TestCase {

    public function test_key_maps_team_counts_to_canonical_round_keys(): void {
        $this->assertSame( 'final', Final_Round_Lookup::key( 2 ) );
        $this->assertSame( 'semi', Final_Round_Lookup::key( 4 ) );
        $this->assertSame( 'quarter', Final_Round_Lookup::key( 8 ) );
        $this->assertSame( 'last-16', Final_Round_Lookup::key( 16 ) );
        $this->assertSame( 'last-32', Final_Round_Lookup::key( 32 ) );
        $this->assertSame( 'last-64', Final_Round_Lookup::key( 64 ) );
        $this->assertSame( 'last-128', Final_Round_Lookup::key( 128 ) );
    }

    public function test_name_returns_false_for_empty_keys(): void {
        $this->assertFalse( Final_Round_Lookup::name( false ) );
        $this->assertFalse( Final_Round_Lookup::name( '' ) );
        $this->assertFalse( Final_Round_Lookup::name( null ) );
    }

    public function test_name_returns_canonical_round_names(): void {
        $this->assertSame( 'Final', Final_Round_Lookup::name( 'final' ) );
        $this->assertSame( 'Third Place', Final_Round_Lookup::name( 'third' ) );
        $this->assertSame( 'Semi Final', Final_Round_Lookup::name( 'semi' ) );
        $this->assertSame( 'Quarter Final', Final_Round_Lookup::name( 'quarter' ) );
        $this->assertSame( 'Round of 16', Final_Round_Lookup::name( 'last-16' ) );
        $this->assertSame( 'Round of 32', Final_Round_Lookup::name( 'last-32' ) );
        $this->assertSame( 'Round of 64', Final_Round_Lookup::name( 'last-64' ) );
        $this->assertSame( 'Round of 0', Final_Round_Lookup::name( '16' ) );
    }

    public function test_name_matches_expected_mappings(): void {
        $expected = [
            'final'   => 'Final',
            'third'   => 'Third Place',
            'semi'    => 'Semi Final',
            'quarter' => 'Quarter Final',
            'last-16' => 'Round of 16',
            'last-32' => 'Round of 32',
            'last-64' => 'Round of 64',
        ];
        foreach ( $expected as $key => $name ) {
            $this->assertSame( $name, Final_Round_Lookup::name( $key ) );
        }
        $this->assertSame( 'Round of 0', Final_Round_Lookup::name( '16' ) );
        $this->assertFalse( Final_Round_Lookup::name( false ) );
        $this->assertFalse( Final_Round_Lookup::name( '' ) );
    }

    public function test_name_uses_translator_when_provided(): void {
        $translator = static function ( string $text, string $domain ): string {
            if ( 'racketmanager' === $domain ) {
                return match ( $text ) {
                    'Final'         => 'Finale',
                    'Third Place'   => 'Troisième place',
                    'Semi Final'    => 'Demi-finale',
                    'Quarter Final' => 'Quart de finale',
                    'Round of %d'   => 'Tour de %d',
                    default         => $text,
                };
            }
            return $text;
        };

        $this->assertSame( 'Finale', Final_Round_Lookup::name( 'final', $translator ) );
        $this->assertSame( 'Troisième place', Final_Round_Lookup::name( 'third', $translator ) );
        $this->assertSame( 'Demi-finale', Final_Round_Lookup::name( 'semi', $translator ) );
        $this->assertSame( 'Quart de finale', Final_Round_Lookup::name( 'quarter', $translator ) );
        $this->assertSame( 'Tour de 16', Final_Round_Lookup::name( 'last-16', $translator ) );
    }
}
