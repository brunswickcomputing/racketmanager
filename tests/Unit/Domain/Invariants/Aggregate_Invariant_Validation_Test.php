<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\Invariants;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Result\Result;
use Racketmanager\Domain\Result\Result_Factory;
use Racketmanager\Domain\DTO\Tournament\Tournament_Update_DTO;
use Racketmanager\Domain\Tournament\Exceptions\Tournament_Schedule_Violation;
use Racketmanager\Domain\Tournament\Tournament;

/**
 * Unit tests verifying domain invariant enforcement at aggregate mutation boundaries.
 */
class Aggregate_Invariant_Validation_Test extends TestCase {

    public function test_fixture_record_result_rejects_invalid_status_code(): void {
        $fixture = new Fixture();
        $result = new Result(
            home_points: 3,
            away_points: 0,
            winner_id: 10,
            loser_id: 20,
            status: 9999
        );

        $this->expectException( InvalidArgumentException::class );
        $this->expectExceptionMessage( 'Invalid fixture status code: 9999' );

        $fixture->record_result( $result, new \DateTimeImmutable( '2026-01-15 10:00:00' ) );
    }

    public function test_fixture_record_result_rejects_identical_winner_and_loser(): void {
        $fixture = new Fixture();
        $result = new Result(
            home_points: 3,
            away_points: 0,
            winner_id: 15,
            loser_id: 15
        );

        $this->expectException( InvalidArgumentException::class );
        $this->expectExceptionMessage( 'Winner ID and Loser ID cannot be identical (15)' );

        $fixture->record_result( $result, new \DateTimeImmutable( '2026-01-15 10:00:00' ) );
    }

    public function test_fixture_record_result_rejects_winner_not_in_participating_teams(): void {
        $fixture = new Fixture();
        $fixture->set_home_team( '101' );
        $fixture->set_away_team( '102' );

        $result = new Result(
            home_points: 3,
            away_points: 0,
            winner_id: 999,
            loser_id: 102
        );

        $this->expectException( InvalidArgumentException::class );
        $this->expectExceptionMessage( 'Winner ID 999 does not match home team (101) or away team (102)' );

        $fixture->record_result( $result, new \DateTimeImmutable( '2026-01-15 10:00:00' ) );
    }

    public function test_fixture_record_result_accepts_draw_with_minus_one_sentinels(): void {
        $fixture = new Fixture();
        $fixture->set_home_team( '101' );
        $fixture->set_away_team( '102' );

        $result = Result_Factory::from_array(
            array(
                'home_points' => 3,
                'away_points' => 3,
            ),
            '101',
            '102'
        );

        $this->assertSame( -1, $result->get_winner_id() );
        $this->assertSame( -1, $result->get_loser_id() );

        $fixture->record_result( $result, new \DateTimeImmutable( '2026-01-15 10:00:00' ) );

        $this->assertSame( '3', $fixture->home_points );
        $this->assertSame( '3', $fixture->away_points );
        $this->assertSame( -1, $fixture->winner_id );
        $this->assertSame( -1, $fixture->loser_id );
    }

    public function test_fixture_record_result_accepts_shared_outcome(): void {
        $fixture = new Fixture();
        $fixture->set_home_team( '101' );
        $fixture->set_away_team( '102' );

        $result = Result_Factory::from_array(
            array(
                'home_points' => 0,
                'away_points' => 0,
                'status'      => 3,
            ),
            '101',
            '102'
        );

        $this->assertSame( -1, $result->get_winner_id() );
        $this->assertSame( -1, $result->get_loser_id() );

        $fixture->record_result( $result, new \DateTimeImmutable( '2026-01-15 10:00:00' ) );

        $this->assertSame( 3, $fixture->status );
        $this->assertTrue( $fixture->is_shared );
    }

