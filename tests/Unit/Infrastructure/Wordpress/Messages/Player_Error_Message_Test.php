<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Messages;

use PHPUnit\Framework\TestCase;
use Racketmanager\Application\Player\Player_Error;
use Racketmanager\Infrastructure\Wordpress\Messages\Player_Error_Message;
use Racketmanager\Tests\Unit\Support\Asserts_Error_Mapping;

final class Player_Error_Message_Test extends TestCase {
    use Asserts_Error_Mapping;

    public function test_every_case_maps_to_text(): void {
        $this->assert_total_mapping(
            Player_Error::class,
            static fn( Player_Error $e ): string => Player_Error_Message::message_for( $e, array( 'name' => 'Ann' ) )
        );
    }

    public function test_exact_text(): void {
        $this->assertSame( 'First name is required', Player_Error_Message::message( 'player_first_name_required' ) );
        $this->assertSame( 'Email address already used by Ann Lee', Player_Error_Message::message( 'player_email_already_used', array( 'name' => 'Ann Lee' ) ) );
        $this->assertSame( 'LTA Tennis Number already used by Ann Lee', Player_Error_Message::message( 'player_lta_number_already_used', array( 'name' => 'Ann Lee' ) ) );
        $this->assertSame( 'Search string not supplied', Player_Error_Message::message( 'player_search_string_not_supplied' ) );
        $this->assertSame( 'unknown', Player_Error_Message::message( 'unknown' ) );
    }
}
