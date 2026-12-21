<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\Event;

use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Event\Event_Eligibility_Policy;
use Racketmanager\Domain\Event\Event_Eligibility_Result;
use stdClass;

final class Event_Eligibility_Policy_Test extends TestCase {

    public function test_male_cannot_enter_womens_or_girls_events(): void {
        $player = (object) [ 'gender' => 'M', 'year_of_birth' => 2000 ];

        $womens_event = (object) [ 'type' => 'WS', 'age_limit' => 'open', 'age_offset' => 0 ];
        $result_w     = Event_Eligibility_Policy::check( $player, $womens_event, 2026 );
        $this->assertFalse( $result_w->is_eligible() );
        $this->assertSame( Event_Eligibility_Result::REASON_GENDER_INVALID, $result_w->get_reason() );
        $this->assertFalse( $result_w->to_array()['eligible'] );
        $this->assertSame( Event_Eligibility_Result::REASON_GENDER_INVALID, $result_w->to_array()['reason'] );

        $girls_event = (object) [ 'type' => 'GS', 'age_limit' => 18, 'age_offset' => 0 ];
        $result_g    = Event_Eligibility_Policy::check( $player, $girls_event, 2026 );
        $this->assertFalse( $result_g->is_eligible() );
        $this->assertSame( Event_Eligibility_Result::REASON_GENDER_INVALID, $result_g->get_reason() );
    }

    public function test_female_cannot_enter_mens_or_boys_events(): void {
        $player = (object) [ 'gender' => 'F', 'year_of_birth' => 2000 ];

        $mens_event = (object) [ 'type' => 'MS', 'age_limit' => 'open', 'age_offset' => 0 ];
        $result_m   = Event_Eligibility_Policy::check( $player, $mens_event, 2026 );
        $this->assertFalse( $result_m->is_eligible() );
        $this->assertSame( Event_Eligibility_Result::REASON_GENDER_INVALID, $result_m->get_reason() );

        $boys_event = (object) [ 'type' => 'BS', 'age_limit' => 18, 'age_offset' => 0 ];
        $result_b   = Event_Eligibility_Policy::check( $player, $boys_event, 2026 );
        $this->assertFalse( $result_b->is_eligible() );
        $this->assertSame( Event_Eligibility_Result::REASON_GENDER_INVALID, $result_b->get_reason() );
    }

    public function test_invalid_gender_is_rejected(): void {
        $player = (object) [ 'gender' => 'X', 'year_of_birth' => 2000 ];
        $event  = (object) [ 'type' => 'MS', 'age_limit' => 'open', 'age_offset' => 0 ];

        $result = Event_Eligibility_Policy::check( $player, $event, 2026 );
        $this->assertFalse( $result->is_eligible() );
        $this->assertSame( Event_Eligibility_Result::REASON_GENDER_INVALID, $result->get_reason() );
    }

    public function test_open_event_without_age_limit_is_eligible(): void {
        $player = (object) [ 'gender' => 'M', 'year_of_birth' => null ];
        $event  = (object) [ 'type' => 'MS', 'age_limit' => 'open', 'age_offset' => 0 ];

        $result = Event_Eligibility_Policy::check( $player, $event, 2026 );
        $this->assertTrue( $result->is_eligible() );
        $this->assertSame( '', $result->get_reason() );
        $this->assertSame( [ 'eligible' => true, 'reason' => '' ], $result->to_array() );
    }

    public function test_missing_tournament_year_for_age_restricted_event(): void {
        $player = (object) [ 'gender' => 'M', 'year_of_birth' => 2000 ];
        $event  = (object) [ 'type' => 'MS', 'age_limit' => 35, 'age_offset' => 0 ];

        $result = Event_Eligibility_Policy::check( $player, $event, 0 );
        $this->assertFalse( $result->is_eligible() );
        $this->assertSame( Event_Eligibility_Result::REASON_MISSING_TOURNAMENT_YEAR, $result->get_reason() );
    }

