<?php
declare( strict_types=1 );

namespace Racketmanager\Services\Validator;

use Racketmanager\Domain\Enums\Fixture_Status;
use Racketmanager\Domain\Fixture\Fixture_Result_Status;
use Racketmanager\Domain\Scoring\Scoring_Context;

/**
 * Handles match-level score awards and statistics updates.
 */
class Fixture_Result_Validator {
    /**
     * Handles match-level point and game/set statistical awards for non-standard match statuses.
     *
     * @param Scoring_Context            $context Scoring context containing point rules.
     * @param Fixture_Result_Status|null $status Match result status value object.
     * @param object                     $match_info Information about sets and games required to win.
     * @param array                      &$stats Statistics tracking sets and games won.
     * @param array                      &$points Point allocations for home, away, shared, and split totals.
     * @param mixed                      &$home_score Match score accumulator for the home team.
     * @param mixed                      &$away_score Match score accumulator for the away team.
     *
     * @return void
     */
    public function handle_match_status_awards( Scoring_Context $context, ?Fixture_Result_Status $status, object $match_info, array &$stats, array &$points, &$home_score, &$away_score ): void {
        if ( null === $status ) {
            return;
        }
        $walkover_rubber_penalty = $this->calculate_walkover_penalty( $context );

        switch ( $status->status ) {
            case Fixture_Status::WALKOVER:
                if ( null !== $status->side ) {
                    $this->handle_walkover_award( $status->side, $match_info, $walkover_rubber_penalty, $stats, $points, $home_score, $away_score );
                }
                break;
            case Fixture_Status::RETIRED:
                if ( null !== $status->side ) {
                    $this->handle_retirement_award( $status->side, $match_info->num_sets_to_win, $stats, $points, $home_score, $away_score );
                }
                break;
            case Fixture_Status::INVALID:
                if ( null !== $status->side ) {
                    $this->handle_invalid_status_award( $status->side, $match_info, $walkover_rubber_penalty, $stats, $points, $home_score, $away_score );
                }
                break;
            case Fixture_Status::SHARED:
            case Fixture_Status::WITHDRAWN:
            case Fixture_Status::CANCELLED:
            case Fixture_Status::ABANDONED:
                $this->handle_miscellaneous_status_awards( $context, $status->status, $match_info->num_sets_to_win, $points, $home_score, $away_score );
                break;
            default:
                break;
        }
    }

    /**
     * Calculates the point penalty applied for a walkover rubber.
     *
     * @param Scoring_Context $context Scoring context containing point rules.
     *
     * @return int Walkover point penalty.
     */
    private function calculate_walkover_penalty( Scoring_Context $context ): int {
        if ( ! empty( $context->point_rule['forwalkover_rubber'] ) ) {
            return (int) $context->point_rule['forwalkover_rubber'];
        }

        return 0;
    }

    /**
     * Awards sets, games, and points for a walkover to the winning side.
     *
     * @param string $side Winning side ('home' or 'away') receiving the walkover.
     * @param object $match_info Information about sets and games required to win.
     * @param int    $walkover_rubber_penalty Penalty points deducted from the defaulting side.
     * @param array  &$stats Statistics tracking sets and games won.
     * @param array  &$points Point allocations including walkover flags.
     * @param mixed  &$home_score Match score accumulator for the home team.
     * @param mixed  &$away_score Match score accumulator for the away team.
     *
     * @return void
     */
    private function handle_walkover_award( string $side, object $match_info, int $walkover_rubber_penalty, array &$stats, array &$points, &$home_score, &$away_score ): void {
        $num_sets_to_win  = $match_info->num_sets_to_win;
        $num_games_to_win = $match_info->num_games_to_win;

        if ( 'home' === $side ) {
            $stats['sets']['home']     += $num_sets_to_win;
            $points['home']['sets']    += $num_sets_to_win;
            $points['away']['walkover'] = true;
            $home_score                += $num_sets_to_win;
            $away_score                -= $walkover_rubber_penalty;
            $stats['games']['home']    += $num_games_to_win * $num_sets_to_win;
        } else {
            $stats['sets']['away']     += $num_sets_to_win;
            $points['away']['sets']    += $num_sets_to_win;
            $points['home']['walkover'] = true;
            $away_score                += $num_sets_to_win;
            $home_score                -= $walkover_rubber_penalty;
            $stats['games']['away']    += $num_games_to_win * $num_sets_to_win;
        }
    }

