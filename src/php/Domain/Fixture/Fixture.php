<?php
declare( strict_types=1 );
/**
 * Fixture API: Fixture class
 *
 * @author Paul Moffat
 * @package RacketManager
 * @subpackage Domain
 */

namespace Racketmanager\Domain\Fixture;

use DateTimeImmutable;
use DomainException;
use InvalidArgumentException;
use Racketmanager\Domain\DTO\Fixture\Fixture_Hydration_DTO;
use Racketmanager\Domain\DTO\Fixture\Fixture_Team_Club_DTO;
use Racketmanager\Domain\DTO\Fixture\Fixture_Team_Slot_DTO;
use Racketmanager\Domain\Enums\Fixture_Status;
use Racketmanager\Domain\Events\Records_Events_Interface;
use Racketmanager\Domain\Fixture\Events\Fixture_Result_Recorded_Event;
use Racketmanager\Domain\Fixture\Events\Fixture_Scheduled_Event;
use Racketmanager\Domain\Result\Result;
use Racketmanager\Domain\Scoring\Score;
use Racketmanager\Domain\Shared\Record_Events;
use Racketmanager\Domain\Value_Objects\Match_Day;
use Racketmanager\Domain\Value_Objects\Points;
use Racketmanager\Domain\Value_Objects\Season;
use Racketmanager\Domain\Value_Objects\Season_Identifier;
use Racketmanager\Domain\Value_Objects\Team_Id;
use Racketmanager\Domain\Value_Objects\Team_Slot;

/**
 * Class Fixture
 *
 * @Entity
 * @package Racketmanager\Domain
 */
class Fixture implements Records_Events_Interface {
    use Record_Events;

    /**
     * Fixture title
     *
     * @var string|null
     */
    public private(set) ?string $fixture_title = null;

    /**
     * Match title (alias for backwards compatibility)
     *
     * @var string|null
     */
    public private(set) ?string $match_title = null;

    /**
     * Link
     *
     * @var string|null
     */
    public private(set) ?string $link = null;

    /**
     * Id
     *
     * @var int|null
     */
    public private(set) ?int $id = null;

    /**
     * Group
     *
     * @var string|null
     */
    public private(set) ?string $group = null;

    /**
     * Date
     *
     * @var Fixture_Date|null
     */
    private ?Fixture_Date $fixture_date = null;
    public private(set) ?string $date {
        get => $this->fixture_date?->to_string();
        set { $this->fixture_date = null !== $value ? Fixture_Date::from_string( $value ) : null; }
    }

    /**
     * Date original
     *
     * @var Fixture_Date|null
     */
    private ?Fixture_Date $original_fixture_date = null;
    public private(set) ?string $date_original {
        get => $this->original_fixture_date?->to_string();
        set { $this->original_fixture_date = null !== $value ? Fixture_Date::from_string( $value ) : null; }
    }

    /**
     * Home team
     *
     * @var Team_Slot|null
     */
    private ?Team_Slot $home_team_slot = null;
    public private(set) string|int|null $home_team {
        get => $this->home_team_slot?->to_string();
        set { $this->home_team_slot = null !== $value ? Team_Slot::from_value( $value ) : null; }
    }

    /**
     * Away team
     *
     * @var Team_Slot|null
     */
    private ?Team_Slot $away_team_slot = null;
    public private(set) string|int|null $away_team {
        get => $this->away_team_slot?->to_string();
        set { $this->away_team_slot = null !== $value ? Team_Slot::from_value( $value ) : null; }
    }

    /**
     * Match day value object backing field.
     * Legacy 0 (knockout/tournament rows) is kept as Match_Day::unscheduled(); negatives throw.
     *
     * @var Match_Day|null
     */
    private ?Match_Day $match_day_vo = null;

    /**
     * Match day (scalar view of the backing value object).
     *
     * @var int|null
     */
    public private(set) ?int $match_day {
        get => $this->match_day_vo?->get_round();
        set { $this->match_day_vo = null !== $value ? Match_Day::from_stored_int( $value ) : null; }
    }

    /**
     * Location
     *
     * @var string|null
     */
    public private(set) ?string $location = null;

    /**
     * Host
     *
     * @var string|null
     */
    public private(set) ?string $host = null;

    /**
     * League id
     *
     * @var int|null
     */
    public private(set) ?int $league_id = null;

    /**
     * Season identifier value object backing field (calendar season or box-league round).
     *
     * @var Season_Identifier|null
     */
    private ?Season_Identifier $season_vo = null;

    /**
     * Season (scalar view of the backing value object). Null or '' clear it; other invalid values throw.
     *
     * @var string|null
     */
    public private(set) ?string $season {
        get => $this->season_vo?->to_string();
        set { $this->season_vo = null !== $value && '' !== trim( $value ) ? Season_Identifier::from_string( $value ) : null; }
    }

    /**
     * Home points
     *
     * @var string|null
     */
    private ?Points $home_points_value = null;
    private ?Score $result_score       = null;
    public private(set) ?string $home_points {
        get => $this->home_points_value?->to_string();
        set {
            $this->home_points_value = null !== $value ? Points::from_value( $value ) : null;
            $this->refresh_result_score();
        }
    }

    /**
     * Away points
     *
     * @var string|null
     */
    private ?Points $away_points_value = null;
    public private(set) ?string $away_points {
        get => $this->away_points_value?->to_string();
        set {
            $this->away_points_value = null !== $value ? Points::from_value( $value ) : null;
            $this->refresh_result_score();
        }
    }

    /**
     * Winner id
     *
     * @var int|null
     */
    public private(set) ?int $winner_id = null;

    /**
     * Loser id
     *
     * @var int|null
     */
    public private(set) ?int $loser_id = null;

    /**
     * Status
     *
     * @var int|null
     */
    public private(set) ?int $status = null;

    /**
     * Linked fixture
     *
     * @var int|null
     */
    public private(set) ?int $linked_fixture = null;

    /**
     * Leg
     *
     * @var int|null
     */
    public private(set) ?int $leg = null;

    /**
     * Winner id tie
     *
     * @var int|null
     */
    public private(set) ?int $winner_id_tie = null;

    /**
     * Loser id tie
     *
     * @var int|null
     */
    public private(set) ?int $loser_id_tie = null;

    /**
     * Home points tie
     *
     * @var float|null
     */
    private ?Points $home_tie_points_value = null;
    public private(set) ?float $home_points_tie {
        get => $this->home_tie_points_value?->number();
        set { $this->home_tie_points_value = null !== $value ? Points::from_value( $value ) : null; }
    }

    /**
     * Away points tie
     *
     * @var float|null
     */
    private ?Points $away_tie_points_value = null;
    public private(set) ?float $away_points_tie {
        get => $this->away_tie_points_value?->number();
        set { $this->away_tie_points_value = null !== $value ? Points::from_value( $value ) : null; }
    }

    /**
     * Post id
     *
     * @var int|null
     */
    public private(set) ?int $post_id = null;

    /**
     * Final
     *
     * @var string|null
     */
    public private(set) ?string $final = null;

    /**
     * Final round
     *
     * @var string|null
     */
    public private(set) ?string $final_round = null;

    /**
     * Custom
     *
     * @var array|null
     */
    public private(set) ?array $custom = null;

    /**
     * Updated user
     *
     * @var int|null
     */
    public private(set) ?int $updated_user = null;

    /**
     * Updated
     *
     * @var string|null
     */
    public private(set) ?string $updated = null;

    /**
     * Date result entered
     *
     * @var string|null
     */
    public private(set) ?string $date_result_entered = null;

