<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Messages;

use PHPUnit\Framework\TestCase;
use Racketmanager\Infrastructure\Wordpress\Messages\Message_Status_Lookup;

final class Message_Status_Lookup_Test extends TestCase {

    public function test_all_returns_read_and_unread_mappings(): void {
        $all = Message_Status_Lookup::all();

        $this->assertArrayHasKey( 0, $all );
        $this->assertArrayHasKey( 1, $all );
        $this->assertSame( 'read', $all[0] );
        $this->assertSame( 'unread', $all[1] );
    }

    public function test_label_returns_expected_strings(): void {
        $this->assertSame( 'read', Message_Status_Lookup::label( 0 ) );
        $this->assertSame( 'read', Message_Status_Lookup::label( '0' ) );
        $this->assertSame( 'unread', Message_Status_Lookup::label( 1 ) );
        $this->assertSame( 'unread', Message_Status_Lookup::label( '1' ) );
        $this->assertSame( 'Unknown', Message_Status_Lookup::label( 99 ) );
    }
}