    public function test_fixture_record_result_accepts_withdrawn_outcome(): void {
        $fixture = new Fixture();
        $fixture->set_home_team( '101' );
        $fixture->set_away_team( '102' );

        $result = Result_Factory::from_array(
            array(
                'home_points' => 0,
                'away_points' => 0,
                'status'      => 7,
            ),
            '101',
            '102'
        );

        $this->assertSame( -1, $result->get_winner_id() );
        $this->assertSame( -1, $result->get_loser_id() );

        $fixture->record_result( $result, new \DateTimeImmutable( '2026-01-15 10:00:00' ) );

        $this->assertSame( 7, $fixture->status );
        $this->assertTrue( $fixture->is_withdrawn );
    }

    public function test_fixture_record_result_accepts_bye_fixture_outcome(): void {
        $fixture = new Fixture();
        $fixture->set_home_team( '101' );
        $fixture->set_away_team( '-1' );

        $result = new Result(
            home_points: 0,
            away_points: 0,
            winner_id: 101,
            loser_id: -1,
            status: 0
        );

        $fixture->record_result( $result, new \DateTimeImmutable( '2026-01-15 10:00:00' ) );

        $this->assertSame( 101, $fixture->winner_id );
        $this->assertSame( -1, $fixture->loser_id );
    }

    public function test_fixture_record_result_accepts_away_walkover(): void {
        $fixture = new Fixture();
        $fixture->set_home_team( '101' );
        $fixture->set_away_team( '102' );

        $result = Result_Factory::from_array(
            array(
                'home_points' => 0,
                'away_points' => 6,
                'status'      => 1,
                'winner_id'   => 102,
                'loser_id'    => 101,
            ),
            '101',
            '102'
        );

        $fixture->record_result( $result, new \DateTimeImmutable( '2026-01-15 10:00:00' ) );

        $this->assertSame( 102, $fixture->winner_id );
        $this->assertSame( 101, $fixture->loser_id );
        $this->assertTrue( $fixture->is_walkover );
    }

    public function test_fixture_record_result_accepts_reset_outcome(): void {
        $fixture = new Fixture();
        $fixture->set_home_team( '101' );
        $fixture->set_away_team( '102' );

        // First set a completed result.
        $initial = new Result(
            home_points: 6,
            away_points: 0,
            winner_id: 101,
            loser_id: 102,
            status: 0
        );
        $fixture->record_result( $initial, new \DateTimeImmutable( '2026-01-15 10:00:00' ) );

        // Now reset via empty/zero Result (Result::reset() or 0 points/winner/loser).
        $reset = new Result(
            home_points: 0,
            away_points: 0,
            winner_id: 0,
            loser_id: 0,
            status: null
        );
        $fixture->record_result( $reset, new \DateTimeImmutable( '2026-01-15 10:00:00' ) );

        $this->assertSame( 0, $fixture->winner_id );
        $this->assertSame( 0, $fixture->loser_id );
        $this->assertNull( $fixture->status );
    }

    public function test_league_rejects_negative_match_day(): void {
        $league = new League();

        $this->expectException( InvalidArgumentException::class );
        $this->expectExceptionMessage( 'Match day cannot be less than -1 (-2)' );

        $league->set_match_day( -2 );
    }

    public function test_league_rejects_negative_num_teams(): void {
        $league = new League();

        $this->expectException( InvalidArgumentException::class );
        $this->expectExceptionMessage( 'Number of teams cannot be negative (-5)' );

        $league->set_num_teams( -5 );
    }

    public function test_league_rejects_negative_num_teams_count(): void {
        $league = new League();

        $this->expectException( InvalidArgumentException::class );
        $this->expectExceptionMessage( 'Number of teams cannot be negative (-2)' );

        $league->set_num_teams_count( -2 );
    }

    public function test_event_rejects_negative_seasons_count(): void {
        $event = new Event();

        $this->expectException( InvalidArgumentException::class );
        $this->expectExceptionMessage( 'Number of seasons cannot be negative (-3)' );

        $event->set_num_seasons( -3 );
    }

    public function test_event_rejects_negative_teams_per_group(): void {
        $event = new Event();

        $this->expectException( InvalidArgumentException::class );
        $this->expectExceptionMessage( 'Teams per group cannot be negative (-1)' );

        $event->set_teams_per_group( -1 );
    }

