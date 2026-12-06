<?php
declare( strict_types=1 );
/**
 * RacketManager-Rubber API: RacketManager-rubber class
 *
 * @author Paul Moffat
 * @package RacketManager
 * @subpackage RacketManager-Rubber
 */

namespace Racketmanager\Domain\Fixture;

use Racketmanager\Domain\DTO\Fixture\Rubber_Calculated_Result_DTO;
use Racketmanager\Domain\DTO\Fixture\Rubber_Hydration_DTO;
use Racketmanager\Domain\Enums\Fixture_Status;
use Racketmanager\Domain\Shared\Typed_Property_Hydrator;
use Throwable;

/**
 * Class to implement the Rubber object
 */
class Rubber {
    /**
     * Rubber id variable
     *
     * @var int|false
     */
    public private(set) int|false $id = 0;
    /**
     * Match id variable
     *
     * @var int
     */
    public private(set) int $match_id = 0;
    /**
     * Status variable
     *
     * @var int|null
     */
    public private(set) ?int $status = null;
    /**
     * Custom variable
     *
     * @var array
     */
    public private(set) mixed $custom = array();
    /**
     * Sets variable
     *
     * @var array
     */
    public private(set) mixed $sets = array();
    /**
     * Rubber start time variable
     *
     * @var string|int|false
     */
    public private(set) string|int|false $start_time = '';
    /**
     * Rubber hour variable
     *
     * @var string
     */
    public private(set) string $hour = '';
    /**
     * Rubber minutes variable
     *
     * @var string
     */
    public private(set) string $minutes = '';
    /**
     * Date variable
     *
     * @var string
     */
    public private(set) string $date = '';
    /**
     * Rubber date variable
     *
     * @var string|int|false
     */
    public private(set) string|int|false $rubber_date = '';
    /**
     * Home points variable
     *
     * @var float|null
     */
    public private(set) ?float $home_points = null;
    /**
     * Away points variable
     *
     * @var float|null
     */
    public private(set) ?float $away_points = null;
    /**
     * Score variable
     *
     * @var string
     */
    public private(set) string $score = '-:-';
    /**
     * Is walkover variable
     *
     * @var boolean
     */
    public private(set) bool $is_walkover = false;
    /**
     * Is retired variable
     *
     * @var boolean
     */
    public private(set) bool $is_retired = false;
    /**
     * Is shared variable
     *
     * @var boolean
     */
    public private(set) bool $is_shared = false;
    /**
     * Is abandoned variable
     *
     * @var boolean
     */
    public private(set) bool $is_abandoned = false;
    /**
     * Is invalid variable
     *
     * @var boolean
     */
    public private(set) bool $is_invalid = false;
    /**
     * Players variable
     *
     * @var array
     */
    public private(set) array $players = array();
    /**
     * Rubber type variable
     *
     * @var string
     */
    public private(set) string $type = '';
    /**
     * Rubber title variable
     *
     * @var string
     */
    public private(set) string $title = '';
    /**
     * Rubber number variable
     *
     * @var int
     */
    public private(set) int $rubber_number = 0;
    /**
     * Winner id variable
     *
     * @var int
     */
    public private(set) int $winner_id = 0;
    /**
     * Loser id variable
     *
     * @var int
     */
    public private(set) int $loser_id = 0;
    /**
     * Reverse rubbers variable
     *
     * @var boolean
     */
    public private(set) bool $reverse_rubbers = false;
    /**
     * Reverse rubber variable
     *
     * @var boolean
     */
    public private(set) bool $reverse_rubber = false;
    /**
     * Day
     *
     * @var int
     */
    public private(set) int $day = 0;
    /**
     * Month
     *
     * @var int
     */
    public private(set) int $month = 0;
    /**
     * Year
     *
     * @var int
     */
    public private(set) int $year = 0;
    /**
     * Stats
     *
     * @var array
     */
    public private(set) array $stats = array();
    /**
     * Class
     *
     * @var string
     */
    public private(set) string $class = '';
    /**
     * Group
     *
     * @var string
     */
    public private(set) string $group = '';
    /**
     * Post id
     *
     * @var int
     */
    public private(set) int $post_id = 0;
    /**
     * Walkover
     *
     * @var string
     */
    public private(set) string $walkover = '';
    /**
     * Invalid
     *
     * @var string
     */
    public private(set) string $invalid = '';
    /**
     * Abandoned
     *
     * @var string
     */
    public private(set) string $abandoned = '';
    /**
     * Share
     *
     * @var string
     */
    public private(set) string $share = '';
    /**
     * Cancelled
     *
     * @var string
     */
    public private(set) string $cancelled = '';
    /**
     * Retired
     *
     * @var string
     */
    public private(set) string $retired = '';

