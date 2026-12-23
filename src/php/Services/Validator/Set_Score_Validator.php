<?php
declare( strict_types=1 );

namespace Racketmanager\Services\Validator;

use Racketmanager\Domain\Enums\Fixture_Status;
use Racketmanager\Domain\Fixture\Fixture_Result_Status;

/**
 * Handles individual set score validation logic.
 */
class Set_Score_Validator {
    private bool $error         = false;
    private array $err_flds     = [];
    private array $err_msgs     = [];
    private bool $completed_set = false;

    /**
     * Validates an individual set score array against set rules and match status.
     *
     * @param array                      $set Set score data with player1, player2, and tiebreak keys.
     * @param string                     $set_prefix Prefix string for identifying set score form fields in error reporting.
     * @param object                     $set_info Set info object containing scoring rules and thresholds.
     * @param Fixture_Result_Status|null $match_status Result status value object, if any.
     *
     * @return array Validated set data with completion flag and set type.
     */
    public function validate_set( array $set, string $set_prefix, object $set_info, ?Fixture_Result_Status $match_status ): array {
        $this->reset_state();
        $set = $this->adjust_scores_by_status( $set, $set_info->set_type, $match_status );

        $completed_set = false;
        if ( ! is_null( $set['player1'] ) || ! is_null( $set['player2'] ) ) {
            if ( 'null' === $set_info->set_type ) {
                $this->validate_null_set_type( $set, $set_prefix );
            } elseif ( null !== $match_status && ( $match_status->is_shared() || Fixture_Status::WITHDRAWN === $match_status->status ) ) {
                $set['player1']  = '';
                $set['player2']  = '';
                $set['tiebreak'] = '';
            } elseif ( 'S' === $set['player1'] || 'S' === $set['player2'] ) {
                $this->validate_shared_scores( $set, $set_prefix );
            } elseif ( '' === $set['player1'] || '' === $set['player2'] ) {
                if ( null === $match_status || ! $match_status->is_retired() ) {
                    $this->validate_partially_empty_scores( $set, $set_prefix, $match_status );
                } elseif ( '' !== $set['player1'] || '' !== $set['player2'] ) {
                    $completed_set = true;
                }
            } elseif ( $set['player1'] === $set['player2'] ) {
                $this->validate_identical_scores( $set_prefix, $match_status );
            } elseif ( $set['player1'] > $set['player2'] ) {
                $this->validate_set_score(
                    $set,
                    $set_prefix,
                    (object) [
                        'team_1' => 'player1',
                        'team_2' => 'player2',
                    ],
                    $set_info,
                    $match_status
                );
                $completed_set = $this->completed_set;
            } elseif ( $set['player1'] < $set['player2'] ) {
                $this->validate_set_score(
                    $set,
                    $set_prefix,
                    (object) [
                        'team_1' => 'player2',
                        'team_2' => 'player1',
                    ],
                    $set_info,
                    $match_status
                );
                $completed_set = $this->completed_set;
            }
        }

        $set['completed'] = $completed_set;
        $set['settype']   = $set_info->set_type;

        return $set;
    }

    /**
     * Resets internal error flags, field lists, error messages, and set completion status.
     *
     * @return void
     */
    private function reset_state(): void {
        $this->error         = false;
        $this->err_flds      = [];
        $this->err_msgs      = [];
        $this->completed_set = false;
    }

    /**
     * Adjusts set score fields according to result status and set type.
     *
     * @param array                      $set Raw set score data.
     * @param string                     $set_type Type of set being played.
     * @param Fixture_Result_Status|null $match_status Result status value object, if any.
     *
     * @return array Adjusted set score data.
     */
    private function adjust_scores_by_status( array $set, string $set_type, ?Fixture_Result_Status $match_status ): array {
        $retired   = null !== $match_status && $match_status->is_retired();
        $walkover  = null !== $match_status && $match_status->is_walkover();
        $cancelled = null !== $match_status && $match_status->is_cancelled();
        $abandoned = null !== $match_status && $match_status->is_abandoned();

        if ( $walkover ) {
            if ( 'null' === $set_type ) {
                $set['player1'] = '';
                $set['player2'] = '';
            } else {
                $set['player1'] = null;
                $set['player2'] = null;
            }
            $set['tiebreak'] = '';
        } elseif ( $retired || $abandoned ) {
            if ( 'null' === $set_type ) {
                $set['player1']  = '';
                $set['player2']  = '';
                $set['tiebreak'] = '';
            }
        } elseif ( $cancelled ) {
            $set['player1'] = null;
            $set['player2'] = null;
        }

        return $set;
    }

