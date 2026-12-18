<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\Tournament;

use BadMethodCallException;
use DomainException;
use Error;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Tournament\Currency;
use Racketmanager\Domain\Tournament\Events\Tournament_Entry_Accepted_Event;
use Racketmanager\Domain\Tournament\Events\Tournament_Entry_Submitted_Event;
use Racketmanager\Domain\Tournament\Events\Tournament_Entry_Withdrawn_Event;
use Racketmanager\Domain\Tournament\Tournament_Entry;
use Racketmanager\Domain\Value_Objects\Money;
use ReflectionClass;

class Tournament_Entry_Test extends TestCase {
    public function test_instantiation_without_data(): void {
        $entry = new Tournament_Entry();
        $this->assertInstanceOf( Tournament_Entry::class, $entry );
        $this->assertNull( $entry->get_id() );
        $this->assertNull( $entry->get_fee() );
        $this->assertNull( $entry->get_fee_money() );
        $this->assertNull( $entry->get_club_id() );
        $this->assertNull( $entry->get_club() );
        $this->assertFalse( $entry->has_fee() );
        $this->assertFalse( $entry->has_club() );
        $this->assertFalse( $entry->has_domain_events() );
        $this->assertEmpty( $entry->pull_domain_events() );
    }

    public function test_instantiation_with_data_and_getters_setters(): void {
        $data = (object) [
            'id'            => 55,
            'tournament_id' => 12,
            'player_id'     => 34,
            'status'        => 1,
            'fee'           => '15.00',
            'club_id'       => 7,
        ];

        $entry = Tournament_Entry::from_object( $data );

        $this->assertSame( 55, $entry->get_id() );
        $this->assertSame( 12, $entry->get_tournament_id() );
        $this->assertSame( 34, $entry->get_player_id() );
        $this->assertSame( 1, $entry->get_status() );
        $this->assertSame( 15, $entry->get_fee() );
        $this->assertInstanceOf( Money::class, $entry->get_fee_money() );
        $this->assertSame( 1500, $entry->get_fee_money()->get_cents() );
        $this->assertSame( '£15.00', (string) $entry->get_fee_money() );
        $this->assertSame( Currency::GBP, $entry->get_fee_money()->get_currency() );
        $this->assertSame( 7, $entry->get_club_id() );
        $this->assertFalse( $entry->has_domain_events() );

        $entry->set_id( 60 );
        $entry->set_tournament_id( 14 );
        $entry->set_player_id( 36 );
        $entry->set_status( 2 );
        $entry->set_fee( 20 );
        $entry->set_club_id( 9 );

        $club = (object) [ 'name' => 'Westcliff Hardcourts' ];
        $entry->set_club( $club );

        $this->assertSame( 60, $entry->get_id() );
        $this->assertSame( 14, $entry->get_tournament_id() );
        $this->assertSame( 36, $entry->get_player_id() );
        $this->assertSame( 2, $entry->get_status() );
        $this->assertSame( 20, $entry->get_fee() );
        $this->assertSame( 2000, $entry->get_fee_money()?->get_cents() );
        $this->assertSame( '£20.00', (string) $entry->get_fee_money() );
        $this->assertSame( 9, $entry->get_club_id() );
        $this->assertSame( $club, $entry->get_club() );
    }

    public function test_fee_money_getter_and_setter_sync_with_fee(): void {
        $entry = new Tournament_Entry();
        $this->assertNull( $entry->get_fee() );
        $this->assertNull( $entry->get_fee_money() );

        $money  = Money::from_cents( 3500, Currency::GBP );
        $result = $entry->set_fee_money( $money );

        $this->assertSame( $entry, $result );
        $this->assertSame( 35, $entry->get_fee() );
        $this->assertSame( $money, $entry->get_fee_money() );
        $this->assertSame( Currency::GBP, $entry->get_fee_money()?->get_currency() );

        $entry->set_fee_money( null );
        $this->assertNull( $entry->get_fee() );
        $this->assertNull( $entry->get_fee_money() );

        $entry->set_fee( 12 );
        $this->assertSame( 12, $entry->get_fee() );
        $this->assertInstanceOf( Money::class, $entry->get_fee_money() );
        $this->assertSame( 1200, $entry->get_fee_money()->get_cents() );
        $this->assertSame( '£12.00', (string) $entry->get_fee_money() );
        $this->assertSame( Currency::GBP, $entry->get_fee_money()->get_currency() );

        $entry->set_fee( null );
        $this->assertNull( $entry->get_fee() );
        $this->assertNull( $entry->get_fee_money() );
    }

    public function test_fee_money_with_fractional_pence(): void {
        $entry = new Tournament_Entry();

        // 15.50
        $entry->set_fee_money( Money::from_string( '15.50', Currency::GBP ) );
        $this->assertSame( 1550, $entry->get_fee_money()?->get_cents() );
        $this->assertSame( 16, $entry->get_fee() );
        $this->assertSame( '£15.50', (string) $entry->get_fee_money() );

        // 15.49
        $entry->set_fee_money( Money::from_string( '15.49', Currency::GBP ) );
        $this->assertSame( 1549, $entry->get_fee_money()?->get_cents() );
        $this->assertSame( 15, $entry->get_fee() );
        $this->assertSame( '£15.49', (string) $entry->get_fee_money() );
    }

