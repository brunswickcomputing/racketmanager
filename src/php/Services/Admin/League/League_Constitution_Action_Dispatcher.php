<?php
/**
 * League constitution action dispatcher
 *
 * @package RacketManager
 * @subpackage Services/Admin/League
 */

declare( strict_types=1 );

namespace Racketmanager\Services\Admin\League;

use Racketmanager\Application\Admin\Ports\League_Constitution_Action_Dispatcher_Interface;
use InvalidArgumentException;
use Racketmanager\Services\Admin\Admin_Command_Input as Input;
use Racketmanager\Application\Admin\Commands\League_Constitution_Handler;
use Racketmanager\Application\Admin\Commands\Delete_Constitution_Teams_Command;
use Racketmanager\Application\Admin\Commands\Save_League_Constitution_Command;
use Racketmanager\Application\Admin\Commands\Promote_Relegate_League_Teams_Command;
use Racketmanager\Application\Admin\Commands\Add_Constitution_Teams_Command;
use Racketmanager\Application\Admin\Commands\Generate_Constitution_Matches_Command;


use Racketmanager\Application\Admin\DTO\Action_Result_DTO;
use Racketmanager\Application\Admin\DTO\Admin_Message_Type;
use Racketmanager\Domain\Shared\Exceptions\Invalid_Status_Exception;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Team_Repository_Interface;
use Racketmanager\Domain\Team\Ports\Team_Repository_Interface;
use Racketmanager\Application\Admin\Ports\Action_Guard_Interface;
use Racketmanager\Services\Competition\League_Schedule_Service as Competition_League_Schedule_Service;
use Racketmanager\Services\Competition\Promotion_Relegation_Service;
use Racketmanager\Services\League_Service;

/**
 * Dispatches league constitution form submissions to the appropriate command handler.
 *
 * The dispatcher inspects request data, validates authorisation for the requested
 * operation, normalises input into command objects, and returns an action result
 * describing the outcome. Unsupported or absent actions return an empty result.
 */