    /**
     * Awards sets and points when one player/team retires.
     *
     * @param string $side Retiring side ('home' or 'away').
     * @param int    $num_sets_to_win Number of sets required to win the match.
     * @param array  &$stats Statistics tracking sets and games won.
     * @param array  &$points Point allocations including retirement flags.
     * @param mixed  &$home_score Match score accumulator for the home team.
     * @param mixed  &$away_score Match score accumulator for the away team.
     *
     * @return void
     */
    private function handle_retirement_award( string $side, int $num_sets_to_win, array &$stats, array &$points, &$home_score, &$away_score ): void {
        if ( 'home' === $side ) {
            $points['home']['retired'] = true;
            $points['away']['sets']    = $num_sets_to_win;
            $stats['sets']['away']     = $num_sets_to_win;
            $away_score                = $num_sets_to_win;
        } else {
            $points['away']['retired'] = true;
            $points['home']['sets']    = $num_sets_to_win;
            $stats['sets']['home']     = $num_sets_to_win;
            $home_score                = $num_sets_to_win;
        }
    }

    /**
     * Handles points and statistics adjustments when player(s) are marked invalid.
     *
     * @param string $side Ineligible side ('home', 'away', or 'both').
     * @param object $match_info Information about sets and games required to win.
     * @param int    $walkover_rubber_penalty Penalty points deducted from the defaulting side.
     * @param array  &$stats Statistics tracking sets and games won.
     * @param array  &$points Point allocations including invalid player flags.
     * @param mixed  &$home_score Match score accumulator for the home team.
     * @param mixed  &$away_score Match score accumulator for the away team.
     *
     * @return void
     */
    private function handle_invalid_status_award( string $side, object $match_info, int $walkover_rubber_penalty, array &$stats, array &$points, &$home_score, &$away_score ): void {
        $num_sets_to_win  = $match_info->num_sets_to_win;
        $num_games_to_win = $match_info->num_games_to_win;

        if ( 'away' === $side ) {
            $stats['sets']['home']     = $num_sets_to_win;
            $points['home']['sets']    = $num_sets_to_win;
            $points['away']['invalid'] = true;
            $home_score                = $num_sets_to_win;
            $away_score               -= $walkover_rubber_penalty;
            $stats['games']['home']    = $num_games_to_win * $num_sets_to_win;
            $stats['games']['away']    = 0;
        } elseif ( 'home' === $side ) {
            $stats['sets']['away']     = $num_sets_to_win;
            $points['away']['sets']    = $num_sets_to_win;
            $points['home']['invalid'] = true;
            $away_score                = $num_sets_to_win;
            $home_score               -= $walkover_rubber_penalty;
            $stats['games']['away']    = $num_games_to_win * $num_sets_to_win;
            $stats['games']['home']    = 0;
        } else {
            $stats['sets']['home']     = 0;
            $points['home']['sets']    = 0;
            $stats['sets']['away']     = 0;
            $points['away']['sets']    = 0;
            $points['both']['invalid'] = true;
            $away_score                = $walkover_rubber_penalty;
            $home_score                = $walkover_rubber_penalty;
            $stats['games']['away']    = 0;
            $stats['games']['home']    = 0;
        }
    }

