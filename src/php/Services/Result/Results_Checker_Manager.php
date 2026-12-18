<?php
declare( strict_types=1 );

namespace Racketmanager\Services\Result;

use Racketmanager\Domain\Ports\Clock_Interface;
use Racketmanager\Application\Fixture\Ports\Results_Checker_Manager_Interface;
use Racketmanager\Domain\Result\Results_Checker;
use Racketmanager\Domain\Enums\Results_Checker_Status;
use Racketmanager\Domain\Competition\Ports\League_Repository_Interface;
use Racketmanager\Domain\Result\Ports\Results_Checker_Repository_Interface;
use Racketmanager\Services\Fixture\Fixture_Result_Manager;
use Racketmanager\Domain\Fixture\Ports\Fixture_Repository_Interface;
use Racketmanager\Domain\Result\Result;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Events\Domain_Event_Dispatcher_Interface;
use Racketmanager\Domain\Fixture\Events\Result_Error_Detected_Event;

/**
 * Manager for Result Checker workflows
 */
class Results_Checker_Manager implements Results_Checker_Manager_Interface {
    /**
     * @param Results_Checker_Repository_Interface $repository         Repository.
     * @param Fixture_Result_Manager               $result_manager     Result manager.
     * @param League_Repository_Interface          $league_repository  League repository.
     * @param Fixture_Repository_Interface         $fixture_repository Fixture repository.
     * @param Domain_Event_Dispatcher_Interface    $event_dispatcher   Event dispatcher.
     * @param Clock_Interface                      $clock Clock.
     */
    public function __construct(
        private readonly Results_Checker_Repository_Interface $repository,
        private readonly Fixture_Result_Manager $result_manager,
        private readonly League_Repository_Interface $league_repository,
        private readonly Fixture_Repository_Interface $fixture_repository,
        private readonly Domain_Event_Dispatcher_Interface $event_dispatcher,
        private Clock_Interface $clock
    ) {}

    /**
     * Approve a result checker entry
     *
     * @param Results_Checker $checker Entity.
     */
    public function approve( Results_Checker $checker ): void {
        $checker->approve( get_current_user_id() );
        $this->repository->save( $checker );
    }

    /**
     * Handle a result checker entry (apply penalties)
     *
     * @param Results_Checker $checker Entity.
     */
    public function handle( Results_Checker $checker ): void {
        if ( $checker->is_match_error() ) {
            $this->handle_match_error( $checker );
        } else {
            $this->handle_player_error( $checker );
        }
    }

    /**
     * Handle match error (late results)
     *
     * @param Results_Checker $checker Entity.
     */
    private function handle_match_error( Results_Checker $checker ): void {
        $league = $this->league_repository->find_by_id( $checker->league_id );
        if ( ! $league ) {
            return;
        }

        $point_rules = $league->get_point_rule();
        $penalty     = (float) ( $point_rules['result_late'] ?? $point_rules['late_result'] ?? 0 );
        $match       = $this->fixture_repository->find_by_id( $checker->match_id );
        if ( ! $match instanceof Fixture ) {
            return;
        }

        if ( $penalty > 0 ) {
            $this->result_manager->apply_penalty( $match, 'home', (int) $penalty );

            $result = new Result(
                home_points: (float) $match->get_home_points(),
                away_points: (float) $match->get_away_points(),
                winner_id: $match->get_winner_id(),
                loser_id: $match->get_loser_id(),
                status: $match->get_status(),
                custom: $match->get_custom() ?: []
            );
            $this->result_manager->update_result( $match, $result, $match->get_confirmed() );

            $this->event_dispatcher->dispatch( new Result_Error_Detected_Event( $checker->id, $match->get_id(), $penalty, $this->clock->now() ) );
        }

        $checker->handle( get_current_user_id() );
        $this->repository->save( $checker );
    }

    /**
     * Handle player error (invalid players)
     *
     * @param Results_Checker $checker Entity.
     */
    private function handle_player_error( Results_Checker $checker ): void {
        $league = $this->league_repository->find_by_id( $checker->league_id );
        if ( ! $league ) {
            return;
        }

        $point_rules = $league->get_point_rule();
        $penalty     = (float) ( $point_rules['player_error'] ?? 0 );
        $match       = $this->fixture_repository->find_by_id( $checker->match_id );
        if ( ! $match instanceof Fixture ) {
            return;
        }

        if ( $penalty > 0 ) {
            $comment = sprintf(
                /* translators: %s penalty points */
                __( 'Points deducted: %s', 'racketmanager' ),
                $penalty
            );

            $this->result_manager->apply_penalty( $match, 'home', (int) $penalty );

            $comments = $match->get_comments();
            if ( ! is_array( $comments ) ) {
                $comments = array( 'result' => $comment );
            } elseif ( empty( $comments['result'] ) ) {
                $comments['result'] = $comment;
            } else {
                $comments['result'] .= "\n" . $comment;
            }

            $match->set_comments( $comments );

            $result = new Result(
                home_points: (float) $match->get_home_points(),
                away_points: (float) $match->get_away_points(),
                winner_id: $match->get_winner_id(),
                loser_id: $match->get_loser_id(),
                status: $match->get_status(),
                custom: $match->get_custom() ?: []
            );
            $this->result_manager->update_result( $match, $result, $match->get_confirmed() );

            $this->event_dispatcher->dispatch( new Result_Error_Detected_Event( $checker->id, $match->get_id(), $penalty, $this->clock->now() ) );
        }

        $checker->handle( get_current_user_id() );
        $this->repository->save( $checker );
    }
}