    public function test_hydration_with_decimal_strings_and_floats(): void {
        $entry = Tournament_Entry::from_array( [ 'fee' => '15.50' ] );
        $this->assertSame( 1550, $entry->get_fee_money()?->get_cents() );
        $this->assertSame( 16, $entry->get_fee() );

        $entry = Tournament_Entry::from_array( [ 'fee' => '15.49' ] );
        $this->assertSame( 1549, $entry->get_fee_money()?->get_cents() );
        $this->assertSame( 15, $entry->get_fee() );

        $entry = Tournament_Entry::from_array( [ 'fee' => 12.50 ] );
        $this->assertSame( 1250, $entry->get_fee_money()?->get_cents() );
        $this->assertSame( 13, $entry->get_fee() );

        $entry = Tournament_Entry::from_array( [ 'fee' => null ] );
        $this->assertNull( $entry->get_fee() );
        $this->assertNull( $entry->get_fee_money() );
    }

    public function test_fee_money_rejects_non_gbp_currency(): void {
        $entry = new Tournament_Entry();
        $money = Money::from_cents( 2500, Currency::EUR );

        $this->expectException( InvalidArgumentException::class );
        $this->expectExceptionMessage( 'Tournament entry fee currency must be GBP, got EUR.' );

        $entry->set_fee_money( $money );
    }

    public function test_domain_status_methods_and_helpers(): void {
        $entry = Tournament_Entry::from_array(
            [
                'id'            => 10,
                'tournament_id' => 5,
                'player_id'     => 42,
                'status'        => 0,
                'fee'           => 25,
                'club_id'       => 3,
            ]
        );

        $this->assertTrue( $entry->is_pending() );
        $this->assertFalse( $entry->is_confirmed() );
        $this->assertFalse( $entry->is_withdrawn() );
        $this->assertTrue( $entry->has_fee() );
        $this->assertTrue( $entry->has_club() );
        $this->assertTrue( $entry->is_for_tournament( 5 ) );
        $this->assertFalse( $entry->is_for_tournament( 6 ) );
        $this->assertTrue( $entry->is_for_player( 42 ) );
        $this->assertFalse( $entry->is_for_player( 99 ) );

        $entry->set_status( 2 );
        $this->assertFalse( $entry->is_pending() );
        $this->assertTrue( $entry->is_confirmed() );
        $this->assertFalse( $entry->is_withdrawn() );

        $entry->withdraw( new \DateTimeImmutable( '2026-01-15 10:00:00' ) );
        $this->assertFalse( $entry->is_pending() );
        $this->assertFalse( $entry->is_confirmed() );
        $this->assertTrue( $entry->is_withdrawn() );
        $this->assertSame( 3, $entry->get_status() );
    }

    public function test_submit_records_event_and_updates_status(): void {
        $entry = Tournament_Entry::create( 22, 33, 2 );
        $entry->set_id( 101 );

        $this->assertFalse( $entry->has_domain_events() );

        $money = Money::from_cents( 1800, Currency::GBP );
        $res   = $entry->submit( new \DateTimeImmutable( '2026-01-15 10:00:00' ), fee: $money, club_id: 15 );

        $this->assertSame( $entry, $res );
        $this->assertSame( 2, $entry->get_status() );
        $this->assertSame( 15, $entry->get_club_id() );
        $this->assertSame( 18, $entry->get_fee() );
        $this->assertSame( $money, $entry->get_fee_money() );
        $this->assertTrue( $entry->has_domain_events() );

        $events = $entry->pull_domain_events();
        $this->assertCount( 1, $events );
        $this->assertFalse( $entry->has_domain_events() );

        $event = $events[0];
        $this->assertInstanceOf( Tournament_Entry_Submitted_Event::class, $event );
        $this->assertSame( 101, $event->entry_id );
        $this->assertSame( 22, $event->tournament_id );
        $this->assertSame( 33, $event->player_id );
        $this->assertSame( 15, $event->club_id );
        $this->assertSame( $money, $event->fee );
        $this->assertSame( 1800, $event->fee_cents );
        $this->assertSame( Currency::GBP, $event->currency );
    }

    public function test_submit_with_int_fee_and_without_club_keeps_created_pending_status(): void {
        $entry = Tournament_Entry::create( 25, 35, 0 );
        $entry->set_id( 102 );

        $entry->submit( new \DateTimeImmutable( '2026-01-15 10:00:00' ), fee: 12, status: 0 );

        $this->assertSame( 0, $entry->get_status() );
        $this->assertTrue( $entry->is_pending() );
        $this->assertSame( 12, $entry->get_fee() );
        $this->assertSame( 1200, $entry->get_fee_money()?->get_cents() );
        $this->assertSame( '£12.00', (string) $entry->get_fee_money() );

        $events = $entry->pull_domain_events();
        $this->assertCount( 1, $events );
        $event = $events[0];
        $this->assertInstanceOf( Tournament_Entry_Submitted_Event::class, $event );
        $this->assertSame( 1200, $event->fee_cents );
        $this->assertNull( $event->club_id );
    }

    public function test_submit_with_explicit_status_from_workflow(): void {
        $entry = Tournament_Entry::create( 26, 36, 0 );
        $entry->set_id( 103 );

        // Status 1 (payment due) or status 4 (invoice pending) from real workflow
        $entry->submit( new \DateTimeImmutable( '2026-01-15 10:00:00' ), fee: 25, status: 1 );
        $this->assertSame( 1, $entry->get_status() );

        $events = $entry->pull_domain_events();
        $this->assertCount( 1, $events );
    }

