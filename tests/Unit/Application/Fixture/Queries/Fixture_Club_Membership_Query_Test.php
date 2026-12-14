<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Application\Fixture\Queries;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Fixture\Queries\Fixture_Club_Membership_Query;
use Racketmanager\Domain\Club\Ports\Club_Repository_Interface;

final class Fixture_Club_Membership_Query_Test extends TestCase {
    public function test_anonymous_and_invalid_team_ids_skip_the_repository(): void {
        $clubs = $this->createMock( Club_Repository_Interface::class );
        $clubs->expects( self::never() )->method( 'is_player_in_club' );
        $query = new Fixture_Club_Membership_Query( $clubs );

        self::assertFalse( $query->is_player_in_either_club( '10', '20', 0 ) );
        self::assertFalse( $query->is_player_in_either_club( '10', '20', null ) );
        self::assertFalse( $query->is_player_in_either_club( '-1', 'Pending finalist', 7 ) );
    }

    public function test_home_member_short_circuits_without_looking_up_away(): void {
        $clubs = $this->createMock( Club_Repository_Interface::class );
        $clubs->expects( self::once() )->method( 'is_player_in_club' )
            ->with( array( 'team' => 10, 'player' => 7, 'active' => true ) )->willReturn( true );

        self::assertTrue( ( new Fixture_Club_Membership_Query( $clubs ) )->is_player_in_either_club( '10', '20', 7 ) );
    }

    public function test_away_member_is_checked_after_home_and_nonmember_returns_false(): void {
        $calls = array();
        $clubs = $this->createMock( Club_Repository_Interface::class );
        $clubs->expects( self::exactly( 2 ) )->method( 'is_player_in_club' )->willReturnCallback(
            static function ( array $args ) use ( &$calls ): bool {
                $calls[] = $args;
                return 20 === $args['team'];
            }
        );

        self::assertTrue( ( new Fixture_Club_Membership_Query( $clubs ) )->is_player_in_either_club( 10, 20, 7 ) );
        self::assertSame(
            array(
                array( 'team' => 10, 'player' => 7, 'active' => true ),
                array( 'team' => 20, 'player' => 7, 'active' => true ),
            ),
            $calls
        );
    }

    public function test_nonmember_and_bye_only_check_valid_teams(): void {
        $clubs = $this->createMock( Club_Repository_Interface::class );
        $clubs->expects( self::once() )->method( 'is_player_in_club' )
            ->with( array( 'team' => 20, 'player' => 7, 'active' => true ) )->willReturn( false );

        self::assertFalse( ( new Fixture_Club_Membership_Query( $clubs ) )->is_player_in_either_club( '-1', 20, 7 ) );
    }
}
