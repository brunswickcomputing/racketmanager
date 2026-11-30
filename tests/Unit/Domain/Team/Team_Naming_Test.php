<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\Team;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Fixture\Fixture_Factory;
use Racketmanager\Domain\Ports\Fixture_Lookup_Interface;
use Racketmanager\Domain\Team\Team_Naming;
use Racketmanager\Domain\Team\Team_Placeholder_Ref;

#[AllowMockObjectsWithoutExpectations]
final class Team_Naming_Test extends TestCase {

    public function test_format_placeholder_label_default(): void {
        $winner = Team_Placeholder_Ref::parse( '1_semi_1' );
        $loser  = Team_Placeholder_Ref::parse( '2_semi_1' );

        $this->assertNotNull( $winner );
        $this->assertNotNull( $loser );
        $this->assertSame( 'Winner of', Team_Naming::format_placeholder_label( $winner ) );
        $this->assertSame( 'Loser of', Team_Naming::format_placeholder_label( $loser ) );
    }

    public function test_format_placeholder_label_with_translator(): void {
        $translator = static function ( string $text, string $domain ): string {
            if ( 'racketmanager' === $domain ) {
                return match ( $text ) {
                    'Winner of' => 'Vainqueur de',
                    'Loser of'  => 'Perdant de',
                    'vs'        => 'c.',
                    default     => $text,
                };
            }
            return $text;
        };

        $winner = Team_Placeholder_Ref::parse( '1_semi_1' );
        $loser  = Team_Placeholder_Ref::parse( '2_semi_1' );

        $this->assertNotNull( $winner );
        $this->assertNotNull( $loser );
        $this->assertSame( 'Vainqueur de', Team_Naming::format_placeholder_label( $winner, $translator ) );
        $this->assertSame( 'Perdant de', Team_Naming::format_placeholder_label( $loser, $translator ) );
    }

    public function test_get_placeholder_team_title_returns_null_for_non_placeholder(): void {
        $this->assertNull( Team_Naming::get_placeholder_team_title( 'non_placeholder' ) );
        $this->assertNull( Team_Naming::get_placeholder_team_title( '3_semi_1' ) );
        $this->assertNull( Team_Naming::get_placeholder_team_title( '' ) );
    }

    public function test_get_placeholder_team_title_returns_label_for_valid_placeholder(): void {
        $this->assertSame( 'Winner of', Team_Naming::get_placeholder_team_title( '1_semi_1' ) );
        $this->assertSame( 'Loser of', Team_Naming::get_placeholder_team_title( '2_semi_1' ) );
    }

    public function test_generate_name_returns_null_when_title_is_not_placeholder(): void {
        $lookup = $this->createStub( Fixture_Lookup_Interface::class );

        $this->assertNull( Team_Naming::generate_name( 'invalid_format', $lookup ) );
        $this->assertNull( Team_Naming::generate_name( '3_round_145957', $lookup ) );
    }

    public function test_generate_name_with_no_fixture_id(): void {
        $lookup = $this->createMock( Fixture_Lookup_Interface::class );
        $lookup->expects( $this->never() )->method( 'find_by_id_with_relations' );

        $this->assertSame( 'Winner of', Team_Naming::generate_name( '1_semi', $lookup ) );
        $this->assertSame( 'Loser of', Team_Naming::generate_name( '2_final', $lookup ) );
    }

    public function test_generate_name_when_fixture_not_found(): void {
        $lookup = $this->createMock( Fixture_Lookup_Interface::class );
        $lookup->expects( $this->once() )
            ->method( 'find_by_id_with_relations' )
            ->with( 999 )
            ->willReturn( null );

        $this->assertSame( 'Winner of', Team_Naming::generate_name( '1_semi_999', $lookup ) );
    }

    public function test_generate_name_with_both_team_titles(): void {
        $fixture = Fixture_Factory::from_object( (object) [ 'id' => 100 ] );
        $fixture->set_teams(
            [
                'home' => (object) [ 'title' => 'Home Team' ],
                'away' => (object) [ 'title' => 'Away Team' ],
            ]
        );

        $lookup = $this->createMock( Fixture_Lookup_Interface::class );
        $lookup->expects( $this->once() )
            ->method( 'find_by_id_with_relations' )
            ->with( 100 )
            ->willReturn( $fixture );

        $this->assertSame( 'Winner of Home Team vs Away Team', Team_Naming::generate_name( '1_semi_100', $lookup ) );
    }

