<?php
declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Infrastructure\Wordpress\Request\Player;

use PHPUnit\Framework\TestCase;
use Racketmanager\Infrastructure\Wordpress\Request\Player\Player_Request_Parser;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;

require_once dirname( __DIR__, 5 ) . '/wp-stubs.php';

final class Player_Request_Parser_Test extends TestCase {
    use Manages_Wordpress_Globals;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();
        $_GET     = [];
        $_POST    = [];
        $_REQUEST = [];
        unset( $GLOBALS['wp_query'] );
        $GLOBALS['query_vars'] = [];
    }

    protected function tearDown(): void {
        $this->restore_globals();
        parent::tearDown();
    }

    public function test_player_id_precedence_and_aliases(): void {
        $update = Player_Request_Parser::update_player(
            [
                'playerId' => '42',
                'id'       => '41',
                'firstname' => 'First',
                'first_name' => 'Ignored first',
                'surname' => 'Last',
                'last_name' => 'Ignored last',
                'contactno' => '01234',
                'telephone' => 'ignored',
                'year_of_birth' => '2001',
                'dob' => '1999',
                'club_Id' => '7',
                'club_id' => '8',
                'club' => '9',
                'locked' => '1',
            ]
        );

        $this->assertSame( 42, $update->player_id );
        $this->assertSame( 'First', $update->first_name );
        $this->assertSame( 'Last', $update->last_name );
        $this->assertSame( '01234', $update->telephone );
        $this->assertSame( 2001, $update->year_of_birth );
        $this->assertSame( 7, $update->club_id );
        $this->assertTrue( $update->locked );

        $fallback = Player_Request_Parser::update_player(
            [
                'id' => '41',
                'first_name' => 'Alternate first',
                'last_name' => 'Alternate last',
                'telephone' => '5678',
                'dob' => '1998',
                'club_id' => '10',
            ]
        );
        $this->assertSame( 41, $fallback->player_id );
        $this->assertSame( 'Alternate first', $fallback->first_name );
        $this->assertSame( 'Alternate last', $fallback->last_name );
        $this->assertSame( '5678', $fallback->telephone );
        $this->assertSame( 1998, $fallback->year_of_birth );
        $this->assertSame( 10, $fallback->club_id );

        $club_fallback = Player_Request_Parser::create_player( [ 'club' => '11' ] );
        $this->assertSame( 11, $club_fallback->club_id );
    }

    public function test_create_player_sanitizes_slashed_strings_and_converts_fields(): void {
        $command = Player_Request_Parser::create_player(
            [
                'firstname' => "  O\\'Neil <b>Player</b>  ",
                'surname' => '  Doe  ',
                'year_of_birth' => '2002',
                'locked' => 'yes',
                'club_Id' => '12',
            ]
        );

        $this->assertSame( "O'Neil Player", $command->first_name );
        $this->assertSame( 'Doe', $command->last_name );
        $this->assertSame( 2002, $command->year_of_birth );
        $this->assertTrue( $command->locked );
        $this->assertSame( 12, $command->club_id );

        $unlocked = Player_Request_Parser::create_player( [ 'locked' => '' ] );
        $this->assertFalse( $unlocked->locked );
        $this->assertNull( Player_Request_Parser::create_player( [] )->locked );
    }

    public function test_player_details_supports_aliases_and_normalizes_missing_or_blank_values(): void {
        $query = Player_Request_Parser::player_details(
            [
                'type' => '  <b>partner</b>  ',
                'name' => '  Jane Smith  ',
                'partnerGender' => 'F',
                'gender' => 'M',
                'club' => '5',
                'club_id' => '6',
            ]
        );

        $this->assertSame( 'partner', $query->type );
        $this->assertSame( 'Jane Smith', $query->name );
        $this->assertSame( 'F', $query->gender );
        $this->assertSame( 5, $query->club_id );

        $fallback = Player_Request_Parser::player_details( [ 'gender' => 'M', 'club_id' => '6' ] );
        $this->assertSame( 'M', $fallback->gender );
        $this->assertSame( 6, $fallback->club_id );

        $missing = Player_Request_Parser::player_details( [] );
        $this->assertNull( $missing->type );
        $this->assertNull( $missing->name );
        $this->assertNull( $missing->gender );
        $this->assertNull( $missing->club_id );

        $blank = Player_Request_Parser::player_details(
            [ 'type' => '', 'name' => '', 'partnerGender' => '', 'gender' => '', 'club' => '0', 'club_id' => '' ]
        );
        $this->assertNull( $blank->type );
        $this->assertNull( $blank->name );
        $this->assertNull( $blank->gender );
        $this->assertNull( $blank->club_id );
    }

    public function test_search_players_uses_search_string_then_name_and_handles_missing_or_blank_values(): void {
        $query = Player_Request_Parser::search_players(
            [ 'search_string' => "  <b>John</b>\\'s  ", 'name' => 'ignored' ]
        );
        $this->assertSame( "John's", $query->search_string );

        $fallback = Player_Request_Parser::search_players( [ 'search_string' => '', 'name' => '  Jane Smith  ' ] );
        $this->assertSame( 'Jane Smith', $fallback->search_string );

        $this->assertNull( Player_Request_Parser::search_players( [] )->search_string );
        $this->assertNull( Player_Request_Parser::search_players( [ 'search_string' => '', 'name' => '' ] )->search_string );
    }
}