    /**
     * Validates that sets designated as null type contain no entered scores or tiebreaks.
     *
     * @param array  $set Set score data.
     * @param string $set_prefix Prefix identifying the set form fields in error reporting.
     *
     * @return void
     */
    private function validate_null_set_type( array $set, string $set_prefix ): void {
        if ( '' !== $set['player1'] ) {
            $this->error      = true;
            $this->err_flds[] = $set_prefix . 'player1';
            $this->err_msgs[] = __( 'Set score should be empty', 'racketmanager' );
        }
        if ( '' !== $set['player2'] ) {
            $this->error      = true;
            $this->err_flds[] = $set_prefix . 'player2';
            $this->err_msgs[] = __( 'Set score should be empty', 'racketmanager' );
        }
        if ( '' !== ( $set['tiebreak'] ?? '' ) ) {
            $this->error      = true;
            $this->err_flds[] = $set_prefix . 'tiebreak';
            $this->err_msgs[] = __( 'Tie break should be empty', 'racketmanager' );
        }
    }

    /**
     * Validates that both player scores are marked as shared when one player score is shared.
     *
     * @param array  $set Set score data.
     * @param string $set_prefix Prefix identifying the set form fields in error reporting.
     *
     * @return void
     */
    private function validate_shared_scores( array $set, string $set_prefix ): void {
        if ( 'S' !== $set['player1'] ) {
            $this->error      = true;
            $this->err_flds[] = $set_prefix . 'player1';
            $this->err_msgs[] = __( 'Both scores must be shared', 'racketmanager' );
        }
        if ( 'S' !== $set['player2'] ) {
            $this->error      = true;
            $this->err_flds[] = $set_prefix . 'player2';
            $this->err_msgs[] = __( 'Both scores must be shared', 'racketmanager' );
        }
    }

    /**
     * Validates that set scores are not identical unless allowed by non-standard match status.
     *
     * @param string                     $set_prefix Prefix identifying the set form fields in error reporting.
     * @param Fixture_Result_Status|null $match_status Result status value object, if any.
     *
     * @return void
     */
    private function validate_identical_scores( string $set_prefix, ?Fixture_Result_Status $match_status ): void {
        $retired   = null !== $match_status && $match_status->is_retired();
        $walkover  = null !== $match_status && $match_status->is_walkover();
        $abandoned = null !== $match_status && $match_status->is_abandoned();

        if ( ! $retired && ! $walkover && ! $abandoned ) {
            $this->error      = true;
            $this->err_flds[] = $set_prefix . 'player1';
            $this->err_flds[] = $set_prefix . 'player2';
            $this->err_msgs[] = __( 'Set scores must be different', 'racketmanager' );
        }
    }

