<?php
/**
 * Import action dispatcher unit tests
 *
 * @package RacketManager
 * @subpackage Tests/Unit/Services/Admin/Import
 */

declare( strict_types=1 );

namespace Racketmanager\Tests\Unit\Services\Admin\Import;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;
use Racketmanager\Domain\Competition\League;
use Racketmanager\Application\Admin\DTO\Admin_Message_Type;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Player\Player;
use Racketmanager\Domain\Shared\Exceptions\Invalid_Status_Exception;
use Racketmanager\Domain\Player\Exceptions\Player_Exists_Exception;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Team_Repository_Interface;
use Racketmanager\Services\Admin\Import\Import_Action_Dispatcher;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Services\Competition\League_Query_Service;
use Racketmanager\Services\Fixture_Service;
use Racketmanager\Services\Player_Service;
use Racketmanager\Services\Registration_Service;
use Racketmanager\Services\Standings\Standings_Service;
use Racketmanager\Services\Team_Service;
use Racketmanager\Tests\Helpers\League_Test_Factory;
use Racketmanager\Tests\Helpers\Manages_Wordpress_Globals;
use stdClass;

require_once __DIR__ . '/../../../../wp-stubs.php';

#[AllowMockObjectsWithoutExpectations]
final class Import_Action_Dispatcher_Test extends TestCase {
    use Manages_Wordpress_Globals;

    private Action_Guard_Interface $action_guard;
    private Fixture_Service $fixture_service;
    private Player_Service $player_service;
    private Registration_Service $registration_service;
    private League_Team_Repository_Interface $league_team_repository;
    private Standings_Service $standings_service;
    private League_Query_Service $league_query_service;
    private League_Repository_Interface $league_repository;
    private Team_Service $team_service;
    private Import_Action_Dispatcher $dispatcher;

    protected function setUp(): void {
        parent::setUp();
        $this->backup_globals();

        $this->action_guard         = $this->createMock( Action_Guard_Interface::class );
        $this->fixture_service      = $this->createMock( Fixture_Service::class );
        $this->player_service       = $this->createMock( Player_Service::class );
        $this->registration_service = $this->createMock( Registration_Service::class );
        $this->league_team_repository = $this->createMock( League_Team_Repository_Interface::class );
        $this->standings_service = $this->createMock( Standings_Service::class );
        $this->league_query_service = $this->createMock( League_Query_Service::class );
        $this->league_repository    = $this->createMock( League_Repository_Interface::class );

        $this->team_service = $this->createMock( Team_Service::class );
        $this->team_service->method( 'get_team_id' )->willReturn( 10 );

        $this->dispatcher = new Import_Action_Dispatcher(
            $this->action_guard,
            $this->fixture_service,
            $this->player_service,
            $this->registration_service,
            $this->league_team_repository,
            $this->standings_service,
            $this->league_query_service,
            $this->team_service,
            $this->league_repository,
        );

        $GLOBALS['wp_stubs_filesystem_method']     = 'direct';
        $GLOBALS['wp_stubs_wp_filesystem_return']  = true;
    }

    protected function tearDown(): void {
        $this->restore_globals();
        parent::tearDown();
    }

    public function test_unhandled_action_returns_empty_dto(): void {
        $result = $this->dispatcher->handle( array(), array() );

        $this->assertNull( $result->message );
        $this->assertNull( $result->message_type );
    }

    public function test_guard_denial_returns_error_dto(): void {
        $this->action_guard->expects( self::once() )
            ->method( 'assert_allowed' )
            ->with( 'racketmanager_nonce', 'racketmanager_import-datasets', 'import_leagues' )
            ->willThrowException( new Invalid_Status_Exception( 'Forbidden' ) );

        $result = $this->dispatcher->handle( array(), array( 'import' => '1' ) );

        $this->assertSame( 'Forbidden', $result->message );
        $this->assertSame( Admin_Message_Type::ERROR, $result->message_type );
    }

    public function test_missing_file_returns_error(): void {
        $this->action_guard->expects( self::once() )->method( 'assert_allowed' );

        $result = $this->dispatcher->handle( array(), array( 'import' => '1' ), array() );

        $this->assertSame( Admin_Message_Type::ERROR, $result->message_type );
        $this->assertSame( 'No file specified for upload', $result->message );
    }

    public function test_empty_file_returns_error(): void {
        $this->action_guard->expects( self::once() )->method( 'assert_allowed' );

        $files = array(
            'racketmanager_import' => array(
                'name' => 'test.csv',
                'size' => 0,
            ),
        );

        $result = $this->dispatcher->handle( array(), array( 'import' => '1' ), $files );

        $this->assertSame( Admin_Message_Type::ERROR, $result->message_type );
        $this->assertSame( 'Upload file is empty', $result->message );
    }