    /**
     * Rubber construction function
     *
     * @param Rubber_Hydration_DTO|null $dto hydration DTO (custom column already decoded and merged).
     */
    public function __construct( ?Rubber_Hydration_DTO $dto = null ) {
        $this->players = array();

        if ( ! is_null( $dto ) ) {
            foreach ( get_object_vars( $dto ) as $key => $value ) {
                if ( null === $value ) {
                    continue; // Column absent from the row: keep the property default.
                }
                Typed_Property_Hydrator::assign( $this, $key, $value );
            }

            $this->sets = $this->custom['sets'] ?? array();
            if ( isset( $this->custom['stats'] ) ) {
                $this->stats = $this->custom['stats'];
            }

            $this->parse_date( $this->date );
            $this->sync_derived_state();

            $this->title           = ( $this->type ?? '' ) . ( $this->rubber_number ?? '' );
            $this->reverse_rubbers = $dto->reverse_rubbers ?? false;
            $this->reverse_rubber  = $dto->reverse_rubber ?? false;
        }
    }

    /**
     * Create a Rubber from a generic object (e.g. database row) via Rubber_Factory.
     *
     * @param object $row rubber row.
     * @return self
     */
    public static function from_object( object $row ): self {
        return Rubber_Factory::from_object( $row );
    }

    /**
     * Create a Rubber from an associative array via Rubber_Factory.
     *
     * @param array $data rubber data.
     * @return self
     */
    public static function from_array( array $data ): self {
        return Rubber_Factory::from_array( $data );
    }

    /**
     * Get rubber id.
     *
     * @return int|false
     */
    public function get_id(): int|false {
        return $this->id;
    }

    /**
     * Set the identifier.
     *
     * @param int|false $id Identifier value, or false when no identifier is available.
     *
     * @return void
     */
    public function set_id( int|false $id ): void {
        $this->id = $id;
    }

    /**
     * Get the match ID.
     *
     * @return int
     */
    public function get_match_id(): int {
        return $this->match_id;
    }

    /**
     * Set the match ID.
     *
     * @param int $match_id Match identifier.
     *
     * @return void
     */
    public function set_match_id( int $match_id ): void {
        $this->match_id = $match_id;
    }

    /**
     * Get the date.
     *
     * @return string
     */
    public function get_date(): string {
        return $this->date;
    }

    /**
     * Set the date by rescheduling the item.
     *
     * @param string $date Date to set.
     *
     * @return void
     *
     * @throws Throwable If rescheduling fails.
     */
    public function set_date( string $date ): void {
        $this->reschedule( $date );
    }

    /**
     * Get rubber group.
     *
     * @return string
     */
    public function get_group(): string {
        return $this->group;
    }

    /**
     * Get rubber type.
     *
     * @return string
     */
    public function get_type(): string {
        return $this->type;
    }

    /**
     * Set the type.
     *
     * @param string $type The type to set.
     *
     * @return void
     */
    public function set_type( string $type ): void {
        $this->type = $type;
    }

    /**
     * Get rubber number.
     *
     * @return int
     */
    public function get_rubber_number(): int {
        return $this->rubber_number;
    }

    /**
     * Sets the rubber number.
     *
     * @param int $rubber_number The rubber number to assign.
     *
     * @return void
     */
    public function set_rubber_number( int $rubber_number ): void {
        $this->rubber_number = $rubber_number;
    }