    public function test_create_then_save_then_submit_emits_exactly_one_event(): void {
        // Mirrors the service flow: build new entry (status 0/2), repository save() assigns the ID, then submit().
        foreach ( [ 0, 2 ] as $status ) {
            $entry = Tournament_Entry::create( 12, 34, $status, '15.00', 7 );
            $this->assertTrue( $entry->is_pending_submission() );
            $this->assertFalse( $entry->has_domain_events() );

            $entry->set_id( 77 );
            $entry->submit( new \DateTimeImmutable( '2026-01-15 10:00:00' ) );

            $this->assertFalse( $entry->is_pending_submission() );
            $this->assertSame( $status, $entry->get_status() );
            $events = $entry->pull_domain_events();
            $this->assertCount( 1, $events );
            $this->assertInstanceOf( Tournament_Entry_Submitted_Event::class, $events[0] );
            $this->assertSame( 77, $events[0]->entry_id );
            $this->assertSame( 7, $events[0]->club_id );
            $this->assertSame( 1500, $events[0]->fee_cents );

            $entry->submit( new \DateTimeImmutable( '2026-01-15 10:00:00' ) );
            $this->assertFalse( $entry->has_domain_events() );
        }
    }

    public function test_hydrated_existing_active_entry_never_emits_on_submit(): void {
        foreach ( [ 0, 1, 2, 4 ] as $status ) {
            $entry = Tournament_Entry::from_array(
                [
                    'id'            => 55,
                    'tournament_id' => 12,
                    'player_id'     => 34,
                    'status'        => $status,
                    'fee'           => '15.00',
                ]
            );
            $this->assertFalse( $entry->is_pending_submission() );

            $entry->submit( new \DateTimeImmutable( '2026-01-15 10:00:00' ) );
            $entry->submit( new \DateTimeImmutable( '2026-01-15 10:00:00' ), fee: 20, club_id: 3, status: $status );

            $this->assertFalse( $entry->has_domain_events() );
            $this->assertSame( 20, $entry->get_fee() );
        }
    }

    public function test_create_rejects_non_active_status(): void {
        $this->expectException( InvalidArgumentException::class );
        $this->expectExceptionMessage( 'Invalid tournament entry submission status 3.' );

        Tournament_Entry::create( 1, 2, 3 );
    }

    public function test_create_without_id_cannot_submit_and_keeps_pending_flag(): void {
        $entry = Tournament_Entry::create( 1, 2, 0 );

        try {
            $entry->submit( new \DateTimeImmutable( '2026-01-15 10:00:00' ) );
            $this->fail( 'Expected DomainException.' );
        } catch ( DomainException ) {
            $this->assertTrue( $entry->is_pending_submission() );
            $this->assertFalse( $entry->has_domain_events() );
        }
    }

    public function test_submit_guards_against_duplicate_submission(): void {
        $entry = Tournament_Entry::create( 27, 37, 0 );
        $entry->set_id( 104 );

        $entry->submit( new \DateTimeImmutable( '2026-01-15 10:00:00' ), fee: 15, club_id: 5 );
        $this->assertCount( 1, $entry->pull_domain_events() );

        // Calling submit again (with or without arguments) while active should not record new events
        $entry->submit( new \DateTimeImmutable( '2026-01-15 10:00:00' ) );
        $this->assertFalse( $entry->has_domain_events() );

        $entry->submit( new \DateTimeImmutable( '2026-01-15 10:00:00' ), status: 2 );
        $this->assertFalse( $entry->has_domain_events() );

        $entry->submit( new \DateTimeImmutable( '2026-01-15 10:00:00' ), fee: 20 );
        $this->assertSame( 20, $entry->get_fee() );
        $this->assertFalse( $entry->has_domain_events() );
    }

    public function test_submit_rejects_withdrawn_status(): void {
        $entry = new Tournament_Entry();
        $entry->set_id( 108 );
        $entry->set_tournament_id( 27 );
        $entry->set_player_id( 37 );

        $this->expectException( InvalidArgumentException::class );
        $this->expectExceptionMessage( 'Invalid tournament entry submission status 3.' );

        $entry->submit( new \DateTimeImmutable( '2026-01-15 10:00:00' ), status: 3 );
    }

    public function test_submit_rejects_unknown_status(): void {
        $entry = new Tournament_Entry();
        $entry->set_id( 109 );
        $entry->set_tournament_id( 27 );
        $entry->set_player_id( 37 );

        $this->expectException( InvalidArgumentException::class );
        $this->expectExceptionMessage( 'Invalid tournament entry submission status 99.' );

        $entry->submit( new \DateTimeImmutable( '2026-01-15 10:00:00' ), status: 99 );
    }

    public function test_resubmit_withdrawn_entry_resets_status_and_records_event(): void {
        $entry = Tournament_Entry::create( 28, 38, 0 );
        $entry->set_id( 105 );

        $entry->submit( new \DateTimeImmutable( '2026-01-15 10:00:00' ), fee: 15 );
        $entry->withdraw( new \DateTimeImmutable( '2026-01-15 10:00:00' ) );
        $this->assertTrue( $entry->is_withdrawn() );
        $entry->pull_domain_events(); // Clear events

        // Resubmit
        $entry->submit( new \DateTimeImmutable( '2026-01-15 10:00:00' ), club_id: 10 );
        $this->assertFalse( $entry->is_withdrawn() );
        $this->assertSame( 2, $entry->get_status() );
        $events = $entry->pull_domain_events();
        $this->assertCount( 1, $events );
        $this->assertInstanceOf( Tournament_Entry_Submitted_Event::class, $events[0] );

        // Resubmit withdrawn entry with explicit status 1
        $entry->withdraw( new \DateTimeImmutable( '2026-01-15 10:00:00' ) );
        $entry->pull_domain_events();
        $entry->submit( new \DateTimeImmutable( '2026-01-15 10:00:00' ), status: 1 );
        $this->assertSame( 1, $entry->get_status() );
        $this->assertCount( 1, $entry->pull_domain_events() );
    }