    /**
     * Validates score bounds, game differences, and tiebreak requirements for a set.
     *
     * @param array                      $set Set score data.
     * @param string                     $set_prefix Prefix identifying the set form fields in error reporting.
     * @param object                     $teams Object identifying winning player (team_1) and losing player (team_2).
     * @param object                     $set_info Scoring rules and thresholds for the set.
     * @param Fixture_Result_Status|null $match_status Result status value object, if any.
     *
     * @return void
     */
    private function validate_set_score( array $set, string $set_prefix, object $teams, object $set_info, ?Fixture_Result_Status $match_status = null ): void {
        $team_1           = $teams->team_1;
        $team_2           = $teams->team_2;
        $tiebreak_allowed = $set_info->tiebreak_allowed;
        $tiebreak_set     = $set_info->tiebreak_set;
        $max_win          = $set_info->max_win;
        $min_win          = $set_info->min_win;
        $max_loss         = $set_info->max_loss;
        $min_loss         = $set_info->min_loss;
        $abandoned        = null !== $match_status && $match_status->is_abandoned();

        $this->completed_set = true;

        if ( $abandoned && $set[ $team_1 ] < $min_win ) {
            $this->completed_set = false;
        } elseif ( ! $this->check_score_too_high( $set, $set_prefix, $team_1, $max_win ) ) {
            if ( $abandoned && intval( $set[ $team_1 ] ) === intval( $min_win ) && $max_win !== $min_win && intval( $set[ $team_2 ] ) === intval( $min_win ) - 1 ) {
                $this->completed_set = false;
            } else {
                $rules = (object) [
                    'min_win'      => $min_win,
                    'min_loss'     => $min_loss,
                    'max_win'      => $max_win,
                    'max_loss'     => $max_loss,
                    'match_status' => $match_status,
                ];
                $this->check_game_difference( $set, $set_prefix, $teams, $rules );
                $this->validate_tiebreak_score( $set, $set_prefix, $tiebreak_allowed, $tiebreak_set );
            }
        }
    }

    /**
     * Validates whether the winning score exceeds the maximum permitted win score.
     *
     * @param array  $set Set score data.
     * @param string $set_prefix Prefix identifying the set form fields in error reporting.
     * @param string $team_1 Key for the winning player score.
     * @param int    $max_win Maximum allowable winning score.
     *
     * @return bool True if winning score exceeds maximum, false otherwise.
     */
    private function check_score_too_high( array $set, string $set_prefix, string $team_1, int $max_win ): bool {
        if ( $set[ $team_1 ] > $max_win ) {
            $this->error      = true;
            $this->err_msgs[] = __( 'Winning set score too high', 'racketmanager' );
            $this->err_flds[] = $set_prefix . $team_1;

            return true;
        }

        return false;
    }

    /**
     * Validates that the difference between winning and losing scores satisfies the required margin.
     *
     * @param array  $set Set score data.
     * @param string $set_prefix Prefix identifying the set form fields in error reporting.
     * @param object $teams Object identifying winning player (team_1) and losing player (team_2).
     * @param object $rules Rules object specifying min/max win/loss thresholds and match status.
     *
     * @return void
     */
    private function check_game_difference( array $set, string $set_prefix, object $teams, object $rules ): void {
        $team_1       = $teams->team_1;
        $team_2       = $teams->team_2;
        $min_win      = $rules->min_win;
        $min_loss     = $rules->min_loss;
        $max_win      = $rules->max_win;
        $max_loss     = $rules->max_loss;
        $match_status = $rules->match_status;

        $game_diff_msg = __( 'Games difference incorrect', 'racketmanager' );

        if ( intval( $set[ $team_1 ] ) === $max_win ) {
            if ( $set[ $team_2 ] < $max_loss && $max_win !== $min_win ) {
                $this->error      = true;
                $this->err_msgs[] = $game_diff_msg;
                $this->err_flds[] = $set_prefix . $team_1;
                $this->err_flds[] = $set_prefix . $team_2;
            }
        } elseif ( intval( $set[ $team_1 ] ) === $min_win && intval( $set[ $team_2 ] ) > $max_loss ) {
            $this->error      = true;
            $this->err_msgs[] = $game_diff_msg;
            $this->err_flds[] = $set_prefix . $team_1;
            $this->err_flds[] = $set_prefix . $team_2;
        } elseif ( intval( $set[ $team_1 ] ) > $min_win ) {
            if ( intval( $set[ $team_2 ] ) < $min_loss ) {
                $this->error      = true;
                $this->err_msgs[] = $game_diff_msg;
                $this->err_flds[] = $set_prefix . $team_1;
                $this->err_flds[] = $set_prefix . $team_2;
            } elseif ( ( intval( $set[ $team_1 ] ) - 2 ) !== intval( $set[ $team_2 ] ) && ! ( null !== $match_status && $match_status->is_retired() && null !== $match_status->side ) ) {
                $this->error      = true;
                $this->err_msgs[] = $game_diff_msg;
                $this->err_flds[] = $set_prefix . $team_2;
            }
        }
    }

