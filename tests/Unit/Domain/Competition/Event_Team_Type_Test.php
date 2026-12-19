<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Domain\Competition;

use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Competition\Event_Team_Type;

final class Event_Team_Type_Test extends TestCase {
    public function test_ld_events_use_xd_teams(): void {
        self::assertSame( 'XD', Event_Team_Type::for_event( 'LD' ) );
        self::assertSame( 'MD', Event_Team_Type::for_event( 'MD' ) );
    }
}
