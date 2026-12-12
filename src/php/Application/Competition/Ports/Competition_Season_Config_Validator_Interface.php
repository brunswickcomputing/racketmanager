<?php
declare( strict_types=1 );

namespace Racketmanager\Application\Competition\Ports;

/**
 * Defines the contract for validating competition configuration data.
 *
 * Implementations validate competition identity, entry settings, team limits,
 * promotion and relegation rules, ranking and scoring options, fixture settings,
 * date constraints, fees, age restrictions, venue references, season metadata,
 * and event uniqueness.
 *
 * Validation methods return the validator instance so multiple checks can be
 * chained while accumulating validation state. Implementations should expose
 * collected errors, status information, and validation details through the
 * provided inspection methods.
 */
interface Competition_Season_Config_Validator_Interface {

    /**
     * Validates or reads grade.
     *
     * @param ?string $grade Value to validate.
     *
     * @return self Validator for chaining, or the requested result.
     */
    public function grade( ?string $grade ): self;

    /**
     * Validates or reads max teams.
     *
     * @param ?int $max_teams Value to validate.
     *
     * @return self Validator for chaining, or the requested result.
     */
    public function max_teams( ?int $max_teams ): self;

    /**
     * Validates or reads teams per club.
     *
     * @param ?int $teams_per_club Value to validate.
     *
     * @return self Validator for chaining, or the requested result.
     */
    public function teams_per_club( ?int $teams_per_club ): self;

    /**
     * Validates or reads teams prom relg.
     *
     * @param ?int $teams_prom_relg Value to validate.
     * @param ?int $teams_per_club Value to validate.
     *
     * @return self Validator for chaining, or the requested result.
     */
    public function teams_prom_relg( ?int $teams_prom_relg, ?int $teams_per_club ): self;

    /**
     * Validates or reads lowest promotion.
     *
     * @param ?int $lowest_promotion Value to validate.
     *
     * @return self Validator for chaining, or the requested result.
     */
    public function lowest_promotion( ?int $lowest_promotion ): self;

    /**
     * Validates or reads match date option.
     *
     * @param ?bool $match_date_option Value to validate.
     *
     * @return self Validator for chaining, or the requested result.
     */
    public function match_date_option( ?bool $match_date_option ): self;

    /**
     * Validates or reads fixture type.
     *
     * @param ?bool $fixture_type Value to validate.
     *
     * @return self Validator for chaining, or the requested result.
     */
    public function fixture_type( ?bool $fixture_type ): self;

    /**
     * Validates or reads round length.
     *
     * @param ?int $round_length Value to validate.
     *
     * @return self Validator for chaining, or the requested result.
     */
    public function round_length( ?int $round_length ): self;

    /**
     * Validates or reads fixture gap.
     *
     * @param ?int $fixture_gap Value to validate.
     *
     * @return self Validator for chaining, or the requested result.
     */
    public function fixture_gap( ?int $fixture_gap ): self;

    /**
     * Validates or reads filler weeks.
     *
     * @param ?int $filler_weeks Value to validate.
     *
     * @return self Validator for chaining, or the requested result.
     */
    public function filler_weeks( ?int $filler_weeks ): self;

    /**
     * Validates or reads num match days.
     *
     * @param ?int $num_match_days Value to validate.
     *
     * @return self Validator for chaining, or the requested result.
     */
    public function num_match_days( ?int $num_match_days ): self;

    /**
     * Validates or reads date.
     *
     * @param ?string $date Value to validate.
     * @param ?string $type Value to validate.
     * @param ?string $prev_date Value to validate.
     * @param ?string $prev_type Value to validate.
     *
     * @return self Validator for chaining, or the requested result.
     */
    public function date( ?string $date, ?string $type = null, ?string $prev_date = null, ?string $prev_type = null ): self;

    /**
     * Validates or reads fees.
     *
     * @param ?string $lead_time Value to validate.
     * @param ?string $competition Value to validate.
     * @param ?string $event Value to validate.
     *
     * @return self Validator for chaining, or the requested result.
     */
    public function fees( ?string $lead_time, ?string $competition, ?string $event ): self;

    /**
     * Validates or reads competition.
     *
     * @param int|string|null $competition Value to validate.
     * @param bool            $exists Value to validate.
     *
     * @return self Validator for chaining, or the requested result.
     */
    public function competition( int|string|null $competition, bool $exists = true ): self;

    /**
     * Validates or reads season.
     *
     * @param ?string $season Value to validate.
     *
     * @return self Validator for chaining, or the requested result.
     */
    public function season( ?string $season ): self;

    /**
     * Validates or reads venue.
     *
     * @param ?int $venue Value to validate.
     *
     * @return self Validator for chaining, or the requested result.
     */
    public function venue( ?int $venue ): self;

    /**
     * Validates or reads has errors.
     *
     * @return bool Validator for chaining, or the requested result.
     */
    public function has_errors(): bool;

    /**
     * Validates or reads get error fields.
     *
     * @return array Validator for chaining, or the requested result.
     */
    public function get_error_fields(): array;

    /**
     * Validates or reads get error messages.
     *
     * @return array Validator for chaining, or the requested result.
     */
    public function get_error_messages(): array;

    /**
     * Validates or reads get first error message.
     *
     * @return ?string Validator for chaining, or the requested result.
     */
    public function get_first_error_message(): ?string;

    /**
     * Validates or reads get details.
     *
     * @return object Validator for chaining, or the requested result.
     */
    public function get_details(): object;
}
