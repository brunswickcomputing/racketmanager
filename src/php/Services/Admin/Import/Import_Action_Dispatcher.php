<?php
/**
 * Import action dispatcher
 *
 * @package RacketManager
 * @subpackage Services/Admin/Import
 */

declare( strict_types=1 );

namespace Racketmanager\Services\Admin\Import;

use LogicException;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Application\Admin\Ports\Import_Action_Dispatcher_Interface;
use Racketmanager\Application\Admin\DTO\Action_Result_DTO;
use Racketmanager\Application\Admin\DTO\Admin_Message_Type;
use Racketmanager\Domain\Fixture\Fixture_Factory;
use Racketmanager\Exceptions\Club_Not_Found_Exception;
use Racketmanager\Exceptions\Duplicate_BTM_Exception;
use Racketmanager\Exceptions\Duplicate_Email_Exception;
use Racketmanager\Exceptions\Invalid_Status_Exception;
use Racketmanager\Exceptions\Player_Already_Registered_Exception;
use Racketmanager\Exceptions\Player_Exists_Exception;
use Racketmanager\Exceptions\Registration_Not_Found_Exception;
use Racketmanager\Infrastructure\Wordpress\Upload_Path;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Team_Repository_Interface;
use Racketmanager\Services\Competition\League_Query_Service;
use Racketmanager\Services\Fixture_Service;
use Racketmanager\Services\Player_Service;
use Racketmanager\Services\Registration_Service;
use Racketmanager\Services\Standings\Standings_Service;
use Racketmanager\Services\Team_Service;
use stdClass;

/**
 * Handles CSV datasets import operations for leagues, fixtures, players, and club player registrations.
 */