    public function test_submit_throws_exception_when_unpersisted_or_incomplete(): void {
        $entry = new Tournament_Entry();
        $entry->set_tournament_id( 20 );
        // Missing ID and player_id

        $this->expectException( DomainException::class );
        $this->expectExceptionMessage( 'Cannot submit an incomplete or unpersisted tournament entry without ID, tournament_id, and player_id.' );

        $entry->submit( new \DateTimeImmutable( '2026-01-15 10:00:00' ) );
    }

    public function test_withdraw_records_event_with_reason(): void {
        $entry = new Tournament_Entry();
        $entry->set_id( 205 );
        $entry->set_tournament_id( 10 );
        $entry->set_player_id( 88 );
        $entry->set_status( 2 );

        $entry->withdraw( new \DateTimeImmutable( '2026-01-15 10:00:00' ), 'Injured shoulder' );

        $this->assertSame( 3, $entry->get_status() );
        $this->assertTrue( $entry->is_withdrawn() );
        $this->assertTrue( $entry->has_domain_events() );

        $events = $entry->pull_domain_events();
        $this->assertCount( 1, $events );
        $this->assertFalse( $entry->has_domain_events() );

        $event = $events[0];
        $this->assertInstanceOf( Tournament_Entry_Withdrawn_Event::class, $event );
        $this->assertSame( 205, $event->entry_id );
        $this->assertSame( 10, $event->tournament_id );
        $this->assertSame( 88, $event->player_id );
        $this->assertSame( 'Injured shoulder', $event->reason );
    }

    public function test_withdraw_guards_against_duplicate_withdrawal(): void {
        $entry = new Tournament_Entry();
        $entry->set_id( 206 );
        $entry->set_tournament_id( 10 );
        $entry->set_player_id( 89 );
        $entry->set_status( 2 );

        $entry->withdraw( new \DateTimeImmutable( '2026-01-15 10:00:00' ), 'First withdrawal' );
        $this->assertCount( 1, $entry->pull_domain_events() );

        // Second withdrawal call should be a no-op
        $entry->withdraw( new \DateTimeImmutable( '2026-01-15 10:00:00' ), 'Duplicate call' );
        $this->assertFalse( $entry->has_domain_events() );
    }

    public function test_withdraw_throws_exception_when_unpersisted_or_incomplete(): void {
        $entry = new Tournament_Entry();
        $entry->set_tournament_id( 10 );
        $entry->set_player_id( 88 );
        // Missing ID

        $this->expectException( DomainException::class );
        $this->expectExceptionMessage( 'Cannot withdraw an incomplete or unpersisted tournament entry without ID, tournament_id, and player_id.' );

        $entry->withdraw( new \DateTimeImmutable( '2026-01-15 10:00:00' ) );
    }

    public function test_pull_domain_events_clears_buffer(): void {
        $entry = Tournament_Entry::create( 2, 3, 0 );
        $entry->set_id( 1 );

        $entry->submit( new \DateTimeImmutable( '2026-01-15 10:00:00' ) );
        $entry->withdraw( new \DateTimeImmutable( '2026-01-15 10:00:00' ), 'Changed mind' );

        $this->assertTrue( $entry->has_domain_events() );
        $events = $entry->pull_domain_events();
        $this->assertCount( 2, $events );
        $this->assertInstanceOf( Tournament_Entry_Submitted_Event::class, $events[0] );
        $this->assertInstanceOf( Tournament_Entry_Withdrawn_Event::class, $events[1] );

        $this->assertFalse( $entry->has_domain_events() );
        $this->assertEmpty( $entry->pull_domain_events() );
    }

    public function test_accept_transitions_status_to_confirmed_and_records_event(): void {
        $entry = new Tournament_Entry();
        $entry->set_id( 301 );
        $entry->set_tournament_id( 55 );
        $entry->set_player_id( 77 );
        $entry->set_status( Tournament_Entry::STATUS_PENDING );

        self::assertFalse( $entry->has_domain_events() );
        self::assertFalse( $entry->is_confirmed() );

        $result = $entry->accept( new \DateTimeImmutable( '2026-01-15 10:00:00' ) );

        self::assertSame( $entry, $result );
        self::assertTrue( $entry->is_confirmed() );
        self::assertSame( Tournament_Entry::STATUS_CONFIRMED, $entry->get_status() );
        self::assertTrue( $entry->has_domain_events() );

        $events = $entry->pull_domain_events();
        self::assertCount( 1, $events );
        self::assertFalse( $entry->has_domain_events() );

        $event = $events[0];
        self::assertInstanceOf( Tournament_Entry_Accepted_Event::class, $event );
        self::assertSame( 301, $event->entry_id );
        self::assertSame( 55, $event->tournament_id );
        self::assertSame( 77, $event->player_id );
        self::assertNull( $event->club_id );
    }

    public function test_accept_with_club_id_updates_club_and_records_in_event(): void {
        $entry = new Tournament_Entry();
        $entry->set_id( 302 );
        $entry->set_tournament_id( 55 );
        $entry->set_player_id( 78 );
        $entry->set_status( Tournament_Entry::STATUS_UNPAID );

        $entry->accept( new \DateTimeImmutable( '2026-01-15 10:00:00' ), club_id: 14 );

        self::assertSame( 14, $entry->get_club_id() );
        self::assertTrue( $entry->is_confirmed() );

        $events = $entry->pull_domain_events();
        self::assertCount( 1, $events );
        self::assertSame( 14, $events[0]->club_id );
    }