    public function test_event_rejects_negative_num_advance(): void {
        $event = new Event();

        $this->expectException( InvalidArgumentException::class );
        $this->expectExceptionMessage( 'Number to advance cannot be negative (-1)' );

        $event->set_num_advance( -1 );
    }

    public function test_competition_rejects_negative_counts(): void {
        $competition = new Competition( 'Test League', 'league', 'Senior' );

        try {
            $competition->set_num_seasons( -1 );
            $this->fail( 'Expected InvalidArgumentException for num_seasons' );
        } catch ( InvalidArgumentException $e ) {
            $this->assertStringContainsString( 'Number of seasons cannot be negative (-1)', $e->getMessage() );
        }

        try {
            $competition->set_num_match_days( -1 );
            $this->fail( 'Expected InvalidArgumentException for num_match_days' );
        } catch ( InvalidArgumentException $e ) {
            $this->assertStringContainsString( 'Number of match days cannot be negative (-1)', $e->getMessage() );
        }

        try {
            $competition->set_num_entries( -1 );
            $this->fail( 'Expected InvalidArgumentException for num_entries' );
        } catch ( InvalidArgumentException $e ) {
            $this->assertStringContainsString( 'Number of entries cannot be negative (-1)', $e->getMessage() );
        }

        try {
            $competition->set_num_players( -1 );
            $this->fail( 'Expected InvalidArgumentException for num_players' );
        } catch ( InvalidArgumentException $e ) {
            $this->assertStringContainsString( 'Number of players cannot be negative (-1)', $e->getMessage() );
        }

        try {
            $competition->set_num_rubbers( -1 );
            $this->fail( 'Expected InvalidArgumentException for num_rubbers' );
        } catch ( InvalidArgumentException $e ) {
            $this->assertStringContainsString( 'Number of rubbers cannot be negative (-1)', $e->getMessage() );
        }

        try {
            $competition->set_num_sets( -1 );
            $this->fail( 'Expected InvalidArgumentException for num_sets' );
        } catch ( InvalidArgumentException $e ) {
            $this->assertStringContainsString( 'Number of sets cannot be negative (-1)', $e->getMessage() );
        }

        try {
            $competition->set_num_matches_per_page( -1 );
            $this->fail( 'Expected InvalidArgumentException for num_matches_per_page' );
        } catch ( InvalidArgumentException $e ) {
            $this->assertStringContainsString( 'Number of matches per page cannot be negative (-1)', $e->getMessage() );
        }
    }

    public function test_competition_date_range_invariants(): void {
        $competition = new Competition( 'Test League', 'league', 'Senior' );
        $competition->set_date_start( '2026-06-01' );
        $competition->set_date_end( '2026-06-10' );
        $competition->set_date_open( '2026-05-01' );

        $this->assertSame( '2026-06-01', $competition->date_start );
        $this->assertSame( '2026-06-10', $competition->date_end );
        $this->assertSame( '2026-05-01', $competition->date_open );

        // Reject end before start
        try {
            $competition->set_date_end( '2026-05-20' );
            $this->fail( 'Expected InvalidArgumentException when end < start' );
        } catch ( InvalidArgumentException $e ) {
            $this->assertStringContainsString( 'end date "2026-05-20" cannot be before start date "2026-06-01"', $e->getMessage() );
        }

        // Reject open after start
        try {
            $competition->set_date_open( '2026-06-05' );
            $this->fail( 'Expected InvalidArgumentException when open > start' );
        } catch ( InvalidArgumentException $e ) {
            $this->assertStringContainsString( 'start date "2026-06-01" cannot be before open date "2026-06-05"', $e->getMessage() );
        }

        // Setting start after end or before open fails
        try {
            $competition->set_date_start( '2026-06-15' );
            $this->fail( 'Expected InvalidArgumentException when start > end' );
        } catch ( InvalidArgumentException $e ) {
            $this->assertStringContainsString( 'end date "2026-06-10" cannot be before start date "2026-06-15"', $e->getMessage() );
        }

        try {
            $competition->set_date_start( '2026-04-15' );
            $this->fail( 'Expected InvalidArgumentException when start < open' );
        } catch ( InvalidArgumentException $e ) {
            $this->assertStringContainsString( 'start date "2026-04-15" cannot be before open date "2026-05-01"', $e->getMessage() );
        }

        // Allows zero dates and empty strings without exception
        $competition->set_date_start( '0000-00-00' );
        $this->assertSame( '0000-00-00', $competition->date_start );
        $competition->set_date_end( '' );
        $this->assertSame( '', $competition->date_end );
    }

