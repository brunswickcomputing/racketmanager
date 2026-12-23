<?php
declare( strict_types=1 );

namespace Racketmanager\Services\Validator;

use Racketmanager\Domain\DTO\Match\Set_Info_DTO;
use Racketmanager\Domain\Enums\Fixture_Status;
use Racketmanager\Domain\Fixture\Fixture_Result_Status;
use Racketmanager\Domain\Match\Set_Type_Rules;
use Racketmanager\Domain\Scoring\Scoring_Context;

/**
 * Extracted validation logic for match scores, previously in Validator_Fixture.
 */
class Score_Validation_Service {
    private bool $error        = false;
    private array $err_flds    = [];
    private array $err_msgs    = [];
    private array $sets        = [];
    private array $stats       = [];
    private array $points      = [];
    private float $home_points = 0;
    private float $away_points = 0;

    private Set_Score_Validator $set_validator;
    private Fixture_Result_Validator $match_validator;

    /**
     * Initialises the validators required for set scores and fixture results.
     *
     * @return void
     */
    public function __construct() {
        $this->set_validator   = new Set_Score_Validator();
        $this->match_validator = new Fixture_Result_Validator();
    }

    /**
     * Validates set scores within the provided scoring context and finalises match validation results.
     *
     * @param Scoring_Context            $context Scoring configuration and match structure details used to validate the sets.
     * @param array|null                 $sets Set score data to validate, or null when no set data is available.
     * @param Fixture_Result_Status|null $result_status Current result status used to determine set handling and result awards.
     * @param string                     $set_prefix_start Prefix used to build field identifiers for set validation errors.
     * @param int|null                   $rubber_number Optional rubber number used when determining set type rules.
     *
     * @return self The current validator instance with updated validation state, errors, scores, stats, and points.
     */
    public function validate( Scoring_Context $context, ?array $sets, ?Fixture_Result_Status $result_status, string $set_prefix_start, ?int $rubber_number = null ): self {
        $this->reset_validation_state();

        $num_sets_to_win  = $context->num_sets_to_win;
        $num_games_to_win = 1;
        $point_rule       = $context->point_rule;
        $points_format    = ( 1 === $num_sets_to_win && ! empty( $point_rule['match_result'] ) && 'games' === $point_rule['match_result'] ) ? 'games' : null;

        $home_score   = 0;
        $away_score   = 0;
        $scoring      = $context->scoring_type;
        $sets_updated = array();
        $stats        = $this->initialize_stats_array();
        $points       = $this->initialize_points_array();

        if ( ! empty( $sets ) ) {
            $set_retired = $this->find_retired_set_index( $sets, $result_status );

            foreach ( $sets as $s => $set ) {
                $set_prefix = $set_prefix_start . $s . '_';
                $set_type   = Set_Type_Rules::type( $scoring, $context->final_round, $context->num_sets, $s, $rubber_number, $context->num_rubbers, $context->leg );
                $set_info   = Set_Type_Rules::info( $set_type );
                if ( 1 === $s ) {
                    $num_games_to_win = $set_info->min_win;
                }

                $status_and_info    = $this->determine_set_status_and_info( $s, $result_status, $set_retired, $set_info, $num_sets_to_win, $home_score, $away_score );
                $set_status         = $status_and_info['status'];
                $effective_set_info = $status_and_info['info'];

                $set = $this->set_validator->validate_set( $set, $set_prefix, $effective_set_info, $set_status );

                if ( $this->set_validator->get_error() ) {
                    $this->error    = true;
                    $this->err_flds = array_merge( $this->err_flds, $this->set_validator->get_err_flds() );
                    $this->err_msgs = array_merge( $this->err_msgs, $this->set_validator->get_err_msgs() );
                }

                $this->match_validator->update_match_points_and_stats( $set, $set_status, $points_format, $points, $stats, $home_score, $away_score );

                $sets_updated[ $s ] = $set;
            }
            if ( $home_score > 0 && $away_score > 0 ) {
                ++$points['split']['sets'];
            }

            $match_info = (object) [
                'num_sets_to_win'  => $num_sets_to_win,
                'num_games_to_win' => $num_games_to_win,
            ];
            $this->match_validator->handle_match_status_awards( $context, $result_status, $match_info, $stats, $points, $home_score, $away_score );
        }

        $this->finalize_validation_results( $home_score, $away_score, $sets_updated, $stats, $points );

        return $this;
    }

    /**
     * Resets the validation error state and clears any recorded error fields and messages.
     *
     * @return void
     */
    private function reset_validation_state(): void {
        $this->error    = false;
        $this->err_flds = [];
        $this->err_msgs = [];
    }

    /**
     * Initialises the default statistics structure for sets and games.
     *
     * @return array
     */
    private function initialize_stats_array(): array {
        return [
            'sets'  => [
                'home' => 0,
                'away' => 0,
            ],
            'games' => [
                'home' => 0,
                'away' => 0,
            ],
        ];
    }

    /**
     * Initialises the points array with default set totals for each allocation category.
     *
     * @return array Default points structure for home, away, shared, and split set totals.
     */
    private function initialize_points_array(): array {
        return [
            'home'   => [ 'sets' => 0 ],
            'away'   => [ 'sets' => 0 ],
            'shared' => [ 'sets' => 0 ],
            'split'  => [ 'sets' => 0 ],
        ];
    }