    public function test_confirm_is_alias_for_accept(): void {
        $entry = new Tournament_Entry();
        $entry->set_id( 303 );
        $entry->set_tournament_id( 55 );
        $entry->set_player_id( 79 );
        $entry->set_status( Tournament_Entry::STATUS_PENDING );

        $result = $entry->confirm( new \DateTimeImmutable( '2026-01-15 10:00:00' ), club_id: 22 );

        self::assertSame( $entry, $result );
        self::assertSame( 22, $entry->get_club_id() );
        self::assertTrue( $entry->is_confirmed() );

        $events = $entry->pull_domain_events();
        self::assertCount( 1, $events );
        self::assertInstanceOf( Tournament_Entry_Accepted_Event::class, $events[0] );
    }

    public function test_accept_is_idempotent_when_already_confirmed(): void {
        $entry = new Tournament_Entry();
        $entry->set_id( 304 );
        $entry->set_tournament_id( 55 );
        $entry->set_player_id( 80 );
        $entry->set_status( Tournament_Entry::STATUS_PENDING );

        $entry->accept( new \DateTimeImmutable( '2026-01-15 10:00:00' ), club_id: 15 );
        self::assertSame( 15, $entry->get_club_id() );
        self::assertTrue( $entry->has_domain_events() );
        $entry->pull_domain_events();

        // Second accept() with different club_id should be an idempotent no-op, not mutate club_id, and not record a second event
        $result = $entry->accept( new \DateTimeImmutable( '2026-01-15 10:00:00' ), club_id: 99 );
        self::assertSame( $entry, $result );
        self::assertSame( 15, $entry->get_club_id() );
        self::assertFalse( $entry->has_domain_events() );
        self::assertEmpty( $entry->pull_domain_events() );
    }

    public function test_accept_then_submit_preserves_pending_submission_and_records_submitted_event(): void {
        $entry = Tournament_Entry::create(
            tournament_id: 55,
            player_id: 83,
            status: Tournament_Entry::STATUS_PENDING,
            fee: '20.00',
            club_id: 4
        );
        $entry->set_id( 306 );

        // Accept first
        $entry->accept( new \DateTimeImmutable( '2026-01-15 10:00:00' ) );
        self::assertTrue( $entry->is_confirmed() );
        self::assertTrue( $entry->is_pending_submission() );

        $events = $entry->pull_domain_events();
        self::assertCount( 1, $events );
        self::assertInstanceOf( Tournament_Entry_Accepted_Event::class, $events[0] );

        // Submit afterwards: pending_submission must still be honoured and emit Tournament_Entry_Submitted_Event
        $entry->submit( new \DateTimeImmutable( '2026-01-15 10:00:00' ) );
        self::assertFalse( $entry->is_pending_submission() );

        $submit_events = $entry->pull_domain_events();
        self::assertCount( 1, $submit_events );
        self::assertInstanceOf( Tournament_Entry_Submitted_Event::class, $submit_events[0] );
        self::assertSame( 306, $submit_events[0]->entry_id );
        self::assertSame( 2000, $submit_events[0]->fee_cents );
    }

    public function test_submit_then_accept_records_both_events(): void {
        $entry = Tournament_Entry::create(
            tournament_id: 55,
            player_id: 84,
            status: Tournament_Entry::STATUS_PENDING,
            fee: '25.00'
        );
        $entry->set_id( 307 );

        $entry->submit( new \DateTimeImmutable( '2026-01-15 10:00:00' ) );
        $entry->accept( new \DateTimeImmutable( '2026-01-15 10:00:00' ), club_id: 12 );

        $events = $entry->pull_domain_events();
        self::assertCount( 2, $events );
        self::assertInstanceOf( Tournament_Entry_Submitted_Event::class, $events[0] );
        self::assertInstanceOf( Tournament_Entry_Accepted_Event::class, $events[1] );
        self::assertSame( 12, $events[1]->club_id );
    }

    public function test_accept_withdrawn_entry_transitions_back_to_confirmed(): void {
        $entry = new Tournament_Entry();
        $entry->set_id( 305 );
        $entry->set_tournament_id( 55 );
        $entry->set_player_id( 81 );
        $entry->set_status( Tournament_Entry::STATUS_WITHDRAWN );

        self::assertTrue( $entry->is_withdrawn() );

        $entry->accept( new \DateTimeImmutable( '2026-01-15 10:00:00' ) );

        self::assertFalse( $entry->is_withdrawn() );
        self::assertTrue( $entry->is_confirmed() );
        self::assertSame( Tournament_Entry::STATUS_CONFIRMED, $entry->get_status() );

        $events = $entry->pull_domain_events();
        self::assertCount( 1, $events );
        self::assertInstanceOf( Tournament_Entry_Accepted_Event::class, $events[0] );
    }

    public function test_accept_throws_when_unpersisted_or_incomplete(): void {
        $entry = new Tournament_Entry();
        $entry->set_tournament_id( 55 );
        $entry->set_player_id( 82 );
        // Missing ID

        $this->expectException( DomainException::class );
        $this->expectExceptionMessage( 'Cannot accept an incomplete or unpersisted tournament entry without ID, tournament_id, and player_id.' );

        $entry->accept( new \DateTimeImmutable( '2026-01-15 10:00:00' ) );
    }

    public function test_entry_created_confirmed_records_accepted_event_once_on_accept(): void {
        $entry = Tournament_Entry::create( 55, 81, Tournament_Entry::STATUS_CONFIRMED, null, 16 );
        $entry->set_id( 305 );

        $entry->submit( new \DateTimeImmutable( '2026-01-15 10:00:00' ) );
        $entry->accept( new \DateTimeImmutable( '2026-01-15 10:00:00' ), club_id: 16 );

        self::assertSame( Tournament_Entry::STATUS_CONFIRMED, $entry->get_status() );
        $events = $entry->pull_domain_events();
        self::assertCount( 2, $events );
        self::assertInstanceOf( Tournament_Entry_Submitted_Event::class, $events[0] );
        self::assertInstanceOf( Tournament_Entry_Accepted_Event::class, $events[1] );

        $entry->accept( new \DateTimeImmutable( '2026-01-15 10:00:00' ), club_id: 16 );
        self::assertFalse( $entry->has_domain_events(), 'A second accept() must not record another event' );
    }

