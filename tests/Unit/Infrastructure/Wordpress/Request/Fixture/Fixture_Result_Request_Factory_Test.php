<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Request\Fixture;

use PHPUnit\Framework\TestCase;
use Racketmanager\Infrastructure\Wordpress\Request\Fixture\Fixture_Result_Request_Factory;

final class Fixture_Result_Request_Factory_Test extends TestCase {

    public function test_fixture_result_update_sanitises_slashed_strings(): void {
        $dto = Fixture_Result_Request_Factory::fixture_result_update(
            [ 'current_match_id' => '12', 'sets' => [ 1 => [ 'player1' => '6' ] ], 'match_status' => " O\\'Neil <b>x</b> ", 'confirmed' => 'Y' ]
        );

        self::assertSame( 12, $dto->fixture_id );
        self::assertSame( [ 1 => [ 'player1' => '6' ] ], $dto->sets );
        self::assertSame( "O'Neil x", $dto->match_status );
        self::assertSame( 'Y', $dto->confirmed );
    }

    public function test_fixture_result_update_defaults_and_invalid_id(): void {
        $dto = Fixture_Result_Request_Factory::fixture_result_update( [ 'current_match_id' => 'abc' ] );

        self::assertSame( 0, $dto->fixture_id );
        self::assertNull( $dto->sets );
        self::assertNull( $dto->match_status );
        self::assertNull( $dto->confirmed );
    }

    public function test_team_result_update_maps_raw_fields(): void {
        $dto = Fixture_Result_Request_Factory::team_result_update(
            [ 'current_match_id' => '7', 'new_match_status' => "walk\\'over", 'match_status' => [ 1 => 'x' ], 'matchComments' => 'c', 'id' => [ 3 ], 'type' => [ 'MD' ] ]
        );

        self::assertSame( 7, $dto->match_id );
        self::assertSame( "walk'over", $dto->match_status );
        self::assertSame( [ 1 => 'x' ], $dto->rubber_statuses );
        self::assertSame( [ 'c' ], $dto->match_comments );
        self::assertSame( [ 3 ], $dto->rubber_ids );
        self::assertSame( [ 'MD' ], $dto->rubber_types );
        self::assertSame( [], $dto->players );
        self::assertSame( [], $dto->sets );
    }

    public function test_team_result_update_builds_typed_shared_status(): void {
        foreach ( array( '3', 'share' ) as $value ) {
            $dto = Fixture_Result_Request_Factory::team_result_update( array( 'current_match_id' => '7', 'new_match_status' => $value ) );
            self::assertTrue( $dto->match_result_status->is_shared() );
            self::assertSame( 3, $dto->match_result_status->code() );
        }
    }

    public function test_team_result_confirmation_defaults(): void {
        $empty = Fixture_Result_Request_Factory::team_result_confirmation( [] );
        self::assertSame( 0, $empty->match_id );
        self::assertNull( $empty->result_confirm );
        self::assertSame( '', $empty->confirm_comments );
        self::assertNull( $empty->result_home );
        self::assertNull( $empty->result_away );

        $dto = Fixture_Result_Request_Factory::team_result_confirmation(
            [ 'current_match_id' => '5', 'resultConfirm' => 'confirm', 'resultConfirmComments' => "it\\'s <i>ok</i>", 'result_home' => '1' ]
        );
        self::assertSame( 5, $dto->match_id );
        self::assertSame( 'confirm', $dto->result_confirm );
        self::assertSame( "it's ok", $dto->confirm_comments );
        self::assertTrue( $dto->result_home );
        self::assertNull( $dto->result_away );
    }
}
