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
interface Competition_Config_Validator_Interface {

    public function name( ?string $name ): self;

    public function sport( ?string $sport ): self;

    public function competition_type( ?string $type ): self;

    public function entry_type( ?string $entry_type ): self;

    public function age_group( ?string $age_group ): self;

    public function grade( ?string $grade ): self;

    public function max_teams( ?int $max_teams ): self;

    public function teams_per_club( ?int $teams_per_club ): self;

    public function teams_prom_relg( ?int $teams_prom_relg, ?int $teams_per_club ): self;

    public function lowest_promotion( ?int $lowest_promotion ): self;

    public function num_entries( ?int $num_entries ): self;

    public function team_ranking( ?string $team_ranking ): self;

    public function point_rule( ?string $point_rule ): self;

    public function scoring( ?string $scoring ): self;

    public function num_sets( ?int $num_sets ): self;

    public function num_rubbers( ?int $num_rubbers ): self;

    public function match_date_option( ?bool $match_date_option ): self;

    public function fixture_type( ?bool $fixture_type ): self;

    public function round_length( ?int $round_length ): self;

    public function fixture_gap( ?int $fixture_gap ): self;

    public function filler_weeks( ?int $filler_weeks ): self;

    public function point_format( ?string $point_format ): self;

    public function point_2_format( ?string $point_format ): self;

    public function num_matches_per_page( ?int $num_matches_per_page ): self;

    public function default_match_start_time( ?array $default_match_start_time ): self;

    public function match_day_restriction( ?bool $match_day_restriction, ?array $match_days_allowed, ?array $start_time ): self;

    public function num_match_days( ?int $num_match_days ): self;

    public function date( ?string $date, ?string $type = null, ?string $prev_date = null, ?string $prev_type = null ): self;

    public function fees( ?string $lead_time, ?string $competition, ?string $event ): self;

    public function age_limit( ?string $age_limit ): self;

    public function age_offset( ?string $age_offset ): self;

    public function offset( ?string $offset ): self;

    public function primary_league( ?int $primary_league ): self;

    public function competition( int|string|null $competition, bool $exists = true ): self;

    public function season( ?string $season ): self;

    public function type( ?string $type ): self;

    public function venue( ?int $venue ): self;

    public function event_name_unique( ?string $name, array $events ): self;

    public function has_errors(): bool;

    public function get_error_fields(): array;

    public function get_error_messages(): array;

    public function get_status(): int;

    public function get_first_error_message(): ?string;

    public function get_details(): object;
}