    /**
     * Date result confirmed
     *
     * @var string|null
     */
    public private(set) ?string $date_result_confirmed = null;

    /**
     * Confirmed
     *
     * @var string|null
     */
    public private(set) ?string $confirmed = null;

    /**
     * Home captain
     *
     * @var int|null
     */
    public private(set) ?int $home_captain = null;

    /**
     * Away captain
     *
     * @var int|null
     */
    public private(set) ?int $away_captain = null;

    /**
     * Comments
     *
     * @var array|null
     */
    public private(set) ?array $comments = null;

    /**
     * Updated by
     *
     * @var string|null
     */
    public private(set) ?string $updated_by = null;

    /**
     * Start time
     *
     * @var string|null
     */
    public private(set) ?string $start_time = null;

    /**
     * Is walkover?
     *
     * @var bool
     */
    public private(set) bool $is_walkover = false;

    /**
     * Is retired
     *
     * @var bool
     */
    public private(set) bool $is_retired = false;

    /**
     * Is shared
     *
     * @var bool
     */
    public private(set) bool $is_shared = false;

    /**
     * Is withdrawn
     *
     * @var bool
     */
    public private(set) bool $is_withdrawn = false;

    /**
     * Is abandoned
     *
     * @var bool
     */
    public private(set) bool $is_abandoned = false;

    /**
     * Is cancelled
     *
     * @var bool
     */
    public private(set) bool $is_cancelled = false;

    /**
     * Is pending
     *
     * @var bool
     */
    public private(set) bool $is_pending = false;

    /**
     * Rubbers
     *
     * @var array|null
     */
    public private(set) ?array $rubbers = null;

    /**
     * Rubbers mutated on this aggregate that have not yet been persisted.
     *
     * Independent of the loaded `$rubbers` collection so result writes still
     * reach persistence when `find_by_id()` leaves rubbers null, and so a
     * previously loaded collection is not re-saved unchanged.
     *
     * @var array<int|string, Rubber>
     */
    private array $dirty_rubbers = array();

    /**
     * Teams
     *
     * @var array|null
     */
    public private(set) ?array $teams = null;

    /**
     * League
     *
     * @var mixed
     */
    public private(set) mixed $league = null;

    /**
     * Display CSS class
     *
     * @var string|null
     */
    public private(set) ?string $class = null;

    /**
     * Fixture constructor.
     *
     * @param Fixture_Hydration_DTO|null $dto Typed hydration DTO. Use Fixture_Factory for raw rows.
     */
    public function __construct(
        ?Fixture_Hydration_DTO $dto = null
    ) {
        if ( is_null( $dto ) ) {
            return;
        }

        $this->id                    = $dto->id;
        $this->fixture_title         = $dto->fixture_title;
        $this->final_round           = $dto->final;
        $this->link                  = $dto->link;
        $this->group                 = $dto->group;
        $this->fixture_date          = $dto->fixture_date;
        $this->original_fixture_date = $dto->original_fixture_date;
        $this->home_team_slot        = $dto->home_team_slot;
        $this->away_team_slot        = $dto->away_team_slot;
        $this->match_day_vo          = $dto->match_day_vo;
        $this->location              = $dto->location;
        $this->host                  = $dto->host;
        $this->league_id             = $dto->league_id;
        $this->season_vo             = $dto->season_vo;
        $this->home_points_value     = $dto->home_points_value;
        $this->away_points_value     = $dto->away_points_value;
        $this->refresh_result_score();
        $this->winner_id             = $dto->winner_id;
        $this->loser_id              = $dto->loser_id;
        $this->status                = $dto->status;
        $this->linked_fixture        = $dto->linked_fixture;
        $this->leg                   = $dto->leg;
        $this->winner_id_tie         = $dto->winner_id_tie;
        $this->loser_id_tie          = $dto->loser_id_tie;
        $this->home_tie_points_value = $dto->home_tie_points_value;
        $this->away_tie_points_value = $dto->away_tie_points_value;
        $this->post_id               = $dto->post_id;
        $this->final                 = $dto->final;
        $this->custom                = $dto->custom;
        $this->updated_user          = $dto->updated_user;
        $this->updated               = $dto->updated;
        $this->date_result_entered   = $dto->date_result_entered;
        $this->date_result_confirmed = $dto->date_result_confirmed;
        $this->confirmed             = $dto->confirmed;
        $this->home_captain          = $dto->home_captain;
        $this->away_captain          = $dto->away_captain;
        $this->comments              = $dto->comments;
        $this->updated_by            = $dto->updated_by;
        $this->start_time            = $dto->start_time;
        $this->rubbers               = $dto->rubbers;

        // Reconcile an explicit/direct start_time with the date. Derived or equal times leave the date untouched.
        if ( null !== $this->date && Fixture_Time_Parser::extract_time_from_datetime( $this->date ) !== $this->start_time ) {
            $this->date = Fixture_Time_Parser::merge_time_into_date( $this->date, $this->start_time );
        }

        $this->set_status_flags();
    }

    /**
     * Creates an instance from the given data object.
     *
     * @param object $data Source data object.
     *
     * @return self
     */
    public static function from_object( object $data ): self {
        return Fixture_Factory::from_object( $data );
    }

    /**
     * Creates an instance from array data.
     *
     * @param array $data Source array data.
     *
     * @return self
     */
    public static function from_array( array $data ): self {
        return Fixture_Factory::from_array( $data );
    }

    /**
     * Gets the ID.
     *
     * @return int|null
     */
    public function get_id(): ?int {
        return $this->id;
    }

    /**
     * Sets the ID.
     *
     * @param int|null $id ID to set.
     *
     * @return void
     */
    public function set_id( ?int $id ): void {
        $this->id = $id;
    }

    /**
     * Gets the group.
     *
     * @return string|null
     */
    public function get_group(): ?string {
        return $this->group;
    }

    /**
     * Sets the group.
     *
     * @param string|null $group Group to set.
     *
     * @return void
     */
    public function set_group( ?string $group ): void {
        $this->group = $group;
    }

    /**
     * Gets the date.
     *
     * @return string|null
     */
    public function get_date(): ?string {
        return $this->date;
    }

    /**
     * Sets the date.
     *
     * @param string|null $date Date to set.
     *
     * @return void
     */
    public function set_date( ?string $date ): void {
        if ( null === $date || '' === trim( $date ) || str_starts_with( trim( $date ), '0000-00-00' ) ) {
            $this->date       = $date;
            $this->start_time = null;
            return;
        }

        $extracted_time = Fixture_Time_Parser::extract_time_from_datetime( $date );

        if ( null !== $extracted_time ) {
            $this->date       = $date;
            $this->start_time = $extracted_time;
            return;
        }

        $trimmed_date = trim( $date );
        if ( strlen( $trimmed_date ) >= 16 && ( ' ' === $trimmed_date[10] || 'T' === $trimmed_date[10] ) ) {
            $time_part = substr( $trimmed_date, 11, 5 );
            if ( '00:00' === $time_part ) {
                $this->date       = $date;
                $this->start_time = null;
                return;
            }
        }

        if ( null === $this->date && null !== $this->start_time ) {
            $this->date = Fixture_Time_Parser::merge_time_into_date( $date, $this->start_time );
        } else {
            $this->date       = $date;
            $this->start_time = null;
        }
    }

    /**
     * Gets the original date.
     *
     * @return string|null
     */
    public function get_date_original(): ?string {
        return $this->date_original;
    }

    /**
     * Sets the original date.
     *
     * @param string|null $date_original Date to set.
     *
     * @return void
     */
    public function set_date_original( ?string $date_original ): void {
        $this->date_original = $date_original;
    }

