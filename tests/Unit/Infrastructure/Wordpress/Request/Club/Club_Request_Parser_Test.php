<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Request\Club;

use PHPUnit\Framework\TestCase;
use Racketmanager\Infrastructure\Wordpress\Request\Club\Club_Request_Parser;

require_once dirname( __DIR__, 5 ) . '/wp-stubs.php';

final class Club_Request_Parser_Test extends TestCase {
    public function test_update_club_missing_keys_are_null(): void {
        $cmd = Club_Request_Parser::update_club( [] );

        $this->assertNull( $cmd->club_id );
        $this->assertNull( $cmd->contact_no );
        $this->assertNull( $cmd->facilities );
        $this->assertNull( $cmd->founded );
        $this->assertNull( $cmd->website );
        $this->assertNull( $cmd->address );
        $this->assertNull( $cmd->match_secretary_id );
        $this->assertNull( $cmd->match_secretary_contact_no );
        $this->assertNull( $cmd->match_secretary_email );
    }

    public function test_update_club_unslashes_and_strips_tags(): void {
        $cmd = Club_Request_Parser::update_club( [
            'facilities' => '<b>Courts</b> \\& clubhouse',
            'address'    => "O\\'Brien Road",
        ] );

        $this->assertSame( 'Courts & clubhouse', $cmd->facilities );
        $this->assertSame( "O'Brien Road", $cmd->address );
    }

    public function test_club_players_remove_prefers_club_player_over_fallback_key(): void {
        $cmd = Club_Request_Parser::club_players_remove( [
            'club_player' => [ '1' ],
            'clubPlayer'  => [ '9' ],
        ], 5 );

        $this->assertSame( [ 1 ], $cmd->club_player_ids );
    }

    public function test_club_players_remove_missing_keys_returns_empty_list(): void {
        $cmd = Club_Request_Parser::club_players_remove( [], 7 );

        $this->assertSame( [], $cmd->club_player_ids );
        $this->assertSame( 7, $cmd->user_id );
    }

    public function test_set_club_role_missing_keys_are_null(): void {
        $cmd = Club_Request_Parser::set_club_role( [] );

        $this->assertNull( $cmd->club_id );
        $this->assertNull( $cmd->user_id );
        $this->assertNull( $cmd->club_role_id );
        $this->assertNull( $cmd->contact_no );
        $this->assertNull( $cmd->email );
    }

    public function test_get_club_defaults_and_hyphen_resolution(): void {
        $defaults = Club_Request_Parser::get_club( [], [] );
        $this->assertNull( $defaults->club_name );
        $this->assertSame( '', $defaults->template );

        $query = Club_Request_Parser::get_club( [ 'template' => 'list' ], [ 'club_name' => 'west-cliff-tennis' ] );
        $this->assertSame( 'west cliff tennis', $query->club_name );
        $this->assertSame( 'list', $query->template );
    }
}