    public function test_tournament_date_range_invariants(): void {
        $tournament = new Tournament();
        $tournament->set_start_date( '2026-06-01' );
        $tournament->set_end_date( '2026-06-10' );
        $tournament->set_closing_date( '2026-05-20' );
        $tournament->set_opening_date( '2026-05-01' );

        $this->assertSame( '2026-06-01', $tournament->date_start );
        $this->assertSame( '2026-06-10', $tournament->date_end );
        $this->assertSame( '2026-05-20', $tournament->date_closing );
        $this->assertSame( '2026-05-01', $tournament->date_open );

        // Reject end before start
        try {
            $tournament->set_end_date( '2026-05-30' );
            $this->fail( 'Expected InvalidArgumentException when end < start' );
        } catch ( InvalidArgumentException $e ) {
            $this->assertStringContainsString( 'end date "2026-05-30" cannot be on or before start date "2026-06-01"', $e->getMessage() );
        }

        // Reject closing after start
        try {
            $tournament->set_closing_date( '2026-06-05' );
            $this->fail( 'Expected InvalidArgumentException when closing > start' );
        } catch ( InvalidArgumentException $e ) {
            $this->assertStringContainsString( 'start date "2026-06-01" cannot be on or before closing date "2026-06-05"', $e->getMessage() );
        }

        // Reject open after closing
        try {
            $tournament->set_opening_date( '2026-05-25' );
            $this->fail( 'Expected InvalidArgumentException when open > closing' );
        } catch ( InvalidArgumentException $e ) {
            $this->assertStringContainsString( 'closing date "2026-05-20" cannot be on or before open date "2026-05-25"', $e->getMessage() );
        }

        // Reject withdrawal after start
        try {
            $tournament->set_withdrawal_date( '2026-06-05' );
            $this->fail( 'Expected InvalidArgumentException when withdrawal > start' );
        } catch ( InvalidArgumentException $e ) {
            $this->assertStringContainsString( 'start date "2026-06-01" cannot be on or before withdrawal date "2026-06-05"', $e->getMessage() );
        }

        // Empty / null dates permitted
        $tournament->set_start_date( null );
        $this->assertNull( $tournament->date_start );
        $tournament->set_end_date( '' );
        $this->assertSame( '', $tournament->date_end );
    }

    public function test_tournament_update_from_request_shifts_dates_later_atomically(): void {
        $tournament = $this->make_dated_tournament();

        $tournament->update_from_request(
            $this->make_tournament_update_dto(
                '2026-06-01',
                '2026-07-15',
                '2026-07-20',
                '2026-08-01',
                '2026-08-10'
            )
        );

        $this->assertSame( '2026-06-01', $tournament->date_open );
        $this->assertSame( '2026-07-15', $tournament->date_closing );
        $this->assertSame( '2026-07-20', $tournament->date_withdrawal );
        $this->assertSame( '2026-08-01', $tournament->date_start );
        $this->assertSame( '2026-08-10', $tournament->date_end );
    }

    public function test_tournament_update_from_request_shifts_dates_earlier_atomically(): void {
        $tournament = $this->make_dated_tournament();

        $tournament->update_from_request(
            $this->make_tournament_update_dto(
                '2026-02-01',
                '2026-03-15',
                '2026-03-20',
                '2026-04-01',
                '2026-04-10'
            )
        );

        $this->assertSame( '2026-02-01', $tournament->date_open );
        $this->assertSame( '2026-03-15', $tournament->date_closing );
        $this->assertSame( '2026-03-20', $tournament->date_withdrawal );
        $this->assertSame( '2026-04-01', $tournament->date_start );
        $this->assertSame( '2026-04-10', $tournament->date_end );
    }