    public function test_generate_name_with_only_home_title(): void {
        $fixture = Fixture_Factory::from_object( (object) [ 'id' => 101 ] );
        $fixture->set_teams(
            [
                'home' => (object) [ 'title' => 'Home Only' ],
                'away' => (object) [ 'title' => '' ],
            ]
        );

        $lookup = $this->createMock( Fixture_Lookup_Interface::class );
        $lookup->expects( $this->once() )
            ->method( 'find_by_id_with_relations' )
            ->with( 101 )
            ->willReturn( $fixture );

        $this->assertSame( 'Winner of Home Only vs', Team_Naming::generate_name( '1_semi_101', $lookup ) );
    }

    public function test_generate_name_with_only_away_title(): void {
        $fixture = Fixture_Factory::from_object( (object) [ 'id' => 102 ] );
        $fixture->set_teams(
            [
                'home' => (object) [ 'title' => '' ],
                'away' => (object) [ 'title' => 'Away Only' ],
            ]
        );

        $lookup = $this->createMock( Fixture_Lookup_Interface::class );
        $lookup->expects( $this->once() )
            ->method( 'find_by_id_with_relations' )
            ->with( 102 )
            ->willReturn( $fixture );

        $this->assertSame( 'Loser of vs Away Only', Team_Naming::generate_name( '2_semi_102', $lookup ) );
    }

    public function test_generate_name_with_neither_team_title(): void {
        $fixture = Fixture_Factory::from_object( (object) [ 'id' => 103 ] );
        $fixture->set_teams(
            [
                'home' => (object) [ 'title' => '' ],
                'away' => (object) [ 'title' => '' ],
            ]
        );

        $lookup = $this->createMock( Fixture_Lookup_Interface::class );
        $lookup->expects( $this->once() )
            ->method( 'find_by_id_with_relations' )
            ->with( 103 )
            ->willReturn( $fixture );

        $this->assertSame( 'Winner of', Team_Naming::generate_name( '1_semi_103', $lookup ) );
    }

    public function test_generate_name_breaks_recursive_cycle_gracefully(): void {
        $lookup = $this->createMock( Fixture_Lookup_Interface::class );
        $lookup->expects( $this->once() )
            ->method( 'find_by_id_with_relations' )
            ->with( 200 )
            ->willReturnCallback(
                static function () use ( $lookup ) {
                    // Re-entrant call while resolving fixture 200 (cycle scenario)
                    $inner_title = Team_Naming::generate_name( '1_semi_200', $lookup );
                    $fixture     = Fixture_Factory::from_object( (object) [ 'id' => 200 ] );
                    $fixture->set_teams(
                        [
                            'home' => (object) [ 'title' => $inner_title ],
                            'away' => (object) [ 'title' => 'Team Gamma' ],
                        ]
                    );
                    return $fixture;
                }
            );

        $result = Team_Naming::generate_name( '1_semi_200', $lookup );
        $this->assertSame( 'Winner of Winner of vs Team Gamma', $result );
    }

    public function test_generate_name_with_translator(): void {
        $translator = static function ( string $text, string $domain ): string {
            if ( 'racketmanager' === $domain ) {
                return match ( $text ) {
                    'Winner of' => 'Vainqueur de',
                    'vs'        => 'c.',
                    default     => $text,
                };
            }
            return $text;
        };

        $fixture = Fixture_Factory::from_object( (object) [ 'id' => 300 ] );
        $fixture->set_teams(
            [
                'home' => (object) [ 'title' => 'Alpha' ],
                'away' => (object) [ 'title' => 'Beta' ],
            ]
        );

        $lookup = $this->createMock( Fixture_Lookup_Interface::class );
        $lookup->expects( $this->once() )
            ->method( 'find_by_id_with_relations' )
            ->with( 300 )
            ->willReturn( $fixture );

        $this->assertSame(
            'Vainqueur de Alpha c. Beta',
            Team_Naming::generate_name( '1_semi_300', $lookup, $translator )
        );
    }
}