final readonly class Import_Action_Dispatcher implements Import_Action_Dispatcher_Interface {

    /**
     * Initialises the service with required guards, services, repositories, and query dependencies.
     *
     * @param Action_Guard_Interface           $action_guard Action guard used to validate permitted operations.
     * @param Fixture_Service                  $fixture_service Service used to manage fixture-related operations.
     * @param Player_Service                   $player_service Service used to manage player-related operations.
     * @param Registration_Service             $registration_service Service used to manage registration-related operations.
     * @param League_Team_Repository_Interface $league_team_repository Repository used to access league team data.
     * @param Standings_Service                $standings_service Service used to manage standings-related operations.
     * @param League_Query_Service             $league_query_service Service used to query league-related data.
     * @param Team_Service                     $team_service Service used to manage team-related operations.
     * @param League_Repository_Interface|null $league_repository Optional repository used to access league data.
     *
     * @return void
     */
    public function __construct(
        private Action_Guard_Interface $action_guard,
        private Fixture_Service $fixture_service,
        private Player_Service $player_service,
        private Registration_Service $registration_service,
        private League_Team_Repository_Interface $league_team_repository,
        private Standings_Service $standings_service,
        private League_Query_Service $league_query_service,
        private Team_Service $team_service,
        private ?League_Repository_Interface $league_repository = null,
    ) {
    }

    /**
     * Finds a league by its identifier when a valid league ID is provided.
     *
     * @param int $league_id League identifier used to resolve the league.
     *
     * @return object|null League object when found, or null when the league ID is invalid or no league exists.
     *
     * @throws LogicException When no league repository is available to resolve the league.
     */
    private function find_league( int $league_id ): ?object {
        if ( $league_id <= 0 ) {
            return null;
        }
        if ( null === $this->league_repository ) {
            throw new LogicException( 'Import_Action_Dispatcher requires a League_Repository_Interface to resolve a league by id.' );
        }

        return $this->league_repository->find_by_id( $league_id );
    }

    /**
     * Handles an import action request by validating the submitted action, checking permissions, resolving request data, and delegating the import process.
     *
     * @param array      $query Query parameters supplied with the request.
     * @param array      $post Posted form data used to determine whether an import was requested and to resolve import options.
     * @param array|null $files Uploaded file data containing the import file payload.
     *
     * @return Action_Result_DTO Result of the import action, including any status message generated during validation or import processing.
     */
    public function handle( array $query, array $post, ?array $files = null ): Action_Result_DTO {
        if ( ! isset( $post['import'] ) ) {
            return new Action_Result_DTO();
        }

        try {
            $this->action_guard->assert_allowed( 'racketmanager_nonce', 'racketmanager_import-datasets', 'import_leagues' );
        } catch ( Invalid_Status_Exception $e ) {
            return new Action_Result_DTO(
                message: $e->getMessage(),
                message_type: Admin_Message_Type::ERROR,
            );
        }

        $league_id = isset( $post['league_id'] ) ? intval( $post['league_id'] ) : null;
        $season    = isset( $post['season'] ) ? sanitize_text_field( wp_unslash( strval( $post['season'] ) ) ) : null;
        $club      = isset( $post['club'] ) ? intval( $post['club'] ) : 0;
        $delimiter = isset( $post['delimiter'] ) ? strval( $post['delimiter'] ) : 'TAB';
        $mode      = isset( $post['mode'] ) ? sanitize_text_field( wp_unslash( strval( $post['mode'] ) ) ) : '';

        $resolved_files = $files['racketmanager_import'] ?? [];
        if ( ! is_array( $resolved_files ) ) {
            $resolved_files = array();
        }

        return $this->import( $resolved_files, $delimiter, $mode, $league_id, $season, $club );
    }

    /**
     * Imports uploaded data from a delimited file according to the selected import mode.
     *
     * @param array       $file Uploaded file data containing name, size, and temporary file path information.
     * @param string      $delimiter Delimiter used to parse the uploaded file contents.
     * @param string      $mode Import mode that determines the type of data to process.
     * @param int|null    $league_id Optional league identifier used for league-specific imports.
     * @param string|null $season Optional season value used for league-specific imports.
     * @param int         $club Club identifier used when importing club player data.
     *
     * @return Action_Result_DTO Result of the import operation, including status message and message type.
     */
    private function import( array $file, string $delimiter, string $mode, ?int $league_id, ?string $season, int $club = 0 ): Action_Result_DTO {
        if ( empty( $file['name'] ) ) {
            return new Action_Result_DTO(
                message: __( 'No file specified for upload', 'racketmanager' ),
                message_type: Admin_Message_Type::ERROR,
            );
        }

        if ( ! isset( $file['size'] ) || 0 === intval( $file['size'] ) ) {
            return new Action_Result_DTO(
                message: __( 'Upload file is empty', 'racketmanager' ),
                message_type: Admin_Message_Type::ERROR,
            );
        }

        $access_type = function_exists( 'get_filesystem_method' ) ? get_filesystem_method() : 'direct';
        if ( 'direct' !== $access_type ) {
            return new Action_Result_DTO(
                message: __( 'Unable to access file', 'racketmanager' ),
                message_type: Admin_Message_Type::ERROR,
            );
        }

        $credentials = function_exists( 'request_filesystem_credentials' )
            ? request_filesystem_credentials( site_url() . '/wp-admin/', '', false, false, array() )
            : true;

        if ( function_exists( 'WP_Filesystem' ) && ! WP_Filesystem( $credentials ) ) {
            return new Action_Result_DTO(
                message: __( 'Unable to access file system', 'racketmanager' ),
                message_type: Admin_Message_Type::ERROR,
            );
        }

        global $wp_filesystem;
        if ( ! $wp_filesystem ) {
            return new Action_Result_DTO(
                message: __( 'Unable to access file system', 'racketmanager' ),
                message_type: Admin_Message_Type::ERROR,
            );
        }

        $new_file = Upload_Path::get_file_path( strval( $file['name'] ) );
        if ( ! $wp_filesystem->copy( strval( $file['tmp_name'] ?? '' ), $new_file, true ) ) {
            return new Action_Result_DTO(
                // Translators: %s is the path to the upload directory.
                message: sprintf( __( 'The uploaded file could not be moved to %s.', 'racketmanager' ), ABSPATH . 'wp-content/uploads' ),
                message_type: Admin_Message_Type::ERROR,
            );
        }

        try {
            $contents = $wp_filesystem->get_contents_array( $new_file );
            if ( ! $contents ) {
                return new Action_Result_DTO(
                    message: __( 'Unable to read file contents', 'racketmanager' ),
                    message_type: Admin_Message_Type::ERROR,
                );
            }

            if ( empty( $delimiter ) ) {
                return new Action_Result_DTO(
                    message: __( 'Delimiter not specified', 'racketmanager' ),
                    message_type: Admin_Message_Type::ERROR,
                );
            }

            if ( 'TAB' === $delimiter ) {
                $delimiter = "\t"; // correct tabular delimiter.
            }

            return match ( $mode ) {
                'table'       => $this->import_table( $contents, $delimiter, (int) $league_id, strval( $season ) ),
                'fixtures'    => $this->import_fixtures( $contents, $delimiter, (int) $league_id, strval( $season ) ),
                'clubplayers' => $this->import_club_players( $contents, $delimiter, $club ),
                'players'     => $this->import_players( $contents, $delimiter ),
                default       => new Action_Result_DTO(
                    message: __( 'Type of data to upload not selected', 'racketmanager' ),
                    message_type: Admin_Message_Type::ERROR,
                ),
            };
        } finally {
            $wp_filesystem->delete( $new_file );
        }
    }

    /**
     * Imports league table entries from delimited row contents for the specified league and season.
     *
     * @param array  $contents Delimited table rows to import, with the first row treated as a header.
     * @param string $delimiter Delimiter used to split each row into fields.
     * @param int    $league_id Identifier of the league to import table entries into.
     * @param string $season Season associated with the imported table entries.
     *
     * @return Action_Result_DTO Result containing the import status message and message type.
     */
    public function import_table( array $contents, string $delimiter, int $league_id, string $season ): Action_Result_DTO {
        $league = $this->find_league( $league_id );
        if ( ! $league ) {
            return new Action_Result_DTO(
                message: __( 'League not found', 'racketmanager' ),
                message_type: Admin_Message_Type::ERROR,
            );
        }

        $i = 0;
        $x = 0;
        foreach ( $contents as $record ) {
            $line = explode( $delimiter, $record );
            // ignore header and empty lines.
            if ( $i > 0 && count( $line ) > 1 ) {
                $team    = $line[0];
                $team_id = $this->get_team_id( $team );
                if ( ! empty( $team_id ) ) {
                    $table_id = $this->league_query_service->add_team( $league, $team_id, $season );
                    if ( $table_id ) {
                        $points_2 = array( 0, 0 );
                        if ( isset( $line[5] ) ) {
                            $points_2 = str_contains( $line[5], ':' ) ? explode( ':', $line[5] ) : array( $line[5], 0 );
                        }
                        $points = array( 0, 0 );
                        if ( isset( $line[6] ) ) {
                            $points = str_contains( $line[6], ':' ) ? explode( ':', $line[6] ) : array( $line[6], 0 );
                        }
                        $custom = array(
                            'sets_won'      => intval( $line[8] ?? 0 ),
                            'sets_allowed'  => intval( $line[9] ?? 0 ),
                            'games_won'     => intval( $line[10] ?? 0 ),
                            'games_allowed' => intval( $line[11] ?? 0 ),
                        );
                        $this->league_team_repository->update_stats(
                            (int) $table_id,
                            (int) ( $line[1] ?? 0 ),
                            (int) ( $line[2] ?? 0 ),
                            (int) ( $line[3] ?? 0 ),
                            (int) ( $line[4] ?? 0 ),
                            floatval( $points[0] ),
                            floatval( $points[1] ),
                            intval( $points_2[0] ),
                            intval( $points_2[1] ),
                            floatval( $line[7] ?? 0 ),
                            $custom
                        );
                        ++$x;
                    }
                }
            }
            ++$i;
        }

        if ( ! empty( $i ) ) {
            $this->standings_service->set_teams_rank( $league, $season );
        }

        /* translators: %d: number of table entries imported */
        return new Action_Result_DTO(
            // Translators: %d is the number of table entries imported.
            message: sprintf( __( '%d Table Entries imported', 'racketmanager' ), $x ),
            message_type: Admin_Message_Type::SUCCESS,
        );
    }

    /**
     * Imports fixture records from delimited content for the specified league and season.
     *
     * @param array  $contents Delimited fixture records, including a header row.
     * @param string $delimiter Delimiter used to split each fixture record.
     * @param int    $league_id Identifier of the league to import fixtures into.
     * @param string $season Season value to assign to imported fixtures.
     *
     * @return Action_Result_DTO Result containing the import status message and message type.
     */
    public function import_fixtures( array $contents, string $delimiter, int $league_id, string $season ): Action_Result_DTO {
        $league = $this->find_league( $league_id );
        if ( ! $league ) {
            return new Action_Result_DTO(
                message: __( 'League not found', 'racketmanager' ),
                message_type: Admin_Message_Type::ERROR,
            );
        }

        $i = 0;
        $x = 0;
        foreach ( $contents as $record ) {
            $line = explode( $delimiter, $record );
            // ignore header and empty lines.
            if ( $i > 0 && count( $line ) > 1 ) {
                $match_data            = new stdClass();
                $match_data->league_id = $league->id;
                $date                  = ( ! empty( $line[6] ) ) ? $line[0] . ' ' . $line[6] : $line[0] . ' 00:00';
                $match_data->match_day = $line[1] ?? '';
                $match_data->date      = trim( $date );
                $match_data->season    = $season;
                $match_data->home_team = $this->get_team_id( $line[2] ?? '' );
                $match_data->away_team = $this->get_team_id( $line[3] ?? '' );
                if ( ! empty( $match_data->home_team ) && ! empty( $match_data->away_team ) ) {
                    $match_data->location = $line[4] ?? '';
                    $match_data->group    = $line[5] ?? '';
                    $fixture              = Fixture_Factory::from_object( $match_data );
                    $fixture              = $this->fixture_service->create_fixture( $fixture, $league );
                    if ( ! empty( $fixture->get_id() ) ) {
                        ++$x;
                    }
                }
            }
            ++$i;
        }

        /* translators: %d: number of fixtures imported */
        return new Action_Result_DTO(
            // Translators: %d is the number of fixtures imported.
            message: sprintf( __( '%d Fixtures imported', 'racketmanager' ), $x ),
            message_type: Admin_Message_Type::SUCCESS,
        );
    }

    /**
     * Imports player records from delimited content, skipping the header row and collecting any row-level errors.
     *
     * @param array  $contents Lines of delimited player data to import.
     * @param string $delimiter Delimiter used to split each content line into player fields.
     *
     * @return Action_Result_DTO Result containing the import summary message and message type.
     */
    public function import_players( array $contents, string $delimiter ): Action_Result_DTO {
        $error_messages = array();
        $i              = 0;
        $x              = 0;
        foreach ( $contents as $record ) {
            $line = explode( $delimiter, $record );
            // ignore header and empty lines.
            if ( $i > 0 && count( $line ) > 1 ) {
                $player_data = $this->parse_player_row( $line );
                try {
                    $player = $this->player_service->add_new_player( $player_data );
                    if ( is_wp_error( $player ) ) {
                        $player_errors = $player->get_error_messages();
                        /* translators: %d: player line with error */
                        $message = sprintf( __( 'Error with player %d details', 'racketmanager' ), $i );
                        foreach ( $player_errors as $error_message ) {
                            $message .= '<br>' . $error_message;
                        }
                        $error_messages[] = $message;
                    } else {
                        ++$x;
                    }
                } catch ( Player_Exists_Exception | Duplicate_Email_Exception | Duplicate_BTM_Exception $e ) {
                    $error_messages[] = $e->getMessage();
                }
            }
            ++$i;
        }

        /* translators: %d: number of players imported */
        $message = sprintf( __( '%d Players imported', 'racketmanager' ), $x );
        foreach ( $error_messages as $error_message ) {
            $message .= '<br>' . $error_message;
        }

        $type = ( 0 === $x && ! empty( $error_messages ) )
            ? Admin_Message_Type::ERROR
            : ( ! empty( $error_messages ) ? Admin_Message_Type::WARNING : Admin_Message_Type::SUCCESS );

        return new Action_Result_DTO(
            message: $message,
            message_type: $type,
        );
    }

    /**
     * Imports club players from delimited row contents and returns the import result.
     *
     * @param array  $contents Delimited file rows to process, with the first row treated as a header.
     * @param string $delimiter Delimiter used to split each row into player fields.
     * @param int    $club_id Club identifier to register imported players against.
     *
     * @return Action_Result_DTO Result containing the import summary message and message type.
     */
    public function import_club_players( array $contents, string $delimiter, int $club_id ): Action_Result_DTO {
        $i              = 0;
        $x              = 0;
        $error_messages = array();
        $user_id        = function_exists( 'wp_get_current_user' ) ? ( wp_get_current_user()->ID ?? 0 ) : 0;

        foreach ( $contents as $record ) {
            $line = explode( $delimiter, $record );
            // ignore header and empty lines.
            if ( $i > 0 && count( $line ) > 1 ) {
                $player_data = $this->parse_player_row( $line );
                try {
                    $response = $this->registration_service->register_player_to_club( $club_id, $user_id, $player_data );
                    if ( is_wp_error( $response ) ) {
                        $player_messages = $response->get_error_messages();
                        /* translators: %d: player line with error */
                        $message = sprintf( __( 'Error with player %d details', 'racketmanager' ), $i );
                        foreach ( $player_messages as $error_message ) {
                            $message .= '<br>' . $error_message;
                        }
                        $error_messages[] = $message;
                    } else {
                        ++$x;
                    }
                } catch ( Club_Not_Found_Exception | Player_Already_Registered_Exception | Registration_Not_Found_Exception $e ) {
                    $error_messages[] = $e->getMessage();
                }
            }
            ++$i;
        }

        /* translators: %d: number of players imported */
        $message = sprintf( __( '%d Club Players imported', 'racketmanager' ), $x );
        foreach ( $error_messages as $error_message ) {
            $message .= '<br>' . $error_message;
        }

        $type = ( 0 === $x && ! empty( $error_messages ) )
            ? Admin_Message_Type::ERROR
            : ( ! empty( $error_messages ) ? Admin_Message_Type::WARNING : Admin_Message_Type::SUCCESS );

        return new Action_Result_DTO(
            message: $message,
            message_type: $type,
        );
    }

    /**
     * Parses a player data row into a structured associative array.
     *
     * @param array $line Ordered player row values containing first name, surname, gender, BTM number, email, contact number, and year of birth.
     *
     * @return array Structured player data with default empty values for missing fields.
     */
    private function parse_player_row( array $line ): array {
        return array(
            'firstname'     => $line[0] ?? '',
            'surname'       => $line[1] ?? '',
            'gender'        => $line[2] ?? '',
            'btm'           => $line[3] ?? '',
            'email'         => $line[4] ?? '',
            'contactno'     => $line[5] ?? '',
            'year_of_birth' => $line[6] ?? '',
        );
    }

    /**
     * Retrieves the team ID for the specified team name.
     *
     * @param string $team Team name used to look up the team ID.
     *
     * @return int|null Team ID when found, or null when no matching team exists.
     */
    private function get_team_id( string $team ): ?int {
        return $this->team_service->get_team_id( $team );
    }
}