    /**
     * Validates the tiebreak score when tiebreak rules are active or required.
     *
     * @param array    $set Set score data.
     * @param string   $set_prefix Prefix identifying the set form fields in error reporting.
     * @param bool     $tiebreak_allowed Whether tiebreaks are allowed for this set type.
     * @param int|null $tiebreak_set Score at which a tiebreak is played, if applicable.
     *
     * @return void
     */
    private function validate_tiebreak_score( array $set, string $set_prefix, bool $tiebreak_allowed, ?int $tiebreak_set ): void {
        if ( null === $tiebreak_set ) {
            return;
        }
        $tie_break_score_required = __( 'Tie break score required', 'racketmanager' );
        $tie_break_whole_number   = __( 'Tie break score must be whole number', 'racketmanager' );

        $is_tiebreak_score_needed = ( intval( $set['player1'] ) > $tiebreak_set && intval( $set['player2'] ) === $tiebreak_set ) || ( intval( $set['player1'] ) === $tiebreak_set && intval( $set['player2'] ) > $tiebreak_set );

        if ( ( $set['tiebreak'] ?? '' ) > '' ) {
            if ( ! $tiebreak_allowed ) {
                $this->error      = true;
                $this->err_msgs[] = __( 'Tie break score should be empty', 'racketmanager' );
                $this->err_flds[] = $set_prefix . 'tiebreak';
            } elseif ( ! is_numeric( $set['tiebreak'] ) || strval( round( (float) $set['tiebreak'] ) ) !== $set['tiebreak'] ) {
                $this->error      = true;
                $this->err_msgs[] = $tie_break_whole_number;
                $this->err_flds[] = $set_prefix . 'tiebreak';
            }
        } elseif ( $is_tiebreak_score_needed && $tiebreak_allowed ) {
            $this->error      = true;
            $this->err_msgs[] = $tie_break_score_required;
            $this->err_flds[] = $set_prefix . 'tiebreak';
        }
    }

    /**
     * Validates that incomplete set scores are reported as errors unless allowed by match status.
     *
     * @param array                      $set Set score data.
     * @param string                     $set_prefix Prefix identifying the set form fields in error reporting.
     * @param Fixture_Result_Status|null $match_status Result status value object, if any.
     *
     * @return void
     */
    private function validate_partially_empty_scores( array $set, string $set_prefix, ?Fixture_Result_Status $match_status ): void {
        $retired  = null !== $match_status && $match_status->is_retired();
        $walkover = null !== $match_status && $match_status->is_walkover();

        if ( ! $retired && ! $walkover ) {
            $this->error = true;
            if ( '' === $set['player1'] ) {
                $this->err_flds[] = $set_prefix . 'player1';
                $this->err_msgs[] = __( 'Set score not entered', 'racketmanager' );
            }
            if ( '' === $set['player2'] ) {
                $this->err_flds[] = $set_prefix . 'player2';
                $this->err_msgs[] = __( 'Set score not entered', 'racketmanager' );
            }
        }
    }

    /**
     * Gets whether a validation error was encountered.
     *
     * @return bool True if validation failed with errors, false otherwise.
     */
    public function get_error(): bool {
        return $this->error;
    }

    /**
     * Gets the list of form field names that failed validation.
     *
     * @return array List of error field identifiers.
     */
    public function get_err_flds(): array {
        return $this->err_flds;
    }

    /**
     * Gets the list of error messages generated during validation.
     *
     * @return array List of human-readable error messages.
     */
    public function get_err_msgs(): array {
        return $this->err_msgs;
    }
}
