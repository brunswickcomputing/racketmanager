<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Admin\Commands;

use InvalidArgumentException;
use RuntimeException;
use stdClass;
use Racketmanager\Application\League\Ports\League_Schedule_Service_Interface;
use Racketmanager\Application\League\Ports\League_Service_Interface;
use Racketmanager\Application\League\Ports\Promotion_Relegation_Service_Interface;
use Racketmanager\Application\Admin\DTO\Action_Result_DTO;
use Racketmanager\Application\Admin\DTO\Admin_Message_Type;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Domain\Competition\Ports\League_Team_Repository_Interface;
use Racketmanager\Domain\Team\Ports\Team_Repository_Interface;

/**
 * Handles administrative league constitution operations.
 *
 * Coordinates repositories and domain services used to maintain league team
 * membership, ranking, constitution status, promotion and relegation data, and
 * schedule-related constitution changes. The handler converts command DTO input
 * into service and repository calls and returns action result DTOs suitable for
 * displaying admin feedback.
 *
 * Responsibilities include:
 * - Removing teams from league constitutions.
 * - Saving inserted or updated league constitution rows.
 * - Applying promotion and relegation decisions for an event and season.
 * - Resolving required league and event records before delegating domain work.
 * - Returning success, warning, error, or empty action results based on the
 *   outcome of the requested operation.
 *
 * This class is intended for application-layer orchestration and does not own
 * persistence or business-rule implementation directly. Those concerns are
 * delegated to injected repositories and services.
 */
