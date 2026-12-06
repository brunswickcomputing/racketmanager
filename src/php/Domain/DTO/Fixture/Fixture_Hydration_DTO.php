<?php
declare( strict_types=1 );

namespace Racketmanager\Domain\DTO\Fixture;

use InvalidArgumentException;
use Racketmanager\Domain\Fixture\Fixture_Date;
use Racketmanager\Domain\Fixture\Fixture_Time_Parser;
use Racketmanager\Domain\Scoring\Set_Normalizer;
use Racketmanager\Domain\Scoring\Set_Score;
use Racketmanager\Domain\Value_Objects\Match_Day;
use Racketmanager\Domain\Value_Objects\Points;
use Racketmanager\Domain\Value_Objects\Season_Identifier;
use Racketmanager\Domain\Value_Objects\Team_Slot;
use Racketmanager\Domain\Shared\Serialized_Column;
use Throwable;

/**
 * Data Transfer Object for hydrating a Fixture entity from a raw database row or array.
 */
readonly class Fixture_Hydration_DTO {
    public ?string $start_time;
    public ?Team_Slot $home_team_slot;
    public ?Team_Slot $away_team_slot;
    public ?Points $home_points_value;
    public ?Points $away_points_value;
    public ?Points $home_tie_points_value;
    public ?Points $away_tie_points_value;
    public ?Fixture_Date $fixture_date;
    public ?Fixture_Date $original_fixture_date;
    public ?Season_Identifier $season_vo;
    public ?Match_Day $match_day_vo;

    /**
     * Constructs a fixture data object and initialises derived team, points, date, and start time values.
     *
     * @param ?int    $id Fixture identifier.
     * @param ?string $fixture_title Fixture title.
     * @param ?string $link Fixture link.
     * @param ?string $group Fixture group.
     * @param ?string $date Fixture date or datetime string.
     * @param ?string $date_original Original fixture date or datetime string.
     * @param ?string $home_team Home team value.
     * @param ?string $away_team Away team value.
     * @param ?int    $match_day Match day number.
     * @param ?string $location Fixture location.
     * @param ?string $host Fixture host.
     * @param ?int    $league_id League identifier.
     * @param ?string $season Season value.
     * @param ?string $home_points Home team points value.
     * @param ?string $away_points Away team points value.
     * @param ?int    $winner_id Winning team identifier.
     * @param ?int    $loser_id Losing team identifier.
     * @param ?int    $status Fixture status.
     * @param ?int    $linked_fixture Linked fixture identifier.
     * @param ?int    $leg Fixture leg number.
     * @param ?int    $winner_id_tie Tie-winning team identifier.
     * @param ?int    $loser_id_tie Tie-losing team identifier.
     * @param ?float  $home_points_tie Home team tie points value.
     * @param ?float  $away_points_tie Away team tie points value.
     * @param ?int    $post_id Related post identifier.
     * @param ?string $final Final result indicator.
     * @param ?array  $custom Custom fixture data.
     * @param ?int    $updated_user Identifier of the user who last updated the fixture.
     * @param ?string $updated Last updated date or datetime string.
     * @param ?string $date_result_entered Date or datetime when the result was entered.
     * @param ?string $date_result_confirmed Date or datetime when the result was confirmed.
     * @param ?string $confirmed Confirmation status.
     * @param ?int    $home_captain Home captain identifier.
     * @param ?int    $away_captain Away captain identifier.
     * @param ?array  $comments Fixture comments.
     * @param ?string $updated_by Name or identifier of the updater.
     * @param ?string $start_time Explicit fixture start time.
     * @param ?array  $rubbers Fixture rubbers data.
     * @param bool    $has_explicit_start_time Whether the fixture has an explicit start time.
     *
     * @return void
     * @throws InvalidArgumentException If a supplied team, points, or date value cannot be converted to its domain representation.
     */
    public function __construct(
        public ?int $id = null,
        public ?string $fixture_title = null,
        public ?string $link = null,
        public ?string $group = null,
        public ?string $date = null,
        public ?string $date_original = null,
        public ?string $home_team = null,
        public ?string $away_team = null,
        public ?int $match_day = null,
        public ?string $location = null,
        public ?string $host = null,
        public ?int $league_id = null,
        public ?string $season = null,
        public ?string $home_points = null,
        public ?string $away_points = null,
        public ?int $winner_id = null,
        public ?int $loser_id = null,
        public ?int $status = null,
        public ?int $linked_fixture = null,
        public ?int $leg = null,
        public ?int $winner_id_tie = null,
        public ?int $loser_id_tie = null,
        public ?float $home_points_tie = null,
        public ?float $away_points_tie = null,
        public ?int $post_id = null,
        public ?string $final = null,
        public ?array $custom = null,
        public ?int $updated_user = null,
        public ?string $updated = null,
        public ?string $date_result_entered = null,
        public ?string $date_result_confirmed = null,
        public ?string $confirmed = null,
        public ?int $home_captain = null,
        public ?int $away_captain = null,
        public ?array $comments = null,
        public ?string $updated_by = null,
        ?string $start_time = null,
        public ?array $rubbers = null,
        public bool $has_explicit_start_time = false
    ) {
        $this->home_team_slot        = null !== $home_team ? Team_Slot::from_value( $home_team ) : null;
        $this->away_team_slot        = null !== $away_team ? Team_Slot::from_value( $away_team ) : null;
        $this->home_points_value     = null !== $home_points ? Points::from_value( $home_points ) : null;
        $this->away_points_value     = null !== $away_points ? Points::from_value( $away_points ) : null;
        $this->home_tie_points_value = null !== $home_points_tie ? Points::from_value( $home_points_tie ) : null;
        $this->away_tie_points_value = null !== $away_points_tie ? Points::from_value( $away_points_tie ) : null;
        $this->fixture_date          = null !== $date ? Fixture_Date::from_string( $date ) : null;
        $this->original_fixture_date = null !== $date_original ? Fixture_Date::from_string( $date_original ) : null;
        $this->season_vo             = null !== $season && '' !== trim( $season ) ? Season_Identifier::from_string( $season ) : null;
        $this->match_day_vo          = null !== $match_day ? Match_Day::from_stored_int( $match_day ) : null;
        if ( ! $this->has_explicit_start_time && null === $start_time && null !== $this->date ) {
            $this->start_time = Fixture_Time_Parser::extract_time_from_datetime( $this->date );
        } elseif ( null !== $start_time ) {
            try {
                $this->start_time = Fixture_Time_Parser::normalize_start_time( $start_time );
            } catch ( InvalidArgumentException ) {
                $this->start_time = Fixture_Time_Parser::extract_time_from_datetime( $this->date );
            }
        } else {
            $this->start_time = null;
        }
    }

    /**
     * Creates an instance from a data object, normalising legacy and serialized fields.
     *
     * @param object $data Source object containing fixture properties to map onto the instance.
     *
     * @return self
     * @throws InvalidArgumentException|Throwable If a required serialized value cannot be unserialized or normalized.
     */
    public static function from_object( object $data ): self {
        $custom = self::unserialize_value( $data->custom ?? null, 'custom' );
        if ( is_string( $custom ) && '' === trim( $custom ) ) {
            $custom = array();
        }
        $custom = Set_Normalizer::normalize_custom( $custom );
        if ( null !== $custom && ! is_array( $custom ) ) {
            $custom = (array) $custom;
        }

        try {
            $comments = self::unserialize_value( $data->comments ?? null, 'comments' );
        } catch ( InvalidArgumentException ) {
            $comments = $data->comments ?? null;
        }
        if ( ! is_array( $comments ) && ! is_null( $comments ) ) {
            $comments = array( 'legacy' => $comments );
        }

        $has_explicit_start_time = false;
        $start_time              = self::resolve_start_time( $data, $has_explicit_start_time );

        return new self(
            id: isset( $data->id ) ? (int) $data->id : null,
            fixture_title: isset( $data->fixture_title ) ? (string) $data->fixture_title : ( isset( $data->title ) ? (string) $data->title : null ),
            link: isset( $data->link ) ? (string) $data->link : null,
            group: isset( $data->group ) ? (string) $data->group : null,
            date: isset( $data->date ) ? (string) $data->date : null,
            date_original: isset( $data->date_original ) ? (string) $data->date_original : null,
            home_team: isset( $data->home_team ) ? (string) $data->home_team : null,
            away_team: isset( $data->away_team ) ? (string) $data->away_team : null,
            match_day: isset( $data->match_day ) ? (int) $data->match_day : null,
            location: isset( $data->location ) ? (string) $data->location : null,
            host: isset( $data->host ) ? (string) $data->host : null,
            league_id: isset( $data->league_id ) ? (int) $data->league_id : null,
            season: isset( $data->season ) ? (string) $data->season : null,
            home_points: isset( $data->home_points ) ? (string) $data->home_points : null,
            away_points: isset( $data->away_points ) ? (string) $data->away_points : null,
            winner_id: isset( $data->winner_id ) ? (int) $data->winner_id : null,
            loser_id: isset( $data->loser_id ) ? (int) $data->loser_id : null,
            status: isset( $data->status ) ? (int) $data->status : null,
            linked_fixture: isset( $data->linked_match ) ? (int) $data->linked_match : ( isset( $data->linked_fixture ) ? (int) $data->linked_fixture : null ),
            leg: isset( $data->leg ) ? (int) $data->leg : null,
            winner_id_tie: isset( $data->winner_id_tie ) ? (int) $data->winner_id_tie : null,
            loser_id_tie: isset( $data->loser_id_tie ) ? (int) $data->loser_id_tie : null,
            home_points_tie: isset( $data->home_points_tie ) ? (float) $data->home_points_tie : null,
            away_points_tie: isset( $data->away_points_tie ) ? (float) $data->away_points_tie : null,
            post_id: isset( $data->post_id ) ? (int) $data->post_id : null,
            final: isset( $data->final ) ? (string) $data->final : ( isset( $data->final_round ) ? (string) $data->final_round : null ),
            custom: $custom,
            updated_user: isset( $data->updated_user ) ? (int) $data->updated_user : null,
            updated: isset( $data->updated ) ? (string) $data->updated : null,
            date_result_entered: isset( $data->date_result_entered ) ? (string) $data->date_result_entered : null,
            date_result_confirmed: isset( $data->date_result_confirmed ) ? (string) $data->date_result_confirmed : null,
            confirmed: isset( $data->confirmed ) ? (string) $data->confirmed : null,
            home_captain: isset( $data->home_captain ) ? (int) $data->home_captain : null,
            away_captain: isset( $data->away_captain ) ? (int) $data->away_captain : null,
            comments: $comments,
            updated_by: isset( $data->updated_by ) ? (string) $data->updated_by : null,
            start_time: $start_time,
            rubbers: isset( $data->rubbers ) && is_array( $data->rubbers ) ? $data->rubbers : null,
            has_explicit_start_time: $has_explicit_start_time
        );
    }

    /**
     * Resolve the fixture start time from an explicit start_time value or the date field.
     *
     * @param object $data Fixture data containing optional start_time and date properties.
     * @param bool   &$has_explicit_start_time Indicates whether a valid explicit start_time was found.
     *
     * @return ?string Normalized start time, extracted date time, or null when explicitly set to null.
     * @throws InvalidArgumentException Not thrown by this method because malformed explicit start times are handled by falling back to the date field.
     */
    private static function resolve_start_time( object $data, bool &$has_explicit_start_time = false ): ?string {
        if ( property_exists( $data, 'start_time' ) ) {
            $has_explicit_start_time = true;
            if ( null === $data->start_time ) {
                return null;
            }
            try {
                return Fixture_Time_Parser::normalize_start_time( (string) $data->start_time );
            } catch ( InvalidArgumentException ) {
                // Lenient on hydration: if explicit start_time is malformed (e.g. '7pm'), fall back to date's time.
                $has_explicit_start_time = false;
                $raw_date                = isset( $data->date ) ? (string) $data->date : null;
                return Fixture_Time_Parser::extract_time_from_datetime( $raw_date );
            }
        }

        $has_explicit_start_time = false;
        $raw_date                = isset( $data->date ) ? (string) $data->date : null;
        return Fixture_Time_Parser::extract_time_from_datetime( $raw_date );
    }

    /**
     * Unserializes a serialized or JSON-encoded string value for a fixture hydration field.
     *
     * @param mixed  $value The value to inspect and decode.
     * @param string $field The fixture hydration field name used for error reporting.
     *
     * @return mixed The original value when not serialized/JSON, or the decoded value.
     * @throws InvalidArgumentException | Throwable If the serialized value cannot be unserialized.
     */
    private static function unserialize_value( mixed $value, string $field ): mixed {
        if ( ! is_string( $value ) ) {
            return $value;
        }

        $decoded = Serialized_Column::decode_json_first( $value, false );
        if ( false === $decoded && 'b:0;' !== trim( $value ) && self::is_serialized( $value ) ) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Developer-facing exception message in domain layer.
            throw new InvalidArgumentException( sprintf( 'Unable to unserialize Fixture hydration field "%s".', $field ) );
        }

        return $decoded;
    }

    /**
     * Determines whether the provided string appears to be serialized data.
     *
     * @param string $data The string to inspect.
     *
     * @return bool True if the string matches a serialized data format, false otherwise.
     * @throws Throwable No exceptions are thrown by this method.
     */
    private static function is_serialized( string $data ): bool {
        $data = trim( $data );
        if ( 'N;' === $data ) {
            return true;
        }
        if ( strlen( $data ) < 4 || ':' !== $data[1] ) {
            return false;
        }
        $last = substr( $data, -1 );
        if ( ';' !== $last && '}' !== $last ) {
            return false;
        }

        return in_array( $data[0], array( 'a', 'O', 's', 'b', 'i', 'd' ), true );
    }

    /**
     * Creates an instance from an associative array of data.
     *
     * @param array $data The array data used to create the instance.
     *
     * @return self The created instance.
     * @throws Throwable If converting the array through the object factory fails.
     */
    public static function from_array( array $data ): self {
        return self::from_object( (object) $data );
    }
}
