<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Messages;

use PHPUnit\Framework\TestCase;
use Racketmanager\Infrastructure\Wordpress\Messages\Event_Type_Lookup;

require_once dirname( __DIR__, 4 ) . '/wp-stubs.php';

final class Event_Type_Lookup_Test extends TestCase {

    public function test_all_returns_all_localized_types(): void {
        $types = Event_Type_Lookup::all();

        $this->assertCount( 16, $types );
        $this->assertSame( 'Boys Singles', $types['BS'] );
        $this->assertSame( 'Girls Singles', $types['GS'] );
        $this->assertSame( 'Mixed Team Tennis', $types['XT'] );
        $this->assertSame( 'The League', $types['LD'] );
        $this->assertSame( 'Singles and Doubles', $types['SD'] );
    }

    public function test_label_returns_localized_label_or_unknown(): void {
        $this->assertSame( 'Mixed Team Tennis', Event_Type_Lookup::label( 'XT' ) );
        $this->assertSame( 'Unknown', Event_Type_Lookup::label( 'NONEXISTENT' ) );
    }

    public function test_event_types_include_team_tennis_labels(): void {
        $types = Event_Type_Lookup::all();

        $this->assertSame( 'Male Team Tennis', $types['MT'] );
        $this->assertSame( 'Female Team Tennis', $types['WT'] );
        $this->assertSame( 'Mixed Team Tennis', $types['XT'] );
        $this->assertSame( 'Open Team Tennis', $types['OT'] );
        $this->assertSame( 'Mixed Doubles', $types['XD'] );
        $this->assertSame( 'The League', $types['LD'] );
    }
}