final readonly class League_Constitution_Handler {
    /**
     * Initialises the service with required league, team, event, schedule, and promotion/relegation dependencies.
     *
     * @param League_Team_Repository_Interface       $league_team_repository Repository for league team data.
     * @param League_Service_Interface               $league_service Service for league operations.
     * @param League_Schedule_Service_Interface      $league_schedule_service Service for league scheduling operations.
     * @param League_Repository_Interface            $league_repository Repository for league data.
     * @param Event_Repository_Interface             $event_repository Repository for event data.
     * @param Team_Repository_Interface              $team_repository Repository for team data.
     * @param Promotion_Relegation_Service_Interface $promotion_relegation_service Service for promotion and relegation operations.
     *
     * @return void
     */
    public function __construct(
        private League_Team_Repository_Interface $league_team_repository,
        private League_Service_Interface $league_service,
        private League_Schedule_Service_Interface $league_schedule_service,
        private League_Repository_Interface $league_repository,
        private Event_Repository_Interface $event_repository,
        private Team_Repository_Interface $team_repository,
        private Promotion_Relegation_Service_Interface $promotion_relegation_service
    ) {
    }

    /**
     * Handles deletion of selected teams from their associated leagues for the specified season.
     *
     * @param Delete_Constitution_Teams_Command $command Command containing table identifiers, team identifiers, league identifiers, and the latest season value.
     *
     * @return Action_Result_DTO Result of the delete operation, including success or error messages when applicable.
     */
    public function handle_delete_teams( Delete_Constitution_Teams_Command $command ): Action_Result_DTO {
        $tables        = isset( $command->table ) && is_array( $command->table ) ? $command->table : array();
        $latest_season = $command->latest_season ?? '';
        $messages      = array();

        try {
            foreach ( $tables as $table_id ) {
                $teams   = isset( $command->team_id ) && is_array( $command->team_id ) ? $command->team_id : array();
                $leagues = isset( $command->league_id ) && is_array( $command->league_id ) ? $command->league_id : array();
                $team    = $teams[ $table_id ] ?? null;
                $league  = $leagues[ $table_id ] ?? null;

                if ( null !== $team && null !== $league ) {
                    $league_obj = intval( $league ) > 0 ? $this->league_repository->find_by_id( intval( $league ) ) : null;
                    if ( ! $league_obj ) {
                        continue;
                    }
                    $this->league_service->delete_team( $league_obj, intval( $team ), $latest_season );
                    $messages[] = $team . ' ' . __( 'deleted', 'racketmanager' );
                }
            }
        } catch ( RuntimeException | InvalidArgumentException $e ) {
            return new Action_Result_DTO(
                message: $e->getMessage(),
                message_type: Admin_Message_Type::ERROR,
            );
        }

        if ( empty( $messages ) ) {
            return new Action_Result_DTO();
        }

        return new Action_Result_DTO(
            message: implode( '<br>', $messages ),
            message_type: Admin_Message_Type::SUCCESS,
        );
    }

    /**
     * Handles saving league constitution changes from the supplied command.
     *
     * Processes submitted table entries to insert teams into a league or update existing
     * league-team constitution details, including league assignment, rank, status, and profile.
     * Returns a result indicating whether any changes were applied.
     *
     * @param Save_League_Constitution_Command $command Command containing submitted constitution data and action details.
     *
     * @return Action_Result_DTO Result of the save operation, including status message and message type.
     */
    public function handle_save_constitution( Save_League_Constitution_Command $command ): Action_Result_DTO {
        $table_ids = isset( $command->table_id ) && is_array( $command->table_id ) ? $command->table_id : array();
        if ( empty( $table_ids ) ) {
            return new Action_Result_DTO();
        }

        $js                  = $command->js_active;
        $rank                = 0;
        $updates             = 0;
        $latest_season       = $command->latest_season ?? null;
        $constitution_action = $command->constitution_action ?? '';

        foreach ( $table_ids as $table_id ) {
            $team      = $command->team_id[ $table_id ] ?? null;
            $league_id = isset( $command->league_id[ $table_id ] ) ? intval( $command->league_id[ $table_id ] ) : null;

            if ( $js ) {
                ++$rank;
            } else {
                $rank = isset( $command->rank[ $table_id ] ) ? intval( $command->rank[ $table_id ] ) : null;
            }

            $status  = $command->status[ $table_id ] ?? null;
            $profile = $command->profile[ $table_id ] ?? null;

            if ( 'insert' === $constitution_action && null !== $league_id ) {
                $profile  = '0';
                $league   = $league_id > 0 ? $this->league_repository->find_by_id( $league_id ) : null;
                $rank_str = null !== $rank ? (string) $rank : null;
                $inserted = $league ? $this->league_repository->add_team_to_league( (int) $league->id, (int) $team, $latest_season, $rank_str, $status, (int) $profile ) : false;
                if ( $inserted ) {
                    if ( is_int( $inserted ) && $inserted > 0 ) {
                        $captain    = isset( $command->captain[ $table_id ] ) ? (int) $command->captain[ $table_id ] : 0;
                        $match_day  = isset( $command->match_day[ $table_id ] ) ? (string) $command->match_day[ $table_id ] : '';
                        $match_time = isset( $command->match_time[ $table_id ] ) ? (string) $command->match_time[ $table_id ] : '';
                        $this->league_team_repository->update_details( $inserted, $captain, $match_day, $match_time );
                    }
                    ++$updates;
                }
            } elseif ( 'update' === $constitution_action ) {
                $league_team = $table_id ? $this->league_team_repository->find_by_id( (int) $table_id ) : null;
                if ( null !== $league_team && ( $league_id !== $league_team->league_id || intval( $league_team->rank ) !== $rank || $status !== $league_team->status || $profile !== $league_team->get_profile() ) ) {
                    $this->league_team_repository->set_constitution_rank( (int) $table_id, $league_id, $rank, $status, $profile );
                    $league_team->set_constitution_rank( $league_id, $rank, $status, $profile );
                    ++$updates;
                }
            }
        }

        if ( $updates > 0 ) {
            return new Action_Result_DTO(
                message: __( 'Updated', 'racketmanager' ),
                message_type: Admin_Message_Type::SUCCESS,
            );
        }

        return new Action_Result_DTO(
            message: __( 'No updates', 'racketmanager' ),
            message_type: Admin_Message_Type::WARNING,
        );
    }

    /**
     * Handles promotion and relegation processing for submitted league teams.
     *
     * Builds the ranked team list from the command data, validates the selected season and event,
     * prevents duplicate promotion/relegation processing, and delegates the action to the
     * promotion/relegation service.
     *
     * @param Promote_Relegate_League_Teams_Command $command Command containing table, team, league, rank, status, season, event, and JavaScript state data.
     * @param object|null                           $event Event context for the promotion and relegation action, or null to resolve it from the command event ID.
     *
     * @return Action_Result_DTO Result of the promotion/relegation action, including any admin message and message type.
     */
    public function handle_promote_relegate( Promote_Relegate_League_Teams_Command $command, ?object $event ): Action_Result_DTO {
        $table_ids = isset( $command->table_id ) && is_array( $command->table_id ) ? $command->table_id : array();
        if ( empty( $table_ids ) ) {
            return new Action_Result_DTO();
        }

        $js            = $command->js_active;
        $rank          = 0;
        $valid         = true;
        $teams         = array();
        $latest_season = $command->latest_season ?? 0;
        $event_id      = isset( $command->event_id ) ? intval( $command->event_id ) : null;

        if ( $latest_season <= 0 ) {
            return new Action_Result_DTO(
                message: __( 'No season set', 'racketmanager' ),
                message_type: Admin_Message_Type::ERROR,
            );
        }

        if ( null === $event && $event_id ) {
            $event = $this->event_repository->find_by_id( $event_id );
        }

        if ( null === $event ) {
            return new Action_Result_DTO(
                message: __( 'No event set', 'racketmanager' ),
                message_type: Admin_Message_Type::ERROR,
            );
        }

        foreach ( $table_ids as $table_id ) {
            $status = $command->status[ $table_id ] ?? null;
            if ( empty( $rank ) && $status ) {
                $valid = false;
            }

            $team_id   = $command->team_id[ $table_id ] ?? null;
            $league_id = $command->league_id[ $table_id ] ?? null;
            $old_rank  = $command->old_rank[ $table_id ] ?? null;

            if ( $js ) {
                ++$rank;
            } else {
                $rank = $command->rank[ $table_id ] ?? '';
            }

            $team            = new stdClass();
            $team->team_id   = $team_id;
            $team->league_id = $league_id;
            $team->table_id  = $table_id;
            $team->rank      = $rank;
            $team->old_rank  = $old_rank;
            $team->status    = $status;
            $teams[]         = $team;
        }

        if ( ! $valid ) {
            return new Action_Result_DTO(
                message: __( 'Promotion and relegation has already occurred', 'racketmanager' ),
                message_type: Admin_Message_Type::ERROR,
            );
        }

        if ( empty( $teams ) ) {
            return new Action_Result_DTO();
        }

        $result = $this->promotion_relegation_service->promote_and_relegate(
            $event,
            $teams,
            $latest_season
        );
        if ( $result ) {
            return new Action_Result_DTO(
                message: __( 'Promotion and relegation actioned', 'racketmanager' ),
                message_type: Admin_Message_Type::SUCCESS,
            );
        }

        return new Action_Result_DTO(
            message: __( 'Error with promotion and relegation', 'racketmanager' ),
            message_type: Admin_Message_Type::ERROR,
        );
    }

    /**
     * Handles adding selected teams to a league constitution for the specified season.
     *
     * @param Add_Constitution_Teams_Command $command Command containing the league, season, and team identifiers to add.
     *
     * @return Action_Result_DTO Result containing the operation message and admin message type.
     */
    public function handle_add_teams( Add_Constitution_Teams_Command $command ): Action_Result_DTO {
        $teams = isset( $command->team ) && is_array( $command->team ) ? array_values( $command->team ) : array();
        if ( empty( $teams ) ) {
            return new Action_Result_DTO(
                message: __( 'No teams to add', 'racketmanager' ),
                message_type: Admin_Message_Type::WARNING,
            );
        }

        $league_id = $command->league_id ?? 0;
        $league    = $league_id > 0 ? $this->league_repository->find_by_id( $league_id ) : null;
        $season    = $command->season ?? '';
        $messages  = array();
        $errors    = 0;

        foreach ( $teams as $team_id ) {
            $inserted = $league && $this->league_repository->add_team_to_league( (int) $league->id, (int) $team_id, $season, '99', 'NT', 1 );
            $team     = $team_id ? $this->team_repository->find_by_id( (int) $team_id ) : null;
            if ( $inserted ) {
                $messages[] = ( $team?->title ?? $team_id ) . ' ' . __( 'added', 'racketmanager' );
            } else {
                ++$errors;
                $messages[] = ( $team?->title ?? $team_id ) . ' ' . __( 'could not be added', 'racketmanager' );
            }
        }

        return new Action_Result_DTO(
            message: implode( '<br>', $messages ),
            message_type: $errors > 0 ? ( empty( $messages ) || count( $teams ) === $errors ? Admin_Message_Type::ERROR : Admin_Message_Type::WARNING ) : Admin_Message_Type::SUCCESS,
        );
    }

    /**
     * Handles generation of constitution matches for the requested event and season.
     *
     * @param Generate_Constitution_Matches_Command $command Command containing the event and season details used to generate matches.
     * @param object|null                           $event Optional preloaded event object. When null, the event is loaded from the repository using the command event ID.
     *
     * @return Action_Result_DTO Result containing the operation message, message type, and generated match counts when available.
     */
    public function handle_generate_matches( Generate_Constitution_Matches_Command $command, ?object $event ): Action_Result_DTO {
        $event_id = isset( $command->event_id ) ? intval( $command->event_id ) : null;
        $season   = isset( $command->latest_season ) ? intval( $command->latest_season ) : null;

        if ( ! $event_id ) {
            return new Action_Result_DTO(
                message: __( 'No event set', 'racketmanager' ),
                message_type: Admin_Message_Type::ERROR,
            );
        }

        if ( ! $season ) {
            return new Action_Result_DTO(
                message: __( 'No season set', 'racketmanager' ),
                message_type: Admin_Message_Type::ERROR,
            );
        }

        if ( null === $event ) {
            $event = $this->event_repository->find_by_id( $event_id );
        }

        if ( null === $event ) {
            return new Action_Result_DTO(
                message: __( 'No event set', 'racketmanager' ),
                message_type: Admin_Message_Type::ERROR,
            );
        }

        $counts = $this->league_schedule_service->generate_box_league_matches( $event );

        if ( 0 === $counts['scheduled'] ) {
            return new Action_Result_DTO(
                // Translators: %d is the number of leagues skipped.
                message: $counts['skipped'] ? sprintf( _n( 'No leagues scheduled (%d league skipped)', 'No leagues scheduled (%d leagues skipped)', $counts['skipped'], 'racketmanager' ), $counts['skipped'] ) : __( 'No leagues scheduled', 'racketmanager' ),
                message_type: Admin_Message_Type::ERROR,
                flash_data: $counts,
            );
        }

        return new Action_Result_DTO(
            // Translators: %d is the number of leagues skipped.
            message: $counts['skipped'] ? sprintf( _n( 'Matches generated (%d league skipped)', 'Matches generated (%d leagues skipped)', $counts['skipped'], 'racketmanager' ), $counts['skipped'] ) : __( 'Matches generated', 'racketmanager' ),
            message_type: $counts['skipped'] ? Admin_Message_Type::WARNING : Admin_Message_Type::SUCCESS,
            flash_data: $counts,
        );
    }
}