final readonly class League_Constitution_Action_Dispatcher implements League_Constitution_Action_Dispatcher_Interface {

    /**
     * Constructs the league constitution handler with the required guards, repositories, and services.
     *
     * @param Action_Guard_Interface              $action_guard Guard used to authorize or validate actions.
     * @param League_Team_Repository_Interface    $league_team_repository Repository for league team data.
     * @param League_Service                      $league_service Service for league-related operations.
     * @param Competition_League_Schedule_Service $league_schedule_service Service for competition league scheduling.
     * @param League_Repository_Interface         $league_repository Repository for league data.
     * @param Event_Repository_Interface          $event_repository Repository for event data.
     * @param Team_Repository_Interface           $team_repository Repository for team data.
     * @param Promotion_Relegation_Service        $promotion_relegation_service Service for promotion and relegation operations.
     * @param League_Constitution_Handler         $commands Handler for league constitution commands.
     *
     * @return void
     */
    public function __construct(
        private Action_Guard_Interface $action_guard,
        League_Team_Repository_Interface $league_team_repository,
        League_Service $league_service,
        Competition_League_Schedule_Service $league_schedule_service,
        League_Repository_Interface $league_repository,
        Event_Repository_Interface $event_repository,
        Team_Repository_Interface $team_repository,
        Promotion_Relegation_Service $promotion_relegation_service,
        private League_Constitution_Handler $commands,
    ) {
    }

    /**
     * Handles constitution-related form actions based on the submitted request data.
     *
     * @param array<string, mixed> $query Request query parameters.
     * @param array<string, mixed> $post Submitted form data.
     * @param object|null          $event Optional event context for actions that require it.
     *
     * @return Action_Result_DTO Result of the handled action, or an empty result when no action matches.
     */
    public function handle( array $query, array $post, ?object $event = null ): Action_Result_DTO {
        if ( isset( $post['doActionConstitution'] ) && isset( $post['action'] ) && 'delete' === $post['action'] ) {
            return $this->handle_delete_teams( $post );
        }

        if ( isset( $post['saveConstitution'] ) ) {
            return $this->handle_save_constitution( $post );
        }

        if ( isset( $post['promoteRelegate'] ) ) {
            return $this->handle_promote_relegate( $query, $post, $event );
        }

        if ( isset( $post['action'] ) && 'addTeamsToLeague' === $post['action'] ) {
            return $this->handle_add_teams( $post );
        }

        if ( isset( $post['generate_matches'] ) ) {
            return $this->handle_generate_matches( $query, $post, $event );
        }

        return new Action_Result_DTO();
    }

    /**
     * Handles a request to delete teams from the constitution after validating permissions and input data.
     *
     * @param array $post Posted form data containing the latest season, table, team IDs, and league IDs.
     *
     * @return Action_Result_DTO Result of the delete operation or an error result when authorization or validation fails.
     */
    private function handle_delete_teams( array $post ): Action_Result_DTO {
        try {
            $this->action_guard->assert_allowed( 'racketmanager_nonce', 'constitution-bulk', 'del_leagues' );
        } catch ( Invalid_Status_Exception $e ) {
            return new Action_Result_DTO(
                message: $e->getMessage(),
                message_type: Admin_Message_Type::ERROR,
            );
        }

        try {
            $command = new Delete_Constitution_Teams_Command(
                latest_season: Input::text( $post, 'latest_season' ) ?? '',
                table: Input::column( $post, 'table' ),
                team_id: Input::column( $post, 'team_id' ),
                league_id: Input::column( $post, 'league_id' ),
            );
        } catch ( InvalidArgumentException $e ) {
            return new Action_Result_DTO( message: $e->getMessage(), message_type: Admin_Message_Type::ERROR );
        }

        return $this->commands->handle_delete_teams( $command );
    }

    /**
     * Handles a request to save the league constitution after validating permissions and input data.
     *
     * @param array $post Posted form data used to build the save league constitution command.
     *
     * @return Action_Result_DTO Result of the save operation, including any validation or authorization error message.
     */
    private function handle_save_constitution( array $post ): Action_Result_DTO {
        try {
            $this->action_guard->assert_allowed( 'racketmanager_nonce', 'constitution-bulk', 'edit_leagues' );
        } catch ( Invalid_Status_Exception $e ) {
            return new Action_Result_DTO(
                message: $e->getMessage(),
                message_type: Admin_Message_Type::ERROR,
            );
        }

        try {
            $command = new Save_League_Constitution_Command(
                js_active: 1 === Input::integer( $post, 'js-active' ),
                latest_season: Input::text( $post, 'latest_season' ),
                constitution_action: Input::text( $post, 'constitutionAction' ) ?? '',
                table_id: Input::column( $post, 'table_id' ),
                team_id: Input::column( $post, 'team_id' ),
                league_id: Input::column( $post, 'league_id' ),
                rank: Input::column( $post, 'rank' ),
                status: Input::column( $post, 'status' ),
                profile: Input::column( $post, 'profile' ),
                captain: Input::column( $post, 'captain' ),
                match_day: Input::column( $post, 'match_day' ),
                match_time: Input::column( $post, 'match_time' ),
            );
        } catch ( InvalidArgumentException $e ) {
            return new Action_Result_DTO( message: $e->getMessage(), message_type: Admin_Message_Type::ERROR );
        }

        return $this->commands->handle_save_constitution( $command );
    }

    /**
     * Handles promote and relegate request for league teams after validating permissions and request data.
     *
     * @param array       $query Query parameters used to resolve request context such as the event identifier.
     * @param array       $post Posted form data containing league team promotion and relegation details.
     * @param object|null $event Event context used when applying promotion and relegation changes.
     *
     * @return Action_Result_DTO Result of the promote and relegate action, including any success or error message.
     */
    private function handle_promote_relegate( array $query, array $post, ?object $event ): Action_Result_DTO {
        try {
            $this->action_guard->assert_allowed( 'racketmanager_nonce', 'constitution-bulk', 'edit_leagues' );
        } catch ( Invalid_Status_Exception $e ) {
            return new Action_Result_DTO(
                message: $e->getMessage(),
                message_type: Admin_Message_Type::ERROR,
            );
        }

        try {
            $command = new Promote_Relegate_League_Teams_Command(
                js_active: 1 === Input::integer( $post, 'js-active' ),
                latest_season: Input::integer( $post, 'latest_season' ) ?? 0,
                event_id: Input::integer( $post, 'event_id' ) ?? Input::integer( $query, 'event_id' ),
                table_id: Input::column( $post, 'table_id' ),
                team_id: Input::column( $post, 'team_id' ),
                league_id: Input::column( $post, 'league_id' ),
                rank: Input::column( $post, 'rank' ),
                old_rank: Input::column( $post, 'old_rank' ),
                status: Input::column( $post, 'status' ),
            );
        } catch ( InvalidArgumentException $e ) {
            return new Action_Result_DTO( message: $e->getMessage(), message_type: Admin_Message_Type::ERROR );
        }

        return $this->commands->handle_promote_relegate( $command, $event );
    }

    /**
     * Handles a request to add teams to a league constitution.
     *
     * @param array $post Posted form data containing the league ID, season, and team values.
     *
     * @return Action_Result_DTO Result of the add-teams action, including any success or error message.
     */
    private function handle_add_teams( array $post ): Action_Result_DTO {
        try {
            $this->action_guard->assert_allowed( 'racketmanager_nonce', 'racketmanager_add-teams-bulk', 'edit_leagues' );
        } catch ( Invalid_Status_Exception $e ) {
            return new Action_Result_DTO(
                message: $e->getMessage(),
                message_type: Admin_Message_Type::ERROR,
            );
        }

        try {
            $command = new Add_Constitution_Teams_Command(
                league_id: Input::integer( $post, 'league_id' ) ?? 0,
                season: Input::text( $post, 'season' ) ?? '',
                team: Input::column( $post, 'team' ),
            );
        } catch ( InvalidArgumentException $e ) {
            return new Action_Result_DTO( message: $e->getMessage(), message_type: Admin_Message_Type::ERROR );
        }

        return $this->commands->handle_add_teams( $command );
    }

    /**
     * Handles the request to generate constitution matches after validating permissions and input data.
     *
     * @param array       $query Query parameters used to resolve request context such as the event identifier.
     * @param array       $post Posted form data containing league team promotion and relegation details.
     * @param object|null $event Event context used when applying promotion and relegation changes.
     *
     * @return Action_Result_DTO
     */
    private function handle_generate_matches( array $query, array $post, ?object $event ): Action_Result_DTO {
        try {
            $this->action_guard->assert_allowed( 'racketmanager_nonce', 'constitution-bulk', 'edit_leagues' );
        } catch ( Invalid_Status_Exception $e ) {
            return new Action_Result_DTO(
                message: $e->getMessage(),
                message_type: Admin_Message_Type::ERROR,
            );
        }

        try {
            $command = new Generate_Constitution_Matches_Command(
                event_id: Input::integer( $post, 'event_id' ) ?? Input::integer( $query, 'event_id' ),
                latest_season: Input::integer( $post, 'latest_season' ),
            );
        } catch ( InvalidArgumentException $e ) {
            return new Action_Result_DTO( message: $e->getMessage(), message_type: Admin_Message_Type::ERROR );
        }

        return $this->commands->handle_generate_matches( $command, $event );
    }
}