    /**
     * Gets the home team.
     *
     * @return string|null
     */
    public function get_home_team(): ?string {
        return null !== $this->home_team ? (string) $this->home_team : null;
    }

    /**
     * Sets the home team.
     *
     * @param string|int|null $home_team Home team id.
     *
     * @return void
     */
    public function set_home_team( string|int|null $home_team ): void {
        $this->home_team = null !== $home_team ? (string) $home_team : null;
    }

    /**
     * Gets the away team.
     *
     * @return string|null
     */
    public function get_away_team(): ?string {
        return null !== $this->away_team ? (string) $this->away_team : null;
    }

    /**
     * Sets the away team.
     *
     * @param string|int|null $away_team Away team id.
     *
     * @return void
     */
    public function set_away_team( string|int|null $away_team ): void {
        $this->away_team = null !== $away_team ? (string) $away_team : null;
    }

    /**
     * Gets the match day.
     *
     * @return int|null
     */
    public function get_match_day(): ?int {
        return $this->match_day;
    }

    /**
     * Get home team ID value object.
     *
     * @return Team_Id|null
     */
    public function get_home_team_id(): ?Team_Id {
        return $this->home_team_slot?->team_id();
    }

    /**
     * Get away team ID value object.
     *
     * @return Team_Id|null
     */
    public function get_away_team_id(): ?Team_Id {
        return $this->away_team_slot?->team_id();
    }

    /**
     * Returns the home team slot.
     *
     * @return Team_Slot|null
     */
    public function get_home_team_slot(): ?Team_Slot {
        return $this->home_team_slot;
    }

    /**
     * Returns the fixture date value.
     *
     * @return Fixture_Date|null
     */
    public function get_fixture_date_value(): ?Fixture_Date {
        return $this->fixture_date;
    }

    /**
     * Gets the original fixture date value.
     *
     * @return Fixture_Date|null
     */
    public function get_original_fixture_date_value(): ?Fixture_Date {
        return $this->original_fixture_date;
    }

    /**
     * Gets the away team slot.
     *
     * @return Team_Slot|null
     */
    public function get_away_team_slot(): ?Team_Slot {
        return $this->away_team_slot;
    }

    /**
     * Get match day value object.
     *
     * @return Match_Day|null
     */
    public function get_match_day_vo(): ?Match_Day {
        return $this->match_day_vo;
    }

    /**
     * Sets the match day.
     *
     * @param int|null $match_day Match day to set.
     *
     * @return void
     */
    public function set_match_day( ?int $match_day ): void {
        $this->match_day = $match_day;
    }

    /**
     * Gets the location.
     *
     * @return string|null
     */
    public function get_location(): ?string {
        return $this->location;
    }

    /**
     * Sets the location.
     *
     * @param string|null $location Location to set.
     *
     * @return void
     */
    public function set_location( ?string $location ): void {
        $this->location = $location;
    }

    /**
     * Gets the host.
     *
     * @return string|null
     */
    public function get_host(): ?string {
        return $this->host;
    }

    /**
     * Sets the host.
     *
     * @param string|null $host Host to set.
     *
     * @return void
     */
    public function set_host( ?string $host ): void {
        $this->host = $host;
    }

    /**
     * Gets the league id.
     *
     * @return int|null
     */
    public function get_league_id(): ?int {
        return $this->league_id;
    }

    /**
     * Sets the league id.
     *
     * @param int|null $league_id League id to set.
     *
     * @return void
     */
    public function set_league_id( ?int $league_id ): void {
        $this->league_id = $league_id;
    }

    /**
     * Get league for this fixture.
     *
     * @return object|null
     */
    public function get_league(): ?object {
        return is_object( $this->league ) ? $this->league : null;
    }

    /**
     * Attach the league read relation (loaded by Fixture_Relation_Loader).
     *
     * @param object|null $league League to set.
     *
     * @return void
     */
    public function set_league( ?object $league ): void {
        $this->league = $league;
    }

    /**
     * Attach home/away team read data (loaded by Fixture_Relation_Loader).
     *
     * @param array|null $teams Array keyed by 'home' and 'away'.
     *
     * @return void
     */
    public function set_teams( ?array $teams ): void {
        $this->teams = $teams;
    }

    /**
     * Get the team read data that has been attached, without any fallback.
     *
     * @return array
     */
    public function get_loaded_teams(): array {
        return is_array( $this->teams ) ? $this->teams : array();
    }

    /**
     * Gets the home and away teams for the match.
     *
     * @param string $bye_label Label to use when a team value represents a bye.
     * @param string $unknown_label Label to use when a team value is unknown.
     *
     * @return array
     */
    public function get_teams( string $bye_label = 'Bye', string $unknown_label = 'Unknown' ): array {
        if ( is_array( $this->teams ) && ! empty( $this->teams ) ) {
            return $this->teams;
        }

        $home_val = $this->get_home_team();
        $away_val = $this->get_away_team();

        $home_name = '-1' === (string) $home_val
            ? $bye_label
            : $unknown_label;
        $away_name = '-1' === (string) $away_val
            ? $bye_label
            : $unknown_label;

        $home_team_obj = new Fixture_Team_Slot_DTO(
            id: $home_val,
            title: $home_name,
            name: $home_name,
            team_type: is_numeric( $home_val ) ? 'T' : 'P',
            club: new Fixture_Team_Club_DTO()
        );

        $away_team_obj = new Fixture_Team_Slot_DTO(
            id: $away_val,
            title: $away_name,
            name: $away_name,
            team_type: is_numeric( $away_val ) ? 'T' : 'P',
            club: new Fixture_Team_Club_DTO()
        );

        return array(
            'home' => $home_team_obj,
            'away' => $away_team_obj,
        );
    }

    /**
     * @return string|null
     */
    public function get_season(): ?string {
        return $this->season;
    }

    /**
     * Get season value object.
     *
     * @return Season|null
     */
    public function get_season_vo(): ?Season {
        return $this->season_vo?->get_calendar_season();
    }

    /**
     * Get season identifier value object (calendar season or box-league round).
     *
     * @return Season_Identifier|null
     */
    public function get_season_identifier(): ?Season_Identifier {
        return $this->season_vo;
    }

    /**
     * Sets the season.
     *
     * @param string|null $season Season to set.
     *
     * @return void
     */
    public function set_season( ?string $season ): void {
        $this->season = $season;
    }

    /**
     * Gets the home points.
     *
     * @return string|null
     */
    public function get_home_points(): ?string {
        return $this->home_points;
    }

    /**
     * Gets the home points value.
     *
     * @return Points|null
     */
    public function get_home_points_value(): ?Points {
        return $this->home_points_value;
    }

    /**
     * Gets the away points value.
     *
     * @return Points|null
     */
    public function get_away_points_value(): ?Points {
        return $this->away_points_value;
    }

    /**
     * Return the home tie points value.
     *
     * @return Points|null
     */
    public function get_home_tie_points_value(): ?Points {
        return $this->home_tie_points_value;
    }

    /**
     * Gets the away tie points value.
     *
     * @return Points|null
     */
    public function get_away_tie_points_value(): ?Points {
        return $this->away_tie_points_value;
    }

    /**
     * Gets the result score.
     *
     * @return Score|null
     */
    public function get_result_score(): ?Score {
        return $this->result_score;
    }

    /**
     * Refreshes the cached result score from the current home and away point values.
     *
     * Sets the result score to a new Score only when both point values are present and non-negative;
     * otherwise clears it.
     *
     * @return void
     */
    private function refresh_result_score(): void {
        $home               = $this->home_points_value?->number();
        $away               = $this->away_points_value?->number();
        $this->result_score = null !== $home && null !== $away && $home >= 0.0 && $away >= 0.0
            ? new Score( home_points: $home, away_points: $away )
            : null;
    }