    public function test_tournament_update_from_request_rejects_invalid_set_and_preserves_all_dates(): void {
        $tournament = $this->make_dated_tournament();

        try {
            $tournament->update_from_request(
                $this->make_tournament_update_dto(
                    '2026-06-01',
                    '2026-07-15',
                    '2026-07-20',
                    '2026-06-01',
                    '2026-06-10'
                )
            );
            $this->fail( 'Expected Tournament_Schedule_Violation for an invalid candidate date set' );
        } catch ( Tournament_Schedule_Violation $e ) {
            $this->assertSame( 'date_start', $e->field );
            $this->assertSame( 'start', $e->type );
            $this->assertSame( 'withdrawal', $e->previous_type );
            $this->assertSame( '2026-06-01', $e->date );
            $this->assertSame( '2026-07-20', $e->previous_date );
            $this->assertStringContainsString( 'cannot be on or before', $e->getMessage() );
        }

        $this->assertSame( '2026-04-01', $tournament->date_open );
        $this->assertSame( '2026-05-15', $tournament->date_closing );
        $this->assertSame( '2026-05-20', $tournament->date_withdrawal );
        $this->assertSame( '2026-06-01', $tournament->date_start );
        $this->assertSame( '2026-06-10', $tournament->date_end );
        $this->assertSame( 'Original Tournament', $tournament->name );
    }

    public function test_tournament_apply_dates_rejects_equal_dates(): void {
        $tournament = $this->make_dated_tournament();

        try {
            $tournament->apply_dates( '2026-07-01', '2026-07-01', '2026-07-02', '2026-07-03', '2026-07-04' );
            $this->fail( 'Expected Tournament_Schedule_Violation for equal open and closing dates' );
        } catch ( Tournament_Schedule_Violation $e ) {
            $this->assertSame( 'date_closing', $e->field );
            $this->assertSame( 'closing', $e->type );
            $this->assertSame( 'open', $e->previous_type );
        }

        // Verify dates were not modified on violation.
        $this->assertSame( '2026-04-01', $tournament->date_open );
        $this->assertSame( '2026-05-15', $tournament->date_closing );
        $this->assertSame( '2026-05-20', $tournament->date_withdrawal );
        $this->assertSame( '2026-06-01', $tournament->date_start );
        $this->assertSame( '2026-06-10', $tournament->date_end );
    }

    public function test_competition_apply_dates_shifts_both_directions_and_preserves_on_invalid(): void {
        $competition = new Competition( 'Test League', 'league', 'Senior' );
        $competition->apply_dates( '2026-05-01', '2026-06-01', '2026-06-10' );

        $this->assertSame( '2026-05-01', $competition->date_open );
        $this->assertSame( '2026-06-01', $competition->date_start );
        $this->assertSame( '2026-06-10', $competition->date_end );

        $competition->apply_dates( '2026-07-01', '2026-08-01', '2026-08-10' );
        $this->assertSame( '2026-07-01', $competition->date_open );
        $this->assertSame( '2026-08-01', $competition->date_start );
        $this->assertSame( '2026-08-10', $competition->date_end );

        $competition->apply_dates( '2026-03-01', '2026-04-01', '2026-04-10' );
        $this->assertSame( '2026-03-01', $competition->date_open );
        $this->assertSame( '2026-04-01', $competition->date_start );
        $this->assertSame( '2026-04-10', $competition->date_end );

        try {
            $competition->apply_dates( '2026-08-01', '2026-06-01', '2026-06-10' );
            $this->fail( 'Expected InvalidArgumentException for an invalid competition date set' );
        } catch ( InvalidArgumentException $e ) {
            $this->assertStringContainsString( 'start date "2026-06-01" cannot be before open date "2026-08-01"', $e->getMessage() );
        }

        $this->assertSame( '2026-03-01', $competition->date_open );
        $this->assertSame( '2026-04-01', $competition->date_start );
        $this->assertSame( '2026-04-10', $competition->date_end );
    }