    /**
     * Get status.
     *
     * @return int|null
     */
    public function get_status(): ?int {
        return $this->status;
    }

    /**
     * Set the status and synchronise derived state.
     *
     * @param int|null $status The status value to set.
     *
     * @return void
     */
    public function set_status( ?int $status ): void {
        $this->status = $status;
        $this->sync_derived_state();
    }

    /**
     * Get home points.
     *
     * @return float|null
     */
    public function get_home_points(): ?float {
        return $this->home_points;
    }

    /**
     * Set the home points value.
     *
     * Updates the stored home points and synchronises derived state afterward.
     *
     * @param float|null $home_points The home points value, or null to unset it.
     *
     * @return void
     */
    public function set_home_points( ?float $home_points ): void {
        $this->home_points = $home_points;
        $this->sync_derived_state();
    }

    /**
     * Get away points.
     *
     * @return float|null
     */
    public function get_away_points(): ?float {
        return $this->away_points;
    }

    /**
     * Set the away points value.
     *
     * Updates the stored away points and synchronises any derived state that depends on it.
     *
     * @param float|null $away_points Away points value, or null to unset it.
     *
     * @return void
     *
     * @throws Throwable If synchronizing derived state fails.
     */
    public function set_away_points( ?float $away_points ): void {
        $this->away_points = $away_points;
        $this->sync_derived_state();
    }

    /**
     * Get winner id.
     *
     * @return int
     */
    public function get_winner_id(): int {
        return $this->winner_id;
    }

    /**
     * Sets the winner identifier.
     *
     * @param int $winner_id The identifier of the winner.
     *
     * @return void
     */
    public function set_winner_id( int $winner_id ): void {
        $this->winner_id = $winner_id;
    }

    /**
     * Get loser id.
     *
     * @return int
     */
    public function get_loser_id(): int {
        return $this->loser_id;
    }

    /**
     * Set the loser identifier.
     *
     * @param int $loser_id The loser identifier.
     *
     * @return void
     */
    public function set_loser_id( int $loser_id ): void {
        $this->loser_id = $loser_id;
    }

    /**
     * Get post id.
     *
     * @return int
     */
    public function get_post_id(): int {
        return $this->post_id;
    }

    /**
     * Get custom data.
     *
     * @return array
     */
    public function get_custom(): array {
        $custom = $this->custom;
        return is_array( $custom ) ? $custom : array();
    }

    /**
     * Sets the custom data for the object.
     *
     * This method updates the stored custom data and synchronises any derived state that depends on it.
     *
     * @param array $custom The custom data to assign.
     *
     * @return void
     */
    public function set_custom( array $custom ): void {
        $this->custom = $custom;
        $this->sync_derived_state();
    }

    /**
     * Get players for rubber.
     *
     * @return array
     */
    public function get_players(): array {
        return $this->players ?? array();
    }

    /**
     * Sets the players assigned to this instance.
     *
     * @param array $players Players to assign.
     *
     * @return void
     */
    public function set_players( array $players ): void {
        $this->players = $players;
    }

