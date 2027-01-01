<?php
declare( strict_types=1 );
/**
 * Player__Service class
 *
 * @author Paul Moffat
 * @package RacketManager
 * @subpackage Services
 */

namespace Racketmanager\Services;

use Racketmanager\Domain\Shared\Utc_Year;
use Exception;
use Racketmanager\Infrastructure\Wordpress\Messages\Player_Message_Lookup;
use Racketmanager\Application\Player\Rating_Schedule_Outcome;
use Racketmanager\Application\Player\Ports\Player_Reader_Interface;
use Racketmanager\Application\Player\Ports\Player_Lookup_Interface;
use Racketmanager\Application\Player\Ports\Player_Directory_Interface;
use Racketmanager\Application\Player\Ports\Player_Competition_Roster_Interface;
use Racketmanager\Application\Player\Ports\Player_Error_Reader_Interface;
use Racketmanager\Application\Player\Ports\Player_Club_Association_Interface;
use Racketmanager\Application\Player\Ports\Player_Rating_Scheduler_Interface;
use Racketmanager\Application\Player\Ports\Player_Registration_Interface;
use Racketmanager\Domain\Club\Club;
use Racketmanager\Domain\Enums\Club_Role;
use Racketmanager\Domain\Player\Player;
use Racketmanager\Domain\Player\Player_Factory;
use Racketmanager\Domain\Player\Player_Error_Factory;
use Racketmanager\Domain\Ports\Rating_Gateway_Interface;
use Racketmanager\Domain\Shared\Validation_Failed_Exception;
use Racketmanager\Domain\Club\Exceptions\Club_Not_Found_Exception;
use Racketmanager\Domain\Player\Exceptions\Duplicate_BTM_Exception;
use Racketmanager\Domain\Player\Exceptions\Duplicate_Email_Exception;
use Racketmanager\Domain\Player\Exceptions\LTA_System_Not_Available_Exception;
use Racketmanager\Domain\Player\Exceptions\LTA_Tennis_Number_Not_Found_Exception;
use Racketmanager\Domain\Player\Exceptions\Player_Exists_Exception;
use Racketmanager\Domain\Player\Exceptions\Player_Not_Found_Exception;
use Racketmanager\Domain\Player\Exceptions\Player_Not_Updated_Exception;
use Racketmanager\Domain\Player\Exceptions\Rating_Schedule_Failed_Exception;
use Racketmanager\Domain\Club\Exceptions\Role_Assignment_Not_Found_Exception;
use Racketmanager\Domain\Player\Exceptions\WTN_Error_Exception;
use Racketmanager\Application\Mail\Mailer_Interface;
use Racketmanager\Domain\Ports\Clock_Interface;
use Racketmanager\Application\Ports\View_Renderer_Interface;
use Racketmanager\Infrastructure\Wordpress\Options\Option_Service;
use Racketmanager\Domain\Club\Ports\Club_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Team_Repository_Interface;
use Racketmanager\Domain\Club\Ports\Club_Role_Repository_Interface;
use Racketmanager\Domain\Player\Ports\Player_Error_Repository_Interface;
use Racketmanager\Domain\Club\Ports\Registration_Repository_Interface;
use Racketmanager\Domain\Player\Ports\Player_Repository_Interface;
use Racketmanager\Services\Validator\Player_Details_Validator;
use stdClass;

/**
 * Class to implement the Player Management Service
 */
