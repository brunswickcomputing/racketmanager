<?php
declare( strict_types=1 );

namespace Racketmanager\Services\Result;

use Racketmanager\Domain\DTO\Rubber\Rubber_Update_Request;
use Racketmanager\Domain\DTO\Rubber\Rubber_Update_Result;
use Racketmanager\Domain\Fixture\Fixture_Result_Status;
use Racketmanager\Domain\Fixture\Fixture;
use Racketmanager\Domain\Fixture\Exceptions\Fixture_Validation_Exception;
use Racketmanager\Domain\Fixture\Ports\Rubber_Repository_Interface;
use Racketmanager\Domain\Fixture\Player_Selection_Policy;
use Racketmanager\Services\Validator\Score_Validation_Service;
use Racketmanager\Domain\Scoring\Scoring_Context;
use Racketmanager\Services\League_Service;
use Racketmanager\Services\Validator\Player_Validation_Service;

/**
 * Service for managing individual rubber results and updates.
 */
class Rubber_Result_Manager {
    private Score_Validation_Service $score_validator;
    private League_Service $league_service;
    private Rubber_Repository_Interface $rubber_repository;
    private Player_Validation_Service $player_validator;

    /**
     * Constructor.
     *
     * @param Score_Validation_Service    $score_validator Score validator.
     * @param League_Service              $league_service League service.
     * @param Rubber_Repository_Interface $rubber_repository Rubber repository.
     * @param Player_Validation_Service   $player_validator Player validator.
     */
    public function __construct(
        Score_Validation_Service $score_validator,
        League_Service $league_service,
        Rubber_Repository_Interface $rubber_repository,
        Player_Validation_Service $player_validator
    ) {
        $this->score_validator   = $score_validator;
        $this->league_service    = $league_service;
        $this->rubber_repository = $rubber_repository;
        $this->player_validator  = $player_validator;
    }

    /**
     * Handle the update of a single rubber.
     *
     * @param Fixture               $fixture Fixture.
     * @param Rubber_Update_Request $request Update request.
     * @param array                 $dummy_players Dummy players.
     *
     * @return Rubber_Update_Result
     * @throws Fixture_Validation_Exception When validation fails.
     */
    public function handle_rubber_update( Fixture $fixture, Rubber_Update_Request $request, array $dummy_players = [] ): Rubber_Update_Result {
        $rubber = $this->rubber_repository->find_by_id( $request->rubber_id );
        if ( ! $rubber ) {
            throw new Fixture_Validation_Exception( [ __( 'Rubber not found', 'racketmanager' ) ] ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }

        if ( (int) $rubber->get_match_id() !== (int) $fixture->get_id() ) {
            throw new Fixture_Validation_Exception( [ __( 'Rubber does not belong to this fixture', 'racketmanager' ) ] ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }

        $league = $this->league_service->get_league( $fixture->get_league_id() );

        $result_status = $request->result_status ?? Fixture_Result_Status::from_form_value( $request->rubber_status );

        // 1. Handle Dummy Players
        $players = $this->player_validator->apply_dummy_players( $league->type ?? '', $result_status, $request->players, $dummy_players );

        // 2. Validate Players Involved
        if ( ! $request->is_cancelled && ! $request->is_withdrawn && Player_Selection_Policy::requires_players( $result_status ) ) {
            $player_numbers = [ 1 ];
            if ( $request->rubber_type && ( str_contains( $request->rubber_type, 'D' ) || str_contains( $request->rubber_type, 'X' ) ) ) {
                $player_numbers[] = 2;
            }

            $this->player_validator->validate_players_involved( [ $request->rubber_number => $players ], $player_numbers, $request->rubber_number, false, false, $request->rubber_type, $league->type ?? null, $result_status->is_walkover() );
        }

        // 3. Validate Score
        $scoring_context = new Scoring_Context(
            num_sets_to_win: (int) $league->num_sets_to_win,
            scoring_type: $league->scoring ?? 'TB',
            point_rule: $league->get_point_rule(),
            is_championship: $league->is_championship,
            final_round: $fixture->get_final(),
            num_rubbers: (int) $league->num_rubbers,
            leg: $fixture->get_leg(),
            num_sets: (int) $league->num_sets
        );

        $set_prefix = 'set_' . $request->rubber_number . '_';
        $this->score_validator->validate( $scoring_context, $request->sets, $result_status, $set_prefix, $request->rubber_number );

        $errors   = $this->score_validator->get_err_msgs();
        $err_flds = $this->score_validator->get_err_flds();

        if ( $this->player_validator->get_error() ) {
            $errors   = array_merge( $errors, $this->player_validator->get_err_msgs() );
            $err_flds = array_merge( $err_flds, $this->player_validator->get_err_flds() );
            $this->player_validator->clear_errors();
        }

        if ( ! empty( $errors ) ) {
            // phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped
            throw new Fixture_Validation_Exception(
                $errors,
                $err_flds
            );
            // phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }

        $sets   = $this->score_validator->get_sets();
        $stats  = $this->score_validator->get_stats();
        $points = $this->score_validator->get_points();

        // 4. Custom data (status flags are written by the typed status).
        $custom = [
            'sets'  => $sets,
            'stats' => $stats,
        ];

        // 5. Calculate Result
        $points['home']['team'] = $fixture->get_home_team();
        $points['away']['team'] = $fixture->get_away_team();
        $calc_result            = $rubber->calculate_result( $points, $league->get_point_rule(), (int) $league->num_sets );

        $fixture->record_rubber_result(
            $rubber,
            (float) $calc_result->home,
            (float) $calc_result->away,
            (int) $calc_result->winner,
            (int) $calc_result->loser,
            null,
            $custom,
            $players,
            $result_status
        );

        return new Rubber_Update_Result(
            rubber_id: $request->rubber_id,
            home_points: (float) $calc_result->home,
            away_points: (float) $calc_result->away,
            winner_id: $calc_result->winner ? (int) $calc_result->winner : null,
            players: $players,
            sets: $sets,
            status: $rubber->get_status(),
            custom: $rubber->get_custom(),
            stats: $stats
        );
    }
}