    /**
     * Finds the index of the last set containing a score when the match ended by retirement or abandonment.
     *
     * @param array                      $sets Set score data indexed by set number.
     * @param Fixture_Result_Status|null $match_status Match status used to determine whether a retired or abandoned set should be found.
     *
     * @return int|null The index of the last set containing a player score, or null when the match status is not applicable or no scored set is found.
     */
    private function find_retired_set_index( array $sets, ?Fixture_Result_Status $match_status ): ?int {
        if ( null === $match_status || ! ( $match_status->is_retired() || $match_status->is_abandoned() ) ) {
            return null;
        }

        $num_sets = count( $sets );
        for ( $s1 = $num_sets; $s1 >= 1; $s1-- ) {
            if ( ( isset( $sets[ $s1 ]['player1'] ) && '' !== $sets[ $s1 ]['player1'] ) || ( isset( $sets[ $s1 ]['player2'] ) && '' !== $sets[ $s1 ]['player2'] ) ) {
                return $s1;
            }
        }

        return null;
    }

    /**
     * Determines the status and effective Set_Info_DTO for a set.
     *
     * @param int                        $s Set number being evaluated.
     * @param Fixture_Result_Status|null $match_status Current match status, if available.
     * @param int|null                   $set_retired Set number in which the match was retired or abandoned, if applicable.
     * @param Set_Info_DTO               $set_info Set information DTO.
     * @param int                        $num_sets_to_win Number of sets required to win the match.
     * @param float                      $home_score Current home player or team match score.
     * @param float                      $away_score Current away player or team match score.
     *
     * @return array{status: ?Fixture_Result_Status, info: Set_Info_DTO} Status to apply and effective Set_Info_DTO.
     */
    private function determine_set_status_and_info( int $s, ?Fixture_Result_Status $match_status, ?int $set_retired, Set_Info_DTO $set_info, int $num_sets_to_win, float $home_score, float $away_score ): array {
        $effective_info = $set_info;

        if ( ( $s > $num_sets_to_win ) && ( $home_score === (float) $num_sets_to_win || $away_score === (float) $num_sets_to_win ) ) {
            $effective_info = $effective_info->with_set_type( 'null' );
        }

        switch ( $match_status?->status ) {
            case Fixture_Status::RETIRED:
            case Fixture_Status::ABANDONED:
                if ( $set_retired === $s ) {
                    return [
                        'status' => $match_status,
                        'info'   => $effective_info,
                    ];
                }
                if ( null === $set_retired || $s > $set_retired ) {
                    $effective_info = $effective_info->with_set_type( 'null' );
                }

                return [
                    'status' => null,
                    'info'   => $effective_info,
                ];
            case Fixture_Status::CANCELLED:
            default:
                return [
                    'status' => $match_status,
                    'info'   => $effective_info,
                ];
        }
    }

    /**
     * Validates a single set and records any validation errors returned by the set validator.
     *
     * @param array                      $set Set data to validate.
     * @param string                     $set_prefix Prefix used to identify fields belonging to the set.
     * @param Set_Info_DTO               $set_info Set configuration or metadata used during validation.
     * @param Fixture_Result_Status|null $match_status Current match status, or null when no status is available.
     *
     * @return array Validation result returned by the set validator.
     */
    public function validate_set( array $set, string $set_prefix, Set_Info_DTO $set_info, ?Fixture_Result_Status $match_status ): array {
        $result = $this->set_validator->validate_set( $set, $set_prefix, $set_info, $match_status );
        if ( $this->set_validator->get_error() ) {
            $this->error    = true;
            $this->err_flds = array_unique( array_merge( $this->err_flds, $this->set_validator->get_err_flds() ) );
            $this->err_msgs = array_unique( array_merge( $this->err_msgs, $this->set_validator->get_err_msgs() ) );
        }

        return $result;
    }

    /**
     * Indicates whether an error state is currently set.
     *
     * @return bool True if an error is present, false otherwise.
     */
    public function get_error(): bool {
        return $this->error;
    }

    /**
     * Gets the fields associated with errors.
     *
     * @return array The error fields.
     */
    public function get_err_flds(): array {
        return $this->err_flds;
    }

    /**
     * Gets the error messages.
     *
     * @return array The error messages.
     */
    public function get_err_msgs(): array {
        return $this->err_msgs;
    }

    /**
     * Finalises validation results by storing the computed scores, updated sets, stats, and points.
     *
     * @param float $home_score The validated home score.
     * @param float $away_score The validated away score.
     * @param array $sets_updated The updated set results.
     * @param array $stats The validated statistics.
     * @param array $points The validated points data.
     *
     * @return void
     */
    private function finalize_validation_results( float $home_score, float $away_score, array $sets_updated, array $stats, array $points ): void {
        $this->home_points = $home_score;
        $this->away_points = $away_score;
        $this->sets        = $sets_updated;
        $this->stats       = $stats;
        $this->points      = $points;
    }

    /**
     * Gets the sets.
     *
     * @return array The sets.
     */
    public function get_sets(): array {
        return $this->sets;
    }

    /**
     * Gets the statistics.
     *
     * @return array The statistics.
     */
    public function get_stats(): array {
        return $this->stats;
    }

    /**
     * Gets the points.
     *
     * @return array The points.
     */
    public function get_points(): array {
        return $this->points;
    }

    /**
     * Gets the home points.
     *
     * @return float The home points.
     */
    public function get_home_points(): float {
        return $this->home_points;
    }

    /**
     * Gets the points scored by the away team.
     *
     * @return float The away team points.
     */
    public function get_away_points(): float {
        return $this->away_points;
    }
}
