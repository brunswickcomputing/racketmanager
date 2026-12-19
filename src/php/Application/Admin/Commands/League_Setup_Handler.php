<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Admin\Commands;

use Racketmanager\Application\Competition\Ports\Competition_League_Setup_Interface;
use Racketmanager\Application\Admin\DTO\Action_Result_DTO;
use Racketmanager\Application\Admin\DTO\Admin_Message;
use Racketmanager\Application\Admin\DTO\Admin_Message_Type;
use Racketmanager\Domain\Shared\Date_Util;
use Racketmanager\Domain\Competition\Exceptions\Competition_Not_Found_Exception;
use Racketmanager\Domain\Season\Exceptions\Season_Not_Found_Exception;
use Racketmanager\Domain\Competition\Ports\Event_Repository_Interface;

/**
 * Handles league setup tasks that update season configuration and derived league data.
 *
 * Coordinates competition season updates, propagates match date changes to related events,
 * and delegates league rating calculation to the competition service.
 */
final readonly class League_Setup_Handler {
    /**
     * Initialises the service with required competition and event dependencies.
     *
     * @param Competition_League_Setup_Interface $competition_service Service used to manage competition-related operations.
     * @param Event_Repository_Interface         $event_repository Repository used to access event data.
     *
     * @return void
     */
    public function __construct(
        private Competition_League_Setup_Interface $competition_service,
        private Event_Repository_Interface $event_repository
    ) {
    }

    /**
     * Handles updating match dates for a competition season and propagates the updated dates to related events.
     *
     * @param Set_League_Match_Dates_Command $command Command containing the competition ID, season, and match dates to apply.
     *
     * @return Action_Result_DTO Result of the match date update operation, including any relevant admin message and status.
     */
    public function handle_match_dates( Set_League_Match_Dates_Command $command ): Action_Result_DTO {
        $competition_id = $command->competition_id;
        $season         = $command->season;
        if ( null === $command->match_dates ) {
            return new Action_Result_DTO();
        }

        try {
            $competition = $this->competition_service->get_competition( $competition_id );
        } catch ( Competition_Not_Found_Exception $e ) {
            return new Action_Result_DTO(
                message: $e->getMessage(),
                message_type: Admin_Message_Type::ERROR,
            );
        }

        $current_season = $competition->get_season_by_name( (string) $season );
        if ( null === $current_season ) {
            return new Action_Result_DTO(
                message: Admin_Message::SEASON_NOT_FOUND->value,
                message_type: Admin_Message_Type::ERROR,
            );
        }

        $current_season['match_dates'] = $command->match_dates;
        $seasons                       = $competition->get_seasons();
        $seasons[ $season ]            = $current_season;
        $updates                       = $this->competition_service->update_seasons( $competition, $seasons );
        if ( ! $updates ) {
            return new Action_Result_DTO(
                message: Admin_Message::NO_UPDATES->value,
                message_type: Admin_Message_Type::WARNING,
            );
        }

        $events = $this->competition_service->get_events_for_competition( $competition_id, $season );
        foreach ( $events as $competition_event ) {
            $event_seasons = $competition_event->get_seasons();
            if ( empty( $competition_event->offset ) ) {
                $match_dates = $current_season['match_dates'];
            } else {
                $match_dates = array();
                $i           = 0;
                foreach ( $current_season['match_dates'] as $match_date ) {
                    $match_dates[ $i ] = Date_Util::amend_date( strval( $match_date ), intval( $competition_event->offset ), '+', 'week' );
                    ++$i;
                }
            }
            $event_seasons[ $season ]['match_dates'] = $match_dates;
            $event_changed                           = $competition_event->update_seasons( $event_seasons );
            if ( $event_changed && ! empty( $competition_event->id ) ) {
                $this->event_repository->update_seasons( (int) $competition_event->id, $event_seasons );
            }
        }

        return new Action_Result_DTO(
            message: Admin_Message::MATCH_DATES_UPDATED->value,
            message_type: Admin_Message_Type::SUCCESS,
        );
    }

    /**
     * Handles league rating calculation for the requested competition and season.
     *
     * @param Calculate_League_Ratings_Command $command Command containing the competition and season identifiers used for rating calculation.
     *
     * @return Action_Result_DTO Result containing the admin message and status for the rating calculation action.
     */
    public function handle_ratings( Calculate_League_Ratings_Command $command ): Action_Result_DTO {
        $competition_id = isset( $command->competition_id ) ? intval( $command->competition_id ) : null;
        $season         = isset( $command->season ) ? intval( $command->season ) : null;

        try {
            $this->competition_service->calculate_team_ratings( $competition_id, $season );

            return new Action_Result_DTO(
                message: Admin_Message::LEAGUE_RATINGS_SET->value,
                message_type: Admin_Message_Type::SUCCESS,
            );
        } catch ( Competition_Not_Found_Exception | Season_Not_Found_Exception $e ) {
            return new Action_Result_DTO(
                message: $e->getMessage(),
                message_type: Admin_Message_Type::ERROR,
            );
        }
    }
}