    /**
     * Sets the home points.
     *
     * @param string|null $home_points Home points to set.
     *
     * @return void
     */
    public function set_home_points( ?string $home_points ): void {
        $this->home_points = $home_points;
    }

    /**
     * Gets the away points.
     *
     * @return string|null
     */
    public function get_away_points(): ?string {
        return $this->away_points;
    }

    /**
     * Sets the away points.
     *
     * @param string|null $away_points Away points to set.
     *
     * @return void
     */
    public function set_away_points( ?string $away_points ): void {
        $this->away_points = $away_points;
    }

    /**
     * Deduct penalty points from one team's points.
     *
     * @param string $team_ref 'home' or 'away'.
     * @param int    $penalty  points to deduct (zero or greater).
     *
     * @return array{home: float, away: float} resulting points.
     * @throws \InvalidArgumentException When the team is unknown or the penalty is negative.
     */
    public function apply_penalty( string $team_ref, int $penalty ): array {
        if ( ! in_array( $team_ref, array( 'home', 'away' ), true ) ) {
            throw new \InvalidArgumentException( 'Penalty team must be home or away: ' . $team_ref ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }
        if ( $penalty < 0 ) {
            throw new \InvalidArgumentException( 'Penalty cannot be negative.' );
        }
        if ( 0 === $penalty ) {
            return array(
                'home' => (float) $this->home_points,
                'away' => (float) $this->away_points,
            );
        }
        $home_points = (float) $this->home_points;
        $away_points = (float) $this->away_points;

        if ( 'home' === $team_ref ) {
            $home_points -= $penalty;
        } else {
            $away_points -= $penalty;
        }

        $this->home_points = (string) $home_points;
        $this->away_points = (string) $away_points;

        return array(
            'home' => $home_points,
            'away' => $away_points,
        );
    }

    /**
     * Gets the winner ID.
     *
     * @return int|null
     */
    public function get_winner_id(): ?int {
        return $this->winner_id;
    }

    /**
     * Sets the winner ID.
     *
     * @param int|null $winner_id Winner ID to set.
     *
     * @return void
     */
    public function set_winner_id( ?int $winner_id ): void {
        $this->winner_id = $winner_id;
    }

    /**
     * Gets the loser ID.
     *
     * @return int|null
     */
    public function get_loser_id(): ?int {
        return $this->loser_id;
    }

    /**
     * Sets the loser ID.
     *
     * @param int|null $loser_id Loser ID to set.
     *
     * @return void
     */
    public function set_loser_id( ?int $loser_id ): void {
        $this->loser_id = $loser_id;
    }

    /**
     * Gets the status.
     *
     * @return int|null
     */
    public function get_status(): ?int {
        return $this->status;
    }

    /**
     * Get the fixture status enum.
     *
     * @return Fixture_Status|null
     */
    public function get_status_enum(): ?Fixture_Status {
        return Fixture_Status::try_from_value( $this->status );
    }

    /**
     * Sets the status.
     *
     * @param int|null $status Status to set.
     *
     * @return void
     */
    public function set_status( ?int $status ): void {
        $this->status = $status;
        $this->set_status_flags();
    }

    /**
     * Set the fixture status from a status enum.
     *
     * @param Fixture_Status|null $status Status enum to set, or null to clear the status.
     *
     * @return void
     */
    public function set_status_enum( ?Fixture_Status $status ): void {
        $this->set_status( $status?->value );
    }

    /**
     * Gets the linked fixture ID.
     *
     * @return int|null
     */
    public function get_linked_fixture(): ?int {
        return $this->linked_fixture;
    }

    /**
     * Sets the linked fixture ID.
     *
     * @param int|null $linked_fixture Linked fixture ID to set.
     *
     * @return void
     */
    public function set_linked_fixture( ?int $linked_fixture ): void {
        $this->linked_fixture = $linked_fixture;
    }

    /**
     * Gets the leg.
     *
     * @return int|null
     */
    public function get_leg(): ?int {
        return $this->leg;
    }

    /**
     * Sets the leg.
     *
     * @param int|null $leg Leg to set.
     *
     * @return void
     */
    public function set_leg( ?int $leg ): void {
        $this->leg = $leg;
    }

    /**
     * Gets the winner ID for a tie.
     *
     * @return int|null
     */
    public function get_winner_id_tie(): ?int {
        return $this->winner_id_tie;
    }

    /**
     * Sets the winner ID for a tie.
     *
     * @param int|null $winner_id_tie Winner ID for a tie to set.
     *
     * @return void
     */
    public function set_winner_id_tie( ?int $winner_id_tie ): void {
        $this->winner_id_tie = $winner_id_tie;
    }

    /**
     * Gets the loser ID for a tie.
     *
     * @return int|null
     */
    public function get_loser_id_tie(): ?int {
        return $this->loser_id_tie;
    }

    /**
     * Sets the loser ID for a tie.
     *
     * @param int|null $loser_id_tie Loser ID for a tie to set.
     *
     * @return void
     */
    public function set_loser_id_tie( ?int $loser_id_tie ): void {
        $this->loser_id_tie = $loser_id_tie;
    }

    /**
     * Gets the home points for a tie.
     *
     * @return float|null
     */
    public function get_home_points_tie(): ?float {
        return $this->home_points_tie;
    }

    /**
     * Sets the home points for a tie.
     *
     * @param float|null $home_points_tie Home points for a tie to set.
     *
     * @return void
     */
    public function set_home_points_tie( ?float $home_points_tie ): void {
        $this->home_points_tie = $home_points_tie;
    }

    /**
     * Gets the away points for a tie.
     *
     * @return float|null
     */
    public function get_away_points_tie(): ?float {
        return $this->away_points_tie;
    }

    /**
     * Sets the away points for a tie.
     *
     * @param float|null $away_points_tie Away points for a tie to set.
     *
     * @return void
     */
    public function set_away_points_tie( ?float $away_points_tie ): void {
        $this->away_points_tie = $away_points_tie;
    }

    /**
     * Gets the post ID.
     *
     * @return int|null
     */
    public function get_post_id(): ?int {
        return $this->post_id;
    }

    /**
     * Sets the post ID.
     *
     * @param int|null $post_id Post ID to set.
     *
     * @return void
     */
    public function set_post_id( ?int $post_id ): void {
        $this->post_id = $post_id;
    }

    /**
     * Gets the final round.
     *
     * @return string|null
     */
    public function get_final(): ?string {
        return $this->final;
    }

    /**
     * Sets the final round.
     *
     * @param string|null $final_round Final round to set.
     *
     * @return void
     */
    public function set_final( ?string $final_round ): void {
        $this->final = $final_round;
    }

    /**
     * Gets the custom data.
     *
     * @return array|null
     */
    public function get_custom(): ?array {
        return $this->custom;
    }

    /**
     * Sets the custom data.
     *
     * @param array|null $custom Custom data to set.
     *
     * @return void
     */
    public function set_custom( ?array $custom ): void {
        $this->custom = $custom;
    }

    /**
     * Gets the user ID of the last update.
     *
     * @return int|null
     */
    public function get_updated_user(): ?int {
        return $this->updated_user;
    }

    /**
     * Sets the user ID of the last update.
     *
     * @param int|null $updated_user User ID of the last update to set.
     *
     * @return void
     */
    public function set_updated_user( ?int $updated_user ): void {
        $this->updated_user = $updated_user;
    }


    /**
     * Gets the date the result was entered.
     *
     * @return string|null
     */
    public function get_date_result_entered(): ?string {
        return $this->date_result_entered;
    }

    /**
     * Sets the date the result was entered.
     *
     * @param string|null $date_result_entered Date the result was entered to set.
     *
     * @return void
     */
    public function set_date_result_entered( ?string $date_result_entered ): void {
        $this->date_result_entered = $date_result_entered;
    }

    /**
     * Gets the date the result was confirmed.
     *
     * @return string|null
     */
    public function get_date_result_confirmed(): ?string {
        return $this->date_result_confirmed;
    }


    /**
     * Gets the confirmation status of the result.
     *
     * @return string|null
     */
    public function get_confirmed(): ?string {
        return $this->confirmed;
    }

    /**
     * Sets the confirmation status of the result.
     *
     * @param string|null $confirmed Confirmation status to set.
     *
     * @return void
     */
    public function set_confirmed( ?string $confirmed ): void {
        $this->confirmed = $confirmed;
    }

    /**
     * Gets the approver of the home team.
     *
     * @return int|null
     */
    public function get_home_approver(): ?int {
        return $this->home_captain;
    }

    /**
     * Sets the approver of the home team.
     *
     * @param int|null $home_captain Approver of the home team to set.
     *
     * @return void
     */
    public function set_home_approver( ?int $home_captain ): void {
        $this->home_captain = $home_captain;
    }


    /**
     * Gets the approver of the away team.
     *
     * @return int|null
     */
    public function get_away_approver(): ?int {
        return $this->away_captain;
    }

    /**
     * Sets the approver of the away team.
     *
     * @param int|null $away_captain Approver of the away team to set.
     *
     * @return void
     */
    public function set_away_approver( ?int $away_captain ): void {
        $this->away_captain = $away_captain;
    }


    /**
     * Gets the comments of the fixture.
     *
     * @return array|null
     */
    public function get_comments(): ?array {
        return $this->comments;
    }

    /**
     * Sets the comments of the fixture.
     *
     * @param array|null $comments Comments of the fixture to set.
     *
     * @return void
     */
    public function set_comments( ?array $comments ): void {
        $this->comments = $comments;
    }

    /**
     * Gets the updated_by of the fixture.
     *
     * @return string|null
     */
    public function get_updated_by(): ?string {
        return $this->updated_by;
    }

    /**
     * Sets the updated_by of the fixture.
     *
     * @param string|null $updated_by Updated_by of the fixture to set.
     *
     * @return void
     */
    public function set_updated_by( ?string $updated_by ): void {
        $this->updated_by = $updated_by;
    }

    /**
     * Gets the start_time of the fixture.
     *
     * @return string|null
     */
    public function get_start_time(): ?string {
        try {
            return Fixture_Time_Parser::normalize_start_time( $this->start_time );
        } catch ( InvalidArgumentException ) {
            return null;
        }
    }

    /**
     * Sets the start_time of the fixture.
     *
     * @param string|null $start_time Start_time of the fixture to set.
     *
     * @throws InvalidArgumentException If start_time is an invalid time format.
     */
    public function set_start_time( ?string $start_time ): void {
        $normalized       = Fixture_Time_Parser::normalize_start_time( $start_time );
        $this->start_time = $normalized;
        if ( null !== $this->date ) {
            $this->date = Fixture_Time_Parser::merge_time_into_date( $this->date, $normalized );
        }
    }

    /**
     * Is the fixture a walkover?
     *
     * @return bool
     */
    public function is_walkover(): bool {
        return $this->is_walkover;
    }

    /**
     * Is the fixture retired?
     *
     * @return bool
     */
    public function is_retired(): bool {
        return $this->is_retired;
    }

    /**
     * Is the fixture shared?
     *
     * @return bool
     */
    public function is_shared(): bool {
        return $this->is_shared;
    }

    /**
     * Is the fixture withdrawn?
     *
     * @return bool
     */
    public function is_withdrawn(): bool {
        return $this->is_withdrawn;
    }

    /**
     * Is the fixture abandoned?
     *
     * @return bool
     */
    public function is_abandoned(): bool {
        return $this->is_abandoned;
    }

    /**
     * Is the fixture cancelled?
     *
     * @return bool
     */
    public function is_cancelled(): bool {
        return $this->is_cancelled;
    }

    /**
     * Is the fixture pending?
     *
     * @return bool
     */
    public function is_pending(): bool {
        return $this->is_pending;
    }

    /**
     * Get walkover status.
     *
     * @return string|null
     */
    public function get_walkover(): ?string {
        return $this->custom['walkover'] ?? null;
    }

    /**
     * Apply a typed result status: sets the stored code and rewrites the custom status flags.
     *
     * @param Fixture_Result_Status $result_status Result status.
     *
     * @return void
     */
    public function apply_result_status( Fixture_Result_Status $result_status ): void {
        $this->status = $result_status->code();
        $this->custom = $result_status->apply_to_custom( is_array( $this->custom ) ? $this->custom : array() );
        $this->set_status_flags();
    }

    /**
     * Set status flags
     *
     * @return void
     */
    public function set_status_flags(): void {
        $flags = Fixture_Status_Policy::calculate_status_flags( $this->status, $this->winner_id );

        $this->is_walkover  = $flags['is_walkover'];
        $this->is_retired   = $flags['is_retired'];
        $this->is_shared    = $flags['is_shared'];
        $this->is_abandoned = $flags['is_abandoned'];
        $this->is_withdrawn = $flags['is_withdrawn'];
        $this->is_cancelled = $flags['is_cancelled'];
        $this->is_pending   = $flags['is_pending'];
    }

    /**
     * Resets final fixture data for the specified fixture date.
     *
     * @param string $fixture_date Fixture date to set.
     *
     * @return bool True if any data was updated, false otherwise.
     */
    public function reset_finals_data( string $fixture_date ): bool {
        $update = false;
        if ( $this->date !== $fixture_date ) {
            $this->set_date( $fixture_date );
            $update = true;
        }
        if ( ! is_null( $this->location ) ) {
            $this->location = null;
            $update         = true;
        }
        return $update;
    }

    /**
     * Sets the finals fixture date and location when they differ from the current values.
     *
     * @param string $fixture_date Fixture date to set.
     * @param string $location Fixture location to set.
     *
     * @return bool True if the date or location was updated, false otherwise.
     */
    public function set_finals_data( string $fixture_date, string $location ): bool {
        $update = false;
        if ( $this->date !== $fixture_date ) {
            $this->set_date( $fixture_date );
            $update = true;
        }
        if ( $this->location !== $location ) {
            $this->location = $location;
            $update         = true;
        }
        return $update;
    }

    /**
     * Record fixture result from Result value object.
     *
     * Synchronises home/away points, winner, loser, status, custom sets, and status flags atomically.
     * When applied to a persisted fixture and a meaningful result transition occurs, records
     * Fixture_Result_Recorded_Event.
     *
     * @param Result            $result Result value object.
     * @param DateTimeImmutable $now Event time.
     * @return void
     * @throws InvalidArgumentException When result invariants are violated (invalid status, same winner and loser, or unknown winner).
     */
    public function record_result( Result $result, DateTimeImmutable $now ): void {
        $status = $result->get_status();
        if ( null !== $status && null === Fixture_Status::try_from_value( $status ) ) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            throw new InvalidArgumentException( sprintf( 'Invalid fixture status code: %d.', $status ) );
        }

        $winner_id = $result->get_winner_id();
        $loser_id  = $result->get_loser_id();

        if ( null !== $winner_id && null !== $loser_id && $winner_id === $loser_id && $winner_id > 0 ) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            throw new InvalidArgumentException( sprintf( 'Winner ID and Loser ID cannot be identical (%d).', $winner_id ) );
        }