    /**
     * Calculates match points and determines the winner and loser from set scores and result flags.
     *
     * Applies walkover, retirement, invalid-result, shared-set, straight-set, and split-set rules when
     * assigning points and resolving the outcome.
     *
     * @param array $points Match points, team identifiers, and optional result flags for both sides.
     * @param array $point_rule Point modifiers applied for wins, split wins, shared sets, and walkovers.
     * @param int   $num_sets Number of sets expected for the match.
     *
     * @return Rubber_Calculated_Result_DTO Calculated points and resolved team identifiers, or -1 for no winner/loser.
     */
    public function calculate_result( array $points, array $point_rule, int $num_sets ): Rubber_Calculated_Result_DTO {
        $home_team     = $points['home']['team'];
        $home_sets     = $points['home']['sets'];
        $home_walkover = isset( $points['home']['walkover'] ) ? 1 : 0;
        $home_retired  = isset( $points['home']['retired'] ) ? 1 : 0;
        $home_invalid  = isset( $points['home']['invalid'] ) ? 1 : 0;
        $away_team     = $points['away']['team'];
        $away_sets     = $points['away']['sets'];
        $away_walkover = isset( $points['away']['walkover'] ) ? 1 : 0;
        $away_retired  = isset( $points['away']['retired'] ) ? 1 : 0;
        $away_invalid  = isset( $points['away']['invalid'] ) ? 1 : 0;
        $both_invalid  = isset( $points['both']['invalid'] ) ? 1 : 0;
        $shared_sets   = $points['shared']['sets'] ?? 0;

        $forwin             = $point_rule['forwin'] ?? 0;
        $forwin_split       = $point_rule['forwin_split'] ?? 0;
        $forshare           = $point_rule['forshare'] ?? 0;
        $forwalkover_rubber = empty( $point_rule['forwalkover_rubber'] ) ? 0 : $point_rule['forwalkover_rubber'];

        [ $invalid_points_home, $invalid_points_away ] = $this->calculate_invalid_penalties( $home_invalid, $away_invalid, $both_invalid, (float) $forwalkover_rubber );
        [ $home_bonus, $away_bonus ]                   = $this->calculate_set_points( $home_sets, $away_sets, $shared_sets, $num_sets, (float) $forwin, (float) $forwin_split );

        $home_points = (float) ( $home_sets + $home_bonus + ( $shared_sets * $forshare ) - ( $home_walkover * $forwalkover_rubber ) - $invalid_points_home );
        $away_points = (float) ( $away_sets + $away_bonus + ( $shared_sets * $forshare ) - ( $away_walkover * $forwalkover_rubber ) - $invalid_points_away );

        $flags = [
            'home_walkover' => $home_walkover,
            'away_walkover' => $away_walkover,
            'home_retired'  => $home_retired,
            'away_retired'  => $away_retired,
            'both_invalid'  => $both_invalid,
            'home_invalid'  => $home_invalid,
            'away_invalid'  => $away_invalid,
        ];

        [ $winner, $loser ] = $this->resolve_winner_and_loser( $flags, $home_points, $away_points, $home_team, $away_team );

        return new Rubber_Calculated_Result_DTO(
            home: $home_points,
            away: $away_points,
            winner: $winner,
            loser: $loser
        );
    }

    /**
     * Resolves the winner and loser for a rubber based on walkover, retirement, invalidity, or match points.
     *
     * Precedence:
     * 1. Walkovers (both walkover -> draw; single walkover -> non-defaulting team wins)
     * 2. Retirements (single retirement -> non-retiring team wins; both retired -> away wins)
     * 3. Both teams invalid -> draw
     * 4. Single invalid team (invalid team loses)
     * 5. Match points comparison (highest points wins, tie -> draw)
     *
     * @param array<string, int> $flags Result flags for walkovers, retirements, and invalidity.
     * @param float              $home_points Calculated points for home team.
     * @param float              $away_points Calculated points for away team.
     * @param int|string|null    $home_team Identifier for home team.
     * @param int|string|null    $away_team Identifier for away team.
     *
     * @return array{0: int|string|null, 1: int|string|null} Array containing [winner, loser].
     */
    private function resolve_winner_and_loser( array $flags, float $home_points, float $away_points, int|string|null $home_team, int|string|null $away_team ): array {
        if ( ! empty( $flags['home_walkover'] ) && ! empty( $flags['away_walkover'] ) ) {
            $result = [ -1, -1 ];
        } elseif ( ! empty( $flags['home_walkover'] ) ) {
            $result = [ $away_team, $home_team ];
        } elseif ( ! empty( $flags['away_walkover'] ) ) {
            $result = [ $home_team, $away_team ];
        } elseif ( ! empty( $flags['home_retired'] ) ) {
            $result = [ $away_team, $home_team ];
        } elseif ( ! empty( $flags['away_retired'] ) ) {
            $result = [ $home_team, $away_team ];
        } elseif ( ! empty( $flags['both_invalid'] ) ) {
            $result = [ -1, -1 ];
        } elseif ( ! empty( $flags['home_invalid'] ) ) {
            $result = [ $away_team, $home_team ];
        } elseif ( ! empty( $flags['away_invalid'] ) ) {
            $result = [ $home_team, $away_team ];
        } elseif ( $home_points > $away_points ) {
            $result = [ $home_team, $away_team ];
        } elseif ( $home_points < $away_points ) {
            $result = [ $away_team, $home_team ];
        } else {
            $result = [ -1, -1 ];
        }

        return $result;
    }