    public function test_entry_created_pending_does_not_owe_an_accepted_event_when_already_confirmed_later(): void {
        $entry = Tournament_Entry::create( 55, 82, Tournament_Entry::STATUS_PENDING );
        $entry->set_id( 306 );

        $entry->accept( new \DateTimeImmutable( '2026-01-15 10:00:00' ) );
        self::assertCount( 1, $entry->pull_domain_events() );
        $entry->accept( new \DateTimeImmutable( '2026-01-15 10:00:00' ) );
        self::assertFalse( $entry->has_domain_events() );
    }

    public function test_get_player_id_vo(): void {
        $entry = new Tournament_Entry();
        self::assertNull( $entry->get_player_id_vo() );

        $entry->set_player_id( 88 );
        $player_id_vo = $entry->get_player_id_vo();
        self::assertNotNull( $player_id_vo );
        self::assertSame( 88, $player_id_vo->value() );
    }

    public function test_magic_call_forwards_whitelisted_getters_and_asymmetric_visibility_property_access(): void {
        $entry = new Tournament_Entry();
        $entry->set_id( 123 );
        $entry->set_tournament_id( 45 );
        $entry->set_player_id( 67 );
        $entry->set_status( Tournament_Entry::STATUS_CONFIRMED );
        $entry->set_fee( 30 );
        $entry->set_club_id( 89 );
        $club = (object) array( 'name' => 'Leigh Lawn' );
        $entry->set_club( $club );

        // Direct property read access via PHP 8.4 asymmetric visibility.
        self::assertSame( 123, $entry->id );
        self::assertSame( 45, $entry->tournament_id );
        self::assertSame( 67, $entry->player_id );
        self::assertSame( Tournament_Entry::STATUS_CONFIRMED, $entry->status );
        self::assertSame( 30, $entry->fee );
        self::assertInstanceOf( Money::class, $entry->fee_money );
        self::assertSame( 3000, $entry->fee_money->get_cents() );
        self::assertSame( 89, $entry->club_id );
        self::assertSame( $club, $entry->club );

        // Dynamic fallback via __call().
        self::assertSame( 123, $entry->get_id() );
        self::assertSame( 45, $entry->get_tournament_id() );
        self::assertSame( 67, $entry->get_player_id() );
        self::assertSame( Tournament_Entry::STATUS_CONFIRMED, $entry->get_status() );
        self::assertSame( 30, $entry->get_fee() );
        self::assertInstanceOf( Money::class, $entry->get_fee_money() );
        self::assertSame( 3000, $entry->get_fee_money()?->get_cents() );
        self::assertSame( 89, $entry->get_club_id() );
        self::assertSame( $club, $entry->get_club() );
    }

    public function test_magic_call_confirm_alias_forwards_to_accept(): void {
        $entry = Tournament_Entry::create( 10, 20, Tournament_Entry::STATUS_PENDING );
        $entry->set_id( 101 );

        self::assertFalse( $entry->is_confirmed() );
        $entry->confirm( new \DateTimeImmutable( '2026-01-15 10:00:00' ), 5 );

        self::assertTrue( $entry->is_confirmed() );
        self::assertSame( 5, $entry->club_id );
        self::assertTrue( $entry->has_domain_events() );
    }

    public function test_magic_call_rejects_non_whitelisted_getters(): void {
        $entry = new Tournament_Entry();

        $non_whitelisted = array(
            'get_domain_events',
            'get_pending_submission',
            'get_pending_acceptance',
            'get_nonexistent',
        );

        foreach ( $non_whitelisted as $method ) {
            try {
                $entry->$method();
                self::fail( sprintf( 'Expected BadMethodCallException for %s() was not thrown.', $method ) );
            } catch ( BadMethodCallException $e ) {
                self::assertSame(
                    sprintf( 'Call to undefined method %s::%s()', Tournament_Entry::class, $method ),
                    $e->getMessage()
                );
            }
        }
    }

    public function test_magic_call_rejects_unknown_instance_methods(): void {
        $entry = new Tournament_Entry();

        $this->expectException( BadMethodCallException::class );
        $this->expectExceptionMessage(
            sprintf( 'Call to undefined method %s::unknown_method()', Tournament_Entry::class )
        );

        $entry->unknown_method();
    }

    public function test_magic_call_preserves_uninitialized_typed_property_semantics(): void {
        $entry = new Tournament_Entry();

        try {
            $entry->get_tournament_id();
            self::fail( 'Expected Error for uninitialized tournament_id was not thrown.' );
        } catch ( Error $e ) {
            self::assertStringContainsString( 'must not be accessed before initialization', $e->getMessage() );
        }

        try {
            $entry->get_player_id();
            self::fail( 'Expected Error for uninitialized player_id was not thrown.' );
        } catch ( Error $e ) {
            self::assertStringContainsString( 'must not be accessed before initialization', $e->getMessage() );
        }

        try {
            $entry->get_status();
            self::fail( 'Expected Error for uninitialized status was not thrown.' );
        } catch ( Error $e ) {
            self::assertStringContainsString( 'must not be accessed before initialization', $e->getMessage() );
        }
    }

