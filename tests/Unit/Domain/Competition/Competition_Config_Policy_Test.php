<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\Competition;

use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Competition\Competition_Config_Policy;

final class Competition_Config_Policy_Test extends TestCase {

    public function test_valid_promotion_relegation_count(): void {
        $this->assertTrue( Competition_Config_Policy::is_valid_promotion_relegation_count( 2, 2 ) );
        $this->assertTrue( Competition_Config_Policy::is_valid_promotion_relegation_count( 1, 2 ) );
        $this->assertTrue( Competition_Config_Policy::is_valid_promotion_relegation_count( 3, null ) );
        $this->assertTrue( Competition_Config_Policy::is_valid_promotion_relegation_count( 3, 0 ) );
        $this->assertFalse( Competition_Config_Policy::is_valid_promotion_relegation_count( 3, 2 ) );
    }

    public function test_chronological_date_order(): void {
        $this->assertTrue( Competition_Config_Policy::is_chronological_date_order( '2026-06-01', '2026-05-01' ) );
        $this->assertFalse( Competition_Config_Policy::is_chronological_date_order( '2026-05-01', '2026-05-01' ) );
        $this->assertFalse( Competition_Config_Policy::is_chronological_date_order( '2026-04-01', '2026-05-01' ) );
    }

    public function test_valid_start_time_range(): void {
        $this->assertTrue( Competition_Config_Policy::is_valid_start_time_range( '18:00', '19:30' ) );
        $this->assertTrue( Competition_Config_Policy::is_valid_start_time_range( '18:00', '18:00' ) );
        $this->assertFalse( Competition_Config_Policy::is_valid_start_time_range( '19:30', '18:00' ) );
    }

    public function test_fee_lead_time_missing(): void {
        $this->assertTrue( Competition_Config_Policy::is_fee_lead_time_missing( null, '10.00', null ) );
        $this->assertTrue( Competition_Config_Policy::is_fee_lead_time_missing( '', null, '5.00' ) );
        $this->assertTrue( Competition_Config_Policy::is_fee_lead_time_missing( null, '10.00', '5.00' ) );
        $this->assertFalse( Competition_Config_Policy::is_fee_lead_time_missing( '14', '10.00', '5.00' ) );
        $this->assertFalse( Competition_Config_Policy::is_fee_lead_time_missing( null, null, null ) );
        $this->assertFalse( Competition_Config_Policy::is_fee_lead_time_missing( null, '', '' ) );
        $this->assertTrue( Competition_Config_Policy::is_fee_lead_time_missing( '0', '10', '5' ) );
        $this->assertTrue( Competition_Config_Policy::is_fee_lead_time_missing( '', '10.00', null ) );
        $this->assertFalse( Competition_Config_Policy::is_fee_lead_time_missing( null, '0', '0' ) );
        $this->assertFalse( Competition_Config_Policy::is_fee_lead_time_missing( '0', '0', '' ) );
    }

    public function test_event_name_unique(): void {
        $events = [
            (object) [ 'name' => 'Men\'s Singles' ],
            [ 'name' => 'Ladies Singles' ],
            'Mixed Doubles',
        ];

        $this->assertTrue( Competition_Config_Policy::is_event_name_unique( 'Men\'s Doubles', $events ) );
        $this->assertTrue( Competition_Config_Policy::is_event_name_unique( '', $events ) );
        $this->assertTrue( Competition_Config_Policy::is_event_name_unique( null, $events ) );
        $this->assertFalse( Competition_Config_Policy::is_event_name_unique( 'Men\'s Singles', $events ) );
        $this->assertFalse( Competition_Config_Policy::is_event_name_unique( 'Ladies Singles', $events ) );
        $this->assertFalse( Competition_Config_Policy::is_event_name_unique( 'Mixed Doubles', $events ) );
    }
}
