<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\Fixture;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Fixture\Fixture_Factory;
use Racketmanager\Domain\Fixture\Fixture_Result_Status;
use Racketmanager\Domain\Fixture\Rubber;
use stdClass;

final class Apply_Result_Status_Test extends TestCase {

    public static function cases(): array {
        return array(
            'share'     => array( 'share', 3, array( 'share' => 'true' ) ),
            'walkover'  => array( 'walkover_player1', 1, array( 'walkover' => 'home' ) ),
            'retired'   => array( 'retired_player2', 2, array( 'retired' => 'away' ) ),
            'abandoned' => array( 'abandoned', 6, array( 'abandoned' => 'true' ) ),
            'cancelled' => array( 'cancelled', 8, array( 'cancelled' => 'true' ) ),
        );
    }

    private function rubber( array $custom, int $match_id = 100 ): Rubber {
        return Rubber::from_object(
            (object) array(
                'id'            => 10,
                'match_id'      => $match_id,
                'date'          => '2026-06-01 10:00:00',
                'rubber_number' => 1,
                'status'        => 0,
                'type'          => 'MD',
                'score'         => '',
                'custom'        => $custom,
            )
        );
    }

    private function fixture( array $custom ): \Racketmanager\Domain\Fixture\Fixture {
        $data            = new stdClass();
        $data->id        = 1;
        $data->league_id = 2;
        $data->home_team = 1;
        $data->away_team = 2;
        $data->custom    = $custom;
        return Fixture_Factory::from_object( $data );
    }

    #[DataProvider( 'cases' )]
    public function test_rubber( string $form, int $code, array $expected ): void {
        $rubber = $this->rubber( array( 'sets' => array( 1 ), 'share' => 'true', 'walkover' => 'away', 'retired' => 'home' ) );
        $rubber->apply_result_status( Fixture_Result_Status::from_form_value( $form ) );
        $this->assertSame( $code, $rubber->get_status() );
        $this->assertSame( array_merge( array( 'sets' => array( 1 ) ), $expected ), $rubber->get_custom() );
        $this->assertSame( 3 === $code, $rubber->is_shared() );
        $this->assertSame( 1 === $code, $rubber->is_walkover() );
    }

    #[DataProvider( 'cases' )]
    public function test_fixture( string $form, int $code, array $expected ): void {
        $fixture = $this->fixture( array( 'keep' => 1, 'share' => 'true', 'walkover' => 'away' ) );
        $fixture->apply_result_status( Fixture_Result_Status::from_form_value( $form ) );
        $this->assertSame( $code, $fixture->get_status() );
        $this->assertSame( array_merge( array( 'keep' => 1 ), $expected ), $fixture->get_custom() );
        $this->assertSame( 3 === $code, $fixture->is_shared() );
        $this->assertSame( 1 === $code, $fixture->is_walkover() );
        $this->assertSame( 2 === $code, $fixture->is_retired() );
    }

    public function test_fixture_complete_clears_flags(): void {
        $fixture = $this->fixture( array( 'walkover' => 'home' ) );
        $fixture->apply_result_status( Fixture_Result_Status::from_form_value( 'walkover_player1' ) );
        $this->assertTrue( $fixture->is_walkover() );
        $fixture->apply_result_status( Fixture_Result_Status::from_form_value( null ) );
        $this->assertFalse( $fixture->is_walkover() );
        $this->assertSame( array(), $fixture->get_custom() );
    }

    public function test_record_rubber_result_with_typed_status_updates_real_rubber(): void {
        $fixture = $this->fixture( array() );
        $rubber  = Rubber::from_object(
            (object) array(
                'id' => 10,
                'match_id' => 1,
                'date' => '2026-06-01 10:00:00',
                'rubber_number' => 1,
                'status' => 0,
                'type' => 'MD',
                'score' => '',
                'custom' => array( 'walkover' => 'home' ),
            )
        );
        $custom = array(
            'sets' => array( 1 ),
            'stats' => array( 'aces' => 3 ),
            'metadata' => 'preserved',
        );
        $fixture->record_rubber_result( $rubber, 0.0, 1.0, 2, 1, 0, $custom, array(), Fixture_Result_Status::from_form_value( 'retired_player2' ) );
        $this->assertSame( 2, $rubber->get_status() );
        $this->assertSame( array_merge( $custom, array( 'retired' => 'away' ) ), $rubber->get_custom() );
        $this->assertFalse( $rubber->is_walkover() );
        $this->assertSame( array( $rubber ), $fixture->get_dirty_rubbers() );
    }

    public static function raw_statuses(): array {
        return array(
            'null' => array( null ),
            'unknown' => array( 42 ),
        );
    }

    #[DataProvider( 'raw_statuses' )]
    public function test_record_rubber_result_without_typed_status_preserves_raw_status( ?int $status ): void {
        $fixture = $this->fixture( array() );
        $rubber  = $this->rubber( array(), 1 );
        $custom  = array( 'share' => 'legacy', 'metadata' => 'preserved' );

        $fixture->record_rubber_result( $rubber, 0.0, 1.0, 2, 1, $status, $custom );

        $this->assertSame( $status, $rubber->get_status() );
        $this->assertSame( $custom, $rubber->get_custom() );
    }
}
