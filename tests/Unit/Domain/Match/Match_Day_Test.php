<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\Match;

use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Match\Match_Day;

final class Match_Day_Test extends TestCase {

    public function test_all_returns_all_seven_days_indexed_by_numeric_string(): void {
        $days = Match_Day::all();

        $this->assertCount( 7, $days );
        $this->assertSame(
            [
                '0' => 'Monday',
                '1' => 'Tuesday',
                '2' => 'Wednesday',
                '3' => 'Thursday',
                '4' => 'Friday',
                '5' => 'Saturday',
                '6' => 'Sunday',
            ],
            $days
        );
    }

    public function test_label_returns_correct_day_for_valid_numbers(): void {
        $this->assertSame( 'Monday', Match_Day::label( 0 ) );
        $this->assertSame( 'Monday', Match_Day::label( '0' ) );
        $this->assertSame( 'Tuesday', Match_Day::label( 1 ) );
        $this->assertSame( 'Wednesday', Match_Day::label( 2 ) );
        $this->assertSame( 'Thursday', Match_Day::label( 3 ) );
        $this->assertSame( 'Friday', Match_Day::label( 4 ) );
        $this->assertSame( 'Saturday', Match_Day::label( 5 ) );
        $this->assertSame( 'Sunday', Match_Day::label( 6 ) );
    }

    public function test_label_returns_unknown_for_invalid_or_null_inputs(): void {
        $this->assertSame( 'Unknown', Match_Day::label( null ) );
        $this->assertSame( 'Unknown', Match_Day::label( '' ) );
        $this->assertSame( 'Unknown', Match_Day::label( 7 ) );
        $this->assertSame( 'Unknown', Match_Day::label( -1 ) );
        $this->assertSame( 'Unknown', Match_Day::label( 'invalid' ) );
    }

    public function test_number_returns_correct_index_for_day_names(): void {
        $this->assertSame( 0, Match_Day::number( 'Monday' ) );
        $this->assertSame( 1, Match_Day::number( 'Tuesday' ) );
        $this->assertSame( 2, Match_Day::number( 'Wednesday' ) );
        $this->assertSame( 3, Match_Day::number( 'Thursday' ) );
        $this->assertSame( 4, Match_Day::number( 'Friday' ) );
        $this->assertSame( 5, Match_Day::number( 'Saturday' ) );
        $this->assertSame( 6, Match_Day::number( 'Sunday' ) );
    }

    public function test_number_strict_matching(): void {
        $this->assertSame( 0, Match_Day::number( 'tuesday' ) );
        $this->assertSame( 0, Match_Day::number( 'FRIDAY' ) );
    }

    public function test_number_returns_zero_for_unknown_days(): void {
        $this->assertSame( 0, Match_Day::number( 'Funday' ) );
        $this->assertSame( 0, Match_Day::number( '' ) );
    }
}