    public function test_non_direct_filesystem_returns_error(): void {
        $this->action_guard->expects( self::once() )->method( 'assert_allowed' );
        $GLOBALS['wp_stubs_filesystem_method'] = 'ftp';

        $files = array(
            'racketmanager_import' => array(
                'name' => 'test.csv',
                'size' => 100,
            ),
        );

        $result = $this->dispatcher->handle( array(), array( 'import' => '1' ), $files );

        $this->assertSame( Admin_Message_Type::ERROR, $result->message_type );
        $this->assertSame( 'Unable to access file', $result->message );
    }

    public function test_filesystem_copy_fails(): void {
        $this->action_guard->expects( self::once() )->method( 'assert_allowed' );

        $wp_filesystem_mock = new class() {
            public function copy( string $source, string $destination, bool $overwrite = true ): bool {
                return false;
            }
        };
        $GLOBALS['wp_filesystem'] = $wp_filesystem_mock; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

        $files = array(
            'racketmanager_import' => array(
                'name'     => 'test.csv',
                'tmp_name' => '/tmp/test.csv',
                'size'     => 100,
            ),
        );

        $result = $this->dispatcher->handle( array(), array( 'import' => '1' ), $files );

        $this->assertSame( Admin_Message_Type::ERROR, $result->message_type );
        $this->assertStringContainsString( 'could not be moved', $result->message );
    }