    /**
     * Handles points and statistics adjustments for miscellaneous non-standard statuses.
     *
     * @param Scoring_Context $context Scoring context containing set configuration.
     * @param Fixture_Status  $match_status Miscellaneous match status.
     * @param int             $num_sets_to_win Number of sets required to win the match.
     * @param array           &$points Point allocations array.
     * @param mixed           &$home_score Match score accumulator for the home team.
     * @param mixed           &$away_score Match score accumulator for the away team.
     *
     * @return void
     */
    private function handle_miscellaneous_status_awards( Scoring_Context $context, Fixture_Status $match_status, int $num_sets_to_win, array &$points, &$home_score, &$away_score ): void {
        if ( Fixture_Status::SHARED === $match_status ) {
            $shared_sets              = $context->num_sets / 2;
            $points['shared']['sets'] = $context->num_sets;
            $home_score              += $shared_sets;
            $away_score              += $shared_sets;
        } elseif ( Fixture_Status::WITHDRAWN === $match_status ) {
            $points['withdrawn'] = 1;
        } elseif ( Fixture_Status::CANCELLED === $match_status ) {
            $points['cancelled'] = 1;
        } elseif ( Fixture_Status::ABANDONED === $match_status ) {
            if ( (float) $home_score < (float) $num_sets_to_win && (float) $away_score < (float) $num_sets_to_win ) {
                $shared_sets               = $context->num_sets - $points['home']['sets'] - $points['away']['sets'] - $points['shared']['sets'];
                $points['shared']['sets'] += $shared_sets;
                $home_score               += $shared_sets * 0.5;
                $away_score               += $shared_sets * 0.5;
            }
        }
    }

    /**
     * Updates set points and game statistics for a single completed or awarded set.
     *
     * @param array                      $set Validated set score data.
     * @param Fixture_Result_Status|null $set_status Status applicable to this specific set.
     * @param string|null                $points_format Custom points format rule, if any.
     * @param array                      &$points Point allocations array.
     * @param array                      &$stats Statistics tracking sets and games won.
     * @param mixed                      &$home_score Match score accumulator for the home team.
     * @param mixed                      &$away_score Match score accumulator for the away team.
     *
     * @return void
     */
    public function update_match_points_and_stats( array $set, ?Fixture_Result_Status $set_status, ?string $points_format, array &$points, array &$stats, &$home_score, &$away_score ): void {
        $p1        = is_null( $set['player1'] ) ? null : strtoupper( (string) $set['player1'] );
        $p2        = is_null( $set['player2'] ) ? null : strtoupper( (string) $set['player2'] );
        $completed = $set['completed'];

        if ( null !== $p1 && null !== $p2 ) {
            $context = [
                'p1'            => $p1,
                'p2'            => $p2,
                'set_type'      => $set['settype'],
                'points_format' => $points_format,
            ];
            if ( $this->should_award_set_to_home( $p1, $p2, $set_status, $completed ) ) {
                $this->award_set_to_home( $context, $points, $stats, $home_score, $away_score );
            } elseif ( $this->should_award_set_to_away( $p1, $p2, $set_status, $completed ) ) {
                $this->award_set_to_away( $context, $points, $stats, $home_score, $away_score );
            } elseif ( 'S' === $p1 ) {
                $this->award_shared_set( $points, $stats, $home_score, $away_score );
            }
        }

        $this->update_game_stats( $p1, $p2, $set['settype'], $stats );
    }

    /**
     * Determines whether the current set should be awarded to the home team.
     *
     * @param string|null                $p1 Home player/team score string.
     * @param string|null                $p2 Away player/team score string.
     * @param Fixture_Result_Status|null $set_status Status applicable to this set.
     * @param bool                       $completed Whether the set was played to completion.
     *
     * @return bool True if set should be awarded to home.
     */
    private function should_award_set_to_home( ?string $p1, ?string $p2, ?Fixture_Result_Status $set_status, bool $completed ): bool {
        return ( $p1 > $p2 && ( $this->has_no_status( $set_status ) || ( $set_status->is_abandoned() && $completed ) ) )
            || ( null !== $set_status && ( ( $set_status->is_retired() && 'away' === $set_status->side ) || ( Fixture_Status::INVALID === $set_status->status && in_array( $set_status->side, [ 'away', 'both' ], true ) ) ) );
    }