        $home_id = is_numeric( $this->home_team ) ? (int) $this->home_team : null;
        $away_id = is_numeric( $this->away_team ) ? (int) $this->away_team : null;

        if ( null !== $home_id && $home_id > 0 && null !== $away_id && $away_id > 0 && null !== $winner_id && $winner_id > 0 && $winner_id !== $home_id && $winner_id !== $away_id ) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
            throw new InvalidArgumentException( sprintf( 'Winner ID %d does not match home team (%d) or away team (%d).', $winner_id, $home_id, $away_id ) );
        }

        $prev_home_points = $this->home_points;
        $prev_away_points = $this->away_points;
        $prev_winner_id   = $this->winner_id;
        $prev_loser_id    = $this->loser_id;
        $prev_status      = $this->status;
        $prev_custom      = $this->custom;

        $this->home_points = (string) $result->get_home_points();
        $this->away_points = (string) $result->get_away_points();
        $this->winner_id   = $result->get_winner_id();
        $this->loser_id    = $result->get_loser_id();
        $this->status      = $result->get_status();
        $this->custom      = $result->get_custom();

        if ( ! empty( $result->get_sets() ) ) {
            $this->custom['sets'] = $result->get_sets();
        }

        if ( null !== Fixture_Status::try_from_value( $this->status ) ) {
            $this->apply_result_status( Fixture_Result_Status::from_stored( $this->status, $this->custom ) );
        } else {
            $this->set_status_flags();
        }

        $has_transitioned = $this->has_result_transitioned(
            $prev_home_points,
            $prev_away_points,
            $prev_winner_id,
            $prev_loser_id,
            $prev_status,
            $prev_custom
        );

        if ( ! empty( $this->id ) && ! $result->is_reset() && $has_transitioned ) {
            $event_sets = ! empty( $result->get_sets() )
                ? $result->get_sets()
                : ( $this->custom['sets'] ?? array() );

            $this->record_event(
                new Fixture_Result_Recorded_Event(
                    fixture_id: (int) $this->id,
                    league_id: $this->league_id ? (int) $this->league_id : null,
                    season: $this->season,
                    home_points: $result->get_home_points(),
                    away_points: $result->get_away_points(),
                    winner_id: $result->get_winner_id(),
                    loser_id: $result->get_loser_id(),
                    is_walkover: $result->is_walkover() || $this->is_walkover,
                    sets: $event_sets,
                    home_team_id: is_numeric( $this->home_team ) ? (int) $this->home_team : null,
                    away_team_id: is_numeric( $this->away_team ) ? (int) $this->away_team : null,
                    occurred_on: $now,
                )
            );
        }
    }

    /**
     * Check whether newly recorded result values represent a meaningful transition.
     *
     * @param string|null $prev_home_points Previous home points.
     * @param string|null $prev_away_points Previous away points.
     * @param int|null    $prev_winner_id   Previous winner id.
     * @param int|null    $prev_loser_id    Previous loser id.
     * @param int|null    $prev_status      Previous status.
     * @param array|null  $prev_custom      Previous custom array.
     * @return bool
     */
    private function has_result_transitioned(
        ?string $prev_home_points,
        ?string $prev_away_points,
        ?int $prev_winner_id,
        ?int $prev_loser_id,
        ?int $prev_status,
        ?array $prev_custom
    ): bool {
        $points_changed = $this->have_points_changed( $prev_home_points, $this->home_points )
            || $this->have_points_changed( $prev_away_points, $this->away_points );

        return $points_changed
            || ( (int) $prev_winner_id !== (int) $this->winner_id )
            || ( (int) $prev_loser_id !== (int) $this->loser_id )
            || ( (int) $prev_status !== (int) $this->status )
            || ( $prev_custom !== $this->custom );
    }

    /**
     * Compare previous and current point strings numerically.
     *
     * @param string|null $previous Previous points value.
     * @param string|null $current Current points value.
     * @return bool
     */
    private function have_points_changed( ?string $previous, ?string $current ): bool {
        if ( $previous === $current ) {
            return false;
        }

        $both_numeric = is_numeric( $previous ) && is_numeric( $current );

        return ! $both_numeric || (float) $previous !== (float) $current;
    }

    /**
     * Set result (backwards-compatible alias for record_result).
     *
     * @param Result            $result Result value object.
     * @param DateTimeImmutable $now Event time.
     * @return void
     */
    public function set_result( Result $result, DateTimeImmutable $now ): void {
        $this->record_result( $result, $now );
    }

    /**
     * Confirm fixture result with status and optional confirmation timestamp.
     *
     * The aggregate never reads the clock: the caller supplies the confirmation timestamp
     * (site-local, YYYY-MM-DD HH:MM:SS). When confirming ('Y') without a date, any existing
     * timestamp is kept. Any other status (including null) clears the timestamp.
     *
     * @param string|null $confirmed Confirmation status ('Y', 'N', 'P', 'A', 'C', or null). Defaults to 'Y'.
     * @param string|null $date      Optional confirmation date/time string (YYYY-MM-DD HH:MM:SS).
     * @return void
     */
    public function confirm_result( ?string $confirmed = 'Y', ?string $date = null ): void {
        $this->confirmed = $confirmed;

        if ( 'Y' !== $confirmed ) {
            $this->date_result_confirmed = null;
        } elseif ( null !== $date ) {
            $this->date_result_confirmed = $date;
        }
    }

    /**
     * Reschedule fixture to a new date, optional start time, and optional location.
     *
     * @param string      $date     Fixture date string.
     * @param string|null $time     Optional start time.
     * @param string|null $location Optional location.
     * @return void
     */
    public function reschedule( string $date, ?string $time = null, ?string $location = null ): void {
        $this->set_date( $date );
        if ( null !== $time ) {
            $this->set_start_time( $time );
        }
        if ( null !== $location ) {
            $this->set_location( $location );
        }
    }

    /**
     * Schedule fixture with match date, optional time, optional location, and optional match day.
     *
     * Validates that the fixture is persisted (has an ID).
     * If the fixture is already scheduled with the exact same values, returns idempotently
     * without recording duplicate domain events.
     *
     * @param DateTimeImmutable        $now Event time.
     * @param DateTimeImmutable|string $match_date Match date or datetime.
     * @param string|null              $match_time Optional match start time (HH:MM).
     * @param string|null              $location   Optional venue or court location.
     * @param int|null                 $match_day  Optional match day or round number.
     * @return self
     *
     * @throws DomainException If unpersisted (fixture ID is empty).
     * @throws InvalidArgumentException If match date, time, or match day is invalid.
     */
    public function schedule(
        DateTimeImmutable $now,
        DateTimeImmutable|string $match_date,
        ?string $match_time = null,
        ?string $location = null,
        ?int $match_day = null
    ): self {
        $this->validate_schedule_guards( $match_day );

        list( $new_date_part, $new_start_time ) = $this->resolve_schedule_date_and_time( $match_date, $match_time );

        $current_state    = $this->get_normalized_schedule_state();
        $target_location  = $location ?? $this->location;
        $target_match_day = $match_day ?? $this->match_day;

        $has_transitioned = ( $current_state['date_part'] !== $new_date_part )
            || ( $current_state['start_time'] !== $new_start_time )
            || ( $current_state['location'] !== $target_location )
            || ( $current_state['match_day'] !== $target_match_day );

        if ( ! $has_transitioned ) {
            return $this;
        }

        $this->reschedule( $new_date_part, $new_start_time, $target_location );
        $this->set_match_day( $target_match_day );

        $this->record_fixture_scheduled_event( $new_date_part, $now );

        return $this;
    }

    /**
     * Validate prerequisites and boundaries for scheduling.
     *
     * @param int|null $match_day Match day / round index.
     * @return void
     * @throws DomainException If unpersisted (fixture ID is empty).
     * @throws InvalidArgumentException If match day is out of tinyint range [0, 127].
     */
    private function validate_schedule_guards( ?int $match_day ): void {
        if ( empty( $this->id ) ) {
            throw new DomainException( 'Cannot schedule an unpersisted fixture without an ID.' );
        }

        if ( null !== $match_day && ( $match_day < 0 || $match_day > 127 ) ) {
            // phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped
            throw new InvalidArgumentException(
                sprintf( 'Invalid match day %d. Match day must be a non-negative integer between 0 and 127.', $match_day )
            );
            // phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }
    }

    /**
     * Resolve date part and normalised start time from schedule arguments.
     *
     * @param DateTimeImmutable|string $match_date Match date or datetime.
     * @param string|null              $match_time Optional start time.
     * @return array{0: string, 1: string|null} Array of [date_part, normalized_time].
     * @throws InvalidArgumentException If date or time is empty, sentinel, or invalid.
     */
    private function resolve_schedule_date_and_time(
        DateTimeImmutable|string $match_date,
        ?string $match_time
    ): array {
        if ( $match_date instanceof DateTimeImmutable ) {
            return $this->resolve_datetime_immutable_schedule( $match_date, $match_time );
        }

        return $this->resolve_string_schedule( $match_date, $match_time );
    }

    /**
     * Resolve date and time when input is a DateTimeImmutable instance.
     *
     * @param DateTimeImmutable $match_date DateTime instance.
     * @param string|null       $match_time Optional start time override.
     * @return array{0: string, 1: string|null}
     */
    private function resolve_datetime_immutable_schedule(
        DateTimeImmutable $match_date,
        ?string $match_time
    ): array {
        $date_part = $match_date->format( 'Y-m-d' );
        if ( null !== $match_time ) {
            $normalized_time = Fixture_Time_Parser::normalize_start_time( $match_time );
        } else {
            $time_candidate  = $match_date->format( 'H:i' );
            $normalized_time = '00:00' !== $time_candidate ? $time_candidate : null;
        }

        return array( $date_part, $normalized_time );
    }

    /**
     * Resolve date and time when input is a string.
     *
     * @param string      $match_date Date or datetime string.
     * @param string|null $match_time Optional start time override.
     * @return array{0: string, 1: string|null}
     * @throws InvalidArgumentException If match date or time is invalid.
     */
    private function resolve_string_schedule( string $match_date, ?string $match_time ): array {
        $trimmed_date = trim( $match_date );
        if ( '' === $trimmed_date ) {
            throw new InvalidArgumentException( 'Match date cannot be empty.' );
        }

        if ( str_starts_with( $trimmed_date, '0000-00-00' ) ) {
            throw new InvalidArgumentException( 'Match date cannot be a zero date.' );
        }

        if ( preg_match( '/(?:[Zz]|[+-]\d{2}:?\d{2})$/', $trimmed_date ) ) {
            // phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped
            throw new InvalidArgumentException(
                sprintf( 'Timezone offsets are not supported for fixture scheduling: "%s". Please provide a site-local date.', $match_date )
            );
            // phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }

        if ( ! Fixture_Time_Parser::is_valid_datetime( $trimmed_date ) ) {
            // phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped
            throw new InvalidArgumentException(
                sprintf( 'Invalid match date: "%s".', $match_date )
            );
            // phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }

        if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})/', $trimmed_date, $matches ) ) {
            // phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped
            throw new InvalidArgumentException(
                sprintf( 'Invalid match date format: "%s".', $match_date )
            );
            // phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }

        $date_part = $matches[0];
        if ( ! checkdate( (int) $matches[2], (int) $matches[3], (int) $matches[1] ) ) {
            // phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped
            throw new InvalidArgumentException(
                sprintf( 'Invalid match date: "%s". Date is not a valid calendar date.', $match_date )
            );
            // phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }

        if ( null !== $match_time ) {
            $normalized_time = Fixture_Time_Parser::normalize_start_time( $match_time );
        } else {
            $normalized_time = Fixture_Time_Parser::extract_time_from_datetime( $trimmed_date );
        }

        return array( $date_part, $normalized_time );
    }

    /**
     * Extract normalised current schedule values for idempotent comparison.
     *
     * @return array{date_part: string|null, start_time: string|null, location: string|null, match_day: int|null}
     */
    private function get_normalized_schedule_state(): array {
        $date_part = null;
        if ( null !== $this->date ) {
            $trimmed = trim( $this->date );
            if ( preg_match( '/^(\d{4}-\d{2}-\d{2})/', $trimmed, $matches ) ) {
                $date_part = $matches[1];
            }
        }

        $start_time = $this->start_time;
        if ( null === $start_time && null !== $this->date ) {
            $start_time = Fixture_Time_Parser::extract_time_from_datetime( $this->date );
        }

        try {
            $start_time = Fixture_Time_Parser::normalize_start_time( $start_time );
        } catch ( InvalidArgumentException ) {
            $start_time = null;
        }

        return array(
            'date_part'  => $date_part,
            'start_time' => $start_time,
            'location'   => $this->location,
            'match_day'  => $this->match_day,
        );
    }

    /**
     * Record a Fixture_Scheduled_Event using current aggregate state.
     *
     * @param string            $match_date Normalized Y-m-d date.
     * @param DateTimeImmutable $now Event time.
     * @return void
     */
    private function record_fixture_scheduled_event( string $match_date, DateTimeImmutable $now ): void {
        $home_team_id = is_numeric( $this->home_team ) ? (int) $this->home_team : null;
        $away_team_id = is_numeric( $this->away_team ) ? (int) $this->away_team : null;

        $this->record_event(
            new Fixture_Scheduled_Event(
                fixture_id: (int) $this->id,
                league_id: $this->league_id ? (int) $this->league_id : null,
                home_team_id: $home_team_id,
                away_team_id: $away_team_id,
                match_date: $match_date,
                match_time: $this->get_start_time(),
                location: $this->location,
                match_day: $this->match_day,
                occurred_on: $now,
            )
        );
    }

    /**
     * Assign home and away teams to this fixture.
     *
     * @param string|int|null $home_team Home team id.
     * @param string|int|null $away_team Away team id.
     * @return void
     */
    public function assign_teams( string|int|null $home_team, string|int|null $away_team ): void {
        $this->set_home_team( $home_team );
        $this->set_away_team( $away_team );
    }

    /**
     * Reset the fixture result and status.
     *
     * @return void
     */
    public function reset_result(): void {
        $this->home_points           = null;
        $this->away_points           = null;
        $this->winner_id             = 0;
        $this->loser_id              = 0;
        $this->status                = null;
        $this->custom                = array();
        $this->confirmed             = null;
        $this->date_result_confirmed = null;
        $this->home_captain          = null;
        $this->away_captain          = null;

        Championship_Tie_Policy::reset_tie_result( $this );

        $this->set_status_flags();
    }

    /**
     * @return string|null
     */
    public function get_link(): ?string {
        return $this->link;
    }

    /**
     * Set match link.
     *
     * @param string|null $link Match link.
     * @return void
     */
    public function set_link( ?string $link ): void {
        $this->link = $link;
    }

    /**
     * Gets the fixture title, or generates one from the home and away team names.
     *
     * @param string $bye_label Label to use for a bye team.
     * @param string $unknown_label Label to use when a team name is unavailable.
     *
     * @return string
     */
    public function get_title( string $bye_label = 'Bye', string $unknown_label = 'Unknown' ): string {
        if ( ! empty( $this->fixture_title ) ) {
            return $this->fixture_title;
        }
        $teams     = $this->get_teams( $bye_label, $unknown_label );
        $home_name = ! empty( $teams['home']->title ) ? $teams['home']->title : $unknown_label;
        $away_name = ! empty( $teams['away']->title ) ? $teams['away']->title : $unknown_label;
        return sprintf( '%s - %s', $home_name, $away_name );
    }

    /**
     * Get rubbers for this fixture.
     *
     * @return Rubber[]
     */
    public function get_rubbers(): array {
        return $this->rubbers ?? array();
    }

    /**
     * Attach rubbers to this fixture.
     *
     * @param array|null $rubbers Rubbers array.
     * @return void
     */
    public function set_rubbers( ?array $rubbers ): void {
        $this->rubbers = $rubbers;
    }

    /**
     * Record a rubber result on this fixture aggregate root.
     *
     * Validates rubber membership in this fixture and controls mutations on the Rubber entity.
     *
     * @param Rubber                     $rubber      The rubber entity.
     * @param float|int|null             $home_points Home points.
     * @param float|int|null             $away_points Away points.
     * @param int|null                   $winner_id   Winner ID.
     * @param int|null                   $loser_id    Loser ID.
     * @param int|null                   $status      Status enum integer or null.
     * @param array                      $custom      Custom metadata (sets, stats, etc.).
     * @param array                      $players     Assigned players.
     * @param Fixture_Result_Status|null $result_status Typed status applied after recording.
     *
     * @return void
     * @throws DomainException If the rubber does not belong to this fixture.
     */
    public function record_rubber_result(
        Rubber $rubber,
        float|int|null $home_points,
        float|int|null $away_points,
        ?int $winner_id = null,
        ?int $loser_id = null,
        ?int $status = null,
        array $custom = array(),
        array $players = array(),
        ?Fixture_Result_Status $result_status = null
    ): void {
        if ( $rubber->get_match_id() !== (int) $this->get_id() ) {
            throw new DomainException( 'Rubber does not belong to this fixture' );
        }

        $rubber->record_result(
            $home_points,
            $away_points,
            $winner_id,
            $loser_id,
            $status,
            $custom
        );
        if ( null !== $result_status ) {
            $rubber->apply_result_status( $result_status );
        }

        $rubber->assign_players( $players );

        $this->track_dirty_rubber( $rubber );
        $this->sync_rubber_in_collection( $rubber );
    }

    /**
     * Reset rubber results on this aggregate and mark them dirty for persistence.
     *
     * @param Rubber[] $rubbers Rubbers belonging to this fixture.
     *
     * @return void
     * @throws DomainException If any rubber does not belong to this fixture.
     */
    public function reset_rubber_results( array $rubbers ): void {
        foreach ( $rubbers as $rubber ) {
            if ( ! $rubber instanceof Rubber ) {
                continue;
            }
            if ( $rubber->get_match_id() !== (int) $this->get_id() ) {
                throw new DomainException( 'Rubber does not belong to this fixture' );
            }
            $rubber->reset_result();
            $this->track_dirty_rubber( $rubber );
            $this->sync_rubber_in_collection( $rubber );
        }
    }

    /**
     * Assign players to a rubber belonging to this fixture and track it as dirty for persistence.
     *
     * Validates rubber membership and ensures players cannot be assigned if a result is already entered or confirmed.
     *
     * @param Rubber $rubber  The rubber entity.
     * @param array  $players Assigned players array.
     *
     * @return void
     * @throws DomainException If the rubber does not belong to this fixture, or if the fixture already has an entered or confirmed result.
     */
    public function assign_rubber_players( Rubber $rubber, array $players ): void {
        if ( $rubber->get_match_id() !== (int) $this->get_id() ) {
            throw new DomainException( 'Rubber does not belong to this fixture' );
        }

        if ( $this->is_result_confirmed() || $this->is_result_entered() ) {
            throw new DomainException( 'Cannot assign players to a fixture with an entered or confirmed result' );
        }

        $rubber->assign_players( $players );
        $this->track_dirty_rubber( $rubber );
        $this->sync_rubber_in_collection( $rubber );
    }

    /**
     * Check if a result has been confirmed for this fixture.
     *
     * @return bool
     */
    public function is_result_confirmed(): bool {
        return 'Y' === $this->confirmed || null !== $this->date_result_confirmed;
    }

    /**
     * Check if a result has been entered for this fixture.
     *
     * @return bool
     */
    public function is_result_entered(): bool {
        return null !== $this->date_result_entered || ! empty( $this->confirmed );
    }

    /**
     * Whether play or result recording has started for this fixture.
     *
     * @return bool
     */
    public function has_been_played(): bool {
        return ! empty( $this->winner_id )
            || ( null !== $this->status && 0 !== $this->status )
            || ( null !== $this->date_result_entered && '' !== $this->date_result_entered )
            || ( null !== $this->home_points && '' !== $this->home_points )
            || ( null !== $this->away_points && '' !== $this->away_points )
            || $this->is_result_confirmed();
    }

    /**
     * Rubbers mutated since the last successful aggregate save.
     *
     * @return Rubber[]
     */
    public function get_dirty_rubbers(): array {
        return array_values( $this->dirty_rubbers );
    }

    /**
     * Clear the dirty rubber set after a successful aggregate persist.
     *
     * @return void
     */
    public function clear_dirty_rubbers(): void {
        $this->dirty_rubbers = array();
    }

    /**
     * Track a rubber as pending persistence, keyed by id when available.
     *
     * @param Rubber $rubber Rubber mutated through this aggregate.
     * @return void
     */
    private function track_dirty_rubber( Rubber $rubber ): void {
        $rubber_id = (int) $rubber->get_id();
        if ( $rubber_id > 0 ) {
            $this->dirty_rubbers[ $rubber_id ] = $rubber;
            return;
        }
        $this->dirty_rubbers[] = $rubber;
    }

    /**
     * Keep a loaded rubber collection in sync without creating one from null.
     *
     * @param Rubber $rubber Rubber to replace or append in the loaded collection.
     * @return void
     */
    private function sync_rubber_in_collection( Rubber $rubber ): void {
        if ( ! is_array( $this->rubbers ) ) {
            return;
        }
        $rubber_id = (int) $rubber->get_id();
        foreach ( $this->rubbers as $ix => $existing ) {
            if ( $existing instanceof Rubber && (int) $existing->get_id() === $rubber_id ) {
                $this->rubbers[ $ix ] = $rubber;
                return;
            }
        }
        if ( $rubber_id > 0 ) {
            $this->rubbers[] = $rubber;
        }
    }

    /**
     * Set CSS class.
     *
     * @param string|null $class_name CSS class.
     * @return void
     */
    public function set_class( ?string $class_name ): void {
        $this->class = $class_name;
    }

    /**
     * Set final round.
     *
     * @param string|null $final_round Final round identifier.
     * @return void
     */
    public function set_final_round( ?string $final_round ): void {
        $this->final_round = $final_round;
    }

    /**
     * Set match title.
     *
     * @param string|null $match_title Match title.
     * @return void
     */
    public function set_match_title( ?string $match_title ): void {
        $this->match_title = $match_title;
    }
}