    public function test_import_players_does_not_mutate_global_post_and_calls_player_service(): void {
        $original_post = array( 'unrelated' => 'preserve_me' );
        $_POST         = $original_post;

        $contents = array(
            'First,Surname,Gender,BTM,Email,Contact,YOB',
            'Roger,Federer,M,12345,roger@tennis.test,07123456789,1981',
            'Rafael,Nadal,M,67890,rafa@tennis.test,07987654321,1986',
        );

        $player_mock = ( new \ReflectionClass( Player::class ) )->newInstanceWithoutConstructor();

        $this->player_service->expects( self::exactly( 2 ) )
            ->method( 'add_new_player' )
            ->willReturnCallback(
                function ( array $data ) use ( $player_mock ) {
                    $this->assertNotEmpty( $data['firstname'] );
                    $this->assertNotEmpty( $data['surname'] );
                    $this->assertNotEmpty( $data['email'] );
                    return $player_mock;
                }
            );

        $result = $this->dispatcher->import_players( $contents, ',' );

        $this->assertSame( Admin_Message_Type::SUCCESS, $result->message_type );
        $this->assertStringContainsString( '2 Players imported', $result->message );
        $this->assertSame( $original_post, $_POST, 'Global $_POST must not be mutated by player import' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
    }

    public function test_import_players_captures_validation_errors_and_exceptions(): void {
        $contents = array(
            'First,Surname,Gender,BTM,Email,Contact,YOB',
            'Bad,Player,M,111,bad@test,07000,1990',
            'Duplicate,Player,M,222,dup@test,07001,1990',
        );

        $this->player_service->expects( self::exactly( 2 ) )
            ->method( 'add_new_player' )
            ->willReturnOnConsecutiveCalls(
                self::throwException( new \Racketmanager\Domain\Shared\Validation_Failed_Exception( array( 'invalid_email' => 'Invalid email address' ) ) ),
                self::throwException( new Player_Exists_Exception( 'Player already exists' ) )
            );

        $result = $this->dispatcher->import_players( $contents, ',' );

        $this->assertSame( Admin_Message_Type::ERROR, $result->message_type );
        $this->assertStringContainsString( '0 Players imported', $result->message );
        $this->assertStringContainsString( 'Error with player 1 details', $result->message );
        $this->assertStringContainsString( 'Invalid email address', $result->message );
        $this->assertStringContainsString( 'Player already exists', $result->message );
    }

    public function test_import_club_players_does_not_mutate_global_post_and_calls_registration_service(): void {
        $original_post = array( 'unrelated' => 'preserve_me' );
        $_POST         = $original_post;

        $contents = array(
            'First,Surname,Gender,BTM,Email,Contact,YOB',
            'Novak,Djokovic,M,99999,novak@tennis.test,07000000000,1987',
        );

        $this->registration_service->expects( self::once() )
            ->method( 'register_player_to_club' )
            ->with(
                5,
                self::anything(),
                self::callback(
                    function ( array $data ) {
                        return 'Novak' === $data['firstname']
                        && 'Djokovic' === $data['surname']
                        && 'novak@tennis.test' === $data['email'];
                    }
                )
            )
            ->willReturn( 'Player added to club' );

        $result = $this->dispatcher->import_club_players( $contents, ',', 5 );

        $this->assertSame( Admin_Message_Type::SUCCESS, $result->message_type );
        $this->assertStringContainsString( '1 Club Players imported', $result->message );
        $this->assertSame( $original_post, $_POST, 'Global $_POST must not be mutated by club player import' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
    }

    public function test_import_club_players_reports_row_failures_without_aborting(): void {
        $contents = array(
            'First,Surname,Gender,BTM,Email,Contact,YOB',
            'Bad,Player,M,111,bad@test,07000,1990',
            'Gone,Player,M,222,gone@test,07001,1990',
            'Good,Player,M,333,good@test,07002,1990',
        );

        $this->registration_service->expects( self::exactly( 3 ) )
            ->method( 'register_player_to_club' )
            ->willReturnOnConsecutiveCalls(
                self::throwException( new \Racketmanager\Domain\Shared\Validation_Failed_Exception( array( 'email' => 'Bad email' ), null, 400, array( 'Bad email', 'Email taken' ) ) ),
                self::throwException( new \Racketmanager\Domain\Player\Exceptions\Registration_Not_Found_Exception( 'Registration not found to approve' ) ),
                'Player added to club'
            );

        $result = $this->dispatcher->import_club_players( $contents, ',', 5 );

        $this->assertStringContainsString( '1 Club Players imported', $result->message );
        $this->assertStringContainsString( 'Error with player 1 details', $result->message );
        $this->assertStringContainsString( 'Bad email', $result->message );
        $this->assertStringContainsString( 'Email taken', $result->message );
        $this->assertStringContainsString( 'Registration not found to approve', $result->message );
    }

    public function test_import_table_updates_league_team_records(): void {
        $mock_league = $this->createMock( League::class );
        League_Test_Factory::set_property( $mock_league, 'id', 10 );
        $this->standings_service->expects( self::once() )
            ->method( 'set_teams_rank' )
            ->with( $mock_league, '2026' );

        $this->league_repository->expects( self::once() )
            ->method( 'find_by_id' )
            ->with( 10 )
            ->willReturn( $mock_league );

        $this->league_query_service->expects( self::once() )
            ->method( 'add_team' )
            ->with( $mock_league, 10, '2026' )
            ->willReturn( 101 );

        $contents = array(
            'Team,Done,Won,Draw,Lost,Points2,Points,Add,SetsWon,SetsAllowed,GamesWon,GamesAllowed',
            'Team Alpha,5,4,0,1,8:2,12:3,0,16,4,120,40',
        );

        $this->league_team_repository->expects( $this->once() )
            ->method( 'update_stats' )
            ->with(
                101,
                5,
                4,
                0,
                1,
                12.0,
                3.0,
                8,
                2,
                0.0,
                array(
                    'sets_won'      => 16,
                    'sets_allowed'  => 4,
                    'games_won'     => 120,
                    'games_allowed' => 40,
                )
            )
            ->willReturn( true );

        $result = $this->dispatcher->import_table( $contents, ',', 10, '2026' );

        $this->assertSame( Admin_Message_Type::SUCCESS, $result->message_type );
        $this->assertStringContainsString( '1 Table Entries imported', $result->message );
    }

    public function test_full_filesystem_pipeline_with_mocked_wp_filesystem(): void {
        $this->action_guard->expects( self::once() )->method( 'assert_allowed' );

        $wp_filesystem_mock = new class() {
            public array $copied = array();
            public array $deleted = array();

            public function copy( string $source, string $destination, bool $overwrite = true ): bool {
                $this->copied[] = array( $source, $destination );
                return true;
            }

            public function get_contents_array( string $file ): array {
                return array(
                    "First\tSurname\tGender\tBTM\tEmail\tContact\tYOB",
                    "Stan\tWawrinka\tM\t44444\tstan@tennis.test\t07111\t1985",
                );
            }

            public function delete( string $file ): bool {
                $this->deleted[] = $file;
                return true;
            }
        };

        $GLOBALS['wp_filesystem'] = $wp_filesystem_mock; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

        $player_mock = ( new \ReflectionClass( Player::class ) )->newInstanceWithoutConstructor();
        $this->player_service->expects( self::once() )
            ->method( 'add_new_player' )
            ->willReturn( $player_mock );

        $files = array(
            'racketmanager_import' => array(
                'name'     => 'players.tab',
                'tmp_name' => '/tmp/php12345',
                'size'     => 120,
            ),
        );

        $post = array(
            'import'    => '1',
            'mode'      => 'players',
            'delimiter' => 'TAB',
        );

        $result = $this->dispatcher->handle( array(), $post, $files );

        $this->assertSame( Admin_Message_Type::SUCCESS, $result->message_type );
        $this->assertStringContainsString( '1 Players imported', $result->message );
        $this->assertCount( 1, $wp_filesystem_mock->copied );
        $this->assertCount( 1, $wp_filesystem_mock->deleted );
    }
}