    public function test_missing_player_year_of_birth_for_age_restricted_event(): void {
        $player = (object) [ 'gender' => 'M', 'year_of_birth' => 0 ];
        $event  = (object) [ 'type' => 'MS', 'age_limit' => 35, 'age_offset' => 0 ];

        $result = Event_Eligibility_Policy::check( $player, $event, 2026 );
        $this->assertFalse( $result->is_eligible() );
        $this->assertSame( Event_Eligibility_Result::REASON_NO_AGE_SPECIFIED, $result->get_reason() );
    }

    public function test_junior_event_age_boundary_checks(): void {
        $event = (object) [ 'type' => 'BS', 'age_limit' => 18, 'age_offset' => 0 ];

        // Age 18 in 2026 (born 2008) -> eligible
        $player_18 = (object) [ 'gender' => 'M', 'year_of_birth' => 2008 ];
        $this->assertTrue( Event_Eligibility_Policy::check( $player_18, $event, 2026 )->is_eligible() );

        // Age 19 in 2026 (born 2007) -> too old
        $player_19 = (object) [ 'gender' => 'M', 'year_of_birth' => 2007 ];
        $result_19 = Event_Eligibility_Policy::check( $player_19, $event, 2026 );
        $this->assertFalse( $result_19->is_eligible() );
        $this->assertSame( Event_Eligibility_Result::REASON_TOO_OLD, $result_19->get_reason() );
    }

    public function test_senior_event_age_boundary_and_female_offset(): void {
        $event = (object) [ 'type' => 'XD', 'age_limit' => 40, 'age_offset' => 5 ];

        // Male age 36 in 2026 (born 1990) -> offset does not apply to male, limit is 40 -> too young
        $male_36   = (object) [ 'gender' => 'M', 'year_of_birth' => 1990 ];
        $result_m  = Event_Eligibility_Policy::check( $male_36, $event, 2026 );
        $this->assertFalse( $result_m->is_eligible() );
        $this->assertSame( Event_Eligibility_Result::REASON_TOO_YOUNG, $result_m->get_reason() );

        // Female age 36 in 2026 (born 1990) -> offset 5 applies (40 - 5 = 35) -> eligible
        $female_36 = (object) [ 'gender' => 'F', 'year_of_birth' => 1990 ];
        $result_f  = Event_Eligibility_Policy::check( $female_36, $event, 2026 );
        $this->assertTrue( $result_f->is_eligible() );

        // Female age 34 in 2026 (born 1992) -> under 35 -> too young
        $female_34  = (object) [ 'gender' => 'F', 'year_of_birth' => 1992 ];
        $result_f34 = Event_Eligibility_Policy::check( $female_34, $event, 2026 );
        $this->assertFalse( $result_f34->is_eligible() );
        $this->assertSame( Event_Eligibility_Result::REASON_TOO_YOUNG, $result_f34->get_reason() );
    }

    public function test_mixed_and_open_gender_events_accept_either_gender(): void {
        foreach ( [ 'XD', 'OS' ] as $type ) {
            $event = (object) [ 'type' => $type, 'age_limit' => 'open', 'age_offset' => 0 ];
            foreach ( [ 'M', 'F' ] as $gender ) {
                $player = (object) [ 'gender' => $gender, 'year_of_birth' => 2000 ];
                $this->assertTrue( Event_Eligibility_Policy::check( $player, $event, 2026 )->is_eligible(), $type . ' ' . $gender );
            }
        }
    }

    public function test_supports_objects_with_getter_methods(): void {
        $player = new class() {
            public function get_gender(): string {
                return 'M';
            }
            public function get_year_of_birth(): int {
                return 1980;
            }
        };

        $event = new class() {
            public function get_type(): string {
                return 'MS';
            }
            public ?int $age_limit = 40;
            public int $age_offset = 0;
        };

        $result = Event_Eligibility_Policy::check( $player, $event, 2026 );
        $this->assertTrue( $result->is_eligible() );
    }
}
