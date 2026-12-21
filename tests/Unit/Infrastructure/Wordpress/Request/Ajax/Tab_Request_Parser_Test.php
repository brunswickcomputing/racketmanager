<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Request\Ajax;

use PHPUnit\Framework\TestCase;
use Racketmanager\Infrastructure\Wordpress\Request\Ajax\Tab_Request_Parser;

final class Tab_Request_Parser_Test extends TestCase {
    public function test_valid_season_is_returned(): void {
        $this->assertSame( '2026', Tab_Request_Parser::season( array( 'season' => '2026' ) ) );
        $this->assertSame( 'Summer-2026', Tab_Request_Parser::season( array( 'season' => 'Summer-2026' ) ) );
    }

    public function test_manipulated_season_is_null(): void {
        $this->assertNull( Tab_Request_Parser::season( array( 'season' => '2026"><script>' ) ) );
        $this->assertNull( Tab_Request_Parser::season( array( 'season' => array( '2026' ) ) ) );
    }

    public function test_missing_or_empty_season_is_null(): void {
        $this->assertNull( Tab_Request_Parser::season( array() ) );
        $this->assertNull( Tab_Request_Parser::season( array( 'season' => '' ) ) );
    }
}