    /**
     * Awards set points and statistics to the home team.
     *
     * @param array $context Set scoring context containing player scores, set type, and points format.
     * @param array &$points Point allocations array.
     * @param array &$stats Statistics tracking sets and games won.
     * @param mixed &$home_score Match score accumulator for the home team.
     * @param mixed &$away_score Match score accumulator for the away team.
     *
     * @return void
     */
    private function award_set_to_home( array $context, array &$points, array &$stats, &$home_score, &$away_score ): void {
        if ( empty( $context['points_format'] ) ) {
            ++$points['home']['sets'];
            ++$stats['sets']['home'];
            ++$home_score;
            if ( 'MTB' === $context['set_type'] ) {
                ++$stats['games']['home'];
            }
        } else {
            $home_score = $context['p1'];
            $away_score = $context['p2'];
        }
    }

    /**
     * Determines whether the current set should be awarded to the away team.
     *
     * @param string|null                $p1 Home player/team score string.
     * @param string|null                $p2 Away player/team score string.
     * @param Fixture_Result_Status|null $set_status Status applicable to this set.
     * @param bool                       $completed Whether the set was played to completion.
     *
     * @return bool True if set should be awarded to away.
     */
    private function should_award_set_to_away( ?string $p1, ?string $p2, ?Fixture_Result_Status $set_status, bool $completed ): bool {
        return ( $p1 < $p2 && ( $this->has_no_status( $set_status ) || ( $set_status->is_abandoned() && $completed ) ) )
            || ( null !== $set_status && ( $set_status->is_retired() || Fixture_Status::INVALID === $set_status->status ) && 'home' === $set_status->side );
    }

    /**
     * Checks whether a set status is absent or complete.
     *
     * @param Fixture_Result_Status|null $set_status Set status value object.
     *
     * @return bool True if status is null or complete.
     */
    private function has_no_status( ?Fixture_Result_Status $set_status ): bool {
        return null === $set_status || Fixture_Status::COMPLETE === $set_status->status;
    }

    /**
     * Awards set points and statistics to the away team.
     *
     * @param array $context Set scoring context containing player scores, set type, and points format.
     * @param array &$points Point allocations array.
     * @param array &$stats Statistics tracking sets and games won.
     * @param mixed &$home_score Match score accumulator for the home team.
     * @param mixed &$away_score Match score accumulator for the away team.
     *
     * @return void
     */
    private function award_set_to_away( array $context, array &$points, array &$stats, &$home_score, &$away_score ): void {
        if ( empty( $context['points_format'] ) ) {
            ++$points['away']['sets'];
            ++$stats['sets']['away'];
            ++$away_score;
            if ( 'MTB' === $context['set_type'] ) {
                ++$stats['games']['away'];
            }
        } else {
            $home_score = $context['p1'];
            $away_score = $context['p2'];
        }
    }

    /**
     * Awards a shared set to both teams equally (0.5 set each).
     *
     * @param array &$points Point allocations array.
     * @param array &$stats Statistics tracking sets and games won.
     * @param mixed &$home_score Match score accumulator for the home team.
     * @param mixed &$away_score Match score accumulator for the away team.
     *
     * @return void
     */
    private function award_shared_set( array &$points, array &$stats, &$home_score, &$away_score ): void {
        ++$points['shared']['sets'];
        $stats['sets']['home'] += 0.5;
        $stats['sets']['away'] += 0.5;
        $home_score            += 0.5;
        $away_score            += 0.5;
    }

    /**
     * Updates cumulative game statistics for both teams.
     *
     * @param string|null $p1 Home games won in set.
     * @param string|null $p2 Away games won in set.
     * @param string      $set_type Type of set being played.
     * @param array       &$stats Statistics tracking sets and games won.
     *
     * @return void
     */
    private function update_game_stats( ?string $p1, ?string $p2, string $set_type, array &$stats ): void {
        if ( is_numeric( $p1 ) && 'MTB' !== $set_type ) {
            $stats['games']['home'] += $p1;
        }
        if ( is_numeric( $p2 ) && 'MTB' !== $set_type ) {
            $stats['games']['away'] += $p2;
        }
    }
}
