<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\Fixture;

use DomainException;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Enums\Fixture_Status;
use Racketmanager\Domain\Fixture\Fixture_Factory;
use Racketmanager\Domain\Fixture\Rubber_Factory;
use stdClass;

#[AllowMockObjectsWithoutExpectations]
final class Fixture_Aggregate_Rubber_Test extends TestCase {
    public function test_record_rubber_result_throws_domain_exception_when_match_id_mismatches(): void {
        $fixture_data     = new stdClass();
        $fixture_data->id = 123;
        $fixture          = Fixture_Factory::from_object( $fixture_data );

        $rubber_data           = new stdClass();
        $rubber_data->id       = 10;
        $rubber_data->match_id = 999; // belongs to fixture 999, not 123
        $rubber                = Rubber_Factory::from_object( $rubber_data );

        $this->expectException( DomainException::class );
        $this->expectExceptionMessage( 'Rubber does not belong to this fixture' );

        $fixture->record_rubber_result(
            $rubber,
            2.0,
            0.0,
            1,
            2,
            Fixture_Status::COMPLETE->value,
            [ 'sets' => [] ],
            [ 'home' => [ 1 => 101 ], 'away' => [ 1 => 201 ] ]
        );
    }

    public function test_record_rubber_result_mutates_rubber_and_updates_aggregate_collection(): void {
        $fixture_data     = new stdClass();
        $fixture_data->id = 123;
        $fixture          = Fixture_Factory::from_object( $fixture_data );

        $rubber_data           = new stdClass();
        $rubber_data->id       = 10;
        $rubber_data->match_id = 123;
        $rubber                = Rubber_Factory::from_object( $rubber_data );

        $fixture->set_rubbers( [ $rubber ] );

        $custom  = [ 'sets' => [ 1 => [ 'home' => 6, 'away' => 4 ] ], 'stats' => [ 'aces' => 3 ] ];
        $players = [ 'home' => [ 1 => 101, 2 => 102 ], 'away' => [ 1 => 201, 2 => 202 ] ];

        $fixture->record_rubber_result(
            $rubber,
            2.0,
            1.0,
            1,
            2,
            Fixture_Status::COMPLETE->value,
            $custom,
            $players
        );

        $this->assertSame( 2.0, $rubber->get_home_points() );
        $this->assertSame( 1.0, $rubber->get_away_points() );
        $this->assertSame( 1, $rubber->get_winner_id() );
        $this->assertSame( 2, $rubber->get_loser_id() );
        $this->assertSame( Fixture_Status::COMPLETE->value, $rubber->get_status() );
        $this->assertSame( $custom, $rubber->get_custom() );
        $this->assertSame( $players, $rubber->get_players() );

        // Aggregate collection check
        $rubbers = $fixture->get_rubbers();
        $this->assertCount( 1, $rubbers );
        $this->assertSame( $rubber, $rubbers[0] );
    }

    public function test_record_rubber_result_appends_to_collection_if_not_already_present(): void {
        $fixture_data     = new stdClass();
        $fixture_data->id = 123;
        $fixture          = Fixture_Factory::from_object( $fixture_data );
        $fixture->set_rubbers( [] );

        $rubber_data           = new stdClass();
        $rubber_data->id       = 10;
        $rubber_data->match_id = 123;
        $rubber                = Rubber_Factory::from_object( $rubber_data );

        $fixture->record_rubber_result(
            $rubber,
            2.0,
            0.0,
            1,
            2,
            Fixture_Status::COMPLETE->value
        );

        $this->assertCount( 1, $fixture->get_rubbers() );
        $this->assertSame( $rubber, $fixture->get_rubbers()[0] );
    }

    public function test_record_rubber_result_clears_players_when_empty_array_passed(): void {
        $fixture_data     = new stdClass();
        $fixture_data->id = 123;
        $fixture          = Fixture_Factory::from_object( $fixture_data );

        $rubber_data           = new stdClass();
        $rubber_data->id       = 10;
        $rubber_data->match_id = 123;
        $rubber                = Rubber_Factory::from_object( $rubber_data );
        $rubber->assign_players( [ 'home' => [ 1 => 101 ] ] );
        $this->assertNotEmpty( $rubber->get_players() );

        $fixture->record_rubber_result(
            $rubber,
            2.0,
            0.0,
            1,
            2,
            Fixture_Status::COMPLETE->value,
            [],
            [] // Empty player array
        );

        $this->assertSame( [], $rubber->get_players() );
    }

    public function test_record_rubber_result_tracks_dirty_rubber_when_collection_is_null(): void {
        $fixture = Fixture_Factory::from_object( (object) [ 'id' => 123 ] );
        $rubber  = Rubber_Factory::from_object( (object) [ 'id' => 10, 'match_id' => 123 ] );

        $this->assertNull( $fixture->rubbers );
        $this->assertSame( [], $fixture->get_rubbers() );

        $fixture->record_rubber_result( $rubber, 2.0, 0.0, 10, 20, Fixture_Status::COMPLETE->value, [], [] );

        $this->assertNull( $fixture->rubbers );
        $this->assertSame( [], $fixture->get_rubbers() );
        $this->assertCount( 1, $fixture->get_dirty_rubbers() );
        $this->assertSame( $rubber, $fixture->get_dirty_rubbers()[0] );
    }

    public function test_reset_rubber_results_throws_when_rubber_belongs_to_another_fixture(): void {
        $fixture = Fixture_Factory::from_object( (object) [ 'id' => 123 ] );
        $rubber  = Rubber_Factory::from_object( (object) [ 'id' => 10, 'match_id' => 999 ] );

        $this->expectException( DomainException::class );
        $this->expectExceptionMessage( 'Rubber does not belong to this fixture' );
        $fixture->reset_rubber_results( [ $rubber ] );
    }

    public function test_reset_rubber_results_marks_rubbers_dirty_without_loading_collection(): void {
        $fixture = Fixture_Factory::from_object( (object) [ 'id' => 123 ] );
        $rubber  = Rubber_Factory::from_object( (object) [ 'id' => 10, 'match_id' => 123 ] );
        $rubber->record_result( 2.0, 1.0, 1, 2, Fixture_Status::COMPLETE->value, [ 'sets' => [] ] );
        $rubber->assign_players( [ 'home' => [ 1 => 101 ] ] );

        $fixture->reset_rubber_results( [ $rubber ] );

        $this->assertNull( $rubber->get_home_points() );
        $this->assertSame( [], $rubber->get_players() );
        $this->assertSame( [], $fixture->get_rubbers() );
        $this->assertSame( [ $rubber ], $fixture->get_dirty_rubbers() );
    }

    public function test_clear_dirty_rubbers_empties_pending_persistence_set(): void {
        $fixture = Fixture_Factory::from_object( (object) [ 'id' => 123 ] );
        $rubber  = Rubber_Factory::from_object( (object) [ 'id' => 10, 'match_id' => 123 ] );
        $fixture->record_rubber_result( $rubber, 2.0, 0.0, 1, 2, Fixture_Status::COMPLETE->value );

        $fixture->clear_dirty_rubbers();

        $this->assertSame( [], $fixture->get_dirty_rubbers() );
    }
}