class Player_Service implements
    Player_Reader_Interface,
    Player_Lookup_Interface,
    Player_Directory_Interface,
    Player_Competition_Roster_Interface,
    Player_Error_Reader_Interface,
    Player_Club_Association_Interface,
    Player_Rating_Scheduler_Interface,
    Player_Registration_Interface {
    private Player_Repository_Interface $player_repository;
    private View_Renderer_Interface $view_renderer;
    private Option_Service $option_service;
    private ?Player_Error_Repository_Interface $player_error_repository;
    /**
     * @var mixed|null
     */
    private null|Rating_Gateway_Interface $wtn_api_client;
    private ?Club_Role_Repository_Interface $club_role_repository;
    private League_Team_Repository_Interface $league_team_repository;
    private Club_Repository_Interface $club_repository;
    private Registration_Repository_Interface $registration_repository;
    private Mailer_Interface $mailer;
    private ?Player_Details_Validator $player_details_validator = null;

    /**
     * Initialise the player service dependencies.
     *
     * Stores the plugin instance and required repositories, gateways, mailer, and
     * optional player details validator used by player-related workflows.
     *
     * @param View_Renderer_Interface           $view_renderer View renderer.
     * @param Option_Service                    $option_service Option service.
     * @param Player_Repository_Interface       $player_repository Player data repository.
     * @param Player_Error_Repository_Interface $player_error_repository Player error repository.
     * @param Club_Role_Repository_Interface    $club_role_repository Club role repository.
     * @param Rating_Gateway_Interface          $wtn_api_client Rating gateway client.
     * @param League_Team_Repository_Interface  $league_team_repository League team repository.
     * @param Club_Repository_Interface         $club_repository Club repository.
     * @param Registration_Repository_Interface $registration_repository Registration repository.
     * @param Mailer_Interface                  $mailer Mailer service.
     * @param Clock_Interface                   $clock Clock port.
     * @param Player_Details_Validator|null     $player_details_validator Optional player details validator.
     *
     * @return void
     */
    public function __construct(
        View_Renderer_Interface $view_renderer,
        Option_Service $option_service,
        Player_Repository_Interface $player_repository,
        Player_Error_Repository_Interface $player_error_repository,
        Club_Role_Repository_Interface $club_role_repository,
        Rating_Gateway_Interface $wtn_api_client,
        League_Team_Repository_Interface $league_team_repository,
        Club_Repository_Interface $club_repository,
        Registration_Repository_Interface $registration_repository,
        Mailer_Interface $mailer,
        private readonly Clock_Interface $clock,
        ?Player_Details_Validator $player_details_validator = null
    ) {
        $this->view_renderer            = $view_renderer;
        $this->option_service           = $option_service;
        $this->player_repository        = $player_repository;
        $this->player_error_repository  = $player_error_repository;
        $this->club_role_repository     = $club_role_repository;
        $this->wtn_api_client           = $wtn_api_client;
        $this->league_team_repository   = $league_team_repository;
        $this->club_repository          = $club_repository;
        $this->registration_repository  = $registration_repository;
        $this->mailer                   = $mailer;
        $this->player_details_validator = $player_details_validator;
    }

    /**
     * Get the player details validator instance.
     *
     * Lazily creates the player details validator when it has not already been
     * initialised, reusing the existing instance for subsequent calls.
     *
     * @return Player_Details_Validator Player details validator instance.
     */
    private function get_player_details_validator(): Player_Details_Validator {
        if ( null === $this->player_details_validator ) {
            $this->player_details_validator = new Player_Details_Validator( $this->player_repository );
        }

        return $this->player_details_validator;
    }

    // phpcs:disable Squiz.Commenting.FunctionCommentThrowTag.WrongNumber -- Exceptions are thrown by collaborators.
    /**
     * Add a new player from the supplied request data.
     *
     * Validates the request and creates a player when no existing player id is
     * present. Returns a validation error when the request cannot be converted into
     * a valid player.
     *
     * @param array|null $request Player request data, or null when no request data is supplied.
     *
     * @return Player Created player.
     *
     * @throws Validation_Failed_Exception When the request fails validation.
     * @throws Player_Exists_Exception When the validated player already exists.
     * @throws Duplicate_Email_Exception When a player with the email already exists.
     * @throws Duplicate_BTM_Exception When a player with the LTA Tennis number already exists.
     */
    public function add_new_player( ?array $request = null ): Player {
        $player = $this->validate_player( $request );
        if ( empty( $player->id ) ) {
            return $this->add_player( $player );
        }
        throw new Player_Exists_Exception( esc_html__( 'Player already exists', 'racketmanager' ) );
    }
    // phpcs:enable Squiz.Commenting.FunctionCommentThrowTag.WrongNumber

    /**
     * Validate player details from the supplied request data.
     *
     * Delegates validation to the player details validator and returns either the
     * validated player data object or a WordPress error describing validation
     * failures.
     *
     * @param array|null $request Player request data to validate. Null when no request data is supplied.
     *
     * @return stdClass Validated player details.
     *
     * @throws Validation_Failed_Exception When validation fails.
     */
    public function validate_player( ?array $request = null ): stdClass {
        return $this->get_player_details_validator()->validate_player( $request );
    }

    /**
     * Add a new player.
     *
     * Validates that the player's email address and LTA Tennis number are unique,
     * prepares the account fields required for registration, converts the input
     * object into a Player instance, and persists it through the player repository.
     *
     * @param object $player Player data containing firstname, surname, email, and BTM details.
     *
     * @return Player The newly added player.
     *
     * @throws Duplicate_Email_Exception If a player already exists with the supplied email address.
     * @throws Duplicate_Btm_Exception If a player already exists with the supplied LTA Tennis number.
     */
    public function add_player( object $player ): Player {
        if ( $this->player_repository->find_by_email( $player->email ) ) {
            throw new Duplicate_Email_Exception( esc_html( __( 'A player with this email address already exists', 'racketmanager' ) ) );
        }
        if ( $this->player_repository->find_by_btm( $player->btm ) ) {
            throw new Duplicate_Btm_Exception( esc_html( __( 'A player with the LTA Tennis number already exists', 'racketmanager' ) ) );
        }
        $display_name    = $player->firstname . ' ' . $player->surname;
        $user_registered = gmdate( 'Y-m-d H:i:s' );
        $user_login      = strtolower( (string) $player->firstname ) . '.' . strtolower( (string) $player->surname );
        $user_pass       = $user_login . '1';

        if ( $player instanceof Player ) {
            $player_data = (object) array_merge(
                (array) $player,
                array(
                    'display_name'    => $display_name,
                    'user_registered' => $user_registered,
                    'user_login'      => $user_login,
                    'user_pass'       => $user_pass,
                )
            );
            $player      = Player_Factory::from_object( $player_data );
        } else {
            // Supports generic input objects (e.g. stdClass from registration forms or controllers).
            $player->display_name    = $display_name;
            $player->user_registered = $user_registered;
            $player->user_login      = $user_login;
            $player->user_pass       = $user_pass;
            $player                  = Player_Factory::from_object( $player );
        }
        $player->calculate_age( Utc_Year::of( $this->clock->now() ) );
        $this->player_repository->add( $player );

        return $player;
    }

    /**
     * Get all players
     *
     * @param array $args Args.
     *
     * @return array
     */
    public function get_all_players( array $args = array() ): array {
        return $this->player_repository->find_all( $args );
    }

    /**
     * Get player by ID
     *
     * @param int|null $player_id Player id.
     *
     * @return Player
     * @throws Player_Not_Found_Exception When player not found.
     */
    public function get_player( ?int $player_id ): Player {
        $player = $this->player_repository->find( $player_id );
        if ( ! $player ) {
            throw new Player_Not_Found_Exception( esc_html( Player_Message_Lookup::player_not_found( $player_id ) ) );
        }
        return $player;
    }

    /**
     * Get player by LTA tennis number
     *
     * @param string $btm Btm.
     *
     * @return Player|null
     */
    public function find_player_by_btm( string $btm ): Player|null {
        return $this->player_repository->find( $btm, 'btm' );
    }

    /**
     * Get a player by name
     *
     * @param string $name Name.
     *
     * @return Player|null
     */
    public function get_player_by_name( string $name ): Player|null {
        return $this->player_repository->find( $name, 'name' );
    }

    /**
     * Delete player
     *
     * @param int $player_id Player id.
     *
     * @return bool
     * @throws Player_Not_Found_Exception When the player is not found.
     */
    public function delete_player( int $player_id ): bool {
        $player = $this->player_repository->find( $player_id );
        if ( ! $player ) {
            throw new Player_Not_Found_Exception( sprintf( 'Player ID %s not found.', 'racketmanager' ), $player_id ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }
        wp_cache_flush_group( 'players' );
        if ( $this->player_repository->has_club_associations( $player_id ) ) {
            $updates['removed'] = true;
            $player->set_removed_date( gmdate( 'Y-m-d' ) );
            $player->set_removed_user( get_current_user_id() );
            $this->player_repository->update( $player, $updates );

            return false;
        } else {
            $this->player_repository->delete( $player_id );

            return true;
        }
    }

    /**
     * Save opt-in for player
     *
     * @param int    $player_id Player id.
     * @param string $opt_in Opt in.
     *
     * @return bool
     */
    public function save_opt_in( int $player_id, string $opt_in ): bool {
        return $this->player_repository->save_opt_in( $player_id, $opt_in );
    }

    // phpcs:disable Squiz.Commenting.FunctionCommentThrowTag.WrongNumber -- Exceptions are thrown by collaborators.
    /**
     * Amend player details
     *
     * @param int|null   $player_id Player id.
     * @param array|null $request Request.
     *
     * @return Player
     * @throws Validation_Failed_Exception When the request fails validation.
     * @throws Player_Not_Found_Exception When the player is not found.
     * @throws Player_Not_Updated_Exception When the player details cannot be updated.
     */
    public function amend_player_details( ?int $player_id, ?array $request = null ): Player {
        $player = $this->player_repository->find( $player_id );
        if ( ! $player ) {
            throw new Player_Not_Found_Exception( esc_html( Player_Message_Lookup::player_not_found( $player_id ) ) );
        }
        $player = $this->validate_player( $request );
        try {
            return $this->update_player( $player->id, $player );
        } catch ( Player_Not_Found_Exception $e ) {
            throw new Player_Not_Found_Exception( esc_html( $e->getMessage() ) );
        } catch ( Exception $e ) {
            throw new Player_Not_Updated_Exception( esc_html( $e->getMessage() ) );
        }
    }
    // phpcs:enable Squiz.Commenting.FunctionCommentThrowTag.WrongNumber

    /**
     * Update an existing player with the supplied player details.
     *
     * Loads the current player record, compares supported fields with the supplied
     * values, applies any changes, and persists the update through the player
     * repository. The display name is rebuilt from the supplied first name and
     * surname before comparison. If the locked status is enabled, the lock date and
     * current user are recorded.
     *
     * @param int    $player_id Player id to update.
     * @param object $updated_player Updated player data containing the fields to compare and persist.
     *
     * @return Player|bool Updated player on success.
     *
     * @throws Player_Not_Found_Exception   If the player cannot be found.
     * @throws Player_Not_Updated_Exception If there are no changes to save or the update fails.
     */
    public function update_player( int $player_id, object $updated_player ): Player|bool {
        $player = $this->player_repository->find( $player_id );
        if ( ! $player ) {
            throw new Player_Not_Found_Exception( esc_html( Player_Message_Lookup::player_not_found( $player_id ) ) );
        }
        $updates      = array();
        $display_name = $updated_player->firstname . ' ' . $updated_player->surname;
        if ( $updated_player instanceof Player ) {
            $updated_player->set_display_name( $display_name );
        } else {
            // Supports generic input objects (e.g. stdClass from admin forms or controllers).
            $updated_player->display_name = $display_name;
        }
        if ( $updated_player->firstname !== $player->firstname ) {
            $player->set_firstname( $updated_player->firstname );
            $updates['core'] = true;
        }
        if ( $updated_player->surname !== $player->surname ) {
            $player->set_surname( $updated_player->surname );
            $updates['core'] = true;
        }
        if ( $updated_player->display_name !== $player->display_name ) {
            $player->set_display_name( $updated_player->display_name );
            $updates['core'] = true;
        }
        if ( $updated_player->email !== $player->email ) {
            $player->set_email( $updated_player->email );
            $updates['core'] = true;
        }
        if ( $updated_player->gender !== $player->gender ) {
            $player->set_gender( $updated_player->gender );
            $updates['gender'] = true;
        }
        if ( $updated_player->btm !== $player->btm ) {
            $player->set_btm( $updated_player->btm );
            $updates['btm'] = true;
        }
        if ( $updated_player->contactno !== $player->contactno ) {
            $player->set_contactno( $updated_player->contactno );
            $updates['contactno'] = true;
        }
        if ( $updated_player->year_of_birth !== $player->year_of_birth ) {
            $player->set_year_of_birth( $updated_player->year_of_birth, Utc_Year::of( $this->clock->now() ) );
            $updates['dob'] = true;
        }
        if ( $updated_player->locked !== $player->locked ) {
            if ( $updated_player->locked ) {
                $player->set_locked_date( gmdate( 'Y-m-d' ) );
                $player->set_locked_user( get_current_user_id() );
            }
            $player->set_locked( $updated_player->locked );
            $updates['locked'] = true;
        }
        if ( empty( $updates ) ) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Constant code.
            throw new Player_Not_Updated_Exception( esc_html__( 'No changes to update', 'racketmanager' ), Player_Not_Updated_Exception::NO_CHANGES );
        }
        try {
            $this->player_repository->update( $player, $updates );
        } catch ( Exception $e ) {
            throw new Player_Not_Updated_Exception( esc_html( $e->getMessage() ) );
        }

        return $player;
    }

    /**
     * Handle tournament entry personal information
     *
     * @param int         $player_id Player id.
     * @param int|null    $btm Btm.
     * @param string|null $contactno Contactno.
     * @param string|null $contactemail Contactemail.
     *
     * @return bool
     * @throws Exception When the operation fails.
     */
    public function handle_tournament_entry_personal_information( int $player_id, ?int $btm, ?string $contactno, ?string $contactemail ): bool {
        $player = $this->player_repository->find( $player_id );
        if ( ! $player ) {
            return false;
        }
        $updates         = $this->update_btm( $player_id, $btm );
        $contact_updates = $this->update_contact_details( $player_id, $contactno, $contactemail );

        return $updates || $contact_updates;
    }

    /**
     * Update player BTM
     *
     * @param int $player_id Player id.
     * @param int $btm Btm.
     *
     * @return bool
     * @throws Exception When the operation fails.
     */
    public function update_btm( int $player_id, int $btm ): bool {
        $player = $this->player_repository->find( $player_id );
        if ( ! $player ) {
            return false;
        }
        if ( intval( $player->btm ) !== $btm ) {
            // Implement this later (check results warning for btm).
            $player->set_btm( (string) $btm );
            $updates['btm'] = true;
            $this->player_repository->update( $player, $updates );

            return true;
        } else {
            return false;
        }
    }

    /**
     * Update player contact details
     *
     * @param int    $player_id Player id.
     * @param string $contact_no Contact no.
     * @param string $contact_email Contact email.
     *
     * @return Player|bool
     * @throws Exception When the operation fails.
     */
    public function update_contact_details( int $player_id, string $contact_no, string $contact_email ): Player|bool {
        $player = $this->player_repository->find( $player_id );
        if ( ! $player ) {
            return false;
        }
        $updates               = array();
        $current_contact_no    = $player->contactno;
        $current_contact_email = $player->email;
        if ( $current_contact_no !== $contact_no ) {
            $player->set_contactno( $contact_no );
            $updates['contactno'] = true;
        }
        if ( $current_contact_email !== $contact_email ) {
            $player->set_email( $contact_email );
            $updates['core'] = true;
        }
        $this->player_repository->update( $player, $updates );

        return true;
    }

    /**
     * Schedule player ratings for a club
     *
     * @param int|null $club_id Club id.
     *
     * @return void
     * @throws Club_Not_Found_Exception When club not found.
     */
    public function schedule_player_ratings( ?int $club_id = null ): void {
        if ( ! $club_id ) {
            throw new Club_Not_Found_Exception( esc_html( __( 'Club Id not provided', 'racketmanager' ) ) );
        }
        $schedule_name   = 'rm_calculate_player_ratings';
        $schedule_args[] = $club_id;
        wp_schedule_single_event( time(), $schedule_name, $schedule_args );
    }

    /**
     * Schedule weekly recurring player ratings calculation for all clubs.
     *
     * @return Rating_Schedule_Outcome Scheduled, or already scheduled when an event exists.
     * @throws Rating_Schedule_Failed_Exception When WordPress cannot schedule the event.
     */
    public function schedule_global_player_ratings(): Rating_Schedule_Outcome {
        $day            = intval( gmdate( 'd' ) );
        $month          = intval( gmdate( 'm' ) );
        $year           = intval( gmdate( 'Y' ) );
        $schedule_start = mktime( 12, 0, 0, $month, $day, $year );
        $interval       = 'weekly';
        $schedule_name  = 'rm_calculate_player_ratings';
        $schedule_args  = array();
        $next_schedule  = wp_next_scheduled( $schedule_name, $schedule_args );
        if ( $next_schedule ) {
            return Rating_Schedule_Outcome::Already_Scheduled;
        }
        $success = wp_schedule_event( $schedule_start, $interval, $schedule_name, $schedule_args, true );
        if ( is_wp_error( $success ) ) {
            throw new Rating_Schedule_Failed_Exception( esc_html( $success->get_error_message() ) );
        }
        return Rating_Schedule_Outcome::Scheduled;
    }

    /**
     * Calculate player ratings
     *
     * Moved from RacketManager to the Player__Service to better align
     * responsibility with the player domain. This method gathers the list of
     * registered, active players (optionally scoped to a club) and triggers the
     * WTN update workflow in the plugin core.
     *
     * @param int|null $club_id Club id to scope the player list. Null for all clubs.
     *
     * @return void
     */
    public function calculate_player_ratings( ?int $club_id = null ): void {
        $wtn_list = array();
        if ( $club_id ) {
            // Active players only; restrict to club if provided.
            $player_ids = $this->player_repository->find_player_ids_by_club( $club_id );
        } else {
            // Sync all players who have a BTM number (our proxy for a "player" user).
            $player_ids = get_users(
                array(
                    'meta_key' => Player_Repository_Interface::META_KEY_BTM, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
                    'fields'   => 'ID',
                )
            );
        }
        if ( $player_ids ) {
            foreach ( $player_ids as $player ) {
                if ( empty( $player->btm ) ) {
                    $wtn_list[] = $player;
                }
            }
        }
        if ( $wtn_list ) {
            try {
                $this->wtn_api_client->prepare_env();
                $this->get_wtn_for_players( $wtn_list, $club_id );
            } catch ( LTA_System_Not_Available_Exception $e ) {
                error_log( $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            }
        }
    }

    /**
     * Get the latest WTN for a list of players
     *
     * @param array    $players Players.
     * @param int|null $club_id Club id.
     *
     * @return void
     */
    private function get_wtn_for_players( array $players, ?int $club_id = null ): void {
        $error_count = 0;
        $btm_missing = 0;
        foreach ( $players as $player ) {
            try {
                $this->get_latest_wtn( $player );
            } catch ( WTN_Error_Exception ) {
                ++$error_count;
            } catch ( LTA_Tennis_Number_Not_Found_Exception ) {
                ++$btm_missing;
            }
        }
        if ( $club_id ) {
            $club = $this->club_repository->find_by_id( $club_id );
        } else {
            $club = null;
        }
        $headers           = array();
        $headers[]         = 'From: ' . $this->option_service->get_admin_email();
        $organisation_name = $this->option_service->get_site_name();
        $email_subject     = $this->option_service->get_site_name() . ' - ' . __( 'WTN Update', 'racketmanager' );
        if ( $club ) {
            $email_subject .= ' - ' . $club->shortcode;
        }
        $email_to      = $this->option_service->get_admin_email();
        $email_message = $this->view_renderer->render_to_string(
            'email/wtn-report',
            array(
                'error_count'   => $error_count,
                'club'          => $club,
                'player_count'  => count( $players ),
                'email_subject' => $email_subject,
                'organisation'  => $organisation_name,
            )
        );
        $this->mailer->send( $email_to, $email_subject, $email_message, $headers );
    }

    /**
     * Get the latest WTN for a player
     *
     * @param int|null $player_id Player id.
     *
     * @return void
     * @throws Player_Not_Found_Exception When player not found.
     * @throws LTA_Tennis_Number_Not_Found_Exception When lta tennis number not found.
     * @throws WTN_Error_Exception When wtn error.
     * @throws LTA_System_Not_Available_Exception When lta system not available.
     */
    public function get_latest_wtn( ?int $player_id ): void {
        $player = $this->player_repository->find( $player_id );
        if ( ! $player ) {
            throw new Player_Not_Found_Exception( esc_html( Player_Message_Lookup::player_not_found( $player_id ) ) );
        }
        if ( empty( $player->get_btm() ) ) {
            throw new LTA_Tennis_Number_Not_Found_Exception( sprintf( __( 'LTA Tennis number not found for %s', 'racketmanager' ), $player->display_name ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped, WordPress.WP.I18n.MissingTranslatorsComment
        }
        try {
            $this->wtn_api_client->prepare_env();
            $response = $this->wtn_api_client->fetch_player_wtn( $player );
            $this->player_error_repository->delete_for_player( $player->id );
            if ( $response['status'] ) {
                $wtn = $response['value'];
                $player->set_wtn( $wtn );
                $this->player_repository->update( $player, array( 'wtn' => true ) );
            } else {
                $message                    = $response['message'];
                $player_error               = new stdClass();
                $player_error->player_id    = $player->id;
                $player_error->message      = $message;
                $player_error->created_date = current_time( 'mysql' );
                $player_error               = Player_Error_Factory::from_object( $player_error );
                $this->player_error_repository->save( $player_error );
                throw new WTN_Error_Exception( $message );
            }
        } catch ( LTA_System_Not_Available_Exception $e ) {
            throw new LTA_System_Not_Available_Exception( $e->getMessage() ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }
    }

    /**
     * Get player errors
     *
     * @param string|null $status Status.
     *
     * @return array
     */
    public function get_player_errors( $status = null ): array {
        return $this->player_error_repository->find_all_with_details( $status );
    }

    /**
     * Remove player error
     *
     * @param int $id Error id.
     *
     * @return void
     */
    public function remove_player_error( $id ): void {
        $this->player_error_repository->delete( $id );
    }

    /**
     * Get titles for player
     *
     * @param int|null $player_id Player id.
     *
     * @return array
     * @throws Player_Not_Found_Exception When player not found.
     */
    public function get_titles_for_player( ?int $player_id ): array {
        $player = $this->player_repository->find( $player_id );
        if ( ! $player ) {
            throw new Player_Not_Found_Exception( esc_html( Player_Message_Lookup::player_not_found( $player_id ) ) );
        }
        return $this->player_repository->get_titles( $player_id );
    }

    /**
     * Get match secretary details for a club
     *
     * @param int $club_id Club id.
     *
     * @return Player
     * @throws Role_Assignment_Not_Found_Exception When role assignment not found.
     * @throws Player_Not_Found_Exception When player not found.
     */
    public function get_match_secretary_details( int $club_id ): Player {
        $roles             = $this->club_role_repository->search(
            array(
                'club' => $club_id,
                'role' => Club_Role::MATCH_SECRETARY->value,
            )
        );
        $secretary_user_id = null;
        foreach ( $roles as $role ) {
            if ( $role->get_user_id() ) {
                $secretary_user_id = $role->get_user_id();
                break;
            }
        }
        if ( ! $secretary_user_id ) {
            // No user assigned to the role, or the role does not exist.
            throw new Role_Assignment_Not_Found_Exception( __( 'No active match secretary assigned for Club %s', 'racketmanager' ), $club_id ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped, WordPress.WP.I18n.MissingTranslatorsComment
        }
        $secretary_player = $this->player_repository->find( $secretary_user_id );

        if ( ! $secretary_player ) {
            throw new Player_Not_Found_Exception( __( 'Match Secretary user ID %s found in roles table, but not in users table', 'racketmanager' ), $club_id ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped, WordPress.WP.I18n.MissingTranslatorsComment
        }
        return $secretary_player;
    }

    /**
     * Finds all unique Club entities where the player has any association (registered, captain, or secretary).
     *
     * @param int      $player_id Player id.
     * @param string   $type Type.
     * @param int|null $club_id Club id.
     *
     * @return Club[] Array of Club domain objects.
     * @throws Player_Not_Found_Exception When player not found.
     */
    public function find_all_associated_clubs( int $player_id, string $type, ?int $club_id ): array {
        // Ensure the player exists first.
        if ( ! $this->player_repository->find( $player_id ) ) {
            throw new Player_Not_Found_Exception( esc_html( Player_Message_Lookup::player_not_found( $player_id ) ) );
        }

        if ( 'player' === $type ) {
            $registered_club_ids = $this->registration_repository->find_club_ids_where_player_is_registered( $player_id, $club_id );
        } else {
            $registered_club_ids = array();
        }

        if ( 'secretary' === $type || 'captain' === $type ) {
            $secretary_club_ids = $this->club_role_repository->find_clubs_by_player_and_role( $player_id, Club_Role::MATCH_SECRETARY, $club_id );
        } else {
            $secretary_club_ids = array();
        }

        if ( 'captain' === $type ) {
            $captain_club_ids = $this->league_team_repository->find_club_ids_where_player_is_captain( $player_id, $club_id );
        } else {
            $captain_club_ids = array();
        }

        $combined_club_ids = array_unique( array_merge( $secretary_club_ids, $captain_club_ids, $registered_club_ids ) );

        $clubs = [];
        foreach ( $combined_club_ids as $club_id ) {
            $club = $this->club_repository->find_by_id( $club_id );
            if ( $club ) {
                $clubs[] = $club;
            }
        }
        return $clubs;
    }

    /**
     * Retrieves a unique list of active player names for a competition/season.
     *
     * @param int|null    $competition_id Competition id.
     * @param string|null $season Season.
     *
     * @return array
     */
    public function get_players_for_competition( ?int $competition_id, ?string $season ): array {
        return $this->player_repository->find_active_players_by_competition_and_season(
            $competition_id,
            sanitize_text_field( $season )
        );
    }

    /**
     * Get players for a team.
     *
     * @param int|null $team_id Team id.
     *
     * @return array
     */
    public function get_players_for_team( ?int $team_id ): array {
        return $this->player_repository->find_by_team( $team_id );
    }
}