    /**
     * Calculates invalid rubber points deduction for home and away teams.
     *
     * @param int   $home_invalid Flag indicating if home team was invalid.
     * @param int   $away_invalid Flag indicating if away team was invalid.
     * @param int   $both_invalid Flag indicating if both teams were invalid.
     * @param float $forwalkover_rubber Penalty points applied for walkovers/invalid rubbers.
     *
     * @return array{0: float, 1: float} Array containing [home_penalty, away_penalty].
     */
    private function calculate_invalid_penalties( int $home_invalid, int $away_invalid, int $both_invalid, float $forwalkover_rubber ): array {
        if ( $home_invalid ) {
            $points = [ $forwalkover_rubber, 0.0 ];
        } elseif ( $away_invalid ) {
            $points = [ 0.0, $forwalkover_rubber ];
        } elseif ( $both_invalid ) {
            $points = [ $forwalkover_rubber, $forwalkover_rubber ];
        } else {
            $points = [ 0.0, 0.0 ];
        }

        return $points;
    }

    /**
     * Calculates straight-set and split-set bonus points for home and away teams.
     *
     * @param mixed $home_sets Sets won by home team.
     * @param mixed $away_sets Sets won by away team.
     * @param mixed $shared_sets Shared sets count.
     * @param int   $num_sets Expected total number of sets for the rubber.
     * @param float $forwin Points bonus awarded for winning in straight sets.
     * @param float $forwin_split Points bonus awarded for winning with split sets.
     *
     * @return array{0: float, 1: float} Array containing [home_bonus, away_bonus].
     */
    private function calculate_set_points( mixed $home_sets, mixed $away_sets, mixed $shared_sets, int $num_sets, float $forwin, float $forwin_split ): array {
        if ( $shared_sets === $num_sets ) {
            $points = [ 0.0, 0.0 ];
        } elseif ( ( empty( $home_sets ) || empty( $away_sets ) ) && empty( $shared_sets ) ) {
            if ( empty( $home_sets ) && empty( $away_sets ) ) {
                $points = [ 0.0, 0.0 ];
            } else {
                $points = empty( $home_sets ) ? [ 0.0, $forwin ] : [ $forwin, 0.0 ];
            }
        } else {
            $points = empty( $home_sets ) ? [ 0.0, $forwin_split ] : [ $forwin_split, 0.0 ];
        }

        return $points;
    }

    /**
     * Determines whether the fixture status is a walkover.
     *
     * @return bool True when the fixture status is walkover, false otherwise.
     */
    public function is_walkover(): bool {
        return Fixture_Status::WALKOVER->value === $this->status;
    }

    /**
     * Determines whether the fixture status is shared.
     *
     * @return bool True when the fixture status is shared.
     */
    public function is_shared(): bool {
        return Fixture_Status::SHARED->value === $this->status;
    }

    /**
     * Record the rubber result and synchronise score, sets, stats, and status flags.
     *
     * @param float|int|null $home_points Home points.
     * @param float|int|null $away_points Away points.
     * @param int|null       $winner_id   Winner ID.
     * @param int|null       $loser_id    Loser ID.
     * @param int|null       $status      Rubber status.
     * @param array          $custom      Custom metadata (sets, stats, walkover, etc.).
     * @return void
     */
    public function record_result(
        float|int|null $home_points,
        float|int|null $away_points,
        ?int $winner_id = null,
        ?int $loser_id = null,
        ?int $status = null,
        array $custom = array()
    ): void {
        $this->home_points = null !== $home_points ? (float) $home_points : null;
        $this->away_points = null !== $away_points ? (float) $away_points : null;
        $this->winner_id   = $winner_id ?? 0;
        $this->loser_id    = $loser_id ?? 0;
        $this->status      = $status;
        $this->custom      = $custom;

        $this->sets  = $custom['sets'] ?? array();
        $this->stats = $custom['stats'] ?? array();

        $this->sync_derived_state();
    }