    public function test_magic_call_static_forwards_from_object_and_from_array(): void {
        $data = array(
            'id'            => 10,
            'tournament_id' => 20,
            'player_id'     => 30,
            'status'        => Tournament_Entry::STATUS_CONFIRMED,
            'fee'           => 15,
            'club_id'       => 4,
        );

        $from_array = Tournament_Entry::from_array( $data );
        self::assertInstanceOf( Tournament_Entry::class, $from_array );
        self::assertSame( 10, $from_array->id );
        self::assertSame( 20, $from_array->tournament_id );
        self::assertSame( 30, $from_array->player_id );
        self::assertSame( Tournament_Entry::STATUS_CONFIRMED, $from_array->status );
        self::assertSame( 15, $from_array->fee );
        self::assertSame( 4, $from_array->club_id );

        $from_object = Tournament_Entry::from_object( (object) $data );
        self::assertInstanceOf( Tournament_Entry::class, $from_object );
        self::assertSame( 10, $from_object->id );
        self::assertSame( 20, $from_object->tournament_id );
        self::assertSame( 30, $from_object->player_id );
        self::assertSame( Tournament_Entry::STATUS_CONFIRMED, $from_object->status );
        self::assertSame( 15, $from_object->fee );
        self::assertSame( 4, $from_object->club_id );
    }

    public function test_magic_call_static_rejects_unknown_static_methods(): void {
        $this->expectException( BadMethodCallException::class );
        $this->expectExceptionMessage(
            sprintf( 'Call to undefined static method %s::nonexistent_static()', Tournament_Entry::class )
        );

        Tournament_Entry::nonexistent_static();
    }

    public function test_reflection_method_count_and_method_inventory(): void {
        $reflection = new ReflectionClass( Tournament_Entry::class );
        $methods    = $reflection->getMethods();

        self::assertCount( 30, $methods, 'Total method count must be exactly 30.' );
        self::assertLessThan( 31, count( $methods ), 'Total method count must be strictly less than 31.' );

        $removed_methods = array(
            'get_id',
            'get_tournament_id',
            'get_player_id',
            'get_status',
            'get_fee',
            'get_fee_money',
            'get_club_id',
            'get_club',
            'confirm',
            'from_object',
            'from_array',
        );

        foreach ( $removed_methods as $method_name ) {
            self::assertFalse(
                $reflection->hasMethod( $method_name ),
                sprintf( 'Method %s should no longer exist explicitly on %s.', $method_name, Tournament_Entry::class )
            );
        }

        self::assertTrue( $reflection->hasMethod( '__call' ) );
        self::assertTrue( $reflection->hasMethod( '__callStatic' ) );
        self::assertTrue( $reflection->hasMethod( 'assert_persisted' ) );
    }

    public function test_create_and_submit_with_money_value_object_and_currency_guard(): void {
        $money = Money::from_cents( 2000, Currency::GBP );
        $entry = Tournament_Entry::create(
            tournament_id: 10,
            player_id: 20,
            status: Tournament_Entry::STATUS_PENDING,
            fee: $money,
            club_id: 5
        );

        self::assertSame( 20, $entry->fee );
        self::assertSame( $money, $entry->fee_money );

        // Non-GBP fee passed to create() must throw InvalidArgumentException via hydrate_fee() -> set_fee_money()
        $this->expectException( InvalidArgumentException::class );
        $this->expectExceptionMessage( 'Tournament entry fee currency must be GBP, got EUR.' );

        Tournament_Entry::create(
            tournament_id: 10,
            player_id: 20,
            status: Tournament_Entry::STATUS_PENDING,
            fee: Money::from_cents( 2000, Currency::EUR )
        );
    }

    public function test_submit_with_money_value_object_and_non_gbp_guard(): void {
        $entry = Tournament_Entry::create( 10, 20, Tournament_Entry::STATUS_PENDING );
        $entry->set_id( 99 );

        $money = Money::from_cents( 3500, Currency::GBP );
        $entry->submit( new \DateTimeImmutable( '2026-01-15 10:00:00' ), fee: $money );

        self::assertSame( 35, $entry->fee );
        self::assertSame( $money, $entry->fee_money );

        $this->expectException( InvalidArgumentException::class );
        $this->expectExceptionMessage( 'Tournament entry fee currency must be GBP, got EUR.' );

        $entry->submit( new \DateTimeImmutable( '2026-01-15 10:00:00' ), fee: Money::from_cents( 1000, Currency::EUR ) );
    }

    public function test_assert_persisted_guards_all_lifecycle_actions(): void {
        $actions = array(
            'accept'   => function ( Tournament_Entry $entry ) {
                $entry->accept( new \DateTimeImmutable( '2026-01-15 10:00:00' ) );
            },
            'withdraw' => function ( Tournament_Entry $entry ) {
                $entry->withdraw( new \DateTimeImmutable( '2026-01-15 10:00:00' ) );
            },
            'submit'   => function ( Tournament_Entry $entry ) {
                $entry->submit( new \DateTimeImmutable( '2026-01-15 10:00:00' ) );
            },
        );

        foreach ( $actions as $action => $callable ) {
            // Case 1: Missing ID
            $entry = new Tournament_Entry();
            $entry->set_tournament_id( 1 );
            $entry->set_player_id( 2 );

            try {
                $callable( $entry );
                self::fail( sprintf( 'Expected DomainException for %s without ID was not thrown.', $action ) );
            } catch ( DomainException $e ) {
                self::assertSame(
                    sprintf( 'Cannot %s an incomplete or unpersisted tournament entry without ID, tournament_id, and player_id.', $action ),
                    $e->getMessage()
                );
            }

            // Case 2: Missing tournament ID
            $entry = new Tournament_Entry();
            $entry->set_id( 10 );
            $entry->set_player_id( 2 );

            try {
                $callable( $entry );
                self::fail( sprintf( 'Expected DomainException for %s without tournament_id was not thrown.', $action ) );
            } catch ( DomainException $e ) {
                self::assertSame(
                    sprintf( 'Cannot %s an incomplete or unpersisted tournament entry without ID, tournament_id, and player_id.', $action ),
                    $e->getMessage()
                );
            }

            // Case 3: Missing player ID
            $entry = new Tournament_Entry();
            $entry->set_id( 10 );
            $entry->set_tournament_id( 1 );

            try {
                $callable( $entry );
                self::fail( sprintf( 'Expected DomainException for %s without player_id was not thrown.', $action ) );
            } catch ( DomainException $e ) {
                self::assertSame(
                    sprintf( 'Cannot %s an incomplete or unpersisted tournament entry without ID, tournament_id, and player_id.', $action ),
                    $e->getMessage()
                );
            }
        }
    }