    public function test_tournament_apply_dates_rejects_malformed_calendar_date_and_preserves_state(): void {
        $tournament = $this->make_dated_tournament();

        try {
            $tournament->apply_dates( '2026-04-01', '2026-02-30', '2026-05-20', '2026-06-01', '2026-06-10' );
            $this->fail( 'Expected Tournament_Date_Format_Violation for non-calendar date 2026-02-30' );
        } catch ( \Racketmanager\Domain\Tournament\Exceptions\Tournament_Date_Format_Violation $e ) {
            $this->assertSame( 'date_closing', $e->field );
            $this->assertSame( 'closing', $e->type );
            $this->assertSame( '2026-02-30', $e->date );
            $this->assertStringContainsString( 'Must be Y-m-d format', $e->getMessage() );
            $this->assertStringContainsString( 'date_closing', $e->getMessage() );
        }

        // State remains atomic and unmodified.
        $this->assertSame( '2026-04-01', $tournament->date_open );
        $this->assertSame( '2026-05-15', $tournament->date_closing );
        $this->assertSame( '2026-05-20', $tournament->date_withdrawal );
        $this->assertSame( '2026-06-01', $tournament->date_start );
        $this->assertSame( '2026-06-10', $tournament->date_end );
    }

    public function test_competition_apply_dates_rejects_malformed_calendar_date_and_preserves_state(): void {
        $competition = new Competition( 'Test League', 'league', 'Senior' );
        $competition->apply_dates( '2026-05-01', '2026-06-01', '2026-06-10' );

        try {
            $competition->apply_dates( '2026-05-01', 'not-a-date', '2026-06-10' );
            $this->fail( 'Expected InvalidArgumentException for malformed start date' );
        } catch ( InvalidArgumentException $e ) {
            $this->assertStringContainsString( 'Must be Y-m-d format', $e->getMessage() );
            $this->assertStringContainsString( 'start', $e->getMessage() );
        }

        $this->assertSame( '2026-05-01', $competition->date_open );
        $this->assertSame( '2026-06-01', $competition->date_start );
        $this->assertSame( '2026-06-10', $competition->date_end );
    }

    public function test_competition_hydrate_dates_safely_assigns_without_exception(): void {
        $competition = new Competition( 'Test League', 'league', 'Senior' );
        // Legacy out-of-order dates during read/projection:
        $competition->hydrate_dates( '2026-08-01', '2026-06-01', '2026-05-10' );

        $this->assertSame( '2026-08-01', $competition->date_open );
        $this->assertSame( '2026-06-01', $competition->date_start );
        $this->assertSame( '2026-05-10', $competition->date_end );
    }

    /**
     * @return Tournament
     */
    private function make_dated_tournament(): Tournament {
        return Tournament::from_array(
            array(
                'name'            => 'Original Tournament',
                'date_open'       => '2026-04-01',
                'date_closing'    => '2026-05-15',
                'date_withdrawal' => '2026-05-20',
                'date_start'      => '2026-06-01',
                'date_end'        => '2026-06-10',
            )
        );
    }

    /**
     * @param string $open       Open date.
     * @param string $closing    Closing date.
     * @param string $withdrawal Withdrawal date.
     * @param string $start      Start date.
     * @param string $end        End date.
     * @return Tournament_Update_DTO
     */
    private function make_tournament_update_dto( string $open, string $closing, string $withdrawal, string $start, string $end ): Tournament_Update_DTO {
        return new Tournament_Update_DTO(
            name: 'Updated Tournament',
            competition_id: 1,
            season: '2026',
            venue: 1,
            date_open: $open,
            date_closing: $closing,
            date_withdrawal: $withdrawal,
            date_start: $start,
            date_end: $end,
            competition_code: 'T1',
            grade: 'A',
            num_entries: 16,
            entry_events: null
        );
    }
}