    /**
     * Assign players to this rubber.
     *
     * @param array $players Array of players assigned to home and away.
     * @return void
     */
    public function assign_players( array $players ): void {
        $this->set_players( $players );
    }

    /**
     * Reschedule rubber to a new date and time.
     *
     * @param string $date Date string (YYYY-MM-DD or YYYY-MM-DD HH:MM:SS).
     * @return void
     */
    public function reschedule( string $date ): void {
        $this->parse_date( $date );
    }

    /**
     * Parse date and populate derived calendar and time components.
     *
     * @param string|null $date Date string (YYYY-MM-DD or YYYY-MM-DD HH:MM:SS).
     * @return void
     */
    private function parse_date( ?string $date ): void {
        $this->date = $date ?? '';

        if ( ! empty( $this->date ) && ! str_starts_with( $this->date, '0000-00-00' ) ) {
            // `date` is a MySQL DATETIME in site-local time; slicing it is equivalent to mysql2date( 'Y-m-d' | 'H:i' ).
            $this->rubber_date = substr( $this->date, 0, 10 );
            $this->year        = (int) substr( $this->date, 0, 4 );
            $this->month       = (int) substr( $this->date, 5, 2 );
            $this->day         = (int) substr( $this->date, 8, 2 );
            $time              = substr( $this->date, 11, 5 );
            $this->hour        = substr( $time, 0, 2 );
            $this->minutes     = substr( $time, 3, 2 );
            $this->start_time  = ( '00:00' === $time ) ? '' : $time;
        } else {
            $this->rubber_date = ( ! empty( $this->date ) && str_starts_with( $this->date, '0000-00-00' ) ) ? 'N/A' : '';
            $this->year        = 0;
            $this->month       = 0;
            $this->day         = 0;
            $this->hour        = '';
            $this->minutes     = '';
            $this->start_time  = '';
        }
    }

    /**
     * Synchronise derived score string and status flags from points, status enum, and custom metadata.
     *
     * @return void
     */
    private function sync_derived_state(): void {
        if ( null !== $this->home_points && null !== $this->away_points ) {
            $this->score = sprintf( '%g - %g', $this->home_points, $this->away_points );
        } else {
            $this->score = '-:-';
        }

        $custom = is_array( $this->custom ) ? $this->custom : array();

        $this->is_walkover  = ! empty( $custom['walkover'] ) || Fixture_Status::WALKOVER->value === $this->status;
        $this->is_shared    = ! empty( $custom['share'] ) || Fixture_Status::SHARED->value === $this->status;
        $this->is_retired   = ! empty( $custom['retired'] ) || Fixture_Status::RETIRED->value === $this->status;
        $this->is_abandoned = ! empty( $custom['abandoned'] ) || Fixture_Status::ABANDONED->value === $this->status;
        $this->is_invalid   = ! empty( $custom['invalid'] ) || Fixture_Status::INVALID->value === $this->status;
    }

    /**
     * Reset rubber result function.
     *
     * @return void
     */
    public function reset_result(): void {
        $this->players     = array();
        $this->home_points = null;
        $this->away_points = null;
        $this->winner_id   = 0;
        $this->loser_id    = 0;
        $this->custom      = null;
        $this->status      = null;
        $this->sets        = array();
        $this->stats       = array();
        $this->sync_derived_state();
    }

    /**
     * Set CSS class.
     *
     * @param string $class_name CSS class name.
     * @return void
     */
    public function set_class( string $class_name ): void {
        $this->class = $class_name;
    }

    /**
     * Set rubber title.
     *
     * @param string $title Rubber title.
     * @return void
     */
    public function set_title( string $title ): void {
        $this->title = $title;
    }
}