    public function test_submit_resubmission_resolves_default_status_based_on_has_club(): void {
        // Resubmitting withdrawn entry with club resolves to STATUS_CONFIRMED
        $entry_with_club = Tournament_Entry::create( 10, 20, Tournament_Entry::STATUS_PENDING, club_id: 8 );
        $entry_with_club->set_id( 101 );
        $entry_with_club->submit( new \DateTimeImmutable( '2026-01-15 10:00:00' ) );
        $entry_with_club->withdraw( new \DateTimeImmutable( '2026-01-15 10:00:00' ) );
        $entry_with_club->pull_domain_events();

        self::assertTrue( $entry_with_club->is_withdrawn() );
        $entry_with_club->submit( new \DateTimeImmutable( '2026-01-15 10:00:00' ) ); // Resubmit without explicit status
        self::assertTrue( $entry_with_club->is_confirmed() );
        self::assertSame( Tournament_Entry::STATUS_CONFIRMED, $entry_with_club->status );

        $events_with_club = $entry_with_club->pull_domain_events();
        self::assertCount( 1, $events_with_club );
        self::assertInstanceOf( Tournament_Entry_Submitted_Event::class, $events_with_club[0] );
        self::assertSame( 101, $events_with_club[0]->entry_id );
        self::assertSame( 8, $events_with_club[0]->club_id );

        // Resubmitting withdrawn entry without club resolves to STATUS_PENDING
        $entry_without_club = Tournament_Entry::create( 10, 20, Tournament_Entry::STATUS_CONFIRMED );
        $entry_without_club->set_id( 102 );
        $entry_without_club->submit( new \DateTimeImmutable( '2026-01-15 10:00:00' ) );
        $entry_without_club->withdraw( new \DateTimeImmutable( '2026-01-15 10:00:00' ) );
        $entry_without_club->pull_domain_events();

        self::assertTrue( $entry_without_club->is_withdrawn() );
        $entry_without_club->submit( new \DateTimeImmutable( '2026-01-15 10:00:00' ) ); // Resubmit without explicit status
        self::assertTrue( $entry_without_club->is_pending() );
        self::assertSame( Tournament_Entry::STATUS_PENDING, $entry_without_club->status );

        $events_without_club = $entry_without_club->pull_domain_events();
        self::assertCount( 1, $events_without_club );
        self::assertInstanceOf( Tournament_Entry_Submitted_Event::class, $events_without_club[0] );
        self::assertSame( 102, $events_without_club[0]->entry_id );
        self::assertNull( $events_without_club[0]->club_id );
    }

    public function test_submit_resubmission_with_non_positive_club_id_defaults_to_pending_and_records_event(): void {
        // Non-positive club_id (e.g. -1 or 0) fails has_club() invariant and defaults to STATUS_PENDING on resubmission
        $entry = Tournament_Entry::create( 10, 20, Tournament_Entry::STATUS_PENDING, club_id: -1 );
        $entry->set_id( 103 );
        $entry->submit( new \DateTimeImmutable( '2026-01-15 10:00:00' ) );
        $entry->withdraw( new \DateTimeImmutable( '2026-01-15 10:00:00' ) );
        $entry->pull_domain_events();

        self::assertFalse( $entry->has_club() );
        self::assertTrue( $entry->is_withdrawn() );

        $entry->submit( new \DateTimeImmutable( '2026-01-15 10:00:00' ) );

        self::assertTrue( $entry->is_pending() );
        self::assertSame( Tournament_Entry::STATUS_PENDING, $entry->status );

        $events = $entry->pull_domain_events();
        self::assertCount( 1, $events );
        self::assertInstanceOf( Tournament_Entry_Submitted_Event::class, $events[0] );
        self::assertSame( 103, $events[0]->entry_id );
        self::assertSame( -1, $events[0]->club_id );
    }

    public function test_submit_accept_withdraw_put_given_time_on_events(): void {
        $t1    = new \DateTimeImmutable( '2031-02-03 04:05:06' );
        $t2    = new \DateTimeImmutable( '2031-03-04 05:06:07' );
        $t3    = new \DateTimeImmutable( '2031-04-05 06:07:08' );
        $entry = Tournament_Entry::create( 22, 33, 2 );
        $entry->set_id( 101 );

        $entry->submit( $t1, club_id: 15 );
        $events = $entry->pull_domain_events();
        $this->assertNotEmpty( $events );
        $this->assertSame( $t1, $events[0]->get_occurred_on() );

        $entry->accept( $t2 );
        foreach ( $entry->pull_domain_events() as $event ) {
            $this->assertSame( $t2, $event->get_occurred_on() );
        }

        $entry->withdraw( $t3 );
        $events = $entry->pull_domain_events();
        $this->assertNotEmpty( $events );
        $this->assertSame( $t3, $events[0]->get_occurred_on() );
    }
}
