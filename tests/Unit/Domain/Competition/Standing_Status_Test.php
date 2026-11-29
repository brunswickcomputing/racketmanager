<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\Competition;

use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Competition\Standing_Status;

final class Standing_Status_Test extends TestCase {

    public function test_all_contains_expected_statuses(): void {
        $statuses = Standing_Status::all();

        $this->assertArrayHasKey( 'C', $statuses );
        $this->assertArrayHasKey( 'P1', $statuses );
        $this->assertArrayHasKey( 'W1', $statuses );
        $this->assertArrayHasKey( 'RB', $statuses );
        $this->assertArrayHasKey( 'W', $statuses );
        $this->assertArrayHasKey( '+', $statuses );
        $this->assertArrayHasKey( '-', $statuses );
        $this->assertArrayHasKey( '=', $statuses );

        $this->assertSame( 'Champions', $statuses['C'] );
        $this->assertSame( 'Withdrawn', $statuses['W'] );
        $this->assertSame( 'Move up', $statuses['+'] );
        $this->assertSame( 'Move down', $statuses['-'] );
        $this->assertSame( 'No movement', $statuses['='] );
    }

    public function test_label_returns_correct_description_or_unknown(): void {
        $this->assertSame( 'Champions', Standing_Status::label( 'C' ) );
        $this->assertSame( 'Promoted in first place', Standing_Status::label( 'P1' ) );
        $this->assertSame( 'Withdrawn', Standing_Status::label( 'W' ) );
        $this->assertSame( 'Move up', Standing_Status::label( '+' ) );
        $this->assertSame( 'Unknown', Standing_Status::label( 'NONEXISTENT' ) );
        $this->assertSame( 'Unknown', Standing_Status::label( null ) );
        $this->assertSame( 'Unknown', Standing_Status::label( '' ) );
    }

    public function test_icon_returns_expected_icon_name(): void {
        $this->assertSame( 'arrow-up', Standing_Status::icon( '+' ) );
        $this->assertSame( 'arrow-down', Standing_Status::icon( '-' ) );
        $this->assertSame( 'dot', Standing_Status::icon( '=' ) );
        $this->assertSame( '', Standing_Status::icon( 'C' ) );
        $this->assertSame( '', Standing_Status::icon( 'W' ) );
        $this->assertSame( '', Standing_Status::icon( null ) );
        $this->assertSame( '', Standing_Status::icon( '' ) );
    }

    public function test_is_withdrawn(): void {
        $this->assertTrue( Standing_Status::is_withdrawn( 'W' ) );
        $this->assertFalse( Standing_Status::is_withdrawn( 'C' ) );
        $this->assertFalse( Standing_Status::is_withdrawn( '+' ) );
        $this->assertFalse( Standing_Status::is_withdrawn( null ) );
        $this->assertFalse( Standing_Status::is_withdrawn( '' ) );
    }
}
